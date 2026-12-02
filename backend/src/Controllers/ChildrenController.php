<?php
declare(strict_types=1);
namespace RideBuddy\Controllers;
use RideBuddy\Core\{Db, Http, Validator, ApiError, Config};
use RideBuddy\Services\{Auth, Guard, Otp, RateLimiter, Crypto, Storage, Notify};

final class ChildrenController {
  private static function rosterRow(int $schoolId, string $ref): ?array {
    return Db::one('SELECT * FROM school_roster WHERE school_id = ? AND student_ref_hash = ?', [$schoolId, Crypto::idHash("$schoolId|$ref")]);
  }
  private static function myLink(int $userId, int $childId): array {
    $g = Db::one("SELECT g.*, sp.school_id FROM guardianships g JOIN student_profiles sp ON sp.id = g.student_profile_id WHERE g.parent_user_id = ? AND g.student_profile_id = ?", [$userId, $childId]);
    if (!$g) throw new ApiError(404, 'not_found', 'Child not found.');
    return $g;
  }

  /** GET /children */
  public static function index(): void {
    $u = Auth::requireUser(); Guard::parent($u);
    $rows = Db::all("SELECT sp.id, sp.full_name, sp.birth_date, sp.grade, sp.user_id, sc.id school_id, sc.name school_name, g.status, g.proof_method, g.decision_note, g.student_visibility
                     FROM guardianships g JOIN student_profiles sp ON sp.id = g.student_profile_id LEFT JOIN schools sc ON sc.id = sp.school_id
                     WHERE g.parent_user_id = ? AND g.status IN ('pending','approved','rejected') AND (g.proof_method <> 'adult_student_link' OR g.status <> 'approved' OR g.student_visibility = 1)
                     ORDER BY sp.full_name", [$u['id']]);
    foreach ($rows as &$r) { $r['is_minor'] = Auth::ageOn($r['birth_date']) < 18; $r['has_account'] = $r['user_id'] !== null; unset($r['birth_date'], $r['user_id'], $r['student_visibility']); }
    Http::json(['children' => $rows]);
  }

  /** POST /children */
  public static function add(): void {
    $u = Auth::requireUser(); Guard::parent($u); Guard::consent((int)$u['id'], 'child_data');
    $in = Http::body(); $v = new Validator($in);
    $name = $v->str('full_name', 2, 120, 'Enter your child\'s full name.'); $birth = $v->birthDate(); $grade = $v->str('grade', 0, 30, 'Grade is too long.');
    $sid = (int)($in['school_id'] ?? 0);
    if (!Db::one('SELECT 1 FROM schools WHERE id = ?', [$sid])) $v->fail('school_id', 'Choose a school from the list.');
    $v->check();
    $age = Auth::ageOn($birth);
    if ($age >= 18) throw new ApiError(422, 'validation_failed', 'Children 18 or older sign up with their own student account.', ['birth_date' => 'Must be under 18.']);
    if ($age < 3) throw new ApiError(422, 'validation_failed', 'Please check the date of birth.', ['birth_date' => 'Too young for school.']);
    $id = Db::tx(function () use ($u, $name, $birth, $sid, $grade) {
      $cid = Db::insert('INSERT INTO student_profiles (full_name, birth_date, school_id, grade, school_proof_status) VALUES (?,?,?,?, "none")', [$name, $birth, $sid, $grade ?: null]);
      Db::run("INSERT INTO guardianships (parent_user_id, student_profile_id, proof_method, status) VALUES (?,?, 'document', 'pending')", [$u['id'], $cid]);
      return $cid;
    });
    Http::json(['id' => $id, 'status' => 'pending', 'next' => 'prove_guardianship'], 201);
  }

  /** POST /children/{id}/guardian/school-otp/request {student_ref} */
  public static function schoolOtpRequest(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u);
    $g = self::myLink((int)$u['id'], (int)$p['id']);
    if ($g['status'] !== 'pending') throw new ApiError(409, 'not_pending', 'This child is already linked.');
    $in = Http::body(); $ref = trim((string)($in['student_ref'] ?? ''));
    if (mb_strlen($ref) < 3 || mb_strlen($ref) > 40) throw new ApiError(422, 'validation_failed', 'Enter the student number from the school.', ['student_ref' => 'Required.']);
    $key = 'gl:' . $u['id']; RateLimiter::assertLoginAllowed($key, Http::ip());
    $row = self::rosterRow((int)$g['school_id'], $ref);
    if (!$row) { RateLimiter::recordLogin($key, Http::ip(), false); throw new ApiError(404, 'roster_not_found', 'We could not find that student number at this school. Check it, or upload a school document instead.'); }
    $phone = Crypto::decrypt($row['guardian_phone_enc']);
    Otp::issue($phone, 'guardian_link');
    Http::json(['sent' => true, 'phone_hint' => '••••' . substr($phone, -3)]);
  }

  /** POST /children/{id}/guardian/school-otp/verify {student_ref, code} */
  public static function schoolOtpVerify(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u);
    $g = self::myLink((int)$u['id'], (int)$p['id']);
    $in = Http::body(); $v = new Validator($in); $code = $v->otp(); $v->check();
    $row = self::rosterRow((int)$g['school_id'], trim((string)($in['student_ref'] ?? '')));
    if (!$row) throw new ApiError(404, 'roster_not_found', 'We could not find that student number at this school.');
    Otp::verify(Crypto::decrypt($row['guardian_phone_enc']), 'guardian_link', $code);
    Db::tx(function () use ($g) {
      Db::run("UPDATE guardianships SET status='approved', proof_method='school_otp', decided_at=NOW() WHERE id=?", [$g['id']]);
      Db::run("UPDATE student_profiles SET school_proof_status='approved' WHERE id=?", [$g['student_profile_id']]);
    });
    Http::json(['status' => 'approved']);
  }

  /** POST /children/{id}/guardian/document (multipart: document) */
  public static function guardianDocument(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u);
    $g = self::myLink((int)$u['id'], (int)$p['id']);
    if ($g['status'] === 'approved') throw new ApiError(409, 'not_pending', 'This child is already linked.');
    if (empty($_FILES['document'])) throw new ApiError(422, 'validation_failed', 'Add a school ID or enrolment letter.', ['document' => 'Required.']);
    $file = Storage::saveUpload($_FILES['document']);
    Db::tx(function () use ($g, $file) {
      foreach (Db::all('SELECT id, storage_name FROM verification_documents WHERE guardianship_id = ? AND deleted_at IS NULL', [$g['id']]) as $d) { Storage::delete($d['storage_name']); Db::run('UPDATE verification_documents SET deleted_at = NOW() WHERE id = ?', [$d['id']]); }
      Db::run("UPDATE guardianships SET proof_method='document', status='pending', decision_note=NULL, assigned_staff_id=NULL WHERE id=?", [$g['id']]);
      Db::run("UPDATE student_profiles SET school_proof_status='pending' WHERE id=?", [$g['student_profile_id']]);
      Db::run('INSERT INTO verification_documents (guardianship_id, storage_name, mime, size_bytes, delete_after) VALUES (?,?,?,?, CURDATE() + INTERVAL ? DAY)', [$g['id'], $file['name'], $file['mime'], $file['size'], (int)Config::get('retention.documents_days', 30)]);
    });
    Http::json(['status' => 'pending'], 201);
  }

  // ----- Authorised collectors -----
  public static function collectors(array $p): void {
    $u = Auth::requireUser(); Guard::guardianOf((int)$u['id'], (int)$p['id']);
    Http::json(['collectors' => Db::all('SELECT id, full_name, relationship, RIGHT(phone,3) phone_end FROM authorized_collectors WHERE student_profile_id = ? AND active = 1', [(int)$p['id']])]);
  }
  public static function addCollector(array $p): void {
    $u = Auth::requireUser(); Guard::guardianOf((int)$u['id'], (int)$p['id']);
    $in = Http::body(); $v = new Validator($in); $n = $v->str('full_name', 2, 120, 'Enter a name.'); $ph = $v->phone(); $rel = $v->str('relationship', 0, 40, 'Too long.'); $v->check();
    if ((int)Db::one('SELECT COUNT(*) c FROM authorized_collectors WHERE student_profile_id = ? AND active = 1', [(int)$p['id']])['c'] >= 5) throw new ApiError(409, 'limit', 'You can add up to 5 collectors.');
    $id = Db::insert('INSERT INTO authorized_collectors (student_profile_id, added_by_user_id, full_name, phone, relationship) VALUES (?,?,?,?,?)', [(int)$p['id'], $u['id'], $n, $ph, $rel ?: null]);
    Http::json(['id' => $id], 201);
  }
  public static function removeCollector(array $p): void {
    $u = Auth::requireUser(); Guard::guardianOf((int)$u['id'], (int)$p['id']);
    Db::run('UPDATE authorized_collectors SET active = 0 WHERE id = ? AND student_profile_id = ?', [(int)$p['cid'], (int)$p['id']]);
    Http::json(['removed' => true]);
  }

  /** POST /children/{id}/account {phone, password} – a login for a minor, controlled by the guardian. */
  public static function createChildAccount(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u);
    $c = Guard::guardianOf((int)$u['id'], (int)$p['id']);
    if ($c['user_id']) throw new ApiError(409, 'exists', 'This child already has a login.');
    $in = Http::body(); $v = new Validator($in); $ph = $v->phone(); $pw = $v->password(); $v->check();
    if (Db::one('SELECT 1 FROM users WHERE phone = ?', [$ph])) throw new ApiError(409, 'phone_taken', 'That phone number is already used by another account.');
    Db::tx(function () use ($c, $ph, $pw) {
      $uid = Db::insert("INSERT INTO users (account_type, full_name, phone, password_hash, birth_date, birth_date_source) VALUES ('student',?,?,?,?, 'typed')", [$c['full_name'], $ph, password_hash($pw, PASSWORD_DEFAULT), $c['birth_date']]);
      Db::run('UPDATE student_profiles SET user_id = ? WHERE id = ?', [$uid, $c['id']]);
    });
    Http::json(['created' => true, 'note' => 'Your child confirms their phone with a code the first time they log in.'], 201);
  }

  // ----- Adult student ↔ parent link -----
  private static function myProfile(array $u): array {
    $p = Db::one('SELECT * FROM student_profiles WHERE user_id = ?', [$u['id']]);
    if (!$p) { $id = Db::insert('INSERT INTO student_profiles (user_id, full_name, birth_date) VALUES (?,?,?)', [$u['id'], $u['full_name'], $u['birth_date']]); $p = Db::one('SELECT * FROM student_profiles WHERE id = ?', [$id]); }
    return $p;
  }
  /** POST /me/parent-link {parent_phone} */
  public static function linkParent(): void {
    $u = Auth::requireUser(); Guard::adult($u);
    if ($u['account_type'] !== 'student') throw new ApiError(403, 'students_only', 'Only student accounts can link a parent.');
    $v = new Validator(['phone' => Http::body()['parent_phone'] ?? '']); $ph = $v->phone(); $v->check();
    $parent = Db::one("SELECT id FROM users WHERE phone = ? AND account_type = 'adult' AND status = 'active' AND id <> ?", [$ph, $u['id']]);
    if ($parent) {
      $prof = self::myProfile($u);
      Db::run("INSERT IGNORE INTO guardianships (parent_user_id, student_profile_id, proof_method, status, student_visibility) VALUES (?,?, 'adult_student_link', 'pending', 0)", [$parent['id'], $prof['id']]);
      $gid = (int)Db::one('SELECT id FROM guardianships WHERE parent_user_id = ? AND student_profile_id = ?', [$parent['id'], $prof['id']])['id'];
      Notify::send((int)$parent['id'], 'parent_link', $u['full_name'] . ' asked to link you as their parent.', '/children?respond=' . $gid);
    }
    Http::json(['sent' => true, 'note' => 'If that parent has a RideBuddy account, they will get your request.']);   // no account enumeration
  }
  /** GET /me/parent-links  (student) */
  public static function parentLinks(): void {
    $u = Auth::requireUser(); Guard::adult($u);
    Http::json(['links' => Db::all("SELECT g.id, p.full_name parent_name, g.status, g.student_visibility share FROM guardianships g JOIN users p ON p.id = g.parent_user_id JOIN student_profiles sp ON sp.id = g.student_profile_id
                                   WHERE sp.user_id = ? AND g.proof_method = 'adult_student_link' AND g.status IN ('pending','approved')", [$u['id']])]);
  }
  /** PATCH /me/parent-links/{id} {share}  – the student decides what the parent can see. */
  public static function setShare(array $p): void {
    $u = Auth::requireUser(); Guard::adult($u); $in = Http::body();
    $n = Db::run("UPDATE guardianships g JOIN student_profiles sp ON sp.id = g.student_profile_id SET g.student_visibility = ? WHERE g.id = ? AND sp.user_id = ? AND g.proof_method = 'adult_student_link'", [!empty($in['share']) ? 1 : 0, (int)$p['id'], $u['id']]);
    Http::json(['share' => !empty($in['share'])]);
  }
  /** POST /guardianships/{id}/respond {accept}  (the parent) */
  public static function respond(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u); $in = Http::body();
    $g = Db::one("SELECT * FROM guardianships WHERE id = ? AND parent_user_id = ? AND proof_method = 'adult_student_link' AND status = 'pending'", [(int)$p['id'], $u['id']]);
    if (!$g) throw new ApiError(404, 'not_found', 'Request not found.');
    Db::run('UPDATE guardianships SET status = ?, decided_at = NOW() WHERE id = ?', [!empty($in['accept']) ? 'approved' : 'rejected', $g['id']]);
    $stu = Db::one('SELECT user_id FROM student_profiles WHERE id = ?', [$g['student_profile_id']]);
    if ($stu && $stu['user_id']) Notify::send((int)$stu['user_id'], 'parent_link', !empty($in['accept']) ? 'Your parent accepted the link. Choose what they can see in Profile.' : 'Your parent link request was declined.', '/profile');
    Http::json(['status' => !empty($in['accept']) ? 'approved' : 'rejected']);
  }

  // ----- Home location & presence -----
  /** PUT /me/home {lat,lng} – stored privately, never returned to anyone else. */
  public static function setHome(): void {
    $u = Auth::requireUser(); Guard::adult($u); Guard::consent((int)$u['id'], 'location');
    $in = Http::body(); $la = $in['lat'] ?? null; $lo = $in['lng'] ?? null;
    if (!is_numeric($la) || !is_numeric($lo) || $la < 9 || $la > 29 || $lo < 92 || $lo > 102) throw new ApiError(422, 'validation_failed', 'Pick a location inside Myanmar on the map.');
    Db::run('UPDATE users SET home_lat = ?, home_lng = ? WHERE id = ?', [round((float)$la, 6), round((float)$lo, 6), $u['id']]);
    Http::json(['saved' => true]);
  }
  /** GET /me/home – only the owner sees it */
  public static function getHome(): void {
    $u = Auth::requireUser();
    Http::json(['lat' => $u['home_lat'] !== null ? (float)$u['home_lat'] : null, 'lng' => $u['home_lng'] !== null ? (float)$u['home_lng'] : null, 'presence' => (bool)$u['presence_opt_in']]);
  }
  public static function setPresence(): void {
    $u = Auth::requireUser(); Guard::adult($u); $in = Http::body(); $on = !empty($in['opt_in']);
    if ($on) Guard::consent((int)$u['id'], 'location');
    Db::run('UPDATE users SET presence_opt_in = ?, last_heartbeat_at = IF(?, NOW(), NULL) WHERE id = ?', [$on ? 1 : 0, $on ? 1 : 0, $u['id']]);
    Http::json(['presence' => $on]);
  }
  public static function heartbeat(): void {
    $u = Auth::requireUser();
    if (Guard::age($u) >= 18 && $u['presence_opt_in'] && !Guard::isSuspended((int)$u['id'])) Db::run('UPDATE users SET last_heartbeat_at = NOW() WHERE id = ?', [$u['id']]);
    Http::json(['ok' => true]);
  }
}

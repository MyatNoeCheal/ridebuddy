<?php
declare(strict_types=1);
namespace RideBuddy\Controllers;
use RideBuddy\Core\{Db, Http, Validator, ApiError, Config};
use RideBuddy\Services\{Auth, RateLimiter, Crypto, Totp, Audit, Storage, Notify};

final class AdminController {
  private const REVIEW = ['reviewer'];
  private const SAFETY = ['safety_officer'];

  // ---------- Auth (password + TOTP) ----------
  /** POST /admin/login {email, password, totp?} */
  public static function login(): void {
    $in = Http::body();
    $email = strtolower(trim((string)($in['email'] ?? ''))); $pass = (string)($in['password'] ?? ''); $code = (string)($in['totp'] ?? '');
    $ip = Http::ip();
    RateLimiter::assertLoginAllowed($email, $ip);
    $s = Db::one('SELECT * FROM staff WHERE email = ? AND active = 1', [$email]);
    $hash = $s['password_hash'] ?? '$2y$10$usesomesillystringforsaltuYQ5RXwmQ8d8kVZ6y6ZyB1m5Zl1uK';
    if (!(password_verify($pass, $hash) && $s)) { RateLimiter::recordLogin($email, $ip, false); throw new ApiError(401, 'bad_credentials', 'Email or password is not correct.'); }

    $secret = $s['totp_secret_enc'] ? Crypto::decrypt($s['totp_secret_enc']) : null;
    if (!$s['totp_enabled']) {                                   // first login: enrol an authenticator app
      if (!$secret) { $secret = Totp::newSecret(); Db::run('UPDATE staff SET totp_secret_enc = ? WHERE id = ?', [Crypto::encrypt($secret), $s['id']]); }
      if ($code === '') Http::json(['totp_setup_required' => true, 'secret' => $secret, 'otpauth_uri' => Totp::uri((string)Config::get('staff_totp_issuer', 'RideBuddy'), $s['email'], $secret)]);
    } elseif ($code === '') {
      throw new ApiError(401, 'totp_required', 'Enter the 6-digit code from your authenticator app.', [], ['totp_required' => true]);
    }
    if (!$secret || !preg_match('/^\d{6}$/', $code) || !Totp::verify($secret, $code)) {
      RateLimiter::recordLogin($email, $ip, false); throw new ApiError(401, 'bad_totp', 'That authenticator code is not correct.');
    }
    if (!$s['totp_enabled']) Db::run('UPDATE staff SET totp_enabled = 1 WHERE id = ?', [$s['id']]);
    RateLimiter::recordLogin($email, $ip, true);
    $tok = Auth::issueToken('staff', (int)$s['id'], 'admin');
    Db::run('UPDATE auth_tokens SET expires_at = NOW() + INTERVAL 8 HOUR WHERE token_hash = ?', [hash('sha256', $tok['token'])]);
    Http::json(['token' => $tok['token'], 'staff' => ['id' => (int)$s['id'], 'name' => $s['full_name'], 'role' => $s['role']]]);
  }
  public static function me(): void { $s = Auth::requireStaff(); Http::json(['staff' => ['id' => (int)$s['id'], 'name' => $s['full_name'], 'role' => $s['role']]]); }
  public static function logout(): void { Auth::requireStaff(); Auth::revokeCurrent(); Http::json(['logged_out' => true]); }

  // ---------- Overview ----------
  public static function overview(): void {
    Auth::requireStaff();
    $c = fn(string $sql) => (int)Db::one($sql)['c'];
    $counts = [
      'identity' => $c("SELECT COUNT(*) c FROM verifications WHERE layer IN ('identity','selfie') AND status IN ('pending','needs_info')"),
      'driver_docs' => $c("SELECT COUNT(*) c FROM verifications WHERE layer IN ('driving_licence','insurance','police') AND status IN ('pending','needs_info')") + $c("SELECT COUNT(*) c FROM vehicles WHERE status='pending'"),
      'student' => $c("SELECT COUNT(*) c FROM verifications WHERE layer='school_proof' AND status IN ('pending','needs_info')"),
      'guardian' => $c("SELECT COUNT(*) c FROM guardianships WHERE status='pending' AND proof_method='document'"),
      'reports' => $c("SELECT COUNT(*) c FROM reports WHERE status IN ('open','in_review')"),
      'suspensions' => $c("SELECT COUNT(*) c FROM suspensions WHERE lifted_at IS NULL AND (ends_at IS NULL OR ends_at > NOW())"),
    ];
    $oldest = Db::all("SELECT v.id, 'verification' kind, CONCAT(u.full_name,' – ',v.layer) title, v.submitted_at, DATEDIFF(NOW(), v.submitted_at) age_days
                       FROM verifications v JOIN users u ON u.id = v.user_id WHERE v.status IN ('pending','needs_info') AND v.submitted_at IS NOT NULL ORDER BY v.submitted_at LIMIT 5");
    $expiring = Db::all("SELECT u.full_name, v.layer, v.expires_at FROM verifications v JOIN users u ON u.id = v.user_id
                         WHERE v.status='approved' AND v.expires_at BETWEEN CURDATE() AND CURDATE() + INTERVAL 30 DAY ORDER BY v.expires_at LIMIT 10");
    $trend = Db::all("SELECT d, SUM(sub) submissions, SUM(rep) reports FROM (
                        SELECT DATE(submitted_at) d, 1 sub, 0 rep FROM verifications WHERE submitted_at > NOW() - INTERVAL 7 DAY
                        UNION ALL SELECT DATE(created_at), 0, 1 FROM reports WHERE created_at > NOW() - INTERVAL 7 DAY) t GROUP BY d ORDER BY d");
    Http::json(['counts' => $counts, 'oldest' => $oldest, 'expiring' => $expiring, 'trend' => $trend]);
  }

  // ---------- Queues ----------
  public static function queue(): void {
    $type = (string)($_GET['type'] ?? '');
    $allowed = ['identity' => self::REVIEW, 'driver_docs' => self::REVIEW, 'student' => self::REVIEW, 'guardian' => self::REVIEW, 'reports' => self::SAFETY, 'suspensions' => self::SAFETY];
    if (!isset($allowed[$type])) throw new ApiError(422, 'bad_queue', 'Unknown queue.');
    Auth::requireStaff($allowed[$type]);
    $vq = fn(string $layers) => Db::all("SELECT v.id, 'verification' kind, CONCAT(u.full_name,' – ',REPLACE(v.layer,'_',' ')) title, v.status, v.submitted_at, v.assigned_staff_id,
                 DATEDIFF(NOW(), v.submitted_at) age_days FROM verifications v JOIN users u ON u.id = v.user_id
                 WHERE v.layer IN ($layers) AND v.status IN ('pending','needs_info') ORDER BY v.submitted_at");
    $items = match ($type) {
      'identity' => $vq("'identity','selfie'"),
      'student' => $vq("'school_proof'"),
      'driver_docs' => array_merge($vq("'driving_licence','insurance','police'"), Db::all("SELECT veh.id, 'vehicle' kind, CONCAT(u.full_name,' – ',veh.make,' ',veh.model,' ',veh.plate_display) title, veh.status, veh.created_at submitted_at, veh.assigned_staff_id, DATEDIFF(NOW(), veh.created_at) age_days FROM vehicles veh JOIN users u ON u.id = veh.owner_user_id WHERE veh.status='pending' ORDER BY veh.created_at")),
      'guardian' => Db::all("SELECT g.id, 'guardianship' kind, CONCAT(u.full_name,' → ',sp.full_name) title, g.status, g.created_at submitted_at, g.assigned_staff_id, DATEDIFF(NOW(), g.created_at) age_days FROM guardianships g JOIN users u ON u.id = g.parent_user_id JOIN student_profiles sp ON sp.id = g.student_profile_id WHERE g.status='pending' AND g.proof_method='document' ORDER BY g.created_at"),
      'reports' => Db::all("SELECT r.id, 'report' kind, CONCAT(UPPER(r.category),' – ',LEFT(r.details,60)) title, r.status, r.created_at submitted_at, r.assigned_staff_id, DATEDIFF(NOW(), r.created_at) age_days FROM reports r WHERE r.status IN ('open','in_review') ORDER BY r.created_at"),
      'suspensions' => Db::all("SELECT s.id, 'suspension' kind, CONCAT(u.full_name,' – ',s.reason) title, IF(s.ends_at IS NULL,'indefinite','timed') status, s.starts_at submitted_at, s.staff_id assigned_staff_id, DATEDIFF(NOW(), s.starts_at) age_days FROM suspensions s JOIN users u ON u.id = s.user_id WHERE s.lifted_at IS NULL AND (s.ends_at IS NULL OR s.ends_at > NOW()) ORDER BY s.starts_at"),
    };
    Http::json(['items' => $items]);
  }

  // ---------- Case detail with automated flags ----------
  public static function caseDetail(array $p): void {
    $kind = $p['kind']; $id = (int)$p['id'];
    $roles = $kind === 'report' ? self::SAFETY : self::REVIEW;
    Auth::requireStaff($roles);
    $today = date('Y-m-d'); $flags = []; $docs = []; $data = null; $user = null;

    if ($kind === 'verification') {
      $v = Db::one('SELECT v.*, r.message_en reason FROM verifications v LEFT JOIN rejection_reasons r ON r.id = v.rejection_reason_id WHERE v.id = ?', [$id]);
      if (!$v) throw new ApiError(404, 'not_found', 'Case not found.');
      $user = Db::one('SELECT id, full_name, account_type, phone, phone_verified_at, birth_date FROM users WHERE id = ?', [$v['user_id']]);
      $docs = Db::all('SELECT id, mime, size_bytes FROM verification_documents WHERE verification_id = ? AND deleted_at IS NULL', [$id]);
      if ($v['expires_at'] && $v['expires_at'] < $today) $flags[] = ['code' => 'expired_document', 'text' => 'The document has already expired.'];
      if ($user['phone_verified_at'] === null) $flags[] = ['code' => 'otp_incomplete', 'text' => 'Phone OTP verification is not complete.'];
      $dob = $v['typed_birth_date'] ?: $user['birth_date'];
      if ($dob && in_array($v['layer'], ['identity', 'driving_licence'], true) && Auth::ageOn($dob) < (int)Config::get('driver.min_age', 25) && $user['account_type'] === 'adult')
        $flags[] = ['code' => 'under_25', 'text' => 'Applicant is under 25, so cannot be a driver.'];
      if ($v['typed_birth_date'] && $user['birth_date'] && $v['typed_birth_date'] !== $user['birth_date'])
        $flags[] = ['code' => 'mismatch', 'text' => 'Birthdate typed here differs from the one used at sign-up.'];
      if ($v['value_hash'] && Db::one("SELECT 1 FROM verifications WHERE layer = ? AND value_hash = ? AND user_id <> ? AND status IN ('pending','approved')", [$v['layer'], $v['value_hash'], $v['user_id']]))
        $flags[] = ['code' => 'duplicate', 'text' => 'The same ' . str_replace('_', ' ', $v['layer']) . ' number is used by another account.'];
      if (!$docs && in_array($v['layer'], ['identity', 'selfie', 'driving_licence', 'insurance', 'school_proof'], true)) $flags[] = ['code' => 'no_document', 'text' => 'No document is on file.'];
      unset($v['value_hash']); $data = $v;
    } elseif ($kind === 'vehicle') {
      $data = Db::one('SELECT id, owner_user_id, make, model, colour, plate_display, capacity, status, decision_note, created_at FROM vehicles WHERE id = ?', [$id]);
      if (!$data) throw new ApiError(404, 'not_found', 'Case not found.');
      $user = Db::one('SELECT id, full_name, account_type, phone, phone_verified_at, birth_date FROM users WHERE id = ?', [$data['owner_user_id']]);
      $lic = Db::one("SELECT status, expires_at FROM verifications WHERE user_id = ? AND layer = 'driving_licence'", [$user['id']]);
      if (!$lic || $lic['status'] !== 'approved') $flags[] = ['code' => 'no_licence', 'text' => 'Owner has no approved driving licence yet.'];
      if ($user['birth_date'] && Auth::ageOn($user['birth_date']) < 25) $flags[] = ['code' => 'under_25', 'text' => 'Owner is under 25.'];
    } elseif ($kind === 'guardianship') {
      $data = Db::one('SELECT g.*, sp.full_name child_name, sp.birth_date child_birth, sp.school_id FROM guardianships g JOIN student_profiles sp ON sp.id = g.student_profile_id WHERE g.id = ?', [$id]);
      if (!$data) throw new ApiError(404, 'not_found', 'Case not found.');
      $user = Db::one('SELECT id, full_name, account_type, phone, phone_verified_at, birth_date FROM users WHERE id = ?', [$data['parent_user_id']]);
      $docs = Db::all('SELECT id, mime, size_bytes FROM verification_documents WHERE guardianship_id = ? AND deleted_at IS NULL', [$id]);
      if (!$docs) $flags[] = ['code' => 'no_document', 'text' => 'No school document is on file.'];
      if ($user['phone_verified_at'] === null) $flags[] = ['code' => 'otp_incomplete', 'text' => 'Parent phone OTP is not complete.'];
      if (Auth::ageOn($data['child_birth']) >= 18) $flags[] = ['code' => 'child_adult', 'text' => 'The child is 18 or older and should use their own account.'];
    } elseif ($kind === 'report') {
      $data = Db::one('SELECT r.*, u.full_name reporter_name, s.full_name subject_name FROM reports r JOIN users u ON u.id = r.reporter_user_id LEFT JOIN users s ON s.id = r.subject_user_id WHERE r.id = ?', [$id]);
      if (!$data) throw new ApiError(404, 'not_found', 'Case not found.');
      if ($data['subject_user_id']) {
        $n = (int)Db::one('SELECT COUNT(DISTINCT reporter_user_id) c FROM reports WHERE subject_user_id = ? AND created_at > NOW() - INTERVAL 30 DAY', [$data['subject_user_id']])['c'];
        if ($n >= 2) $flags[] = ['code' => 'repeat_reports', 'text' => "$n different parents reported this person in 30 days."];
      }
    } else throw new ApiError(404, 'not_found', 'Unknown case type.');

    if ($user) { $user['phone'] = substr($user['phone'], 0, 5) . '••••' . substr($user['phone'], -3); $user['phone_verified'] = $user['phone_verified_at'] !== null; unset($user['phone_verified_at'], $user['birth_date']); }
    $history = Db::all('SELECT a.action, a.created_at, s.full_name staff, a.detail FROM audit_log a JOIN staff s ON s.id = a.staff_id WHERE a.target_type = ? AND a.target_id = ? ORDER BY a.id DESC LIMIT 30', [$kind, $id]);
    $reasons = Db::all('SELECT id, layer, message_en FROM rejection_reasons ORDER BY layer, id');
    Http::json(['kind' => $kind, 'case' => $data, 'user' => $user, 'documents' => $docs, 'flags' => $flags, 'history' => $history, 'reasons' => $reasons]);
  }

  // ---------- Decisions ----------
  public static function decide(array $p): void {
    $staff = Auth::requireStaff(self::REVIEW);
    $kind = $p['kind']; $id = (int)$p['id']; $in = Http::body();
    $decision = (string)($in['decision'] ?? ''); $note = trim((string)($in['note'] ?? '')); $reasonId = (int)($in['reason_id'] ?? 0);
    if (!in_array($decision, ['approve', 'reject', 'needs_info'], true)) throw new ApiError(422, 'validation_failed', 'Choose approve, reject or request info.');
    if ($decision === 'reject' && !$reasonId && mb_strlen($note) < 5) throw new ApiError(422, 'reason_required', 'A reason is required to reject.', ['note' => 'Pick a reason or write one.']);
    if ($decision === 'needs_info' && mb_strlen($note) < 5) throw new ApiError(422, 'reason_required', 'Tell the person what you need.', ['note' => 'Describe what is missing.']);
    if (mb_strlen($note) > 500) throw new ApiError(422, 'validation_failed', 'Note is too long.');
    if ($reasonId && !Db::one('SELECT 1 FROM rejection_reasons WHERE id = ?', [$reasonId])) throw new ApiError(422, 'validation_failed', 'Unknown reason.');

    $notifyUser = null; $msg = ''; $link = '/profile';
    Db::tx(function () use ($kind, $id, $decision, $note, $reasonId, $staff, $in, &$notifyUser, &$msg, &$link) {
      if ($kind === 'verification') {
        $v = Db::one('SELECT * FROM verifications WHERE id = ? FOR UPDATE', [$id]);
        if (!$v || !in_array($v['status'], ['pending', 'needs_info'], true)) throw new ApiError(409, 'already_decided', 'This case has already been decided.');
        $label = str_replace('_', ' ', $v['layer']);
        if ($decision === 'approve') {
          $confirmed = null;
          if ($v['layer'] === 'identity') {
            $confirmed = (string)($in['confirmed_birth_date'] ?? $v['typed_birth_date']);
            $d = \DateTime::createFromFormat('Y-m-d', $confirmed);
            if (!$d || $d->format('Y-m-d') !== $confirmed) throw new ApiError(422, 'validation_failed', 'Enter the birthdate shown on the ID.', ['confirmed_birth_date' => 'Required.']);
          }
          if ($v['value_hash'] && Db::one("SELECT 1 FROM verifications WHERE layer = ? AND value_hash = ? AND user_id <> ? AND status = 'approved'", [$v['layer'], $v['value_hash'], $v['user_id']]))
            throw new ApiError(409, 'duplicate_value', 'This number is already approved on another account. Reject it or escalate.');
          $exp = $v['expires_at'] ?: ['identity' => date('Y-m-d', strtotime('+5 years')), 'selfie' => date('Y-m-d', strtotime('+1 year')), 'police' => date('Y-m-d', strtotime('+1 year')), 'school_proof' => date('Y-m-d', strtotime('+1 year'))][$v['layer']] ?? null;
          Db::run("UPDATE verifications SET status='approved', reviewer_id=?, decided_at=NOW(), confirmed_birth_date=?, expires_at=?, rejection_reason_id=NULL, decision_note=? WHERE id=?", [$staff['id'], $confirmed, $exp, $note ?: null, $id]);
          if ($confirmed) Db::run("UPDATE users SET birth_date=?, birth_date_source='id_confirmed' WHERE id=?", [$confirmed, $v['user_id']]);
          if (in_array($v['layer'], ['identity', 'selfie', 'school_proof', 'police'], true)) self::purgeDocs('verification_id', $id);   // data minimisation
          $msg = "Your $label was approved.";
        } else {
          Db::run('UPDATE verifications SET status=?, reviewer_id=?, decided_at=NOW(), rejection_reason_id=?, decision_note=? WHERE id=?',
            [$decision === 'reject' ? 'rejected' : 'needs_info', $staff['id'], $reasonId ?: null, $note ?: null, $id]);
          $msg = $decision === 'reject' ? "Your $label was not approved. Open it to see why." : "We need more information for your $label.";
        }
        $notifyUser = (int)$v['user_id']; $target = $v;
      } elseif ($kind === 'vehicle') {
        $v = Db::one('SELECT * FROM vehicles WHERE id = ? FOR UPDATE', [$id]);
        if (!$v || $v['status'] !== 'pending') throw new ApiError(409, 'already_decided', 'This case has already been decided.');
        Db::run('UPDATE vehicles SET status=?, reviewer_id=?, decided_at=NOW(), decision_note=? WHERE id=?', [$decision === 'approve' ? 'approved' : ($decision === 'reject' ? 'rejected' : 'pending'), $staff['id'], $note ?: null, $id]);
        $notifyUser = (int)$v['owner_user_id']; $msg = $decision === 'approve' ? 'Your vehicle was approved.' : ($decision === 'reject' ? 'Your vehicle was not approved.' : 'We need more information about your vehicle.');
      } elseif ($kind === 'guardianship') {
        $g = Db::one('SELECT * FROM guardianships WHERE id = ? FOR UPDATE', [$id]);
        if (!$g || $g['status'] !== 'pending') throw new ApiError(409, 'already_decided', 'This case has already been decided.');
        Db::run('UPDATE guardianships SET status=?, reviewed_by=?, decided_at=NOW(), decision_note=? WHERE id=?', [$decision === 'approve' ? 'approved' : ($decision === 'reject' ? 'rejected' : 'pending'), $staff['id'], $note ?: null, $id]);
        Db::run('UPDATE dependentUsers SET VerificationStatus=? WHERE student_profile_id=?', [$decision === 'approve' ? 'Verified' : 'Pending', $g['student_profile_id']]);
        if ($decision === 'approve') { Db::run("UPDATE student_profiles SET school_proof_status='approved' WHERE id=?", [$g['student_profile_id']]); self::purgeDocs('guardianship_id', $id); }
        $notifyUser = (int)$g['parent_user_id']; $link = '/children';
        $msg = $decision === 'approve' ? 'Your child link was approved.' : ($decision === 'reject' ? 'Your child link was not approved. Open it to see why.' : 'We need more information to link your child.');
      } else throw new ApiError(404, 'not_found', 'Unknown case type.');
      Audit::log((int)$staff['id'], "decision_$decision", $kind, $id, ['reason_id' => $reasonId ?: null, 'note' => $note ?: null]);
    });
    if ($notifyUser) Notify::send($notifyUser, 'verification_decision', $msg, $link);
    Http::json(['decided' => $decision]);
  }

  private static function purgeDocs(string $col, int $id): void {
    foreach (Db::all("SELECT id, storage_name FROM verification_documents WHERE $col = ? AND deleted_at IS NULL", [$id]) as $d) {
      Storage::delete($d['storage_name']); Db::run('UPDATE verification_documents SET deleted_at = NOW() WHERE id = ?', [$d['id']]);
    }
  }

  public static function assign(array $p): void {
    $staff = Auth::requireStaff(); $in = Http::body();
    $table = ['verification' => 'verifications', 'vehicle' => 'vehicles', 'guardianship' => 'guardianships', 'report' => 'reports'][$p['kind']] ?? null;
    if (!$table) throw new ApiError(404, 'not_found', 'Unknown case type.');
    self::roleForKind($staff, $p['kind']);
    $target = (int)($in['staff_id'] ?? $staff['id']);
    if ($target !== (int)$staff['id'] && $staff['role'] !== 'super_admin') throw new ApiError(403, 'forbidden', 'You can only assign cases to yourself.');
    if (!Db::one('SELECT 1 FROM staff WHERE id = ? AND active = 1', [$target])) throw new ApiError(422, 'validation_failed', 'Unknown staff member.');
    Db::run("UPDATE $table SET assigned_staff_id = ? WHERE id = ?", [$target, (int)$p['id']]);
    Audit::log((int)$staff['id'], 'assign', $p['kind'], (int)$p['id'], ['to' => $target]);
    Http::json(['assigned_to' => $target]);
  }
  private static function roleForKind(array $staff, string $kind): void {
    $need = $kind === 'report' ? self::SAFETY : self::REVIEW;
    if ($staff['role'] !== 'super_admin' && !in_array($staff['role'], $need, true)) throw new ApiError(403, 'forbidden', 'Your role cannot do this.');
  }

  // ---------- Documents (authenticated + logged) ----------
  public static function document(array $p): void {
    $staff = Auth::requireStaff(self::REVIEW);
    $d = Db::one('SELECT * FROM verification_documents WHERE id = ? AND deleted_at IS NULL', [(int)$p['id']]);
    if (!$d) throw new ApiError(404, 'not_found', 'Document not found or already deleted.');
    $path = Storage::path($d['storage_name']);
    if (!is_file($path)) throw new ApiError(404, 'not_found', 'Document not found.');
    Audit::docAccess((int)$staff['id'], (int)$d['id'], null, 'review');
    header('Content-Type: ' . $d['mime']);
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: inline; filename="document"');
    readfile($path); exit;
  }

  // ---------- Safety: reports & suspensions ----------
  public static function updateReport(array $p): void {
    $staff = Auth::requireStaff(self::SAFETY); $in = Http::body();
    $status = (string)($in['status'] ?? ''); $note = trim((string)($in['note'] ?? ''));
    if (!in_array($status, ['in_review', 'resolved', 'dismissed'], true)) throw new ApiError(422, 'validation_failed', 'Choose a status.');
    if (in_array($status, ['resolved', 'dismissed'], true) && mb_strlen($note) < 5) throw new ApiError(422, 'reason_required', 'Add a short resolution note.', ['note' => 'Required.']);
    $r = Db::one('SELECT id FROM reports WHERE id = ?', [(int)$p['id']]);
    if (!$r) throw new ApiError(404, 'not_found', 'Report not found.');
    Db::run('UPDATE reports SET status=?, resolution_note=?, assigned_staff_id=COALESCE(assigned_staff_id, ?) WHERE id=?', [$status, $note ?: null, $staff['id'], $r['id']]);
    Audit::log((int)$staff['id'], "report_$status", 'report', (int)$r['id'], ['note' => $note]);
    Http::json(['status' => $status]);
  }
  /** GET /admin/reports/{id}/messages – the ONLY admin path to message content; always logged. */
  public static function reportMessages(array $p): void {
    $staff = Auth::requireStaff(self::SAFETY);
    $r = Db::one('SELECT id, conversation_id FROM reports WHERE id = ?', [(int)$p['id']]);
    if (!$r || !$r['conversation_id']) throw new ApiError(404, 'not_found', 'This report has no conversation attached.');
    Audit::docAccess((int)$staff['id'], null, (int)$r['conversation_id'], 'report #' . $r['id']);
    Audit::log((int)$staff['id'], 'read_messages', 'report', (int)$r['id'], ['conversation_id' => (int)$r['conversation_id']]);
    Http::json(['messages' => Db::all('SELECT m.id, m.sender_id, u.full_name sender, m.body, m.created_at FROM messages m JOIN users u ON u.id = m.sender_id WHERE m.conversation_id = ? ORDER BY m.id DESC LIMIT 200', [$r['conversation_id']])]);
  }
  public static function suspend(): void {
    $staff = Auth::requireStaff(self::SAFETY); $in = Http::body();
    $uid = (int)($in['user_id'] ?? 0); $reason = trim((string)($in['reason'] ?? ''));
    if (!Db::one('SELECT 1 FROM users WHERE id = ?', [$uid])) throw new ApiError(422, 'validation_failed', 'Unknown user.');
    if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) throw new ApiError(422, 'reason_required', 'Add a reason (5–255 characters).', ['reason' => 'Required.']);
    $ends = !empty($in['ends_at']) ? date('Y-m-d H:i:s', strtotime((string)$in['ends_at'])) : null;
    $id = Db::insert('INSERT INTO suspensions (user_id, reason, source, staff_id, ends_at) VALUES (?,?,?,?,?)', [$uid, $reason, 'staff', $staff['id'], $ends]);
    Audit::log((int)$staff['id'], 'suspend', 'suspension', $id, ['user_id' => $uid, 'reason' => $reason]);
    Notify::send($uid, 'suspension', 'Your account has been suspended. Contact support for details.', '/profile');
    Http::json(['id' => $id], 201);
  }
  public static function lift(array $p): void {
    $staff = Auth::requireStaff(self::SAFETY);
    $s = Db::one('SELECT * FROM suspensions WHERE id = ? AND lifted_at IS NULL', [(int)$p['id']]);
    if (!$s) throw new ApiError(404, 'not_found', 'Active suspension not found.');
    Db::run('UPDATE suspensions SET lifted_at = NOW() WHERE id = ?', [$s['id']]);
    Audit::log((int)$staff['id'], 'lift_suspension', 'suspension', (int)$s['id'], ['user_id' => (int)$s['user_id']]);
    Notify::send((int)$s['user_id'], 'suspension', 'Your suspension has been lifted.', '/home');
    Http::json(['lifted' => true]);
  }
  public static function audit(): void {
    Auth::requireStaff(['safety_officer', 'reviewer']);
    Http::json(['entries' => Db::all('SELECT a.id, s.full_name staff, a.action, a.target_type, a.target_id, a.created_at FROM audit_log a JOIN staff s ON s.id = a.staff_id ORDER BY a.id DESC LIMIT 100')]);
  }
}

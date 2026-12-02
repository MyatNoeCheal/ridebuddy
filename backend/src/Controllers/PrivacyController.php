<?php
declare(strict_types=1);
namespace RideBuddy\Controllers;
use RideBuddy\Core\{Db, Http, ApiError, Config};
use RideBuddy\Services\{Auth, Guard, Storage};

final class PrivacyController {
  public const VERSION = '1.0';
  private const KINDS = ['terms', 'location', 'child_data', 'messaging'];

  /** GET /privacy/consents */
  public static function consents(): void {
    $u = Auth::requireUser(); $out = [];
    foreach (self::KINDS as $k) {
      $c = Db::one('SELECT granted FROM privacy_consents WHERE user_id = ? AND kind = ? AND student_profile_id IS NULL ORDER BY id DESC LIMIT 1', [$u['id'], $k]);
      $out[$k] = $c ? (bool)$c['granted'] : false;
    }
    $kids = Db::all("SELECT sp.id, sp.full_name FROM guardianships g JOIN student_profiles sp ON sp.id = g.student_profile_id WHERE g.parent_user_id = ? AND g.status IN ('pending','approved') AND g.proof_method <> 'adult_student_link'", [$u['id']]);
    foreach ($kids as &$k) {
      $c = Db::one("SELECT granted FROM privacy_consents WHERE user_id = ? AND student_profile_id = ? AND kind = 'location' ORDER BY id DESC LIMIT 1", [$u['id'], $k['id']]);
      $k['location'] = $c ? (bool)$c['granted'] : false;
    }
    Http::json(['version' => self::VERSION, 'consents' => $out, 'children' => $kids]);
  }
  /** POST /privacy/consents {kind, granted, child_id?} – parents consent on behalf of a minor (location only). */
  public static function setConsent(): void {
    $u = Auth::requireUser(); $in = Http::body();
    $kind = (string)($in['kind'] ?? ''); if (!in_array($kind, self::KINDS, true)) throw new ApiError(422, 'validation_failed', 'Unknown consent.');
    $child = null;
    if (!empty($in['child_id'])) { $child = (int)$in['child_id']; Guard::guardianOf((int)$u['id'], $child); if ($kind !== 'location') throw new ApiError(422, 'validation_failed', 'Only location consent is given per child.'); }
    if ($kind === 'messaging' && Guard::age($u) < 18) throw new ApiError(403, 'adults_only', 'Messaging is only for adults.');
    Db::run('INSERT INTO privacy_consents (user_id, student_profile_id, kind, version, granted) VALUES (?,?,?,?,?)', [$u['id'], $child, $kind, self::VERSION, !empty($in['granted']) ? 1 : 0]);
    if ($kind === 'location' && empty($in['granted']) && !$child) Db::run('UPDATE users SET presence_opt_in = 0 WHERE id = ?', [$u['id']]);   // withdrawing consent switches presence off
    Http::json(['kind' => $kind, 'granted' => !empty($in['granted'])]);
  }

  /** POST /privacy/requests {kind: export|deletion} */
  public static function createRequest(): void {
    $u = Auth::requireUser(); $kind = (string)(Http::body()['kind'] ?? '');
    if (!in_array($kind, ['export', 'deletion'], true)) throw new ApiError(422, 'validation_failed', 'Choose export or deletion.');
    if (Db::one("SELECT 1 FROM data_requests WHERE user_id = ? AND kind = ? AND status IN ('pending','processing')", [$u['id'], $kind])) throw new ApiError(409, 'exists', 'You already have this request open.');
    $id = Db::insert('INSERT INTO data_requests (user_id, kind) VALUES (?,?)', [$u['id'], $kind]);
    if ($kind === 'export') Db::run("UPDATE data_requests SET status='done', completed_at=NOW() WHERE id = ?", [$id]);   // built on download
    Http::json(['id' => $id, 'status' => $kind === 'export' ? 'done' : 'pending', 'grace_days' => (int)Config::get('retention.deletion_grace_days', 7)], 201);
  }
  public static function requests(): void {
    $u = Auth::requireUser(); Http::json(['requests' => Db::all('SELECT id, kind, status, created_at FROM data_requests WHERE user_id = ? ORDER BY id DESC LIMIT 20', [$u['id']])]);
  }
  /** DELETE /privacy/requests/{id} – cancel a pending deletion during the grace period */
  public static function cancel(array $p): void {
    $u = Auth::requireUser();
    $n = Db::run("UPDATE data_requests SET status='rejected' WHERE id = ? AND user_id = ? AND kind='deletion' AND status='pending'", [(int)$p['id'], $u['id']]);
    if (!$n) throw new ApiError(404, 'not_found', 'No pending deletion to cancel.');
    Http::json(['cancelled' => true]);
  }
  /** GET /privacy/export/{id} – JSON of the person's own data. Never includes other people's private data. */
  public static function download(array $p): void {
    $u = Auth::requireUser(); $id = (int)$u['id'];
    if (!Db::one("SELECT 1 FROM data_requests WHERE id = ? AND user_id = ? AND kind='export' AND status='done'", [(int)$p['id'], $id])) throw new ApiError(404, 'not_found', 'Export not found.');
    $data = [
      'exported_at' => gmdate('c'),
      'account' => ['name' => $u['full_name'], 'phone' => $u['phone'], 'account_type' => $u['account_type'], 'birth_date' => $u['birth_date'], 'home_lat' => $u['home_lat'], 'home_lng' => $u['home_lng'], 'created_at' => $u['created_at']],
      'verifications' => Db::all('SELECT layer, status, expires_at, decided_at FROM verifications WHERE user_id = ?', [$id]),
      'children' => Db::all('SELECT sp.full_name, sp.birth_date, sp.grade, g.status FROM guardianships g JOIN student_profiles sp ON sp.id = g.student_profile_id WHERE g.parent_user_id = ?', [$id]),
      'vehicles' => Db::all('SELECT make, model, colour, plate_display, capacity, status FROM vehicles WHERE owner_user_id = ?', [$id]),
      'groups' => Db::all("SELECT g.name, m.status, m.created_at FROM group_members m JOIN ride_groups g ON g.id = m.group_id WHERE m.parent_user_id = ?", [$id]),
      'messages_sent' => Db::all('SELECT body, created_at FROM messages WHERE sender_id = ? ORDER BY id', [$id]),
      'notifications' => Db::all('SELECT type, message, created_at FROM notifications WHERE user_id = ?', [$id]),
      'consents' => Db::all('SELECT kind, version, granted, created_at FROM privacy_consents WHERE user_id = ?', [$id]),
      'reports_made' => Db::all('SELECT category, details, status, created_at FROM reports WHERE reporter_user_id = ?', [$id]),
    ];
    header('Content-Disposition: attachment; filename="ridebuddy-export.json"');
    Http::json($data);
  }
}

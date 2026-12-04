<?php
declare(strict_types=1);
namespace RideBuddy\Controllers;
use RideBuddy\Core\{Db, Http, ApiError, Config};
use RideBuddy\Services\{Auth, Guard, Eligibility, Names, Notify, TripAccess, TripState, Crypto, DemoRoute};

final class TripController {
  private static function trip(int $id): array {
    $t = Db::one('SELECT * FROM trips WHERE id = ?', [$id]);
    if (!$t) throw new ApiError(404, 'not_found', 'Trip not found.');
    return $t;
  }
  /** Child ids the viewer may see on this trip (null = all, for the driver). */
  private static function visibleKids(array $u, array $t): ?array {
    $me = (int)$u['id'];
    if ((int)$t['driver_user_id'] === $me) return null;
    if (!TripAccess::participates($me, (int)$t['id'])) throw new ApiError(404, 'not_found', 'Trip not found.');
    return array_map('intval', array_column(Db::all("SELECT m.student_profile_id id FROM group_members m WHERE m.group_id = ? AND m.status='active'
        AND (m.parent_user_id = ? OR m.student_profile_id IN (SELECT id FROM student_profiles WHERE user_id = ?))", [$t['group_id'], $me, $me]), 'id'));
  }
  private static function parentsOf(int $gid): array { return array_map('intval', array_column(Db::all("SELECT DISTINCT parent_user_id id FROM group_members WHERE group_id = ? AND status='active'", [$gid]), 'id')); }
  public static function publicConfig(): void { Http::json(['demo_gps' => (bool)Config::get('demo_gps', false)]); }

  /** POST /groups/{id}/trips/start {demo?} */
  public static function start(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u); $me = (int)$u['id']; $in = Http::body();
    Eligibility::require($me);                                           // re-checked at start time, regardless of the rota
    $g = Db::one('SELECT * FROM ride_groups WHERE id = ?', [(int)$p['id']]);
    if (!$g || $g['status'] !== 'active') throw new ApiError(409, 'group_not_active', 'The group is not active yet.');
    $drv = Db::one('SELECT vehicle_id FROM group_drivers WHERE group_id = ? AND user_id = ? AND active = 1', [$g['id'], $me]);
    if (!$drv) throw new ApiError(403, 'not_group_driver', 'You are not a driver in this group.');
    $demo = !empty($in['demo']) && Config::get('demo_gps');
    $rota = Db::one("SELECT * FROM driver_rota WHERE group_id = ? AND run_date = CURDATE() AND direction='to_school' AND status IN ('scheduled','swapped')", [$g['id']]);
    if (!$demo && (!$rota || (int)$rota['driver_user_id'] !== $me)) throw new ApiError(403, 'not_scheduled', 'You are not the scheduled driver today.');
    $live = Db::one("SELECT id, driver_user_id, is_demo FROM trips WHERE group_id = ? AND status = 'live'", [$g['id']]);
    if ($live) {
      if ($demo) {
        // In local demo mode, let the requesting verified group driver run the simulator.
        Db::run("UPDATE trips SET is_demo = 1, driver_user_id = ?, vehicle_id = ?, started_at = NOW() WHERE id = ? AND status = 'live'", [$me, $drv['vehicle_id'], $live['id']]);
        Http::json(['trip_id' => (int)$live['id'], 'demo' => true]);
      }
      throw new ApiError(409, 'trip_live', 'A trip is already live for this group.', [], ['trip_id' => (int)$live['id']]);
    }
    $id = Db::tx(function () use ($g, $rota, $me, $drv, $demo) {
      return Db::insert("INSERT INTO trips (group_id, rota_id, driver_user_id, vehicle_id, status, is_demo, started_at) VALUES (?,?,?,?, 'live', ?, NOW())", [$g['id'], $rota['id'] ?? null, $me, $drv['vehicle_id'], $demo ? 1 : 0]);
    });
    Notify::many(array_diff(self::parentsOf((int)$g['id']), [$me]), 'trip_started', 'The school run has started.', '/home');
    Http::json(['trip_id' => $id], 201);
  }

  /** POST /trips/{id}/location {lat,lng,accuracy_m} – driver device, ~every 5 s */
  public static function location(array $p): void {
    $u = Auth::requireUser(); Guard::notSuspended($u); $t = self::trip((int)$p['id']); $in = Http::body();
    if ((int)$t['driver_user_id'] !== (int)$u['id']) throw new ApiError(403, 'forbidden', 'Only the driver can send location.');
    if ($t['status'] !== 'live') throw new ApiError(409, 'not_live', 'This trip is not live.');
    $la = $in['lat'] ?? null; $lo = $in['lng'] ?? null; $acc = $in['accuracy_m'] ?? null;
    if (!is_numeric($la) || !is_numeric($lo) || abs($la) > 90 || abs($lo) > 180 || ($acc !== null && (!is_numeric($acc) || $acc < 0 || $acc > 65000))) throw new ApiError(422, 'validation_failed', 'Invalid position.');
    $last = Db::one('SELECT TIMESTAMPDIFF(SECOND, recorded_at, NOW()) age FROM trip_locations WHERE trip_id = ? ORDER BY id DESC LIMIT 1', [$t['id']]);
    if ($last && (int)$last['age'] < 2) Http::json(['stored' => false]);        // throttle bursts
    Db::run('INSERT INTO trip_locations (trip_id, lat, lng, accuracy_m, recorded_at) VALUES (?,?,?,?, NOW())', [$t['id'], round((float)$la, 6), round((float)$lo, 6), $acc !== null ? (int)$acc : null]);
    Http::json(['stored' => true]);
  }

  /** GET /trips/{id}/state – small polling payload (5–10 s) */
  public static function state(array $p): void {
    $u = Auth::requireUser(); $t = self::trip((int)$p['id']);
    $s = TripState::build($t, self::visibleKids($u, $t)); $s['is_driver'] = (int)$t['driver_user_id'] === (int)$u['id'];
    Http::json($s);
  }

  /** GET /home?child_id= – everything the parent home screen needs in one small call */
  public static function home(): void {
    $u = Auth::requireUser(); Guard::parent($u);
    $cid = Guard::id('child_id'); self::homeFor($cid, Guard::guardianOf((int)$u['id'], $cid));
  }
  /** GET /me/student-home – a student sees only their own journey */
  public static function studentHome(): void {
    $u = Auth::requireUser(); Guard::notSuspended($u);
    $prof = Db::one('SELECT * FROM student_profiles WHERE user_id = ?', [$u['id']]);
    if (!$prof) throw new ApiError(404, 'not_found', 'No student profile.');
    self::homeFor((int)$prof['id'], $prof);
  }
  private static function homeFor(int $cid, array $child): never {
    $m = Db::one("SELECT m.group_id, g.name, g.departure_time, g.status, g.school_id FROM group_members m JOIN ride_groups g ON g.id = m.group_id WHERE m.student_profile_id = ? AND m.status='active' AND g.status <> 'closed' LIMIT 1", [$cid]);
    $school = $child['school_id'] ? Db::one('SELECT name, lat, lng FROM schools WHERE id = ?', [$child['school_id']]) : null;
    $out = ['child' => ['id' => (int)$cid, 'name' => Names::first($child['full_name'])], 'school' => $school, 'group' => null, 'driver' => null, 'trip' => null, 'next_run' => null];
    if ($m) {
      $out['group'] = ['id' => (int)$m['group_id'], 'name' => $m['name'], 'departure_time' => substr($m['departure_time'], 0, 5)];
      $rota = Db::one("SELECT r.run_date, r.driver_user_id, u.full_name, v.make, v.model, v.colour, v.plate_display FROM driver_rota r JOIN users u ON u.id = r.driver_user_id
                       JOIN group_drivers gd ON gd.group_id = r.group_id AND gd.user_id = r.driver_user_id JOIN vehicles v ON v.id = gd.vehicle_id
                       WHERE r.group_id = ? AND r.run_date >= CURDATE() AND r.direction='to_school' AND r.status IN ('scheduled','swapped') ORDER BY r.run_date LIMIT 1", [$m['group_id']]);
      if ($rota) {
        $out['next_run'] = $rota['run_date'];
        $out['driver'] = ['id' => (int)$rota['driver_user_id'], 'name' => Names::short($rota['full_name']), 'vehicle' => trim(($rota['colour'] ? $rota['colour'] . ' ' : '') . $rota['make'] . ' ' . $rota['model']), 'plate' => $rota['plate_display'],
          'verified' => Eligibility::driverEligible((int)$rota['driver_user_id'])['eligible']];
      }
      $t = Db::one("SELECT * FROM trips WHERE group_id = ? AND status IN ('live') OR (group_id = ? AND status = 'completed' AND DATE(ended_at) = CURDATE()) ORDER BY id DESC LIMIT 1", [$m['group_id'], $m['group_id']]);
      if ($t) $out['trip'] = TripState::build($t, [$cid]);
    }
    Http::json($out);
  }

  /** GET /trips/{id}/dropoff-code?child_id= – shown to the collecting adult. Rotates; old codes die. */
  public static function dropoffCode(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u); $t = self::trip((int)$p['id']); $cid = Guard::id('child_id'); Guard::guardianOf((int)$u['id'], $cid);
    if ($t['status'] !== 'live') throw new ApiError(409, 'not_live', 'There is no live trip.');
    if (!Db::one("SELECT 1 FROM group_members WHERE group_id = ? AND student_profile_id = ? AND status='active'", [$t['group_id'], $cid])) throw new ApiError(404, 'not_found', 'This child is not on the trip.');
    $recent = Db::one('SELECT 1 FROM dropoff_codes WHERE trip_id = ? AND student_profile_id = ? AND created_at > NOW() - INTERVAL 5 SECOND', [$t['id'], $cid]);
    if ($recent) throw new ApiError(429, 'slow_down', 'Please wait a few seconds before getting a new code.');
    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    Db::tx(function () use ($t, $cid, $code) {
      Db::run('UPDATE dropoff_codes SET used_at = NOW() WHERE trip_id = ? AND student_profile_id = ? AND used_at IS NULL', [$t['id'], $cid]);   // rotate: invalidate earlier codes
      Db::run('INSERT INTO dropoff_codes (trip_id, student_profile_id, code_hash, expires_at) VALUES (?,?,?, NOW() + INTERVAL 10 MINUTE)', [$t['id'], $cid, TripAccess::hashCode((int)$t['id'], (int)$cid, $code)]);
    });
    Http::json(['code' => $code, 'expires_in_seconds' => 600, 'rotate_after_seconds' => 300]);
  }

  /** POST /trips/{id}/checkin {child_id, event: boarded|checkpoint|dropped_off, code?} – driver only */
  public static function checkin(array $p): void {
    $u = Auth::requireUser(); Guard::notSuspended($u); $me = (int)$u['id']; $t = self::trip((int)$p['id']); $in = Http::body();
    if ((int)$t['driver_user_id'] !== $me) throw new ApiError(403, 'forbidden', 'Only the driver can do this.');
    if ($t['status'] !== 'live') throw new ApiError(409, 'not_live', 'This trip is not live.');
    $cid = (int)($in['child_id'] ?? 0); $ev = (string)($in['event'] ?? '');
    if (!in_array($ev, ['boarded', 'checkpoint', 'dropped_off'], true)) throw new ApiError(422, 'validation_failed', 'Unknown event.');
    $kid = Db::one("SELECT sp.full_name FROM group_members m JOIN student_profiles sp ON sp.id = m.student_profile_id WHERE m.group_id = ? AND m.student_profile_id = ? AND m.status='active'", [$t['group_id'], $cid]);
    if (!$kid) throw new ApiError(404, 'not_found', 'That child is not on this trip.');
    $last = Db::one("SELECT event FROM trip_checkins WHERE trip_id = ? AND student_profile_id = ? AND event IN ('boarded','checkpoint','dropped_off') ORDER BY id DESC LIMIT 1", [$t['id'], $cid]);
    if ($ev !== 'boarded' && (!$last || $last['event'] === 'dropped_off')) throw new ApiError(409, 'bad_order', 'The child must be on board first.');
    if ($ev === 'boarded' && $last && $last['event'] !== 'dropped_off') throw new ApiError(409, 'bad_order', 'Already on board.');

    if ($ev === 'dropped_off') {
      $code = (string)($in['code'] ?? ''); $bad = null;
      $pdo = Db::pdo(); $pdo->beginTransaction();
      try {
        $row = Db::one('SELECT * FROM dropoff_codes WHERE trip_id = ? AND student_profile_id = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1 FOR UPDATE', [$t['id'], $cid]);
        if (!$row) $bad = new ApiError(422, 'code_invalid', 'Ask the parent or collector to show a fresh drop-off code.');
        elseif ((int)$row['attempts'] >= 5) $bad = new ApiError(429, 'code_locked', 'Too many wrong codes. Ask for a new code.');
        elseif (!preg_match('/^\d{6}$/', $code) || !hash_equals($row['code_hash'], TripAccess::hashCode((int)$t['id'], $cid, $code))) {
          Db::run('UPDATE dropoff_codes SET attempts = attempts + 1 WHERE id = ?', [$row['id']]);
          $bad = new ApiError(422, 'code_invalid', 'That code is not correct.');
        } else Db::run('UPDATE dropoff_codes SET used_at = NOW() WHERE id = ?', [$row['id']]);   // single use
        $pdo->commit();
      } catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
      if ($bad) throw $bad;
    }
    Db::run('INSERT INTO trip_checkins (trip_id, student_profile_id, event) VALUES (?,?,?)', [$t['id'], $cid, $ev]);
    $drv = Db::one('SELECT full_name FROM users WHERE id = ?', [$me]); $name = Names::first($kid['full_name']);
    $msg = ['boarded' => "$name was picked up by " . Names::short($drv['full_name']) . '.', 'checkpoint' => "$name is on the way to school.", 'dropped_off' => "$name was dropped off at school."][$ev];
    Notify::many(TripAccess::guardians($cid), 'trip_' . $ev, $msg, '/home');
    $left = (int)Db::one("SELECT COUNT(*) c FROM group_members m WHERE m.group_id = ? AND m.status='active'
        AND COALESCE((SELECT status FROM daily_status d WHERE d.group_id = m.group_id AND d.run_date = CURDATE() AND d.student_profile_id = m.student_profile_id),'') <> 'absent'
        AND NOT EXISTS (SELECT 1 FROM trip_checkins c WHERE c.trip_id = ? AND c.student_profile_id = m.student_profile_id AND c.event = 'dropped_off')", [$t['group_id'], $t['id']])['c'];
    if ($ev === 'dropped_off' && $left === 0) {
      Db::run("UPDATE trips SET status='completed', ended_at=NOW() WHERE id = ?", [$t['id']]);
      if ($t['rota_id']) Db::run("UPDATE driver_rota SET status='done' WHERE id = ?", [$t['rota_id']]);
    }
    Http::json(['event' => $ev, 'trip_completed' => $ev === 'dropped_off' && $left === 0], 201);
  }

  /** POST /trips/{id}/safety {action: sos|self_on_board|self_arrived, child_id?, details?} */
  public static function safety(array $p): void {
    $u = Auth::requireUser(); $me = (int)$u['id']; $t = self::trip((int)$p['id']); $in = Http::body(); $act = (string)($in['action'] ?? '');
    if (!TripAccess::participates($me, (int)$t['id'])) throw new ApiError(404, 'not_found', 'Trip not found.');
    $parents = self::parentsOf((int)$t['group_id']);
    if ($act === 'sos') {
      $rid = Db::insert("INSERT INTO reports (reporter_user_id, subject_user_id, trip_id, category, details) VALUES (?,?,?, 'safety', ?)", [$me, (int)$t['driver_user_id'] === $me ? null : $t['driver_user_id'], $t['id'], 'SOS pressed during a live trip. ' . mb_substr((string)($in['details'] ?? ''), 0, 400)]);
      Notify::many(array_diff($parents, [$me]), 'sos', 'SOS: ' . Names::short($u['full_name']) . ' pressed the safety button on a live trip.', '/home');
      Http::json(['report_id' => $rid, 'message' => 'Your group has been alerted and our safety team notified.'], 201);
    }
    if (in_array($act, ['self_on_board', 'self_arrived'], true)) {
      $prof = Db::one('SELECT id, full_name FROM student_profiles WHERE user_id = ?', [$me]);
      if (!$prof || !Db::one("SELECT 1 FROM group_members WHERE group_id = ? AND student_profile_id = ? AND status='active'", [$t['group_id'], $prof['id']])) throw new ApiError(403, 'forbidden', 'This is only for students on the trip.');
      Db::run('INSERT INTO trip_checkins (trip_id, student_profile_id, event) VALUES (?,?,?)', [$t['id'], $prof['id'], $act]);
      Notify::many(TripAccess::guardians((int)$prof['id']), 'student_' . $act, Names::first($prof['full_name']) . ($act === 'self_on_board' ? ' says they are on board.' : ' says they have arrived.'), '/home');
      Http::json(['ok' => true], 201);
    }
    throw new ApiError(422, 'validation_failed', 'Unknown action.');
  }

  // ----- Trusted-contact share link -----
  /** POST /trips/{id}/share {child_id, hours?} */
  public static function share(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u); $t = self::trip((int)$p['id']); $in = Http::body(); $cid = (int)($in['child_id'] ?? 0); Guard::guardianOf((int)$u['id'], $cid);
    if (!Db::one("SELECT 1 FROM group_members WHERE group_id = ? AND student_profile_id = ? AND status='active'", [$t['group_id'], $cid])) throw new ApiError(404, 'not_found', 'This child is not on the trip.');
    $hours = max(1, min(12, (int)($in['hours'] ?? 4))); $tok = Crypto::randomToken();
    $id = Db::insert('INSERT INTO trusted_share_links (trip_id, student_profile_id, created_by_user_id, token_hash, expires_at) VALUES (?,?,?,?, NOW() + INTERVAL ? HOUR)', [$t['id'], $cid, $u['id'], hash('sha256', $tok), $hours]);
    Http::json(['id' => $id, 'url' => rtrim((string)Config::get('app_origin'), '/') . '/s/' . $tok, 'expires_in_hours' => $hours], 201);
  }
  public static function revokeShare(array $p): void {
    $u = Auth::requireUser();
    $n = Db::run('UPDATE trusted_share_links SET revoked_at = NOW() WHERE id = ? AND created_by_user_id = ? AND revoked_at IS NULL', [(int)$p['id'], $u['id']]);
    if (!$n) throw new ApiError(404, 'not_found', 'Link not found.');
    Http::json(['revoked' => true]);
  }
  /** GET /share/{token} – public, read-only, minimal. No auth, no ids, no contact details. */
  public static function publicView(array $p): void {
    $tok = (string)$p['token']; if (!preg_match('/^[a-f0-9]{64}$/', $tok)) throw new ApiError(404, 'not_found', 'This link is not valid.');
    $l = Db::one('SELECT * FROM trusted_share_links WHERE token_hash = ? AND revoked_at IS NULL AND expires_at > NOW()', [hash('sha256', $tok)]);
    if (!$l) throw new ApiError(404, 'not_found', 'This link has expired or was turned off.');
    $t = self::trip((int)$l['trip_id']); $s = TripState::build($t, [(int)$l['student_profile_id']]);
    unset($s['trip_id'], $s['group'], $s['is_demo'], $s['demo_houses'], $s['demo_route'], $s['route']);
    $s['driver'] = ['name' => explode(' ', $s['driver']['name'])[0], 'vehicle' => $s['driver']['vehicle'], 'plate' => $s['driver']['plate']];
    Http::json($s + ['expires_at' => $l['expires_at']]);
  }

  // ----- Demo GPS simulator (config-gated) -----
  /** POST /demo/trips/{id}/tick – advances the simulated car along its pickup route */
  public static function demoTick(array $p): void {
    if (!Config::get('demo_gps')) throw new ApiError(404, 'not_found', 'That endpoint does not exist.');
    $u = Auth::requireUser(); $t = self::trip((int)$p['id']);
    if (!$t['is_demo'] || $t['status'] !== 'live' || !TripAccess::participates((int)$u['id'], (int)$t['id'])) throw new ApiError(403, 'forbidden', 'Not a live demo trip you can drive.');
    $g = Db::one('SELECT s.lat, s.lng FROM ride_groups rg JOIN schools s ON s.id = rg.school_id WHERE rg.id = ?', [$t['group_id']]);
    $demoRoute = DemoRoute::build((int)$t['group_id'], (float)$g['lat'], (float)$g['lng']);
    $i = (int)Db::one('SELECT COUNT(*) c FROM trip_locations WHERE trip_id = ? AND recorded_at >= ?', [$t['id'], $t['started_at']])['c'];
    $of = count($demoRoute['steps']); $step = $demoRoute['steps'][min($i, $of - 1)];
    Db::run('INSERT INTO trip_locations (trip_id, lat, lng, accuracy_m, recorded_at) VALUES (?,?,?,8, NOW())', [$t['id'], $step['lat'], $step['lng']]);
    Http::json(['step' => min($i + 1, $of), 'of' => $of]);
  }
}

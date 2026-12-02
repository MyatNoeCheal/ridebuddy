<?php
declare(strict_types=1);
namespace RideBuddy\Controllers;
use RideBuddy\Core\{Db, Http, Validator, ApiError, Config};
use RideBuddy\Services\{Auth, Guard, Eligibility, Cost, Names, Notify};

final class GroupController {
  private const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

  private static function group(int $id): array {
    $g = Db::one('SELECT g.*, s.name school_name, v.capacity, v.make, v.model, v.colour FROM ride_groups g JOIN schools s ON s.id = g.school_id JOIN vehicles v ON v.id = g.vehicle_id WHERE g.id = ?', [$id]);
    if (!$g) throw new ApiError(404, 'not_found', 'Group not found.');
    return $g;
  }
  private static function member(int $gid, int $uid, bool $activeOnly = true): ?array {
    return Db::one('SELECT * FROM group_members WHERE group_id = ? AND parent_user_id = ?' . ($activeOnly ? " AND status='active'" : " AND status IN ('invited','requested','active')") . ' LIMIT 1', [$gid, $uid]);
  }
  private static function requireDriver(int $gid, int $uid): void {
    if (!Db::one('SELECT 1 FROM group_drivers WHERE group_id = ? AND user_id = ? AND active = 1', [$gid, $uid])) throw new ApiError(403, 'not_group_driver', 'Only the group\'s drivers can do this.');
  }
  private static function activeKids(int $gid): int { return (int)Db::one("SELECT COUNT(*) c FROM group_members WHERE group_id = ? AND status='active'", [$gid])['c']; }
  private static function memberParents(int $gid): array { return array_map('intval', array_column(Db::all("SELECT DISTINCT parent_user_id id FROM group_members WHERE group_id = ? AND status='active'", [$gid]), 'id')); }
  private static function summary(array $g): array {
    $n = self::activeKids((int)$g['id']);
    return ['id' => (int)$g['id'], 'name' => $g['name'], 'school' => $g['school_name'], 'status' => $g['status'], 'monthly_cost_mmk' => (int)$g['monthly_cost_mmk'], 'cost_per_child_mmk' => Cost::perChild((int)$g['monthly_cost_mmk'], $n),
            'departure_time' => substr($g['departure_time'], 0, 5), 'school_days' => explode(',', $g['school_days']), 'children' => $n, 'seats_free' => Cost::seatsFree((int)$g['capacity'], $n), 'min_commitment_months' => (int)$g['min_commitment_months']];
  }

  /** POST /groups */
  public static function create(): void {
    $u = Auth::requireUser(); Guard::parent($u); $me = (int)$u['id'];
    Eligibility::require($me);                                   // central driver check
    $in = Http::body(); $v = new Validator($in);
    $name = $v->str('name', 3, 80, 'Give the group a name.');
    $cost = (int)($in['monthly_cost_mmk'] ?? 0); if ($cost < 10000 || $cost > 5000000) $v->fail('monthly_cost_mmk', 'Enter the total monthly cost in kyat (10,000 – 5,000,000).');
    $time = (string)($in['departure_time'] ?? ''); if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) $v->fail('departure_time', 'Use a time like 07:15.');
    $days = array_values(array_intersect(self::DAYS, (array)($in['school_days'] ?? []))); if (!$days) $v->fail('school_days', 'Choose at least one day.');
    $min = (int)($in['min_commitment_months'] ?? 1); if ($min < 1 || $min > 12) $v->fail('min_commitment_months', 'Between 1 and 12 months.');
    $school = (int)($in['school_id'] ?? 0); if (!Db::one('SELECT 1 FROM schools WHERE id = ?', [$school])) $v->fail('school_id', 'Choose a school.');
    $veh = Db::one("SELECT * FROM vehicles WHERE id = ? AND owner_user_id = ? AND status = 'approved'", [(int)($in['vehicle_id'] ?? 0), $me]); if (!$veh) $v->fail('vehicle_id', 'Choose one of your approved vehicles.');
    $child = Guard::guardianOf($me, (int)($in['child_id'] ?? 0));
    if ($school && (int)$child['school_id'] !== $school) $v->fail('child_id', 'Your child must attend this school.');
    $v->check();
    $gid = Db::tx(function () use ($me, $name, $school, $veh, $cost, $time, $days, $min, $child) {
      $gid = Db::insert('INSERT INTO ride_groups (name, school_id, creator_user_id, vehicle_id, monthly_cost_mmk, departure_time, school_days, min_commitment_months) VALUES (?,?,?,?,?,?,?,?)', [$name, $school, $me, $veh['id'], $cost, $time . ':00', implode(',', $days), $min]);
      Db::run("INSERT INTO group_members (group_id, parent_user_id, student_profile_id, status, agreement_accepted_at, agreement_version) VALUES (?,?,?, 'active', NOW(), 1)", [$gid, $me, $child['id']]);
      Db::run('INSERT INTO group_drivers (group_id, user_id, vehicle_id) VALUES (?,?,?)', [$gid, $me, $veh['id']]);
      return $gid;
    });
    Http::json(['id' => $gid, 'status' => 'forming'], 201);
  }

  /** GET /groups/mine */
  public static function mine(): void {
    $u = Auth::requireUser(); Guard::parent($u);
    $rows = Db::all("SELECT DISTINCT g.id FROM ride_groups g JOIN group_members m ON m.group_id = g.id WHERE m.parent_user_id = ? AND m.status IN ('invited','requested','active') AND g.status <> 'closed'", [$u['id']]);
    $out = [];
    foreach ($rows as $r) { $g = self::group((int)$r['id']); $m = self::member((int)$g['id'], (int)$u['id'], false); $out[] = self::summary($g) + ['my_status' => $m['status'] ?? null]; }
    Http::json(['groups' => $out]);
  }

  /** GET /groups/{id} – members only */
  public static function show(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u); $me = (int)$u['id']; $g = self::group((int)$p['id']);
    $m = self::member((int)$g['id'], $me, false);
    if (!$m) throw new ApiError(403, 'not_member', 'You are not part of this group.');
    $members = Db::all("SELECT m.status, m.student_profile_id child_id, sp.full_name child, pu.full_name parent, m.parent_user_id FROM group_members m JOIN student_profiles sp ON sp.id = m.student_profile_id JOIN users pu ON pu.id = m.parent_user_id WHERE m.group_id = ? AND m.status IN ('invited','requested','active')", [$g['id']]);
    $mem = array_map(fn($x) => ['child' => $x['parent_user_id'] == $me ? Names::first($x['child']) : Names::short($x['child']), 'parent' => Names::short($x['parent']), 'status' => $x['status'], 'is_me' => (int)$x['parent_user_id'] === $me, 'child_id' => (int)$x['child_id'], 'parent_id' => (int)$x['parent_user_id']], $members);
    $drivers = array_map(fn($d) => ['user_id' => (int)$d['user_id'], 'name' => Names::short($d['full_name']), 'vehicle' => trim($d['make'] . ' ' . $d['model']), 'plate' => $d['plate_display']],
      Db::all('SELECT d.user_id, u.full_name, v.make, v.model, v.plate_display FROM group_drivers d JOIN users u ON u.id = d.user_id JOIN vehicles v ON v.id = d.vehicle_id WHERE d.group_id = ? AND d.active = 1', [$g['id']]));
    $rota = Db::all("SELECT r.id, r.run_date, r.status, u.full_name, r.driver_user_id FROM driver_rota r JOIN users u ON u.id = r.driver_user_id WHERE r.group_id = ? AND r.run_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 14 DAY AND r.direction='to_school' ORDER BY r.run_date", [$g['id']]);
    $rota = array_map(fn($r) => ['id' => (int)$r['id'], 'date' => $r['run_date'], 'status' => $r['status'], 'driver' => Names::short($r['full_name']), 'mine' => (int)$r['driver_user_id'] === $me], $rota);
    $myKids = array_column(Db::all("SELECT student_profile_id id FROM group_members WHERE group_id = ? AND parent_user_id = ? AND status='active'", [$g['id'], $me]), 'id');
    $daily = [];
    foreach ($myKids as $cid) { $d = Db::one('SELECT status, note FROM daily_status WHERE group_id = ? AND run_date = CURDATE() AND student_profile_id = ?', [$g['id'], $cid]); $c = Db::one('SELECT full_name FROM student_profiles WHERE id = ?', [$cid]); $daily[] = ['child_id' => (int)$cid, 'name' => Names::first($c['full_name']), 'status' => $d['status'] ?? 'unanswered', 'note' => $d['note'] ?? null]; }
    $cut = (int)Config::get('daily_cutoff_minutes', 60);
    Http::json(['group' => self::summary($g) + ['vehicle' => trim($g['make'] . ' ' . $g['model']), 'is_creator' => (int)$g['creator_user_id'] === $me, 'agreement_version' => (int)$g['agreement_version']],
      'my_status' => $m['status'], 'is_driver' => (bool)Db::one('SELECT 1 FROM group_drivers WHERE group_id = ? AND user_id = ? AND active = 1', [$g['id'], $me]),
      'members' => $mem, 'drivers' => $drivers, 'rota' => $rota, 'today' => $daily, 'cutoff_time' => date('H:i', strtotime($g['departure_time']) - $cut * 60)]);
  }

  /** GET /groups/{id}/preview – what a prospective family may see (no member names) */
  public static function preview(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u); $g = self::group((int)$p['id']);
    if ($g['status'] === 'closed') throw new ApiError(404, 'not_found', 'Group not found.');
    $kids = Db::all("SELECT sp.id, sp.full_name FROM guardianships gu JOIN student_profiles sp ON sp.id = gu.student_profile_id WHERE gu.parent_user_id = ? AND gu.status='approved' AND sp.school_id = ?", [$u['id'], $g['school_id']]);
    $mine = self::member((int)$g['id'], (int)$u['id'], false);
    if (!$kids && !$mine) throw new ApiError(403, 'wrong_school', 'You need an approved child at this school to see this group.');
    $drv = Db::one('SELECT u.full_name FROM users u WHERE u.id = ?', [$g['creator_user_id']]);
    Http::json(['group' => self::summary($g) + ['driver' => Names::short($drv['full_name']), 'vehicle' => trim($g['make'] . ' ' . $g['model'])], 'my_status' => $mine['status'] ?? null, 'my_children' => array_map(fn($k) => ['id' => (int)$k['id'], 'name' => Names::first($k['full_name'])], $kids)]);
  }

  /** GET /groups/open?child_id= – groups at the child's school with free seats */
  public static function open(): void {
    $u = Auth::requireUser(); Guard::parent($u); $c = Guard::guardianOf((int)$u['id'], Guard::id('child_id'));
    $rows = Db::all("SELECT id FROM ride_groups WHERE school_id = ? AND status IN ('forming','active') ORDER BY id DESC LIMIT 20", [$c['school_id']]);
    $out = []; foreach ($rows as $r) { $g = self::group((int)$r['id']); $s = self::summary($g); if ($s['seats_free'] > 0) $out[] = $s; }
    Http::json(['groups' => $out]);
  }

  /** POST /groups/{id}/join {child_id} – a request the driver must approve */
  public static function join(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u); $me = (int)$u['id']; $in = Http::body();
    $c = Guard::guardianOf($me, (int)($in['child_id'] ?? 0));
    Db::tx(function () use ($p, $me, $c, $u) {
      $g = Db::one('SELECT * FROM ride_groups WHERE id = ? FOR UPDATE', [(int)$p['id']]);          // row lock: serialises concurrent joins
      if (!$g || $g['status'] === 'closed') throw new ApiError(404, 'not_found', 'Group not found.');
      if ((int)$c['school_id'] !== (int)$g['school_id']) throw new ApiError(422, 'wrong_school', 'Your child attends a different school.');
      $veh = Db::one('SELECT capacity FROM vehicles WHERE id = ?', [$g['vehicle_id']]);
      if (Cost::seatsFree((int)$veh['capacity'], self::activeKids((int)$g['id'])) < 1) throw new ApiError(409, 'group_full', 'This group is full.');
      if (Db::one("SELECT 1 FROM group_members WHERE group_id = ? AND student_profile_id = ? AND status IN ('invited','requested','active')", [$g['id'], $c['id']])) throw new ApiError(409, 'exists', 'Your child is already in or invited to this group.');
      Db::run("INSERT INTO group_members (group_id, parent_user_id, student_profile_id, status) VALUES (?,?,?, 'requested') ON DUPLICATE KEY UPDATE status='requested', parent_user_id=VALUES(parent_user_id)", [$g['id'], $me, $c['id']]);
      Notify::send((int)$g['creator_user_id'], 'group_request', Names::short($u['full_name']) . ' asked to join ' . $g['name'] . '.', '/group/' . $g['id']);
    });
    Http::json(['status' => 'requested'], 201);
  }

  /** POST /groups/{id}/invite {user_id} – any group driver */
  public static function invite(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u); $me = (int)$u['id']; $g = self::group((int)$p['id']); self::requireDriver((int)$g['id'], $me);
    $to = (int)(Http::body()['user_id'] ?? 0);
    $t = Db::one("SELECT id, full_name FROM users WHERE id = ? AND account_type='adult' AND status='active' AND phone_verified_at IS NOT NULL", [$to]);
    if (!$t || Guard::blocked($me, $to) || Guard::isSuspended($to)) throw new ApiError(404, 'unavailable', 'This family cannot be invited.');
    $kid = Db::one("SELECT sp.id FROM guardianships gu JOIN student_profiles sp ON sp.id = gu.student_profile_id WHERE gu.parent_user_id = ? AND gu.status='approved' AND sp.school_id = ? LIMIT 1", [$to, $g['school_id']]);
    if (!$kid) throw new ApiError(422, 'wrong_school', 'That family has no approved child at this school.');
    Db::run("INSERT INTO group_members (group_id, parent_user_id, student_profile_id, status) VALUES (?,?,?, 'invited') ON DUPLICATE KEY UPDATE status = IF(status IN ('left','removed'), 'invited', status)", [$g['id'], $to, $kid['id']]);
    Notify::send($to, 'group_invite', Names::short($u['full_name']) . ' invited you to ' . $g['name'] . '.', '/group/' . $g['id']);
    Http::json(['invited' => true], 201);
  }

  /** POST /groups/{id}/members/{child_id}/approve – driver approves a join request */
  public static function approve(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u); $g = self::group((int)$p['id']); self::requireDriver((int)$g['id'], (int)$u['id']);
    $m = Db::one("SELECT * FROM group_members WHERE group_id = ? AND student_profile_id = ? AND status = 'requested'", [$g['id'], (int)$p['child_id']]);
    if (!$m) throw new ApiError(404, 'not_found', 'No pending request.');
    Db::run("UPDATE group_members SET status = 'invited' WHERE id = ?", [$m['id']]);
    Notify::send((int)$m['parent_user_id'], 'group_invite', 'Your request to join ' . $g['name'] . ' was approved. Review and accept the agreement.', '/group/' . $g['id']);
    Http::json(['status' => 'invited']);
  }

  /** POST /groups/{id}/agreement {child_id, agree:true} – activates the family. Row-locked so the last seat can't be double-booked. */
  public static function acceptAgreement(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u); $me = (int)$u['id']; $in = Http::body();
    if (empty($in['agree'])) throw new ApiError(422, 'agree_required', 'Please read and accept the group agreement.', ['agree' => 'Required.']);
    $c = Guard::guardianOf($me, (int)($in['child_id'] ?? 0));
    $res = Db::tx(function () use ($p, $me, $c, $u) {
      $g = Db::one('SELECT * FROM ride_groups WHERE id = ? FOR UPDATE', [(int)$p['id']]);
      if (!$g || $g['status'] === 'closed') throw new ApiError(404, 'not_found', 'Group not found.');
      $m = Db::one("SELECT * FROM group_members WHERE group_id = ? AND parent_user_id = ? AND status = 'invited' ORDER BY (student_profile_id = ?) DESC LIMIT 1", [$g['id'], $me, $c['id']]);
      if (!$m) throw new ApiError(403, 'not_invited', 'You have not been invited or approved for this group.');
      if ((int)$c['school_id'] !== (int)$g['school_id']) throw new ApiError(422, 'wrong_school', 'Your child attends a different school.');
      $veh = Db::one('SELECT capacity FROM vehicles WHERE id = ?', [$g['vehicle_id']]);
      if (Cost::seatsFree((int)$veh['capacity'], self::activeKids((int)$g['id'])) < 1) throw new ApiError(409, 'group_full', 'Sorry, the last seat was just taken.');
      if ((int)$m['student_profile_id'] !== (int)$c['id']) Db::run('DELETE FROM group_members WHERE group_id = ? AND student_profile_id = ? AND status IN (\'left\',\'removed\')', [$g['id'], $c['id']]);
      Db::run("UPDATE group_members SET status='active', student_profile_id=?, agreement_accepted_at=NOW(), agreement_version=? WHERE id=?", [$c['id'], $g['agreement_version'], $m['id']]);
      $n = self::activeKids((int)$g['id']);
      if ($g['status'] === 'forming' && $n >= 2) Db::run("UPDATE ride_groups SET status='active' WHERE id = ?", [$g['id']]);
      Notify::many(self::memberParents((int)$g['id']), 'group_accept', Names::short($u['full_name']) . ' joined ' . $g['name'] . '.', '/group/' . $g['id']);
      return ['children' => $n, 'cost_per_child_mmk' => Cost::perChild((int)$g['monthly_cost_mmk'], $n)];
    });
    Http::json(['status' => 'active'] + $res);
  }

  /** POST /groups/{id}/leave */
  public static function leave(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u); $me = (int)$u['id']; $g = self::group((int)$p['id']);
    if ((int)$g['creator_user_id'] === $me) throw new ApiError(409, 'creator', 'The group creator can close the group instead of leaving.');
    Db::run("UPDATE group_members SET status='left' WHERE group_id = ? AND parent_user_id = ? AND status IN ('invited','requested','active')", [$g['id'], $me]);
    Db::run('UPDATE group_drivers SET active = 0 WHERE group_id = ? AND user_id = ?', [$g['id'], $me]);
    Notify::send((int)$g['creator_user_id'], 'group_leave', Names::short($u['full_name']) . ' left ' . $g['name'] . '.', '/group/' . $g['id']);
    Http::json(['left' => true]);
  }
  /** POST /groups/{id}/close */
  public static function close(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u); $g = self::group((int)$p['id']);
    if ((int)$g['creator_user_id'] !== (int)$u['id']) throw new ApiError(403, 'forbidden', 'Only the creator can close the group.');
    Db::run("UPDATE ride_groups SET status='closed' WHERE id = ?", [$g['id']]);
    Notify::many(self::memberParents((int)$g['id']), 'group_closed', $g['name'] . ' has been closed.', '/group');
    Http::json(['status' => 'closed']);
  }

  /** POST /groups/{id}/drivers {vehicle_id} – a member parent becomes an additional rota driver */
  public static function addDriver(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u); $me = (int)$u['id']; $g = self::group((int)$p['id']);
    if (!self::member((int)$g['id'], $me)) throw new ApiError(403, 'not_member', 'Join the group with your child first.');   // a driver must have a child in the group
    Eligibility::require($me);
    $veh = Db::one("SELECT id FROM vehicles WHERE id = ? AND owner_user_id = ? AND status='approved'", [(int)(Http::body()['vehicle_id'] ?? 0), $me]);
    if (!$veh) throw new ApiError(422, 'validation_failed', 'Choose one of your approved vehicles.', ['vehicle_id' => 'Required.']);
    Db::run('INSERT INTO group_drivers (group_id, user_id, vehicle_id, active) VALUES (?,?,?,1) ON DUPLICATE KEY UPDATE vehicle_id = VALUES(vehicle_id), active = 1', [$g['id'], $me, $veh['id']]);
    Http::json(['driver' => true], 201);
  }

  // ----- Rota -----
  /** POST /groups/{id}/rota/generate {days} */
  public static function generateRota(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u); $g = self::group((int)$p['id']); self::requireDriver((int)$g['id'], (int)$u['id']);
    $days = max(1, min(30, (int)(Http::body()['days'] ?? 14)));
    $drivers = array_values(array_filter(array_column(Db::all('SELECT user_id FROM group_drivers WHERE group_id = ? AND active = 1 ORDER BY id', [$g['id']]), 'user_id'), fn($id) => Eligibility::driverEligible((int)$id)['eligible']));
    if (!$drivers) throw new ApiError(409, 'no_eligible_driver', 'No driver in this group is currently eligible.');
    $schoolDays = explode(',', $g['school_days']); $i = (int)Db::one('SELECT COUNT(*) c FROM driver_rota WHERE group_id = ?', [$g['id']])['c']; $added = 0;
    for ($d = 0; $d < $days; $d++) {
      $ts = strtotime("+$d day"); if (!in_array(strtolower(date('D', $ts)), $schoolDays, true)) continue;
      $added += Db::run("INSERT IGNORE INTO driver_rota (group_id, run_date, direction, driver_user_id) VALUES (?,?, 'to_school', ?)", [$g['id'], date('Y-m-d', $ts), $drivers[$i % count($drivers)]]);
      $i++;
    }
    Http::json(['added' => $added]);
  }
  /** POST /groups/{id}/rota/{rota_id}/volunteer */
  public static function volunteer(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u); $me = (int)$u['id']; $g = self::group((int)$p['id']); self::requireDriver((int)$g['id'], $me); Eligibility::require($me);
    $r = Db::one("SELECT * FROM driver_rota WHERE id = ? AND group_id = ? AND run_date >= CURDATE() AND status IN ('scheduled','swapped')", [(int)$p['rota_id'], $g['id']]);
    if (!$r) throw new ApiError(404, 'not_found', 'That run cannot be changed.');
    Db::run("UPDATE driver_rota SET driver_user_id = ?, status = 'swapped' WHERE id = ?", [$me, $r['id']]);
    Notify::many(self::memberParents((int)$g['id']), 'driver_change', Names::short($u['full_name']) . ' will drive on ' . $r['run_date'] . '.', '/group/' . $g['id']);
    Http::json(['driver_user_id' => $me]);
  }
  /** POST /groups/{id}/rota/{rota_id}/cannot-drive – hands over to the next eligible driver */
  public static function cannotDrive(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u); $me = (int)$u['id']; $g = self::group((int)$p['id']);
    $r = Db::one("SELECT * FROM driver_rota WHERE id = ? AND group_id = ? AND run_date >= CURDATE() AND status IN ('scheduled','swapped')", [(int)$p['rota_id'], $g['id']]);
    if (!$r || ((int)$r['driver_user_id'] !== $me && (int)$g['creator_user_id'] !== $me)) throw new ApiError(404, 'not_found', 'That run cannot be changed.');
    $next = null;
    foreach (Db::all('SELECT user_id FROM group_drivers WHERE group_id = ? AND active = 1 AND user_id <> ? ORDER BY id', [$g['id'], $r['driver_user_id']]) as $d) {
      if (Eligibility::driverEligible((int)$d['user_id'])['eligible']) { $next = (int)$d['user_id']; break; }
    }
    $parents = self::memberParents((int)$g['id']);
    if ($next) { Db::run("UPDATE driver_rota SET driver_user_id = ?, status='swapped' WHERE id = ?", [$next, $r['id']]); Notify::many($parents, 'driver_change', 'The driver for ' . $r['run_date'] . ' has changed. Open the group to see who is driving.', '/group/' . $g['id']); }
    else { Db::run("UPDATE driver_rota SET status='cancelled' WHERE id = ?", [$r['id']]); Notify::many($parents, 'driver_change', 'No driver is available on ' . $r['run_date'] . '. Please make other arrangements.', '/group/' . $g['id']); }
    Http::json(['reassigned' => (bool)$next, 'cancelled' => !$next]);
  }

  // ----- Daily confirmation -----
  /** POST /groups/{id}/daily {child_id, status: confirmed|absent|late, note?, date?} */
  public static function daily(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u); $me = (int)$u['id']; $g = self::group((int)$p['id']); $in = Http::body();
    $m = Db::one("SELECT * FROM group_members WHERE group_id = ? AND parent_user_id = ? AND student_profile_id = ? AND status='active'", [$g['id'], $me, (int)($in['child_id'] ?? 0)]);
    if (!$m) throw new ApiError(403, 'not_member', 'This child is not in the group.');
    $st = (string)($in['status'] ?? ''); if (!in_array($st, ['confirmed', 'absent', 'late'], true)) throw new ApiError(422, 'validation_failed', 'Choose confirm, late or absent.');
    $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 255);
    $date = (string)($in['date'] ?? date('Y-m-d')); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < date('Y-m-d')) throw new ApiError(422, 'validation_failed', 'Pick today or a later day.');
    if ($date === date('Y-m-d') && time() > strtotime($date . ' ' . $g['departure_time']) - (int)Config::get('daily_cutoff_minutes', 60) * 60)
      throw new ApiError(422, 'cutoff_passed', 'The deadline for today has passed. Message the driver directly if plans changed.');
    Db::run('INSERT INTO daily_status (group_id, run_date, student_profile_id, status, note, responded_at) VALUES (?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE status=VALUES(status), note=VALUES(note), responded_at=NOW()', [$g['id'], $date, $m['student_profile_id'], $st, $note ?: null]);
    if ($st !== 'confirmed') {
      $r = Db::one("SELECT driver_user_id FROM driver_rota WHERE group_id = ? AND run_date = ? AND direction='to_school'", [$g['id'], $date]); $kid = Db::one('SELECT full_name FROM student_profiles WHERE id = ?', [$m['student_profile_id']]);
      if ($r) Notify::send((int)$r['driver_user_id'], 'daily_status', Names::first($kid['full_name']) . ($st === 'absent' ? ' will be absent' : ' will be late') . " on $date." . ($note ? " $note" : ''), '/group/' . $g['id']);
    }
    Http::json(['status' => $st]);
  }

  /** POST /groups/{id}/ratings {to_user_id, stars, comment?} */
  public static function rate(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u); $me = (int)$u['id']; $g = self::group((int)$p['id']); $in = Http::body(); $to = (int)($in['to_user_id'] ?? 0); $stars = (int)($in['stars'] ?? 0);
    if (!self::member((int)$g['id'], $me) || !self::member((int)$g['id'], $to) || $to === $me) throw new ApiError(403, 'not_member', 'You can only rate people in your group.');
    if ($stars < 1 || $stars > 5) throw new ApiError(422, 'validation_failed', 'Choose 1–5 stars.');
    Db::run('INSERT INTO ratings (group_id, from_user_id, to_user_id, stars, comment) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE stars = VALUES(stars), comment = VALUES(comment)', [$g['id'], $me, $to, $stars, mb_substr((string)($in['comment'] ?? ''), 0, 300) ?: null]);
    Http::json(['rated' => true], 201);
  }
}

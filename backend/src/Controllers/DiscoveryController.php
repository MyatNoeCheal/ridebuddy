<?php
declare(strict_types=1);
namespace RideBuddy\Controllers;
use RideBuddy\Core\{Db, Http, ApiError};
use RideBuddy\Services\{Auth, Guard, Geo, Names, Eligibility, Ranking};

final class DiscoveryController {
  /** GET /locations/search?q= – search the shared location catalogue, not a user's groups. */
  public static function locations(): void {
    $u = Auth::requireUser(); Guard::parent($u);
    $q = trim((string)($_GET['q'] ?? ''));
    if (mb_strlen($q) < 1 || mb_strlen($q) > 60) Http::json(['locations' => []]);
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $prefix = addcslashes($q, '%_\\') . '%';
    $rows = Db::all("SELECT id, name, area, lat, lng, kind FROM (
        SELECT CONCAT('school-', id) id, name, township area, lat, lng, 'school' kind, is_partner, 0 type_order
        FROM schools WHERE name LIKE ? OR township LIKE ?
        UNION ALL
        SELECT CONCAT('map-', id) id, name, 'Map point' area, lat, lng, 'map' kind, 0 is_partner, 1 type_order
        FROM road_nodes WHERE name LIKE ?
      ) places
      ORDER BY (name LIKE ?) DESC, is_partner DESC, type_order ASC, name
      LIMIT 8", [$like, $like, $like, $prefix]);
    Http::json(['locations' => array_map(static fn($r) => [
      'id' => $r['id'], 'name' => $r['name'], 'area' => $r['area'],
      'lat' => (float)$r['lat'], 'lng' => (float)$r['lng'], 'kind' => $r['kind'],
    ], $rows)]);
  }

  /** GET /schools/search?q= */
  public static function schools(): void {
    Auth::requireUser();
    $q = trim((string)($_GET['q'] ?? ''));
    if (mb_strlen($q) < 1 || mb_strlen($q) > 60) Http::json(['schools' => []]);
    $like = '%' . addcslashes($q, '%_\\') . '%';
    Http::json(['schools' => Db::all('SELECT id, name, township, lat, lng, start_time, end_time, is_partner FROM schools WHERE name LIKE ? OR township LIKE ?
        ORDER BY is_partner DESC, (name LIKE ?) DESC, name LIMIT 8', [$like, $like, addcslashes($q, '%_\\') . '%'])]);
  }

  /** GET /matches?child_id= – verified adults only, never minors, never exact locations. */
  public static function matches(): void {
    $u = Auth::requireUser(); Guard::parent($u);
    $child = Guard::guardianOf((int)$u['id'], Guard::id('child_id'));
    $school = Db::one('SELECT * FROM schools WHERE id = ?', [$child['school_id']]);
    if (!$school) throw new ApiError(422, 'no_school', 'Add a school for this child first.');
    $near = [];
    foreach (Db::all('SELECT id, name, lat, lng, start_time FROM schools') as $s) {
      $km = Geo::km((float)$school['lat'], (float)$school['lng'], (float)$s['lat'], (float)$s['lng']);
      if ($km <= 3.0) $near[(int)$s['id']] = $s;
    }
    $ids = implode(',', array_map('intval', array_keys($near)));
    $rows = Db::all("SELECT DISTINCT u.id, u.full_name, u.home_lat, u.home_lng, u.presence_opt_in, u.last_heartbeat_at, sp.school_id
                     FROM users u JOIN guardianships g ON g.parent_user_id = u.id AND g.status = 'approved' AND g.proof_method <> 'adult_student_link'
                     JOIN student_profiles sp ON sp.id = g.student_profile_id
                     WHERE u.account_type = 'adult' AND u.status = 'active' AND u.phone_verified_at IS NOT NULL AND u.id <> ?
                       AND u.birth_date <= CURDATE() - INTERVAL 18 YEAR AND sp.school_id IN ($ids)
                       AND NOT EXISTS (SELECT 1 FROM blocks b WHERE (b.blocker_id = u.id AND b.blocked_id = ?) OR (b.blocker_id = ? AND b.blocked_id = u.id))
                       AND NOT EXISTS (SELECT 1 FROM suspensions s WHERE s.user_id = u.id AND s.lifted_at IS NULL AND (s.ends_at IS NULL OR s.ends_at > NOW()))
                     LIMIT 200", [$u['id'], $u['id'], $u['id']]);
    $out = [];
    foreach ($rows as $r) {
      $s = $near[(int)$r['school_id']];
      $km = ($u['home_lat'] !== null && $r['home_lat'] !== null) ? Geo::km((float)$u['home_lat'], (float)$u['home_lng'], (float)$r['home_lat'], (float)$r['home_lng']) : null;
      $dt = abs(strtotime($s['start_time']) - strtotime($school['start_time'])) / 60;
      $same = (int)$r['school_id'] === (int)$school['id'];
      $score = Ranking::score($same, $km, $dt);
      $online = $r['presence_opt_in'] && $r['last_heartbeat_at'] && strtotime($r['last_heartbeat_at']) > time() - 120;
      if (!isset($out[$r['id']]) || $score > $out[$r['id']]['score']) {
        $out[$r['id']] = ['user_id' => (int)$r['id'], 'name' => Names::short($r['full_name']), 'same_school' => $same, 'school_name' => $s['name'],
          'distance' => Geo::band($km), 'start_time_diff_min' => (int)$dt, 'online' => (bool)$online, 'score' => $score];
      }
    }
    $list = array_values($out); usort($list, fn($a, $b) => $b['score'] <=> $a['score']); $list = array_slice($list, 0, 30);
    foreach ($list as &$m) {                                 // badges computed live; limited to the 30 shown
      $m['verified'] = (bool)Db::one("SELECT 1 FROM verifications WHERE user_id = ? AND layer = 'identity' AND status = 'approved'", [$m['user_id']]);
      $m['driver'] = Eligibility::driverEligible($m['user_id'])['eligible'];
      unset($m['score']);
    }
    Http::json(['school' => ['id' => (int)$school['id'], 'name' => $school['name']], 'matches' => $list]);
  }
}

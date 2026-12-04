<?php
declare(strict_types=1);
namespace RideBuddy\Controllers;
use RideBuddy\Core\{Db, Http, ApiError};
use RideBuddy\Services\{Auth, Guard, Geo, Names, RoutePlanner};

final class RouteController {
  private const BAND_LABEL = ['morning' => 'Morning rush hour', 'afternoon' => 'Afternoon school traffic', 'offpeak' => 'Light traffic'];

  /** Drivers can plan a combined run with other groups at the SAME school. */
  private static function driverGroup(int $uid, int $gid): array {
    $g = Db::one("SELECT g.* FROM ride_groups g JOIN group_drivers d ON d.group_id = g.id AND d.user_id = ? AND d.active = 1 WHERE g.id = ? AND g.status IN ('forming','active')", [$uid, $gid]);
    if (!$g) throw new ApiError(403, 'not_group_driver', 'Only a driver of this group can plan a combined route.');
    return $g;
  }

  /** GET /routes/partners?group_id= – other groups at the same school (public info only). */
  public static function partners(): void {
    $u = Auth::requireUser(); Guard::parent($u);
    $g = self::driverGroup((int)$u['id'], Guard::id('group_id'));
    $rows = Db::all("SELECT o.id, o.name, o.departure_time, (SELECT COUNT(*) FROM group_members m WHERE m.group_id = o.id AND m.status = 'active') children
                     FROM ride_groups o WHERE o.school_id = ? AND o.id <> ? AND o.status IN ('forming','active') ORDER BY o.name", [$g['school_id'], $g['id']]);
    Http::json(['group' => ['id' => (int)$g['id'], 'name' => $g['name'], 'departure_time' => substr($g['departure_time'], 0, 5)],
                'partners' => array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'departure_time' => substr($r['departure_time'], 0, 5), 'children' => (int)$r['children']], $rows)]);
  }

  /** POST /routes/plan {group_ids:[a,b,…], departure_time?:"07:15"} */
  public static function plan(): void {
    $u = Auth::requireUser(); Guard::parent($u); $me = (int)$u['id']; $in = Http::body();
    $gids = array_values(array_unique(array_map('intval', (array)($in['group_ids'] ?? []))));
    if (count($gids) < 1 || count($gids) > 3) throw new ApiError(422, 'validation_failed', 'Choose one to three groups.');
    $groups = [];
    foreach ($gids as $gid) { $g = Db::one("SELECT * FROM ride_groups WHERE id = ? AND status IN ('forming','active')", [$gid]); if (!$g) throw new ApiError(404, 'not_found', 'Group not found.'); $groups[(int)$g['id']] = $g; }
    if (count(array_unique(array_column($groups, 'school_id'))) > 1) throw new ApiError(422, 'different_schools', 'These groups go to different schools, so they cannot share a trip.');
    $mine = array_filter($gids, fn($gid) => Db::one('SELECT 1 FROM group_drivers WHERE group_id = ? AND user_id = ? AND active = 1', [$gid, $me]));
    if (!$mine) throw new ApiError(403, 'not_group_driver', 'Only a driver of one of these groups can plan a combined route.');

    $time = substr((string)($in['departure_time'] ?? $groups[$gids[0]]['departure_time']), 0, 5);   // accepts 07:15 or 07:15:00
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) throw new ApiError(422, 'validation_failed', 'Use a time like 07:15.', ['departure_time' => 'Use HH:MM.']);
    $band = RoutePlanner::bandFor($time);

    // ---- road graph for the current time band
    $nodes = []; foreach (Db::all('SELECT id, name, lat, lng, school_id FROM road_nodes') as $n) $nodes[(int)$n['id']] = ['name' => $n['name'], 'lat' => (float)$n['lat'], 'lng' => (float)$n['lng'], 'school' => $n['school_id'] ? (int)$n['school_id'] : null];
    if (!$nodes) throw new ApiError(404, 'no_map', 'No road map is loaded. Import database/add_routes_demo.sql.');
    $edges = []; foreach (Db::all('SELECT id, node_a, node_b, distance_m, free_speed_kmh, name FROM road_edges') as $e) $edges[(int)$e['id']] = ['a' => (int)$e['node_a'], 'b' => (int)$e['node_b'], 'dist' => (int)$e['distance_m'], 'speed' => (int)$e['free_speed_kmh'], 'name' => $e['name']];
    $traffic = [];
    if ($band !== 'offpeak') foreach (Db::all('SELECT edge_id, delay_factor, blocked, note FROM edge_traffic WHERE band = ?', [$band]) as $t) $traffic[(int)$t['edge_id']] = ['factor' => (float)$t['delay_factor'], 'blocked' => (bool)$t['blocked'], 'note' => $t['note']];

    $schoolId = (int)reset($groups)['school_id']; $end = null;
    foreach ($nodes as $id => $n) if ($n['school'] === $schoolId) $end = $id;
    if ($end === null) throw new ApiError(404, 'no_map', 'There is no road map around this school yet.');

    $snap = function (float $la, float $lo) use ($nodes): ?int {
      $best = null; $bd = INF;
      foreach ($nodes as $id => $n) { $d = Geo::km($la, $lo, $n['lat'], $n['lng']); if ($d < $bd) { $bd = $d; $best = $id; } }
      return $bd <= 2.0 ? $best : null;
    };

    // ---- pickups (exact home coordinates never leave the server; other families only appear as the nearest road junction)
    $stops = []; $start = null; $unmatched = 0; $myCoordsMissing = false; $myCoordsFar = false;
    foreach ($groups as $gid => $g) {
      $own = in_array($gid, $mine, true);
      $rows = Db::all("SELECT m.parent_user_id, sp.full_name child, COALESCE(m.pickup_lat, u.home_lat) la, COALESCE(m.pickup_lng, u.home_lng) lo
                       FROM group_members m JOIN student_profiles sp ON sp.id = m.student_profile_id JOIN users u ON u.id = m.parent_user_id
                       WHERE m.group_id = ? AND m.status = 'active'", [$gid]);
      foreach ($rows as $r) {
        $isMe = (int)$r['parent_user_id'] === $me;
        if ($r['la'] === null) { $unmatched++; if ($isMe) $myCoordsMissing = true; continue; }
        $node = $snap((float)$r['la'], (float)$r['lo']); if ($node === null) { $unmatched++; if ($isMe) $myCoordsFar = true; continue; }
        if ((int)$r['parent_user_id'] === $me && $start === null) $start = $node;
        $stops[$node]['who'][] = $own ? Names::first($r['child']) : null;
        $stops[$node]['groups'][$g['name']] = true;
      }
    }
    if ($start === null) {
      if ($myCoordsFar) throw new ApiError(422, 'no_start', 'Your saved home location is outside the demo road map (Bahan, Yangon). In Profile, set your home location near the school, or re-import database/add_routes_demo.sql to restore the demo location.');
      if ($myCoordsMissing) throw new ApiError(422, 'no_start', 'Set your home location in Profile first. The trip starts at your pickup point.');
      throw new ApiError(422, 'no_start', 'You have no active child in these groups, so there is no pickup point to start from.');
    }

    try { $res = RoutePlanner::plan($edges, $traffic, $start, array_keys($stops), $end); }
    catch (\RuntimeException $e) { throw new ApiError(409, 'no_route', $e->getMessage()); }
    catch (\InvalidArgumentException $e) { throw new ApiError(422, 'too_many_stops', 'That is too many pickup points for one trip.'); }

    $rec = $res['recommended']; $base = $res['baseline'];
    $coords = fn(array $ids) => array_map(fn($n) => [$nodes[$n]['lat'], $nodes[$n]['lng']], $ids);
    $stopName = function (int $node) use ($stops, $start): array {
      $who = array_filter($stops[$node]['who'] ?? [], fn($x) => $x !== null); $other = count(($stops[$node]['who'] ?? [])) - count($who);
      $parts = []; if ($who) $parts[] = implode(', ', $who); if ($other) $parts[] = $other === 1 ? '1 passenger from another group' : "$other passengers from another group";
      return ['label' => $parts ? implode(' + ', $parts) : '', 'groups' => array_keys($stops[$node]['groups'] ?? [])];
    };
    $order = [];
    $order[] = ['node' => $start, 'name' => $nodes[$start]['name'], 'kind' => 'start'] + $stopName($start);
    foreach ($rec['order'] as $n) $order[] = ['node' => $n, 'name' => $nodes[$n]['name'], 'kind' => 'pickup'] + $stopName($n);
    $order[] = ['node' => $end, 'name' => $nodes[$end]['name'], 'kind' => 'school', 'label' => '', 'groups' => []];
    foreach ($order as $i => &$o) { $o['lat'] = $nodes[$o['node']]['lat']; $o['lng'] = $nodes[$o['node']]['lng']; $o['seq'] = $i; } unset($o);

    $edgeInfo = fn(int $id) => ['id' => $id, 'name' => $edges[$id]['name'], 'note' => $traffic[$id]['note'] ?? null, 'blocked' => (bool)($traffic[$id]['blocked'] ?? false), 'factor' => (float)($traffic[$id]['factor'] ?? 1.0)];
    $net = [];
    foreach ($edges as $id => $e) $net[] = ['id' => $id, 'name' => $e['name'], 'from' => [$nodes[$e['a']]['lat'], $nodes[$e['a']]['lng']], 'to' => [$nodes[$e['b']]['lat'], $nodes[$e['b']]['lng']], 'factor' => (float)($traffic[$id]['factor'] ?? 1.0), 'blocked' => (bool)($traffic[$id]['blocked'] ?? false)];
    $min = fn(float $s) => round($s / 60, 1);

    Http::json([
      'band' => $band, 'band_label' => self::BAND_LABEL[$band], 'departure_time' => $time,
      'groups' => array_map(fn($g) => ['id' => (int)$g['id'], 'name' => $g['name']], array_values($groups)),
      'stops' => $order, 'unmatched' => $unmatched,
      'recommended' => ['minutes' => $min($rec['secs']), 'distance_km' => round($rec['dist_m'] / 1000, 2), 'path' => $coords($rec['nodes']), 'roads' => array_map(fn($id) => $edges[$id]['name'], array_values(array_unique($rec['edges'])))],
      'shortest_distance' => ['minutes' => $min($base['secs']), 'distance_km' => round($base['dist_m'] / 1000, 2), 'path' => $coords($base['nodes']), 'uses_closed_road' => (bool)$base['blocked'],
                              'problem_roads' => array_map($edgeInfo, array_values(array_unique([...$base['blocked'], ...$base['heavy']])))],
      'saved_minutes' => max(0, round(($base['secs'] - $rec['secs']) / 60, 1)),
      'extra_distance_m' => max(0, $rec['dist_m'] - $base['dist_m']),
      'avoided' => array_map($edgeInfo, $res['avoided']),
      'network' => $net,
      'disclaimer' => 'Demo road network and traffic data, not live traffic.',
    ]);
  }

  /** Road graph for a time band (shared by both endpoints). */
  private static function loadGraph(string $band): array {
    $nodes = []; foreach (Db::all('SELECT id, name, lat, lng, school_id FROM road_nodes') as $n) $nodes[(int)$n['id']] = ['name' => $n['name'], 'lat' => (float)$n['lat'], 'lng' => (float)$n['lng'], 'school' => $n['school_id'] ? (int)$n['school_id'] : null];
    if (!$nodes) throw new ApiError(404, 'no_map', 'No road map is loaded. Import database/add_routes_demo.sql.');
    $hasCap = (bool)Db::one("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'road_edges' AND column_name = 'capacity_vehicles'");
    $edges = []; $cap = [];
    foreach (Db::all('SELECT id, node_a, node_b, distance_m, free_speed_kmh, name' . ($hasCap ? ', capacity_vehicles' : '') . ' FROM road_edges') as $e) {
      $edges[(int)$e['id']] = ['a' => (int)$e['node_a'], 'b' => (int)$e['node_b'], 'dist' => (int)$e['distance_m'], 'speed' => (int)$e['free_speed_kmh'], 'name' => $e['name']];
      $cap[(int)$e['id']] = $hasCap ? (int)$e['capacity_vehicles'] : 8;
    }
    $traffic = [];
    if ($band !== 'offpeak') foreach (Db::all('SELECT edge_id, delay_factor, blocked, note FROM edge_traffic WHERE band = ?', [$band]) as $t) $traffic[(int)$t['edge_id']] = ['factor' => (float)$t['delay_factor'], 'blocked' => (bool)$t['blocked'], 'note' => $t['note']];
    return [$nodes, $edges, $cap, $traffic];
  }
  private static function snapNode(array $nodes, float $la, float $lo): ?int {
    $best = null; $bd = INF;
    foreach ($nodes as $id => $n) { $d = Geo::km($la, $lo, $n['lat'], $n['lng']); if ($d < $bd) { $bd = $d; $best = $id; } }
    return $bd <= 2.0 ? $best : null;
  }
  private static function minutesOf(string $hhmm): int { return (int)substr($hhmm, 0, 2) * 60 + (int)substr($hhmm, 3, 2); }

  /**
   * GET /routes/group?group_id=&departure_time=
   * Each group drives its OWN vehicle. Plans every group at the same school together so they are spread over different
   * roads instead of all taking the same one, then returns THIS group's route. Other groups are only ever counted, never named.
   */
  public static function groupRoute(): void {
    $u = Auth::requireUser(); Guard::parent($u); $me = (int)$u['id'];
    $mine = self::driverGroup($me, Guard::id('group_id'));
    $time = substr((string)($_GET['departure_time'] ?? $mine['departure_time']), 0, 5);
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) throw new ApiError(422, 'validation_failed', 'Use a time like 07:15.', ['departure_time' => 'Use HH:MM.']);
    $band = RoutePlanner::bandFor($time);
    [$nodes, $edges, $cap, $traffic] = self::loadGraph($band);
    $end = null; foreach ($nodes as $id => $n) if ($n['school'] === (int)$mine['school_id']) $end = $id;
    if ($end === null) throw new ApiError(404, 'no_map', 'There is no road map around this school yet.');

    $all = Db::all("SELECT g.id, g.name, g.departure_time FROM ride_groups g WHERE g.school_id = ? AND g.status IN ('forming','active')", [$mine['school_id']]);
    $groups = []; $names = [];
    foreach ($all as $g) {
      $gid = (int)$g['id'];
      $rows = Db::all("SELECT m.parent_user_id, sp.full_name child, COALESCE(m.pickup_lat, u.home_lat) la, COALESCE(m.pickup_lng, u.home_lng) lo,
                       (SELECT COUNT(*) FROM group_drivers d WHERE d.group_id = m.group_id AND d.user_id = m.parent_user_id AND d.active = 1) is_driver
                       FROM group_members m JOIN student_profiles sp ON sp.id = m.student_profile_id JOIN users u ON u.id = m.parent_user_id
                       WHERE m.group_id = ? AND m.status = 'active' ORDER BY is_driver DESC, m.id", [$gid]);
      $start = null; $stops = [];
      foreach ($rows as $r) {
        if ($r['la'] === null) continue; $n = self::snapNode($nodes, (float)$r['la'], (float)$r['lo']); if ($n === null) continue;
        if ($gid === (int)$mine['id'] && (int)$r['parent_user_id'] === $me) $start = $n;
        elseif ($start === null && $gid !== (int)$mine['id'] && (int)$r['is_driver']) $start = $n;
        else $stops[] = $n;
        if ($gid === (int)$mine['id']) $names[$n][] = Names::first($r['child']);
      }
      if ($start === null && $stops) $start = array_shift($stops);              // no driver pickup found: start at first family
      if ($start === null) continue;
      $groups[$gid] = ['start' => $start, 'stops' => array_values(array_unique(array_diff($stops, [$start]))), 'depart' => self::minutesOf($gid === (int)$mine['id'] ? $time : substr($g['departure_time'], 0, 5))];
      $names[$gid] = $g['name'];
    }
    if (!isset($groups[(int)$mine['id']])) throw new ApiError(422, 'no_start', 'Set your home location in Profile first (or re-import database/add_routes_demo.sql). The trip starts at your pickup point.');

    try { $res = RoutePlanner::assign($edges, $traffic, $cap, $groups, $end); }
    catch (\InvalidArgumentException) { throw new ApiError(422, 'too_many_stops', 'That is too many pickup points for one trip.'); }
    $gid = (int)$mine['id']; $p = $res['plans'][$gid] ?? null;
    if (!$p) throw new ApiError(409, 'no_route', 'No route exists with the current road closures.');

    $coords = fn(array $ids) => array_map(fn($n) => [$nodes[$n]['lat'], $nodes[$n]['lng']], $ids);
    $info = fn(int $id, array $loadA, array $loadB) => ['id' => $id, 'name' => $edges[$id]['name'], 'capacity' => $cap[$id], 'groups_before' => $loadB[$id] ?? 0, 'groups_after' => $loadA[$id] ?? 0,
        'note' => $traffic[$id]['note'] ?? null, 'blocked' => (bool)($traffic[$id]['blocked'] ?? false)];
    $naiveAll = $res['naive']; $chosen = $res['chosen'];
    $loadBefore = RoutePlanner::windowLoad($naiveAll, $groups, $gid); $loadAfter = RoutePlanner::windowLoad($chosen, $groups, $gid);
    $avoided = array_values(array_diff($p['naive']['edges'], $p['coordinated']['edges']));
    $order = [['node' => $groups[$gid]['start'], 'kind' => 'start'], ...array_map(fn($n) => ['node' => $n, 'kind' => 'pickup'], $p['coordinated']['order']), ['node' => $end, 'kind' => 'school']];
    foreach ($order as $i => &$o) $o += ['seq' => $i, 'name' => $nodes[$o['node']]['name'], 'lat' => $nodes[$o['node']]['lat'], 'lng' => $nodes[$o['node']]['lng'], 'label' => $o['kind'] === 'school' ? '' : implode(', ', $names[$o['node']] ?? [])]; unset($o);

    $net = [];
    foreach ($edges as $id => $e) $net[] = ['id' => $id, 'name' => $e['name'], 'from' => [$nodes[$e['a']]['lat'], $nodes[$e['a']]['lng']], 'to' => [$nodes[$e['b']]['lat'], $nodes[$e['b']]['lng']],
      'factor' => (float)($traffic[$id]['factor'] ?? 1.0), 'blocked' => (bool)($traffic[$id]['blocked'] ?? false), 'capacity' => $cap[$id], 'load_before' => $loadBefore[$id] ?? 0, 'load_after' => $loadAfter[$id] ?? 0];
    $busy = array_keys($loadBefore + $loadAfter); usort($busy, fn($a, $b) => (($loadBefore[$b] ?? 0) / $cap[$b]) <=> (($loadBefore[$a] ?? 0) / $cap[$a]));
    $min = fn(float $s) => round($s / 60, 1);
    $avg = fn(string $k) => $res['plans'] ? round(array_sum(array_map(fn($x) => $x[$k]['secs'], $res['plans'])) / count($res['plans']) / 60, 1) : 0;
    $ratioMax = fn(array $l) => $l ? round(max(array_map(fn($e, $n) => $n / $cap[$e], array_keys($l), $l)), 2) : 0;

    Http::json([
      'group' => ['id' => $gid, 'name' => $mine['name']], 'band' => $band, 'band_label' => self::BAND_LABEL[$band], 'departure_time' => $time,
      'stops' => $order,
      'coordinated' => ['minutes' => $min($p['coordinated']['secs']), 'distance_km' => round($p['coordinated']['dist_m'] / 1000, 2), 'path' => $coords($p['coordinated']['nodes']), 'roads' => array_map(fn($id) => $edges[$id]['name'], array_values(array_unique($p['coordinated']['edges'])))],
      'usual' => ['minutes' => $min($p['naive']['secs']), 'distance_km' => round($p['naive']['dist_m'] / 1000, 2), 'path' => $coords($p['naive']['nodes'])],
      'saved_minutes' => max(0, round(($p['naive']['secs'] - $p['coordinated']['secs']) / 60, 1)),
      'others_in_window' => $p['others_in_window'],
      'avoided' => array_map(fn($id) => $info($id, $loadAfter, $loadBefore), $avoided),
      'busiest' => array_map(fn($id) => $info($id, $loadAfter, $loadBefore), array_slice($busy, 0, 5)),
      'school' => ['groups' => count($res['plans']), 'avg_usual_minutes' => $avg('naive'), 'avg_coordinated_minutes' => $avg('coordinated'),
                   'worst_road_fill_before' => $ratioMax($loadBefore), 'worst_road_fill_after' => $ratioMax($loadAfter)],
      'network' => $net, 'disclaimer' => 'Demo road network, traffic and groups, not live traffic.',
    ]);
  }
}
<?php
declare(strict_types=1);
namespace RideBuddy\Services;
use RideBuddy\Core\{Db, Config};

final class TripState {
  /** Pure: a point is "live" only if recent AND accurate enough. */
  public static function isLive(?int $ageSeconds, ?int $accuracyM, int $maxAge = 20, int $maxAcc = 50): bool {
    return $ageSeconds !== null && $ageSeconds <= $maxAge && $accuracyM !== null && $accuracyM <= $maxAcc;
  }
  public static function progress(?array $start, ?array $now, array $school): float {
    if (!$start || !$now) return 0.0;
    $total = Geo::km($start['lat'], $start['lng'], $school['lat'], $school['lng']);
    if ($total < 0.05) return 1.0;
    return max(0.0, min(1.0, 1 - Geo::km($now['lat'], $now['lng'], $school['lat'], $school['lng']) / $total));
  }

  /** @param int[]|null $childIds limit visible children (parents see only their own); null = all (driver) */
  public static function build(array $trip, ?array $childIds, bool $fullNames = true): array {
    $maxAge = (int)Config::get('gps.live_max_age_s', 20); $maxAcc = (int)Config::get('gps.max_accuracy_m', 50);
    $g = Db::one('SELECT g.name, g.school_id, s.name school_name, s.lat, s.lng FROM ride_groups g JOIN schools s ON s.id = g.school_id WHERE g.id = ?', [$trip['group_id']]);
    $demo = (bool)$trip['is_demo']; $since = $demo ? ' AND recorded_at >= ?' : '';
    $demoPlan = $demo ? DemoRoute::build((int)$trip['group_id'], (float)$g['lat'], (float)$g['lng']) : ['houses' => [], 'steps' => []];
    $lastParams = $demo ? [$trip['id'], $trip['started_at']] : [$trip['id']];
    $reliableParams = $demo ? [$trip['id'], $maxAcc, $trip['started_at']] : [$trip['id'], $maxAcc];
    $last = Db::one("SELECT lat, lng, accuracy_m, TIMESTAMPDIFF(SECOND, recorded_at, NOW()) age FROM trip_locations WHERE trip_id = ?$since ORDER BY id DESC LIMIT 1", $lastParams);
    $reliable = Db::one("SELECT lat, lng, TIMESTAMPDIFF(SECOND, recorded_at, NOW()) age FROM trip_locations WHERE trip_id = ? AND accuracy_m <= ?$since ORDER BY id DESC LIMIT 1", $reliableParams);
    $first = Db::one("SELECT lat, lng FROM trip_locations WHERE trip_id = ?$since ORDER BY id LIMIT 1", $lastParams);
    $routeRows = $demo ? Db::all("SELECT lat, lng FROM trip_locations WHERE trip_id = ?$since ORDER BY id DESC LIMIT 500", $lastParams) : [];
    $route = array_map(static fn(array $p): array => ['lat' => (float)$p['lat'], 'lng' => (float)$p['lng']], array_reverse($routeRows));
    $live = $last ? self::isLive((int)$last['age'], $last['accuracy_m'] !== null ? (int)$last['accuracy_m'] : null, $maxAge, $maxAcc) : false;
    $pos = $live ? $last : $reliable;                                   // never present an old point as live
    $school = ['lat' => (float)$g['lat'], 'lng' => (float)$g['lng']];
    $posf = $pos ? ['lat' => (float)$pos['lat'], 'lng' => (float)$pos['lng']] : null;
    $dist = $posf ? Geo::km($posf['lat'], $posf['lng'], $school['lat'], $school['lng']) : null;
    $kids = Db::all("SELECT sp.id, sp.full_name, ds.status daily FROM group_members m JOIN student_profiles sp ON sp.id = m.student_profile_id
                     LEFT JOIN daily_status ds ON ds.group_id = m.group_id AND ds.run_date = CURDATE() AND ds.student_profile_id = sp.id
                     WHERE m.group_id = ? AND m.status = 'active'", [$trip['group_id']]);
    $out = [];
    foreach ($kids as $k) {
      if ($childIds !== null && !in_array((int)$k['id'], $childIds, true)) continue;
      $ev = Db::one("SELECT event FROM trip_checkins WHERE trip_id = ? AND student_profile_id = ? AND event IN ('boarded','checkpoint','dropped_off') ORDER BY id DESC LIMIT 1", [$trip['id'], $k['id']]);
      $out[] = ['id' => (int)$k['id'], 'name' => $fullNames ? Names::full($k['full_name']) : Names::first($k['full_name']), 'state' => $ev['event'] ?? ($k['daily'] === 'absent' ? 'absent' : 'waiting')];
    }
    $drv = Db::one('SELECT u.full_name, v.make, v.model, v.colour, v.plate_display FROM users u JOIN vehicles v ON v.id = ? WHERE u.id = ?', [$trip['vehicle_id'], $trip['driver_user_id']]);
    return [
      'trip_id' => (int)$trip['id'], 'status' => $trip['status'], 'is_demo' => (bool)$trip['is_demo'], 'started_at' => $trip['started_at'],
      'group' => ['id' => (int)$trip['group_id'], 'name' => $g['name']],
      'school' => ['name' => $g['school_name'], 'lat' => $school['lat'], 'lng' => $school['lng']],
      'demo_houses' => $demoPlan['houses'],
      'demo_route' => array_map(static fn(array $p): array => ['lat' => (float)$p['lat'], 'lng' => (float)$p['lng']], $demoPlan['steps']),
      'driver' => ['name' => Names::short($drv['full_name']), 'vehicle' => trim(($drv['colour'] ? $drv['colour'] . ' ' : '') . $drv['make'] . ' ' . $drv['model']), 'plate' => $drv['plate_display']],
      'position' => $posf, 'route' => $route, 'live' => $live, 'age_seconds' => $pos ? (int)$pos['age'] : null,
      'stale' => !$live && $pos !== null && $trip['status'] === 'live', 'no_signal' => $pos === null && $trip['status'] === 'live',
      'progress' => round(self::progress($first ? ['lat' => (float)$first['lat'], 'lng' => (float)$first['lng']] : null, $posf, $school), 3),
      'eta_minutes' => ($live && $dist !== null) ? max(1, (int)round($dist / 25 * 60)) : null,           // rough: 25 km/h city average
      'children' => $out,
    ];
  }
}

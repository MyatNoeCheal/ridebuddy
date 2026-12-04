<?php
declare(strict_types=1);
namespace RideBuddy\Services;

use RideBuddy\Core\Db;

/** Builds fictional demo pickup points without reading families' saved home coordinates. */
final class DemoRoute {
  public static function build(int $groupId, float $schoolLat, float $schoolLng): array {
    $members = Db::all("SELECT sp.id, sp.full_name FROM group_members m JOIN student_profiles sp ON sp.id = m.student_profile_id
                        WHERE m.group_id = ? AND m.status = 'active' ORDER BY sp.id", [$groupId]);
    $houses = [];
    foreach ($members as $i => $member) {
      $angle = ($i * 2.399963229728653) - 1.0;
      $radius = 0.0045 + (($i % 3) * 0.0012);
      $houses[] = [
        'child_id' => (int)$member['id'],
        'name' => Names::first($member['full_name']),
        'lat' => round($schoolLat + sin($angle) * $radius, 6),
        'lng' => round($schoolLng + cos($angle) * $radius, 6),
      ];
    }

    $start = ['lat' => $schoolLat + 0.010, 'lng' => $schoolLng - 0.010];
    $school = ['lat' => $schoolLat, 'lng' => $schoolLng];
    $houses = self::shortestOrder($houses, $start, $school);
    $steps = [$start];
    $current = $start;
    foreach ($houses as $house) {
      $steps = array_merge($steps, self::segment($current, $house));
      $current = $house;
    }
    $steps = array_merge($steps, self::segment($current, $school));
    return ['houses' => $houses, 'steps' => $steps];
  }

  /** Finds the shortest visit order for up to 12 stops; larger groups use nearest-next. */
  private static function shortestOrder(array $houses, array $start, array $school): array {
    $n = count($houses);
    if ($n < 2) return $houses;
    if ($n > 12) {
      $ordered = []; $remaining = $houses; $current = $start;
      while ($remaining) {
        $best = null; $bestDistance = INF;
        foreach ($remaining as $key => $house) {
          $distance = Geo::km($current['lat'], $current['lng'], $house['lat'], $house['lng']);
          if ($distance < $bestDistance) { $best = $key; $bestDistance = $distance; }
        }
        $current = $remaining[$best]; $ordered[] = $current; unset($remaining[$best]);
      }
      return $ordered;
    }

    $all = (1 << $n) - 1; $cost = []; $previous = [];
    foreach ($houses as $i => $house) {
      $cost[1 << $i][$i] = Geo::km($start['lat'], $start['lng'], $house['lat'], $house['lng']);
      $previous[1 << $i][$i] = -1;
    }
    for ($mask = 1; $mask <= $all; $mask++) {
      if (empty($cost[$mask])) continue;
      foreach ($cost[$mask] as $last => $currentCost) {
        for ($next = 0; $next < $n; $next++) {
          if ($mask & (1 << $next)) continue;
          $nextMask = $mask | (1 << $next);
          $candidate = $currentCost + Geo::km($houses[$last]['lat'], $houses[$last]['lng'], $houses[$next]['lat'], $houses[$next]['lng']);
          if (!isset($cost[$nextMask][$next]) || $candidate < $cost[$nextMask][$next]) {
            $cost[$nextMask][$next] = $candidate;
            $previous[$nextMask][$next] = $last;
          }
        }
      }
    }

    $last = -1; $bestCost = INF;
    foreach ($cost[$all] as $i => $currentCost) {
      $total = $currentCost + Geo::km($houses[$i]['lat'], $houses[$i]['lng'], $school['lat'], $school['lng']);
      if ($total < $bestCost) { $bestCost = $total; $last = (int)$i; }
    }
    $ordered = []; $mask = $all;
    while ($last >= 0) {
      array_unshift($ordered, $houses[$last]);
      $prior = $previous[$mask][$last] ?? -1;
      $mask ^= 1 << $last; $last = $prior;
    }
    return $ordered;
  }

  private static function segment(array $from, array $to): array {
    $points = [];
    for ($i = 1; $i <= 3; $i++) {
      $points[] = [
        'lat' => round($from['lat'] + ($to['lat'] - $from['lat']) * $i / 3, 6),
        'lng' => round($from['lng'] + ($to['lng'] - $from['lng']) * $i / 3, 6),
      ];
    }
    return $points;
  }
}

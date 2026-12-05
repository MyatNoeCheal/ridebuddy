<?php
declare(strict_types=1);
namespace RideBuddy\Services;

/**
 * Combined-trip route planner (pure PHP, no DB – unit-testable).
 *  - Dijkstra shortest path over a road graph, with traffic delays and closed roads.
 *  - Picks the best ORDER of pickups (exhaustive search, ≤ 8 stops) to minimise total travel time.
 *  - Also computes the "shortest by distance, ignoring traffic" route so the UI can show what the traffic-aware plan saves.
 *
 * $edges:   id => ['a'=>int,'b'=>int,'dist'=>metres,'speed'=>km/h,'name'=>string]
 * $traffic: edgeId => ['factor'=>float,'blocked'=>bool]   (only for the current time band)
 */
final class RoutePlanner {
  public const BLOCK_PENALTY_S = 1800;   // a baseline route that drives through a closed road is charged 30 min
  public const MAX_STOPS = 8;
  public const HEAVY = 1.5;              // delay factor from which a road counts as "heavy"

  public static function bandFor(string $hhmm): string {
    $m = (int)substr($hhmm, 0, 2) * 60 + (int)substr($hhmm, 3, 2);
    if ($m >= 6 * 60 + 30 && $m <= 9 * 60 + 30) return 'morning';
    if ($m >= 14 * 60 && $m <= 18 * 60) return 'afternoon';
    return 'offpeak';
  }

  /** mode 'time' = traffic-aware seconds (closed roads removed); mode 'dist' = metres, ignores traffic. */
  public static function adjacency(array $edges, array $traffic, string $mode, array $extra = []): array {
    $adj = [];
    foreach ($edges as $id => $e) {
      $t = $traffic[$id] ?? ['factor' => 1.0, 'blocked' => false];
      if ($mode === 'time' && $t['blocked']) continue;
      $free = $e['dist'] / ($e['speed'] / 3.6);
      $cost = $mode === 'dist' ? (float)$e['dist'] : $free * (float)$t['factor'] * (float)($extra[$id] ?? 1.0);
      $adj[$e['a']][] = [$e['b'], $cost, $id];
      $adj[$e['b']][] = [$e['a'], $cost, $id];
    }
    return $adj;
  }

  /** @return array{cost:float,nodes:int[],edges:int[]}|null */
  public static function dijkstra(array $adj, int $s, int $t): ?array {
    if ($s === $t) return ['cost' => 0.0, 'nodes' => [$s], 'edges' => []];
    $dist = [$s => 0.0]; $prev = []; $pq = new \SplPriorityQueue(); $pq->insert($s, 0.0); $done = [];
    while (!$pq->isEmpty()) {
      $u = $pq->extract(); if (isset($done[$u])) continue; $done[$u] = true;
      if ($u === $t) break;
      foreach ($adj[$u] ?? [] as [$v, $c, $eid]) {
        $nd = $dist[$u] + $c;
        if (!isset($dist[$v]) || $nd < $dist[$v] - 1e-9) { $dist[$v] = $nd; $prev[$v] = [$u, $eid]; $pq->insert($v, -$nd); }
      }
    }
    if (!isset($dist[$t])) return null;
    $nodes = [$t]; $es = []; $c = $t;
    while ($c !== $s) { [$p, $eid] = $prev[$c]; array_unshift($nodes, $p); array_unshift($es, $eid); $c = $p; }
    return ['cost' => $dist[$t], 'nodes' => $nodes, 'edges' => $es];
  }

  /** All shortest paths between the points of interest. */
  public static function pairwise(array $adj, array $points): array {
    $pair = [];
    foreach ($points as $a) foreach ($points as $b) if ($a !== $b) $pair[$a][$b] = self::dijkstra($adj, $a, $b);
    return $pair;
  }

  /** Best visiting order of $stops between fixed $start and $end. @return array{order:int[],cost:float}|null */
  public static function bestOrder(array $pair, int $start, array $stops, int $end): ?array {
    $best = null; $bestCost = INF;
    $walk = function (int $cur, array $left, array $order, float $cost) use (&$walk, &$best, &$bestCost, $pair, $end) {
      if ($cost >= $bestCost) return;
      if (!$left) { $leg = $pair[$cur][$end] ?? null; if ($leg && $cost + $leg['cost'] < $bestCost) { $bestCost = $cost + $leg['cost']; $best = $order; } return; }
      foreach ($left as $i => $n) {
        $leg = $pair[$cur][$n] ?? null; if (!$leg) continue;
        $rest = $left; unset($rest[$i]);
        $walk($n, $rest, [...$order, $n], $cost + $leg['cost']);
      }
    };
    $walk($start, array_values($stops), [], 0.0);
    return $best === null ? null : ['order' => $best, 'cost' => $bestCost];
  }

  private static function stitch(array $pair, int $start, array $order, int $end): array {
    $seq = [$start, ...$order, $end]; $nodes = [$start]; $edges = [];
    for ($i = 0; $i < count($seq) - 1; $i++) { $leg = $pair[$seq[$i]][$seq[$i + 1]]; array_push($nodes, ...array_slice($leg['nodes'], 1)); array_push($edges, ...$leg['edges']); }
    return ['nodes' => $nodes, 'edges' => $edges];
  }

  /** Real-world cost of a path under the current traffic. */
  public static function stats(array $edges, array $traffic, array $edgeIds, array $extra = []): array {
    $d = 0; $s = 0.0; $blocked = []; $heavy = [];
    foreach ($edgeIds as $id) {
      $e = $edges[$id]; $t = $traffic[$id] ?? ['factor' => 1.0, 'blocked' => false];
      $d += $e['dist']; $free = $e['dist'] / ($e['speed'] / 3.6);
      if ($t['blocked']) { $s += $free + self::BLOCK_PENALTY_S; $blocked[$id] = true; }
      else { $s += $free * (float)$t['factor'] * (float)($extra[$id] ?? 1.0); if ((float)$t['factor'] * (float)($extra[$id] ?? 1.0) >= self::HEAVY) $heavy[$id] = true; }
    }
    return ['dist_m' => $d, 'secs' => $s, 'blocked' => array_keys($blocked), 'heavy' => array_keys($heavy)];
  }

  /**
   * @param int[] $stops node ids to visit (any order, excluding $start/$end)
   * @return array{recommended:array,baseline:array,avoided:int[]}
   */
  public static function plan(array $edges, array $traffic, int $start, array $stops, int $end, array $extra = []): array {
    $stops = array_values(array_unique(array_filter($stops, fn($n) => $n !== $start && $n !== $end)));
    if (count($stops) > self::MAX_STOPS) throw new \InvalidArgumentException('Too many stops');
    $points = array_values(array_unique([$start, ...$stops, $end]));

    $pairT = self::pairwise(self::adjacency($edges, $traffic, 'time', $extra), $points);
    $rec = self::bestOrder($pairT, $start, $stops, $end);
    if (!$rec) throw new \RuntimeException('No route exists with the current road closures.');
    $recPath = self::stitch($pairT, $start, $rec['order'], $end);
    $recStats = self::stats($edges, $traffic, $recPath['edges'], $extra);

    $pairD = self::pairwise(self::adjacency($edges, $traffic, 'dist'), $points);
    $base = self::bestOrder($pairD, $start, $stops, $end);
    $basePath = self::stitch($pairD, $start, $base['order'], $end);
    $baseStats = self::stats($edges, $traffic, $basePath['edges'], $extra);

    $avoided = array_values(array_diff([...$baseStats['blocked'], ...$baseStats['heavy']], $recPath['edges']));
    return [
      'recommended' => ['order' => $rec['order'], 'nodes' => $recPath['nodes'], 'edges' => $recPath['edges']] + $recStats,
      'baseline' => ['order' => $base['order'], 'nodes' => $basePath['nodes'], 'edges' => $basePath['edges']] + $baseStats,
      'avoided' => $avoided,
    ];
  }

  /** Slow-down of a road when $load other groups' vehicles use it in the same window (BPR-style: grows with the square of the fill ratio). */
  public static function congestion(int $load, int $capacity): float {
    return 1.0 + 0.8 * (($load / max(1, $capacity)) ** 2);
  }

  /**
   * SCHOOL-WIDE ASSIGNMENT. Every group drives its OWN vehicle to the same school. If each one simply took its personally
   * fastest road they would all pile onto the same roads, so we balance them:
   *   1. "naive" plan  = each group's fastest route ignoring the other groups.
   *   2. "coordinated" = repeated best-response: every group re-plans against the load the OTHER groups (leaving within
   *      $window minutes) currently put on each road, and only switches if that is clearly (>5 %) faster. Deterministic.
   *
   * @param array<int,array{start:int,stops:int[],depart:int}> $groups  groupId => start node, stop nodes, departure (minutes since midnight)
   * @param array<int,int> $capacity edgeId => vehicles per window before it clogs
   * @return array{plans:array,naive:array,failed:int[],order:int[]}
   */
  public static function assign(array $edges, array $traffic, array $capacity, array $groups, int $end, int $rounds = 8, int $window = 15): array {
    $ids = array_keys($groups);
    usort($ids, fn($a, $b) => [$groups[$a]['depart'], $a] <=> [$groups[$b]['depart'], $b]);
    $overlap = fn(int $a, int $b) => abs($groups[$a]['depart'] - $groups[$b]['depart']) <= $window;
    $loadOf = function (int $g, array $plans) use ($ids, $overlap): array {          // vehicles of OTHER overlapping groups per road
      $load = [];
      foreach ($ids as $o) { if ($o === $g || !isset($plans[$o]) || !$overlap($g, $o)) continue; foreach (array_unique($plans[$o]['edges']) as $e) $load[$e] = ($load[$e] ?? 0) + 1; }
      return $load;
    };

    $naive = []; $failed = [];
    foreach ($ids as $g) {
      try { $naive[$g] = self::plan($edges, $traffic, $groups[$g]['start'], $groups[$g]['stops'], $end)['recommended']; }
      catch (\RuntimeException | \InvalidArgumentException) { $failed[] = $g; }
    }
    $plans = $naive;
    for ($r = 0; $r < $rounds; $r++) {
      $changed = false;
      foreach ($ids as $g) {
        if (!isset($plans[$g])) continue;
        $f = self::factorsFromLoad($loadOf($g, $plans), $capacity);
        $cur = self::stats($edges, $traffic, $plans[$g]['edges'], $f);
        $new = self::plan($edges, $traffic, $groups[$g]['start'], $groups[$g]['stops'], $end, $f)['recommended'];
        if ($new['secs'] < $cur['secs'] * 0.97) { $plans[$g] = $new; $changed = true; }
      }
      if (!$changed) break;
    }
    // evaluate both outcomes under the loads they actually create
    $out = []; 
    foreach ($ids as $g) {
      if (!isset($plans[$g])) continue;
      $fa = self::factorsFromLoad($loadOf($g, $plans), $capacity);
      $fn = self::factorsFromLoad($loadOf($g, $naive), $capacity);
      $out[$g] = [
        'coordinated' => ['order' => $plans[$g]['order'], 'nodes' => $plans[$g]['nodes'], 'edges' => $plans[$g]['edges']] + self::stats($edges, $traffic, $plans[$g]['edges'], $fa),
        'naive' => ['order' => $naive[$g]['order'], 'nodes' => $naive[$g]['nodes'], 'edges' => $naive[$g]['edges']] + self::stats($edges, $traffic, $naive[$g]['edges'], $fn),
        'others_in_window' => count(array_filter($ids, fn($o) => $o !== $g && $overlap($g, $o) && isset($plans[$o]))),
      ];
    }
    return ['plans' => $out, 'naive' => $naive, 'chosen' => $plans, 'failed' => $failed, 'order' => $ids];
  }

  /** @param array<int,int> $load @param array<int,int> $capacity */
  public static function factorsFromLoad(array $load, array $capacity): array {
    $f = []; foreach ($load as $e => $n) $f[$e] = self::congestion($n, $capacity[$e] ?? 8); return $f;
  }

  /** Vehicles per road in the window around group $g (including $g itself). */
  public static function windowLoad(array $plans, array $groups, int $g, int $window = 15): array {
    $load = [];
    foreach ($plans as $o => $p) { if (abs($groups[$o]['depart'] - $groups[$g]['depart']) > $window) continue; foreach (array_unique($p['edges']) as $e) $load[$e] = ($load[$e] ?? 0) + 1; }
    return $load;
  }
}
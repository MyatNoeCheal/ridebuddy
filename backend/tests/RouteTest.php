<?php
// php backend/tests/RouteTest.php   – pure planner tests, no DB
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
use RideBuddy\Services\RoutePlanner as R;
$f = 0; function t(string $n, bool $ok): void { global $f; echo ($ok ? 'PASS' : 'FAIL') . "  $n\n"; if (!$ok) $f++; }

// Graph:   S(1) --direct 1000m (jammed x4)-- E(2)      detour: S -3- E = 600m + 600m (free)
//          plus stop X(4) hanging off node 3 (200 m)
$E = [1 => ['a' => 1, 'b' => 2, 'dist' => 1000, 'speed' => 36, 'name' => 'Direct'],
      2 => ['a' => 1, 'b' => 3, 'dist' => 600, 'speed' => 36, 'name' => 'Detour A'],
      3 => ['a' => 3, 'b' => 2, 'dist' => 600, 'speed' => 36, 'name' => 'Detour B'],
      4 => ['a' => 3, 'b' => 4, 'dist' => 200, 'speed' => 36, 'name' => 'Spur']];
$free = [];
$r = R::plan($E, $free, 1, [], 2);
t('free flow: shortest distance wins (direct road)', $r['recommended']['edges'] === [1] && $r['recommended']['dist_m'] === 1000);

$jam = [1 => ['factor' => 4.0, 'blocked' => false]];
$r = R::plan($E, $jam, 1, [], 2);
t('traffic: planner takes the longer, faster detour', $r['recommended']['edges'] === [2, 3]);
t('traffic: baseline still uses the short jammed road', $r['baseline']['edges'] === [1] && $r['baseline']['heavy'] === [1]);
t('traffic: planner saves time even though distance is longer', $r['recommended']['secs'] < $r['baseline']['secs'] && $r['recommended']['dist_m'] > $r['baseline']['dist_m']);
t('traffic: jammed road reported as avoided', $r['avoided'] === [1]);

$closed = [1 => ['factor' => 1.0, 'blocked' => true]];
$r = R::plan($E, $closed, 1, [], 2);
t('closed road is never used by the recommended route', !in_array(1, $r['recommended']['edges'], true));
t('closed road is flagged on the baseline', $r['baseline']['blocked'] === [1]);

$r = R::plan($E, $free, 1, [4], 2);
t('stops are visited (spur node 4 on the path)', in_array(4, $r['recommended']['nodes'], true) && $r['recommended']['order'] === [4]);

// Stop ordering: line graph 1-2-3-4-5, start 1, end 5, stops {4,2} -> must visit 2 then 4
$L = []; foreach ([[1, 2], [2, 3], [3, 4], [4, 5]] as $i => [$a, $b]) $L[$i + 1] = ['a' => $a, 'b' => $b, 'dist' => 500, 'speed' => 36, 'name' => "L$i"];
$r = R::plan($L, [], 1, [4, 2], 5);
t('best pickup order found (2 before 4)', $r['recommended']['order'] === [2, 4]);

$cut = [2 => ['factor' => 1, 'blocked' => true]];
$threw = false; try { R::plan($L, $cut, 1, [], 5); } catch (\RuntimeException) { $threw = true; }
t('no route when the only road is closed -> error', $threw);
$threw = false; try { R::plan($L, [], 1, range(10, 20), 5); } catch (\InvalidArgumentException) { $threw = true; }
t('more than 8 stops is rejected', $threw);

t('time bands', R::bandFor('07:15') === 'morning' && R::bandFor('06:29') === 'offpeak' && R::bandFor('09:30') === 'morning' && R::bandFor('16:00') === 'afternoon' && R::bandFor('12:00') === 'offpeak');
exit($f ? 1 : 0);
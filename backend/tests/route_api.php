
<?php
// Needs: DB with database/add_routes_demo.sql loaded, server running.  php backend/tests/route_api.php http://localhost:8081/api
declare(strict_types=1);
$BASE = $argv[1] ?? 'http://localhost:8081/api'; $ok = 0; $bad = 0;
function call(string $m, string $p, ?array $b = null, ?string $tok = null): array { global $BASE; $ch = curl_init($BASE . $p); $h = ['Content-Type: application/json']; if ($tok) $h[] = "X-Auth-Token: $tok";
  curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $m, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h]); if ($b !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($b));
  $raw = curl_exec($ch); $c = curl_getinfo($ch, CURLINFO_HTTP_CODE); $j = json_decode((string)$raw, true); return ['code' => $c, 'd' => $j['data'] ?? null, 'raw' => (string)$raw]; }
function t(string $n, bool $c, string $x = ''): void { global $ok, $bad; echo ($c ? 'PASS' : 'FAIL') . "  $n $x\n"; $c ? $ok++ : $bad++; }
function login(string $ph): string { return call('POST', '/auth/login', ['phone' => $ph, 'password' => 'Demo#2026pass'])['d']['token'] ?? ''; }
$d1 = login('09770000001'); $d7 = login('09770000007'); $p2 = login('09770000002');

t('login for new demo driver (U Min Thant)', $d7 !== '');
t('new driver is eligible to drive', call('GET', '/me/driver-eligibility', null, $d7)['d']['eligible'] === true);
t('requires login', call('POST', '/routes/plan', ['group_ids' => [1, 2]])['code'] === 401);
t('non-driver parent cannot plan', call('POST', '/routes/plan', ['group_ids' => [1, 2]], $p2)['code'] === 403);
t('partners list shows the other group', count(call('GET', '/routes/partners?group_id=1', null, $d1)['d']['partners']) === 1);
t('cannot list partners for a group you do not drive', call('GET', '/routes/partners?group_id=2', null, $d1)['code'] === 403);
$places = call('GET', '/locations/search?q=market', null, $d1)['d']['locations'];
t('location search includes map points outside group membership', count(array_filter($places, fn($p) => $p['kind'] === 'map' && $p['name'] === 'Kamayut Market')) > 0);
t('bad time rejected', call('POST', '/routes/plan', ['group_ids' => [1, 2], 'departure_time' => '25:99'], $d1)['code'] === 422);

$m = call('POST', '/routes/plan', ['group_ids' => [1, 2], 'departure_time' => '07:15'], $d1)['d'];
t('morning: recommended is faster than shortest-distance in traffic', $m['recommended']['minutes'] < $m['shortest_distance']['minutes'], "({$m['recommended']['minutes']} vs {$m['shortest_distance']['minutes']} min)");
t('morning: recommended is LONGER in distance (it detours around traffic)', $m['recommended']['distance_km'] > $m['shortest_distance']['distance_km']);
t('morning: baseline flagged for closed road, avoided list non-empty', $m['shortest_distance']['uses_closed_road'] === true && count($m['avoided']) >= 2);
t('all 4 pickups + start/school in order', count($m['stops']) === 5 && $m['stops'][0]['kind'] === 'start' && end($m['stops'])['kind'] === 'school');
t('privacy: no home coordinates or other families\' names leak', !str_contains(json_encode($m), '16.8262') && !str_contains(json_encode($m), '16.8233') && !str_contains(json_encode($m), 'Aung') && !str_contains(json_encode($m), 'Su Su'));
t('privacy: other group shown only as passengers at a junction', str_contains(json_encode($m['stops']), 'passenger from another group'));
$o = call('POST', '/routes/plan', ['group_ids' => [1, 2], 'departure_time' => '11:00'], $d1)['d'];
t('off-peak: no traffic, no saving', $o['saved_minutes'] == 0 && $o['recommended']['distance_km'] == $o['shortest_distance']['distance_km']);
$g2 = call('POST', '/routes/plan', ['group_ids' => [2, 1], 'departure_time' => '07:20'], $d7);
t('the other driver can plan from their side (starts at their own home)', $g2['code'] === 200 && $g2['d']['stops'][0]['name'] === 'Mayangone North Gate');
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
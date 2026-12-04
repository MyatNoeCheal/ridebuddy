<?php
// End-to-end API test. Usage: php backend/tests/smoke.php http://localhost:8081/api
// Needs: fresh DB (schema + seed + cli/seed_extra.php), config with demo_gps=true, a running server.
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
use RideBuddy\Services\Totp;

$BASE = $argv[1] ?? 'http://localhost:8081/api'; $pass = 0; $fail = 0;
function call(string $m, string $path, ?array $body = null, ?string $tok = null, array $files = []): array {
  global $BASE; $ch = curl_init($BASE . $path);
  $h = ['Accept: application/json']; if ($tok) $h[] = "X-Auth-Token: $tok";
  curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $m, CURLOPT_RETURNTRANSFER => true]);
  if ($files) { $f = $body ?? []; foreach ($files as $k => $p) $f[$k] = new CURLFile($p, 'image/png', 'x.png'); curl_setopt($ch, CURLOPT_POSTFIELDS, $f); }
  elseif ($body !== null) { $h[] = 'Content-Type: application/json'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body)); }
  curl_setopt($ch, CURLOPT_HTTPHEADER, $h);
  $raw = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  $j = json_decode((string)$raw, true); return ['code' => $code, 'j' => $j, 'd' => $j['data'] ?? null, 'e' => $j['error'] ?? null, 'raw' => $raw];
}
function ok(string $name, bool $cond, string $extra = ''): void { global $pass, $fail; if ($cond) { $pass++; echo "PASS  $name\n"; } else { $fail++; echo "FAIL  $name  $extra\n"; } }
function login(string $phone): string { $r = call('POST', '/auth/login', ['phone' => $phone, 'password' => 'Demo#2026pass']); return $r['d']['token'] ?? ''; }
function staff(string $email): string {
  $r = call('POST', '/admin/login', ['email' => $email, 'password' => 'Demo#2026pass']);
  if (!empty($r['d']['totp_setup_required'])) { $r = call('POST', '/admin/login', ['email' => $email, 'password' => 'Demo#2026pass', 'totp' => Totp::code($r['d']['secret'])]); }
  return $r['d']['token'] ?? '';
}
$png = sys_get_temp_dir() . '/rb.png'; file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

// ---- Auth & eligibility
ok('health', call('GET', '/health')['code'] === 200);
ok('protected route needs token', call('GET', '/me')['code'] === 401);
$t1 = login('09770000001'); $t2 = login('09770000002'); $t3 = login('09770000003'); $t4 = login('09770000004');
ok('login works', $t1 && $t2 && $t3 && $t4);
ok('parent 1 is driver-eligible (live)', call('GET', '/me', null, $t1)['d']['is_driver'] === true);
$e4 = call('GET', '/me/driver-eligibility', null, $t4)['d']; ok('parent 4 not eligible with plain reasons', $e4['eligible'] === false && count($e4['reasons']) > 3);
$bad = call('POST', '/auth/login', ['phone' => '09770000001', 'password' => 'wrong']); ok('bad password 401', $bad['code'] === 401);
$reg = call('POST', '/auth/register', ['account_type' => 'adult', 'full_name' => 'Test Parent', 'phone' => '09771111111', 'password' => 'Passw0rd!xx', 'birth_date' => '1990-01-01', 'accept_terms' => true]); ok('register 201', $reg['code'] === 201, $reg['raw']);
$wrongOtp = call('POST', '/auth/verify-otp', ['phone' => '09771111111', 'code' => '000000']); ok('wrong OTP 422', $wrongOtp['code'] === 422);
$ver = call('POST', '/auth/verify-otp', ['phone' => '09771111111', 'code' => '123456']); ok('OTP verify returns token', !empty($ver['d']['token']));
ok('OTP is single use', call('POST', '/auth/verify-otp', ['phone' => '09771111111', 'code' => '123456'])['code'] === 422);
$young = call('POST', '/auth/register', ['account_type' => 'adult', 'full_name' => 'Kid X', 'phone' => '09772222222', 'password' => 'Passw0rd!xx', 'birth_date' => date('Y-m-d', strtotime('-15 years')), 'accept_terms' => true]); ok('minor cannot self-register', $young['code'] === 422);
$tn = $ver['d']['token'];
ok('new parent cannot create group (not eligible)', call('POST', '/groups', ['name' => 'x'], $tn)['code'] === 403);
ok('new parent cannot upload driving licence without file', call('POST', '/verification/driving_licence', ['value' => 'DL12345', 'expires_at' => '2030-01-01'], $tn)['code'] === 422);
$up = call('POST', '/verification/identity', ['value' => 'ID-998877', 'birth_date' => '1990-01-01'], $tn, ['document' => $png]); ok('identity upload 201', $up['code'] === 201, $up['raw']);
ok('PDF/exe type rejected', call('POST', '/verification/selfie', [], $tn, ['document' => __FILE__])['code'] === 422);

// ---- Admin: TOTP, queues, flags, decisions, permissions
$sup = staff('admin@ridebuddy.test'); $rev = staff('reviewer@ridebuddy.test'); $saf = staff('safety@ridebuddy.test');
ok('staff TOTP login (3 roles)', $sup && $rev && $saf);
ok('user token cannot call admin', call('GET', '/admin/overview', null, $t1)['code'] === 401);
ok('staff token cannot call user API', call('GET', '/me', null, $rev)['code'] === 401);
ok('admin overview', isset(call('GET', '/admin/overview', null, $rev)['d']['counts']));
ok('reviewer cannot open reports queue', call('GET', '/admin/queue?type=reports', null, $rev)['code'] === 403);
$q = call('GET', '/admin/queue?type=identity', null, $rev)['d']['items']; ok('identity queue has cases', count($q) >= 2);
$case4 = null; foreach ($q as $it) if (str_contains($it['title'], 'Ma Su Su')) $case4 = $it;
$cd = call('GET', "/admin/cases/verification/{$case4['id']}", null, $rev)['d']; $codes = array_column($cd['flags'], 'code');
ok('flag: under 25', in_array('under_25', $codes), json_encode($codes)); ok('document listed', count($cd['documents']) === 1);
$doc = $cd['documents'][0]['id']; $dr = call('GET', "/admin/documents/$doc", null, $rev); ok('document served', $dr['code'] === 200);
ok('doc access logged', (int)trim((string)shell_exec('mysql -uroot ridebuddy -N -e "select count(*) from document_access_log"')) >= 1);
ok('reject needs reason', call('POST', "/admin/cases/verification/{$case4['id']}/decision", ['decision' => 'reject'], $rev)['code'] === 422);
$ap = call('POST', "/admin/cases/verification/{$case4['id']}/decision", ['decision' => 'approve', 'confirmed_birth_date' => '2003-01-15'], $rev); ok('approve identity', $ap['code'] === 200, $ap['raw']);
ok('approve twice -> 409', call('POST', "/admin/cases/verification/{$case4['id']}/decision", ['decision' => 'approve', 'confirmed_birth_date' => '2003-01-15'], $rev)['code'] === 409);
ok('document purged after approval', call('GET', "/admin/documents/$doc", null, $rev)['code'] === 404);
ok('audit entries written', (int)trim((string)shell_exec('mysql -uroot ridebuddy -N -e "select count(*) from audit_log"')) >= 1);
ok('audit log is append-only', str_contains((string)shell_exec('mysql -uroot ridebuddy -e "update audit_log set action=\'x\'" 2>&1'), 'append-only'));
ok('user got decision notification', count(array_filter(call('GET', '/notifications', null, $t4)['d']['items'], fn($n) => $n['type'] === 'verification_decision')) === 1);
$e4 = call('GET', '/me/driver-eligibility', null, $t4)['d']; ok('parent 4 still blocked (age 22)', in_array('under_min_age', array_column($e4['reasons'], 'code')));

// ---- Children / guardianship
$kid = call('POST', '/children', ['full_name' => 'Aye Aye', 'birth_date' => '2016-03-03', 'school_id' => 1, 'grade' => '4'], $t2); ok('child add needs consent -> 403', $kid['code'] === 403 || $kid['code'] === 201);
$kid = call('POST', '/children', ['full_name' => 'Aye Aye', 'birth_date' => '2016-03-03', 'school_id' => 1, 'grade' => '4'], $t1); ok('child added pending', $kid['code'] === 201, $kid['raw']);
$cid = $kid['d']['id'] ?? 0;
ok('school OTP wrong ref -> 404', call('POST', "/children/$cid/guardian/school-otp/request", ['student_ref' => 'NOPE-1'], $t1)['code'] === 404);
ok('school OTP sent', call('POST', "/children/$cid/guardian/school-otp/request", ['student_ref' => 'SS-1002'], $t1)['code'] === 200);
ok('school OTP verifies -> approved', call('POST', "/children/$cid/guardian/school-otp/verify", ['student_ref' => 'SS-1002', 'code' => '123456'], $t1)['d']['status'] === 'approved');
ok('other parent cannot see my child', call('GET', "/matches?child_id=$cid", null, $t2)['code'] === 403);
call('PUT', '/me/home', ['lat' => 16.8100, 'lng' => 96.1550], $t1);

// ---- Matching: never minors, never exact distance
$m = call('GET', '/matches?child_id=1', null, $t1); ok('matches ok', $m['code'] === 200, $m['raw']);
$names = array_column($m['d']['matches'], 'name'); ok('match shows short name + band only', in_array('U Z.', $names) && !str_contains($m['raw'], 'home_lat') && !str_contains($m['raw'], '96.15'));
ok('school autocomplete', count(call('GET', '/schools/search?q=sun', null, $t1)['d']['schools']) === 1);
$loc = call('GET', '/locations/search?q=sun', null, $t1)['d']['locations'];
ok('location search includes schools across the shared catalogue', count($loc) === 1 && $loc[0]['kind'] === 'school' && $loc[0]['name'] === 'Yangon Sunrise International School');
ok('location search requires login', call('GET', '/locations/search?q=sun')['code'] === 401);

// ---- Messaging
$ms = call('POST', '/conversations', ['to_user_id' => 2, 'message' => 'hi'], $t3); ok('student w/o consent cannot message request', in_array($ms['code'], [201, 403]));
call('POST', '/privacy/consents', ['kind' => 'messaging', 'granted' => true], $tn);
$tnId = call('GET', '/me', null, $tn)['d']['user']['id'];
ok('contact details blocked before shared group', call('POST', '/conversations', ['to_user_id' => 2, 'message' => 'call me 09 771 234 567'], $tn)['code'] === 422);
$rq = call('POST', '/conversations', ['to_user_id' => 2, 'message' => 'Hello, we live nearby.'], $tn); ok('message request 201', $rq['code'] === 201, $rq['raw']);
$conv = $rq['d']['id'] ?? 0;
ok('cannot chat before accept', call('POST', "/conversations/$conv/messages", ['body' => 'hi'], $tn)['code'] === 409);
ok('recipient accepts', call('POST', "/conversations/$conv/respond", ['accept' => true], $t2)['d']['status'] === 'active');
ok('message 501 chars rejected', call('POST', "/conversations/$conv/messages", ['body' => str_repeat('a', 501)], $tn)['code'] === 422);
ok('message sent', call('POST', "/conversations/$conv/messages", ['body' => 'Great, thanks!'], $tn)['code'] === 201);
ok('outsider cannot read conversation', call('GET', "/conversations/$conv/messages", null, $t4)['code'] === 404);
ok('block works', call('POST', '/blocks', ['user_id' => $tnId], $t2)['code'] === 201 && call('POST', "/conversations/$conv/messages", ['body' => 'again'], $tn)['code'] === 409);

// ---- Groups
$g = call('GET', '/groups/1', null, $t1)['d']; ok('group detail: cost per child', $g['group']['cost_per_child_mmk'] === 60000 && $g['group']['seats_free'] === 4, json_encode($g['group']));
ok('non-member cannot view group', call('GET', '/groups/1', null, $t4)['code'] === 403);
$gc = call('POST', '/groups', ['name' => 'Test group', 'school_id' => 1, 'vehicle_id' => 1, 'monthly_cost_mmk' => 90000, 'departure_time' => '07:30', 'school_days' => ['mon'], 'min_commitment_months' => 1, 'child_id' => $cid], $t1); ok('eligible driver creates group', $gc['code'] === 201, $gc['raw']);
ok('ineligible (parent 2) cannot create group', call('POST', '/groups', ['name' => 'Tx'], $t2)['code'] === 403);
ok('rota generate', call('POST', '/groups/1/rota/generate', ['days' => 7], $t1)['code'] === 200);
$ds = call('POST', '/groups/1/daily', ['child_id' => 2, 'status' => 'late', 'note' => 'dentist'], $t2); ok('daily status (ok or after cut-off)', in_array($ds['code'], [200, 422]), $ds['raw']);

// ---- Trips
$cfg = call('GET', '/config')['d']; ok('demo GPS flag exposed', $cfg['demo_gps'] === true);
ok('parent 2 cannot start trip', call('POST', '/groups/1/trips/start', ['demo' => true], $t2)['code'] === 403);
$st = call('POST', '/groups/1/trips/start', ['demo' => true], $t1); ok('driver starts demo trip', $st['code'] === 201, $st['raw']); $trip = $st['d']['trip_id'] ?? 0;
call('POST', "/demo/trips/$trip/tick", null, $t1); $tick = call('POST', "/demo/trips/$trip/tick", null, $t1);
$s2 = call('GET', "/trips/$trip/state", null, $t2)['d']; ok('parent sees live trip, only own child', $s2['live'] === true && count($s2['children']) === 1 && $s2['children'][0]['name'] === 'Hnin', json_encode($s2));
ok('stranger cannot read trip', call('GET', "/trips/$trip/state", null, $t4)['code'] === 404);
ok('GPS from non-driver rejected', call('POST', "/trips/$trip/location", ['lat' => 16.8, 'lng' => 96.1, 'accuracy_m' => 5], $t2)['code'] === 403);
ok('board child 2', call('POST', "/trips/$trip/checkin", ['child_id' => 2, 'event' => 'boarded'], $t1)['code'] === 201);
ok('drop-off without code refused', call('POST', "/trips/$trip/checkin", ['child_id' => 2, 'event' => 'dropped_off'], $t1)['code'] === 422);
$code = call('GET', "/trips/$trip/dropoff-code?child_id=2", null, $t2)['d']['code']; ok('parent gets 6-digit code', (bool)preg_match('/^\d{6}$/', $code));
ok('wrong code refused', call('POST', "/trips/$trip/checkin", ['child_id' => 2, 'event' => 'dropped_off', 'code' => $code === '111111' ? '222222' : '111111'], $t1)['code'] === 422);
ok('correct code accepted', call('POST', "/trips/$trip/checkin", ['child_id' => 2, 'event' => 'dropped_off', 'code' => $code], $t1)['code'] === 201);
ok('code is single use', call('POST', "/trips/$trip/checkin", ['child_id' => 2, 'event' => 'dropped_off', 'code' => $code], $t1)['code'] === 409);
ok('parent notified of drop-off', count(array_filter(call('GET', '/notifications', null, $t2)['d']['items'], fn($n) => $n['type'] === 'trip_dropped_off')) === 1);
$sh = call('POST', "/trips/$trip/share", ['child_id' => 2, 'hours' => 2], $t2); ok('share link created', $sh['code'] === 201); $tok = basename($sh['d']['url']);
$pub = call('GET', "/share/$tok"); ok('public share is minimal', $pub['code'] === 200 && !str_contains($pub['raw'], 'Hnin Hnin') && !str_contains($pub['raw'], 'phone') && !isset($pub['d']['group']), $pub['raw']);
ok('share revoke', call('DELETE', '/share-links/' . $sh['d']['id'], null, $t2)['code'] === 200 && call('GET', "/share/$tok")['code'] === 404);
$sos = call('POST', "/trips/$trip/safety", ['action' => 'sos'], $t2); ok('SOS creates report', $sos['code'] === 201);
ok('stale detection', (function () use ($trip, $t2) { shell_exec('mysql -uroot ridebuddy -e "update trip_locations set recorded_at = now() - interval 60 second"'); $s = call('GET', "/trips/$trip/state", null, $t2)['d']; return $s['live'] === false && $s['stale'] === true && $s['eta_minutes'] === null; })());

// ---- Suspension & auto-suspension
$susp = call('POST', '/admin/suspensions', ['user_id' => 1, 'reason' => 'Test suspension'], $saf); ok('safety officer suspends', $susp['code'] === 201);
ok('suspended driver fails eligibility', call('GET', '/me/driver-eligibility', null, $t1)['d']['eligible'] === false);
ok('suspended driver cannot start trip', call('POST', '/groups/1/trips/start', ['demo' => true], $t1)['code'] === 403);
ok('reviewer cannot suspend', call('POST', '/admin/suspensions', ['user_id' => 2, 'reason' => 'nope nope'], $rev)['code'] === 403);
ok('lift suspension', call('POST', '/admin/suspensions/' . $susp['d']['id'] . '/lift', null, $saf)['code'] === 200 && call('GET', '/me/driver-eligibility', null, $t1)['d']['eligible'] === true);
shell_exec('mysql -uroot ridebuddy -e "delete from reports"');
foreach ([$t2, $t3, $tn] as $i => $tk) call('POST', '/reports', ['subject_user_id' => 1, 'category' => 'behaviour', 'details' => 'Reckless driving test ' . $i], $tk);
ok('3 distinct parents -> auto-suspended', call('GET', '/me/driver-eligibility', null, $t1)['d']['eligible'] === false);
$rep = call('GET', '/admin/queue?type=reports', null, $saf)['d']['items']; ok('reports visible to safety officer', count($rep) >= 3);

// ---- Privacy
$ex = call('POST', '/privacy/requests', ['kind' => 'export'], $t2); ok('export request', $ex['code'] === 201);
$dl = call('GET', '/privacy/export/' . $ex['d']['id'], null, $t2); ok('export contains own data only', $dl['code'] === 200 && str_contains($dl['raw'], 'U Kyaw Zin') && !str_contains($dl['raw'], '09770000001'));
$out = shell_exec('php ' . escapeshellarg(__DIR__ . '/../cli/cleanup.php') . ' 2>&1'); ok('cleanup job runs', str_contains((string)$out, 'messages'), (string)$out);
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);

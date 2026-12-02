<?php
// Last-seat race test. Needs: fresh DB, server started with PHP_CLI_SERVER_WORKERS=4 (so requests truly run in parallel).
//   php backend/tests/race.php http://localhost:8082/api
declare(strict_types=1);
$BASE = $argv[1] ?? 'http://localhost:8082/api'; $h = '$2y$10$MQIZNe95BDO.lh5rZzG/FuUtGcv/QwGnlUqXm7H4OPJzXkUhSkgt6';
$sql = "UPDATE vehicles SET capacity = 4 WHERE id = 1;
 INSERT INTO users (id,account_type,full_name,phone,phone_verified_at,password_hash,birth_date) VALUES (5,'adult','Race Five','+959770000005',NOW(),'$h','1985-01-01'),(6,'adult','Race Six','+959770000006',NOW(),'$h','1985-01-01');
 INSERT INTO student_profiles (id,full_name,birth_date,school_id,school_proof_status) VALUES (10,'Kid Ten','2015-01-01',1,'approved'),(11,'Kid Eleven','2015-01-01',1,'approved');
 INSERT INTO guardianships (parent_user_id,student_profile_id,proof_method,status) VALUES (5,10,'school_otp','approved'),(6,11,'school_otp','approved');
 INSERT INTO group_members (group_id,parent_user_id,student_profile_id,status) VALUES (1,5,10,'invited'),(1,6,11,'invited');";
file_put_contents('/tmp/race.sql', $sql); shell_exec('mysql -uroot ridebuddy < /tmp/race.sql');
function post(string $path, array $body, string $tok) { global $BASE; $ch = curl_init($BASE . $path); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_HTTPHEADER => ['Content-Type: application/json', "X-Auth-Token: $tok"]]); return $ch; }
function login(string $phone): string { global $BASE; $ch = curl_init("$BASE/auth/login"); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => json_encode(['phone' => $phone, 'password' => 'Demo#2026pass']), CURLOPT_HTTPHEADER => ['Content-Type: application/json']]); return json_decode(curl_exec($ch), true)['data']['token']; }
$a = login('09770000005'); $b = login('09770000006');
$mh = curl_multi_init(); $c1 = post('/groups/1/agreement', ['child_id' => 10, 'agree' => true], $a); $c2 = post('/groups/1/agreement', ['child_id' => 11, 'agree' => true], $b);
curl_multi_add_handle($mh, $c1); curl_multi_add_handle($mh, $c2); do { curl_multi_exec($mh, $run); curl_multi_select($mh); } while ($run);
$codes = [curl_getinfo($c1, CURLINFO_HTTP_CODE), curl_getinfo($c2, CURLINFO_HTTP_CODE)]; sort($codes);
$active = (int)trim((string)shell_exec('mysql -uroot ridebuddy -N -e "select count(*) from group_members where group_id=1 and status=\'active\'"'));
echo 'responses: ' . implode(',', $codes) . " | active children: $active (capacity allows 3)\n";
$ok = $codes === [200, 409] && $active === 3; echo $ok ? "PASS  exactly one family got the last seat\n" : "FAIL\n"; exit($ok ? 0 : 1);

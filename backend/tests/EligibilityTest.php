<?php
// Run: php backend/tests/EligibilityTest.php   (no database needed – tests the pure evaluate())
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
use RideBuddy\Core\Config; use RideBuddy\Services\Eligibility;

Config::set(['env'=>'development','driver'=>['min_age'=>25,'required_layers'=>['phone','identity','selfie','driving_licence','insurance','police']]]);
$now = new DateTimeImmutable('2026-12-02');
$layer = fn($l,$s='approved',$exp='2028-01-01',$b=null) => ['layer'=>$l,'status'=>$s,'expires_at'=>$exp,'confirmed_birth_date'=>$b];
$good = fn() => [
  'user'=>['id'=>1,'account_type'=>'adult','status'=>'active','birth_date'=>'1984-03-12','birth_date_source'=>'id_confirmed','phone_verified_at'=>'x'],
  'layers'=>[$layer('phone'),$layer('identity','approved','2030-01-01','1984-03-12'),$layer('selfie'),$layer('driving_licence'),$layer('insurance'),$layer('police')],
  'guardianships'=>[['status'=>'approved']], 'vehicles'=>[['status'=>'approved']], 'suspensions'=>[],
];
$fails = 0;
function t(string $n, bool $ok): void { global $fails; echo ($ok ? "PASS" : "FAIL") . "  $n\n"; if (!$ok) $fails++; }
$codes = fn($r) => array_column($r['reasons'], 'code');

t('fully eligible driver', Eligibility::evaluate($good(), $now)['eligible'] === true);

$f = $good(); $f['suspensions'] = [['1'=>1]];
t('active suspension blocks', in_array('suspended', $codes(Eligibility::evaluate($f, $now))));

$f = $good(); $f['layers'][1] = $layer('identity','approved','2030-01-01','2003-01-15');
t('under 25 blocked with plain message', in_array('under_min_age', $codes(Eligibility::evaluate($f, $now))));

$f = $good(); $f['layers'][1] = $layer('identity','pending','2030-01-01',null);
t('typed/unconfirmed birthdate never counts', in_array('age_unconfirmed', $codes(Eligibility::evaluate($f, $now))));

$f = $good(); $f['layers'][3] = $layer('driving_licence','approved','2026-06-01');
t('expired licence blocks', in_array('expired_driving_licence', $codes(Eligibility::evaluate($f, $now))));

$f = $good(); $f['layers'][4] = $layer('insurance','invalidated');
t('invalidated insurance blocks', in_array('missing_insurance', $codes(Eligibility::evaluate($f, $now))));

$f = $good(); $f['guardianships'] = [['status'=>'pending']];
t('pending guardianship blocks', in_array('no_guardianship', $codes(Eligibility::evaluate($f, $now))));

$f = $good(); $f['vehicles'] = [['status'=>'invalidated']];
t('invalidated vehicle blocks', in_array('no_vehicle', $codes(Eligibility::evaluate($f, $now))));

$f = $good(); $f['user']['account_type'] = 'student';
t('student account never drives', in_array('not_adult_account', $codes(Eligibility::evaluate($f, $now))));

$f = $good(); $f['user']['status'] = 'suspended';
t('suspended user status blocks', in_array('suspended', $codes(Eligibility::evaluate($f, $now))));

exit($fails ? 1 : 0);

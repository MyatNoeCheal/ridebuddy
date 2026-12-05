<?php
// php backend/tests/UnitTest.php  – pure functions, no DB
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
use RideBuddy\Services\{Totp, Cost, Geo, ContactFilter, Ranking, TripState, Names, Crypto, ChildLogin};
use RideBuddy\Core\{ApiError, Config, Validator};
Config::set(['secret_key' => 'unit-test-key-0123456789abcdef0123456789']);
$f = 0; function t(string $n, bool $ok): void { global $f; echo ($ok ? 'PASS' : 'FAIL') . "  $n\n"; if (!$ok) $f++; }

// RFC 6238 test vector (SHA-1, secret "12345678901234567890", T=59 -> 94287082; we use 6 digits -> 287082)
$b32 = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
t('TOTP RFC6238 vector', Totp::code($b32, 59) === '287082');
t('TOTP window accepts previous step', Totp::verify($b32, Totp::code($b32, 1000), 1030));
t('TOTP rejects far step', !Totp::verify($b32, Totp::code($b32, 1000), 1200));
t('Cost split is per child, rounded up to 100', Cost::perChild(120000, 3) === 40000 && Cost::perChild(100000, 3) === 33400);
t('Seats = capacity - driver - children', Cost::seatsFree(7, 2) === 4 && Cost::seatsFree(3, 5) === 0);
t('Distance band never exact', Geo::band(0.4) === 'under 1 km' && Geo::band(2.4) === 'about 2 km' && Geo::band(9.0) === 'over 5 km' && Geo::band(null) === null);
t('Haversine Yangon ~1km', abs(Geo::km(16.8100, 96.1550, 16.8167, 96.1500) - 0.93) < 0.15);
t('Contact filter catches phone/email/app/link', ContactFilter::containsContact('call 09 771 234 567') && ContactFilter::containsContact('a@b.com') && ContactFilter::containsContact('add me on viber') && ContactFilter::containsContact('http://x.y'));
t('Contact filter allows normal chat', !ContactFilter::containsContact('Pickup at 7:15 near gate 2, see you!'));
t('Ranking: same school beats closer other school', Ranking::score(true, 4.0, 0) > Ranking::score(false, 0.1, 0));
t('Ranking: nearer wins within same school', Ranking::score(true, 0.5, 0) > Ranking::score(true, 3.0, 0));
t('GPS live needs fresh AND accurate', TripState::isLive(5, 10) && !TripState::isLive(60, 10) && !TripState::isLive(5, 200) && !TripState::isLive(null, null));
t('Progress clamps 0..1', TripState::progress(['lat' => 16.8, 'lng' => 96.15], ['lat' => 16.8167, 'lng' => 96.15], ['lat' => 16.8167, 'lng' => 96.15]) === 1.0);
t('Short name hides surname', Names::short('Daw Hnin Si') === 'Daw S.' && Names::first('Maung Maung') === 'Maung');
t('Full name preserves all name parts', Names::full('Daw Hnin Si') === 'Daw Hnin Si');
$childDateError = false;
try {
  $validator = new Validator([]);
  $validator->birthDate('birth_date', 'Enter your child\'s date of birth.');
  $validator->check();
} catch (ApiError $e) {
  $childDateError = ($e->fields['birth_date'] ?? null) === 'Enter your child\'s date of birth.';
}
t('Child birth date validation uses child-specific message', $childDateError);
$phoneValidator = new Validator(['phone' => '09 770 000 001']);
$childPhone = $phoneValidator->phone('phone', true);
$phoneValidator->check();
t('Optional child phone accepts and normalises Myanmar numbers', $childPhone === '+959770000001');
$emptyPhoneValidator = new Validator(['phone' => '']);
$emptyChildPhone = $emptyPhoneValidator->phone('phone', true);
$emptyPhoneValidator->check();
t('Child phone can be omitted', $emptyChildPhone === '');
$childCode = ChildLogin::newCode();
t('Child login code is six digits', (bool)preg_match('/^\d{6}$/', $childCode));
t('Child login code is stored as a keyed hash', ChildLogin::codeHash('012345') === hash_hmac('sha256', 'child-login|012345', 'unit-test-key-0123456789abcdef0123456789'));
t('Child device secret must be 256-bit hex', ChildLogin::validDeviceSecret(str_repeat('a', 64)) && !ChildLogin::validDeviceSecret('short'));
t('Child device secret is stored as a keyed hash', ChildLogin::deviceHash(str_repeat('a', 64)) === hash_hmac('sha256', 'child-device|' . str_repeat('a', 64), 'unit-test-key-0123456789abcdef0123456789'));
$c = Crypto::encrypt('+959770000001'); t('AES-GCM roundtrip + tamper detection', Crypto::decrypt($c) === '+959770000001' && (function () use ($c) { try { Crypto::decrypt(substr($c, 0, -4) . 'AAAA'); return false; } catch (\Throwable) { return true; } })());
t('ID hash normalises formatting', Crypto::idHash('ygn 1a-2345') === Crypto::idHash('YGN1A2345'));
exit($f ? 1 : 0);

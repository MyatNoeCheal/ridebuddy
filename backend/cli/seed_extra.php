<?php
// DEV/DEMO only: school roster (encrypted phones) + tiny sample documents for the admin queue.
//   php backend/cli/seed_extra.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../src/bootstrap.php';
use RideBuddy\Core\{Config, Db};
use RideBuddy\Services\{Crypto, Storage};
Config::load();
if (Config::get('env') !== 'development') { fwrite(STDERR, "Refusing to seed demo data outside development.\n"); exit(1); }

// Roster: student SS-1001 at school 1 -> guardian phone held by the school
foreach ([[1, 'SS-1001', '+959770000001'], [1, 'SS-1002', '+959770000002'], [1, 'SS-2001', '+959770000009']] as [$school, $ref, $phone]) {
  Db::run('INSERT IGNORE INTO school_roster (school_id, student_ref_hash, guardian_phone_enc) VALUES (?,?,?)', [$school, Crypto::idHash("$school|$ref"), Crypto::encrypt($phone)]);
}
// 1x1 PNG used as a stand-in "document"
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$add = function (string $col, int $id) use ($png) {
  $name = bin2hex(random_bytes(20)); file_put_contents(Storage::dir() . '/' . $name, $png);
  Db::run("INSERT INTO verification_documents ($col, storage_name, mime, size_bytes, delete_after) VALUES (?,?,?,?, CURDATE() + INTERVAL 30 DAY)", [$id, $name, 'image/png', strlen($png)]);
};
$v = Db::one("SELECT id FROM verifications WHERE user_id = 4 AND layer = 'identity'");
if ($v && !Db::one('SELECT 1 FROM verification_documents WHERE verification_id = ?', [$v['id']])) $add('verification_id', (int)$v['id']);
$g = Db::one('SELECT id FROM guardianships WHERE parent_user_id = 4 AND student_profile_id = 1');
if ($g && !Db::one('SELECT 1 FROM verification_documents WHERE guardianship_id = ?', [$g['id']])) $add('guardianship_id', (int)$g['id']);
echo "Demo roster + documents seeded.\n";

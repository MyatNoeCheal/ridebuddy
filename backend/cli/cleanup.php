<?php
// Scheduled retention job. Windows Task Scheduler / cron (hourly):  php backend/cli/cleanup.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../src/bootstrap.php';
use RideBuddy\Core\{Config, Db};
use RideBuddy\Services\Storage;
Config::load();
$out = [];
$out['messages'] = Db::run('DELETE FROM messages WHERE delete_after < NOW()');
$out['trip_locations'] = Db::run('DELETE FROM trip_locations WHERE recorded_at < NOW() - INTERVAL ? DAY', [(int)Config::get('retention.trip_locations_days', 14)]);
$out['documents'] = 0;
foreach (Db::all('SELECT id, storage_name FROM verification_documents WHERE deleted_at IS NULL AND delete_after IS NOT NULL AND delete_after <= CURDATE()') as $d) {
  Storage::delete($d['storage_name']); Db::run('UPDATE verification_documents SET deleted_at = NOW() WHERE id = ?', [$d['id']]); $out['documents']++;
}
// verifications past expiry become "expired" (eligibility also checks dates live)
$out['expired_verifications'] = Db::run("UPDATE verifications SET status='expired' WHERE status='approved' AND expires_at IS NOT NULL AND expires_at < CURDATE()");
$out['tokens'] = Db::run('DELETE FROM auth_tokens WHERE expires_at < NOW() - INTERVAL 1 DAY OR revoked_at < NOW() - INTERVAL 1 DAY');
$out['otps'] = Db::run('DELETE FROM otp_codes WHERE expires_at < NOW() - INTERVAL 1 DAY');
$out['child_login_otps'] = Db::run('DELETE FROM connectChildOTP WHERE expires_at <= NOW()');
$out['login_attempts'] = Db::run('DELETE FROM login_attempts WHERE created_at < NOW() - INTERVAL 2 DAY');
$out['share_links'] = Db::run('DELETE FROM trusted_share_links WHERE expires_at < NOW() - INTERVAL 7 DAY');
$out['dropoff_codes'] = Db::run('DELETE FROM dropoff_codes WHERE expires_at < NOW() - INTERVAL 1 DAY');
$out['trips_closed'] = Db::run("UPDATE trips SET status='cancelled', ended_at = NOW() WHERE status='live' AND started_at < NOW() - INTERVAL 6 HOUR");

// Deletion requests past the grace period: anonymise the account, remove personal content.
$out['deleted_accounts'] = 0;
foreach (Db::all("SELECT id, user_id FROM data_requests WHERE kind='deletion' AND status='pending' AND created_at < NOW() - INTERVAL ? DAY", [(int)Config::get('retention.deletion_grace_days', 7)]) as $r) {
  $uid = (int)$r['user_id'];
  Db::tx(function () use ($uid, $r) {
    foreach (Db::all('SELECT d.id, d.storage_name FROM verification_documents d JOIN verifications v ON v.id = d.verification_id WHERE v.user_id = ? AND d.deleted_at IS NULL', [$uid]) as $d) { Storage::delete($d['storage_name']); Db::run('UPDATE verification_documents SET deleted_at = NOW() WHERE id = ?', [$d['id']]); }
    Db::run('DELETE FROM verifications WHERE user_id = ?', [$uid]);
    Db::run('DELETE FROM messages WHERE sender_id = ?', [$uid]);
    Db::run('DELETE FROM notifications WHERE user_id = ?', [$uid]);
    Db::run('DELETE FROM auth_tokens WHERE subject_type = "user" AND subject_id = ?', [$uid]);
    Db::run("UPDATE guardianships SET status='revoked' WHERE parent_user_id = ?", [$uid]);
    Db::run("UPDATE group_members SET status='left' WHERE parent_user_id = ?", [$uid]);
    Db::run("UPDATE users SET full_name='Deleted user', phone=CONCAT('deleted:', id), password_hash='!', birth_date=NULL, home_lat=NULL, home_lng=NULL, presence_opt_in=0, status='deleted', phone_verified_at=NULL WHERE id = ?", [$uid]);
    Db::run("UPDATE data_requests SET status='done', completed_at=NOW() WHERE id = ?", [$r['id']]);
  });
  $out['deleted_accounts']++;
}
echo json_encode($out, JSON_PRETTY_PRINT), "\n";

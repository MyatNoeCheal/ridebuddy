<?php
declare(strict_types=1);
namespace RideBuddy\Controllers;
use RideBuddy\Core\{Db, Http, Validator, ApiError};
use RideBuddy\Services\{Auth, Eligibility, Otp, Guard};

final class MeController {
  /** GET /me */
  public static function show(): void {
    $u = Auth::requireUser();
    $children = [];
    if ($u['account_type'] === 'adult') {
      $children = Db::all("SELECT sp.id, sp.full_name, sp.school_id FROM guardianships g JOIN student_profiles sp ON sp.id = g.student_profile_id
                           WHERE g.parent_user_id = ? AND g.status = 'approved' ORDER BY sp.full_name", [$u['id']]);
    }
    $unread = Db::one('SELECT COUNT(*) c FROM notifications WHERE user_id = ? AND read_at IS NULL', [$u['id']]);
    $elig = Eligibility::driverEligible((int)$u['id']);
    Http::json([
      'user' => Auth::publicUser($u),
      'children' => $children,
      'unread_notifications' => (int)$unread['c'],
      'is_driver' => $elig['eligible'],           // derived live, never stored
    ]);
  }

  /** GET /me/driver-eligibility – tells the UI *why* in plain language. */
  public static function driverEligibility(): void {
    $u = Auth::requireUser();
    Http::json(Eligibility::driverEligible((int)$u['id']));
  }

  /** POST /me/phone/request {phone, password} – invalidates the phone layer immediately; verification restores it. */
  public static function phoneChangeRequest(): void {
    $u = Auth::requireUser(); Guard::notSuspended($u); $in = Http::body(); $v = new Validator($in); $phone = $v->phone(); $v->check();
    if (!password_verify((string)($in['password'] ?? ''), $u['password_hash'])) throw new ApiError(401, 'bad_credentials', 'Your password is not correct.', ['password' => 'Not correct.']);
    if (Db::one('SELECT 1 FROM users WHERE phone = ? AND id <> ?', [$phone, $u['id']])) throw new ApiError(409, 'phone_taken', 'That number is already used by another account.');
    Db::run("UPDATE verifications SET status='invalidated' WHERE user_id = ? AND layer = 'phone'", [$u['id']]);
    Otp::issue($phone, 'phone_change');
    Http::json(['sent' => true]);
  }
  /** POST /me/phone/verify {phone, code} */
  public static function phoneChangeVerify(): void {
    $u = Auth::requireUser(); $in = Http::body(); $v = new Validator($in); $phone = $v->phone(); $code = $v->otp(); $v->check();
    Otp::verify($phone, 'phone_change', $code);
    Db::tx(function () use ($u, $phone) {
      Db::run('UPDATE users SET phone = ?, phone_verified_at = NOW() WHERE id = ?', [$phone, $u['id']]);
      Db::run("INSERT INTO verifications (user_id, layer, status, decided_at, expires_at) VALUES (?, 'phone', 'approved', NOW(), CURDATE() + INTERVAL 1 YEAR)
               ON DUPLICATE KEY UPDATE status='approved', decided_at=NOW(), expires_at=CURDATE() + INTERVAL 1 YEAR", [$u['id']]);
    });
    Http::json(['phone' => $phone]);
  }
}

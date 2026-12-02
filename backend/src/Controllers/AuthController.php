<?php
declare(strict_types=1);
namespace RideBuddy\Controllers;
use RideBuddy\Core\{Db, Http, Validator, ApiError};
use RideBuddy\Services\{Auth, Otp, RateLimiter};

final class AuthController {
  /** POST /auth/register  {account_type, full_name, phone, password, birth_date} */
  public static function register(): void {
    $in = Http::body(); $v = new Validator($in);
    $type = $v->enum('account_type', ['adult', 'student'], 'Choose parent or student.');
    $name = $v->str('full_name', 2, 120, 'Enter your full name.');
    $phone = $v->phone(); $pass = $v->password(); $birth = $v->birthDate();
    if (empty($in['accept_terms'])) $v->fail('accept_terms', 'Please accept the terms to continue.');
    $v->check();

    $age = Auth::ageOn($birth);
    if ($type === 'adult' && $age < 18) throw new ApiError(422, 'validation_failed', 'Parent accounts are for adults aged 18 or over.', ['birth_date' => 'You must be 18 or older.']);
    if ($type === 'student' && ($age < 18 || $age > 20)) {
      throw new ApiError(422, 'validation_failed', 'Student accounts are for adults aged 18–20. If your child is under 18, a parent adds them from the parent account.', ['birth_date' => 'Student accounts are for ages 18–20.']);
    }
    if (Db::one('SELECT id FROM users WHERE phone = ?', [$phone])) {
      throw new ApiError(409, 'phone_taken', 'An account with this phone number already exists. Try logging in.');
    }
    Db::tx(function () use ($type, $name, $phone, $pass, $birth) {
      $uid = Db::insert('INSERT INTO users (account_type, full_name, phone, password_hash, birth_date) VALUES (?,?,?,?,?)', [$type, $name, $phone, password_hash($pass, PASSWORD_DEFAULT), $birth]);
      Db::run("INSERT INTO privacy_consents (user_id, kind, version, granted) VALUES (?, 'terms', ?, 1)", [$uid, \RideBuddy\Controllers\PrivacyController::VERSION]);
      if ($type === 'student') Db::run('INSERT INTO student_profiles (user_id, full_name, birth_date) VALUES (?,?,?)', [$uid, $name, $birth]);
    });
    Otp::issue($phone, 'register');
    Http::json(['phone' => $phone, 'next' => 'verify_otp'], 201);
  }

  /** POST /auth/otp/request {phone, purpose: register|login|reset}. Always answers the same (no account enumeration). */
  public static function requestOtp(): void {
    $in = Http::body(); $v = new Validator($in);
    $phone = $v->phone(); $purpose = $v->enum('purpose', ['register', 'login', 'reset'], 'Unknown request.');
    $v->check();
    $u = Db::one('SELECT id, phone_verified_at FROM users WHERE phone = ? AND status <> "deleted"', [$phone]);
    $ok = $u && ($purpose === 'register' ? $u['phone_verified_at'] === null : $u['phone_verified_at'] !== null);
    if ($ok) Otp::issue($phone, $purpose);
    Http::json(['sent' => true]);
  }

  /** POST /auth/verify-otp {phone, code}  – completes registration, returns a token. */
  public static function verifyRegistration(): void {
    $in = Http::body(); $v = new Validator($in);
    $phone = $v->phone(); $code = $v->otp(); $v->check();
    Otp::verify($phone, 'register', $code);
    $u = Db::one('SELECT * FROM users WHERE phone = ?', [$phone]);
    if (!$u) throw new ApiError(404, 'not_found', 'Account not found.');
    Db::tx(function () use ($u) {
      Db::run('UPDATE users SET phone_verified_at = NOW() WHERE id = ?', [$u['id']]);
      Db::run("INSERT INTO verifications (user_id, layer, status, decided_at, expires_at) VALUES (?, 'phone', 'approved', NOW(), CURDATE() + INTERVAL 1 YEAR)
               ON DUPLICATE KEY UPDATE status='approved', decided_at=NOW(), expires_at=CURDATE() + INTERVAL 1 YEAR", [$u['id']]);
    });
    $u['phone_verified_at'] = date('Y-m-d H:i:s');
    Http::json(['user' => Auth::publicUser($u)] + Auth::issueToken('user', (int)$u['id'], $_SERVER['HTTP_USER_AGENT'] ?? null), 200);
  }

  /** POST /auth/login {phone, password} */
  public static function login(): void {
    $in = Http::body(); $v = new Validator($in);
    $phone = $v->phone(); $pass = (string)($in['password'] ?? '');
    if ($pass === '') $v->fail('password', 'Enter your password.');
    $v->check();
    $ip = Http::ip();
    RateLimiter::assertLoginAllowed($phone, $ip);
    $u = Db::one('SELECT * FROM users WHERE phone = ? AND status <> "deleted"', [$phone]);
    // Always run a hash check so timing does not reveal whether the phone exists.
    $hash = $u['password_hash'] ?? '$2y$10$usesomesillystringforsaltuYQ5RXwmQ8d8kVZ6y6ZyB1m5Zl1uK';
    $good = password_verify($pass, $hash) && $u;
    RateLimiter::recordLogin($phone, $ip, (bool)$good);
    if (!$good) throw new ApiError(401, 'bad_credentials', 'Phone number or password is not correct.');
    if ($u['phone_verified_at'] === null) {
      Otp::issue($phone, 'register');
      throw new ApiError(403, 'phone_not_verified', 'Please verify your phone number. We sent you a new code.', [], ['next' => 'verify_otp']);
    }
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
      Db::run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
    }
    Http::json(['user' => Auth::publicUser($u)] + Auth::issueToken('user', (int)$u['id'], $_SERVER['HTTP_USER_AGENT'] ?? null));
  }

  /** POST /auth/login-otp {phone, code} */
  public static function loginOtp(): void {
    $in = Http::body(); $v = new Validator($in);
    $phone = $v->phone(); $code = $v->otp(); $v->check();
    RateLimiter::assertLoginAllowed($phone, Http::ip());
    try { Otp::verify($phone, 'login', $code); }
    catch (ApiError $e) { RateLimiter::recordLogin($phone, Http::ip(), false); throw $e; }
    $u = Db::one('SELECT * FROM users WHERE phone = ? AND phone_verified_at IS NOT NULL AND status <> "deleted"', [$phone]);
    if (!$u) throw new ApiError(422, 'otp_invalid', 'That code is not correct or has expired. Request a new one.');
    RateLimiter::recordLogin($phone, Http::ip(), true);
    Http::json(['user' => Auth::publicUser($u)] + Auth::issueToken('user', (int)$u['id'], $_SERVER['HTTP_USER_AGENT'] ?? null));
  }

  /** POST /auth/password-reset {phone, code, new_password} – revokes every existing session. */
  public static function resetPassword(): void {
    $in = Http::body(); $v = new Validator($in);
    $phone = $v->phone(); $code = $v->otp(); $pass = $v->password('new_password'); $v->check();
    Otp::verify($phone, 'reset', $code);
    $u = Db::one('SELECT id FROM users WHERE phone = ? AND status <> "deleted"', [$phone]);
    if (!$u) throw new ApiError(422, 'otp_invalid', 'That code is not correct or has expired. Request a new one.');
    Db::run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
    Auth::revokeAll((int)$u['id']);
    Http::json(['reset' => true]);
  }

  /** POST /auth/logout */
  public static function logout(): void { Auth::revokeCurrent(); Http::json(['logged_out' => true]); }
}

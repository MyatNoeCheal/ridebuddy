<?php
declare(strict_types=1);
namespace RideBuddy\Controllers;
use RideBuddy\Core\{Db, Http, Validator, ApiError, Config};
use RideBuddy\Services\{Auth, Otp, RateLimiter, ChildLogin};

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

  /** POST /auth/child-login {code, device_secret} */
  public static function childLogin(): void {
    $in = Http::body(); $v = new Validator($in);
    $code = $v->otp();
    $deviceSecret = (string)($in['device_secret'] ?? '');
    if (!ChildLogin::validDeviceSecret($deviceSecret)) $v->fail('device_secret', 'Could not create a secure device key. Please try again.');
    $v->check();
    $ip = Http::ip();
    $identifier = 'child:' . ChildLogin::codeHash($code);
    RateLimiter::assertLoginAllowed($identifier, $ip);
    $uid = Db::tx(function () use ($code, $deviceSecret) {
      Db::run('DELETE FROM connectChildOTP WHERE expires_at <= NOW()');
      $row = Db::one('SELECT o.ChildID, d.student_profile_id, sp.full_name, sp.birth_date, sp.user_id
                      FROM connectChildOTP o
                      JOIN dependentUsers d ON d.ChildID = o.ChildID
                      JOIN student_profiles sp ON sp.id = d.student_profile_id
                      WHERE o.OTP = ? AND o.used_at IS NULL AND o.expires_at > NOW() FOR UPDATE', [ChildLogin::codeHash($code)]);
      if (!$row) return null;

      $userId = (int)($row['user_id'] ?? 0);
      if ($userId) {
        $user = Db::one('SELECT account_type, status FROM users WHERE id = ?', [$userId]);
        if (!$user || $user['account_type'] !== 'student' || $user['status'] !== 'active') {
          throw new ApiError(403, 'child_login_unavailable', 'This child account is not available for login.');
        }
      } else {
        $userId = Db::insert("INSERT INTO users (account_type, full_name, phone, password_hash, birth_date) VALUES ('student', ?, NULL, ?, ?)",
          [$row['full_name'], password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $row['birth_date']]);
        if (Db::run('UPDATE student_profiles SET user_id = ? WHERE id = ? AND user_id IS NULL', [$userId, $row['student_profile_id']]) !== 1) {
          throw new ApiError(409, 'child_account_conflict', 'This child account changed while logging in. Please try again.');
        }
      }

      $deviceHash = ChildLogin::deviceHash($deviceSecret);
      Db::run('UPDATE connectChildOTP SET deviceHash = ?, used_at = NOW() WHERE ChildID = ?', [$deviceHash, $row['ChildID']]);
      Db::run('UPDATE dependentUsers SET deviceHash = ? WHERE ChildID = ?', [$deviceHash, $row['ChildID']]);
      return $userId;
    });
    RateLimiter::recordLogin($identifier, $ip, $uid !== null);
    if ($uid === null) throw new ApiError(401, 'otp_invalid', 'That code is not correct, has expired, or has already been used.');
    $user = Db::one('SELECT * FROM users WHERE id = ?', [$uid]);
    Http::json(['user' => Auth::publicUser($user)] + Auth::issueToken('user', (int)$uid, $_SERVER['HTTP_USER_AGENT'] ?? null));
  }

  /** POST /auth/child-device {device_secret} */
  public static function childDevice(): void {
    $in = Http::body(); $v = new Validator($in);
    $deviceSecret = (string)($in['device_secret'] ?? '');
    if (!ChildLogin::validDeviceSecret($deviceSecret)) $v->fail('device_secret', 'Could not read the saved device key.');
    $v->check();
    $ip = Http::ip();
    $deviceHash = ChildLogin::deviceHash($deviceSecret);
    $identifier = 'child-device:' . $deviceHash;
    RateLimiter::assertLoginAllowed($identifier, $ip);
    $user = Db::one("SELECT u.* FROM dependentUsers d
                     JOIN student_profiles sp ON sp.id = d.student_profile_id
                     JOIN users u ON u.id = sp.user_id
                     WHERE d.deviceHash = ? AND d.deviceHash <> '' AND u.account_type = 'student' AND u.status = 'active'", [$deviceHash]);
    RateLimiter::recordLogin($identifier, $ip, (bool)$user);
    if (!$user) throw new ApiError(401, 'device_not_connected', 'This device is not connected to a child account. Use a login code from a parent.');
    Http::json(['user' => Auth::publicUser($user)] + Auth::issueToken('user', (int)$user['id'], $_SERVER['HTTP_USER_AGENT'] ?? null));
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

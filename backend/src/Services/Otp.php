<?php
declare(strict_types=1);
namespace RideBuddy\Services;
use RideBuddy\Core\{Db, Config, ApiError};

final class Otp {
  private static function hash(string $phone, string $purpose, string $code): string {
    return hash_hmac('sha256', "$phone|$purpose|$code", (string)Config::get('secret_key'));
  }

  public static function issue(string $phone, string $purpose): void {
    $max = (int)Config::get('otp.max_sends_per_hour', 5);
    $n = Db::one('SELECT COUNT(*) c FROM otp_codes WHERE phone = ? AND created_at > (NOW() - INTERVAL 1 HOUR)', [$phone]);
    if ((int)$n['c'] >= $max) throw new ApiError(429, 'otp_rate_limited', 'Too many codes requested. Please try again in an hour.');

    $demo = Config::get('sms.driver') === 'demo';
    $code = $demo ? (string)Config::get('demo_otp', '123456') : str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $ttl = (int)Config::get('otp.ttl_seconds', 300);

    Db::run('UPDATE otp_codes SET used_at = NOW() WHERE phone = ? AND purpose = ? AND used_at IS NULL', [$phone, $purpose]); // invalidate older
    Db::run('INSERT INTO otp_codes (phone, purpose, code_hash, max_attempts, expires_at) VALUES (?,?,?,?, NOW() + INTERVAL ? SECOND)',
      [$phone, $purpose, self::hash($phone, $purpose, $code), (int)Config::get('otp.max_attempts', 5), $ttl]);
    Sms::provider()->send($phone, "Your RideBuddy code is $code. It expires in " . intdiv($ttl, 60) . ' minutes.');
  }

  /** Consumes the OTP on success (single use). Locks the row to stop parallel guessing. */
  public static function verify(string $phone, string $purpose, string $code): void {
    $fail = fn() => new ApiError(422, 'otp_invalid', 'That code is not correct or has expired. Request a new one.');
    Db::tx(function () use ($phone, $purpose, $code, $fail) {
      $row = Db::one('SELECT * FROM otp_codes WHERE phone = ? AND purpose = ? AND used_at IS NULL ORDER BY id DESC LIMIT 1 FOR UPDATE', [$phone, $purpose]);
      if (!$row || strtotime($row['expires_at']) < time()) throw $fail();
      if ((int)$row['attempts'] >= (int)$row['max_attempts']) {
        throw new ApiError(429, 'otp_locked', 'Too many wrong codes. Request a new code.');
      }
      Db::run('UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ?', [$row['id']]);
      if (!hash_equals($row['code_hash'], self::hash($phone, $purpose, $code))) {
        Db::pdo()->commit(); Db::pdo()->beginTransaction();   // persist the attempt counter before failing
        throw $fail();
      }
      Db::run('UPDATE otp_codes SET used_at = NOW() WHERE id = ?', [$row['id']]);
    });
  }
}

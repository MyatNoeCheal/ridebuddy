<?php
declare(strict_types=1);
namespace RideBuddy\Services;
use RideBuddy\Core\{Db, Config, ApiError};

final class RateLimiter {
  public static function hash(string $v): string { return hash_hmac('sha256', strtolower($v), (string)Config::get('secret_key')); }

  /** Throws 429 if too many failed logins for this phone OR this IP in the window. */
  public static function assertLoginAllowed(string $phone, string $ip): void {
    $max = (int)Config::get('login.max_failures', 5);
    $win = (int)Config::get('login.window_minutes', 15);
    foreach (['identifier_hash' => self::hash($phone), 'ip_hash' => self::hash($ip)] as $col => $h) {
      $n = Db::one("SELECT COUNT(*) c FROM login_attempts WHERE $col = ? AND success = 0 AND created_at > (NOW() - INTERVAL $win MINUTE)", [$h]);
      if ((int)$n['c'] >= $max * ($col === 'ip_hash' ? 4 : 1)) {
        throw new ApiError(429, 'too_many_attempts', "Too many attempts. Please wait $win minutes and try again.");
      }
    }
  }
  public static function recordLogin(string $phone, string $ip, bool $ok): void {
    Db::run('INSERT INTO login_attempts (identifier_hash, ip_hash, success) VALUES (?,?,?)',
      [self::hash($phone), self::hash($ip), $ok ? 1 : 0]);
    if ($ok) Db::run('DELETE FROM login_attempts WHERE identifier_hash = ? AND success = 0', [self::hash($phone)]);
  }
}

<?php
declare(strict_types=1);
namespace RideBuddy\Core;

final class Config {
  private static array $c = [];

  public static function load(): void {
    $path = getenv('RIDEBUDDY_CONFIG') ?: dirname(__DIR__, 4) . '/../ridebuddy-private/config.php';
    if (!is_file($path)) { throw new \RuntimeException('Config file missing'); }
    self::$c = require $path;
    self::guard();
  }

  /** Make accidental DEMO / simulator exposure in production impossible. */
  private static function guard(): void {
    $env = self::$c['env'] ?? 'production';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $local = (bool)preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/', $host);
    $demoSms = (self::$c['sms']['driver'] ?? '') === 'demo';
    $demoGps = !empty(self::$c['demo_gps']);
    if (($demoSms || $demoGps) && ($env !== 'development' || (PHP_SAPI !== 'cli' && !$local))) {
      throw new \RuntimeException('Demo mode is not allowed in this environment');
    }
    if ($env === 'production') {
      $key = (string)(self::$c['secret_key'] ?? '');
      if (strlen($key) < 32 || str_contains($key, 'CHANGE_ME')) {
        throw new \RuntimeException('Weak secret_key in production');
      }
      if (PHP_SAPI !== 'cli' && empty($_SERVER['HTTPS'])) {
        throw new \RuntimeException('HTTPS required in production');
      }
    }
  }

  public static function get(string $dotted, mixed $default = null): mixed {
    $v = self::$c;
    foreach (explode('.', $dotted) as $k) {
      if (!is_array($v) || !array_key_exists($k, $v)) return $default;
      $v = $v[$k];
    }
    return $v;
  }
  public static function set(array $c): void { self::$c = $c; }   // used by tests
}

<?php
declare(strict_types=1);
namespace RideBuddy\Services;
use RideBuddy\Core\Config;

final class ChildLogin {
  public static function newCode(): string {
    return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
  }

  public static function codeHash(string $code): string {
    return hash_hmac('sha256', 'child-login|' . $code, (string)Config::get('secret_key'));
  }

  public static function deviceHash(string $secret): string {
    return hash_hmac('sha256', 'child-device|' . strtolower($secret), (string)Config::get('secret_key'));
  }

  public static function validDeviceSecret(string $secret): bool {
    return (bool)preg_match('/^[a-f0-9]{64}$/i', $secret);
  }
}

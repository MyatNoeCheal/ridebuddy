<?php
declare(strict_types=1);
namespace RideBuddy\Services;
use RideBuddy\Core\Config;

/** Small helpers: keyed hashes for identifiers, AES-256-GCM for the few values we must be able to read back. */
final class Crypto {
  private static function key(): string { return hash('sha256', 'enc|' . Config::get('secret_key'), true); }
  public static function normalize(string $v): string { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $v)); }
  public static function idHash(string $v): string { return hash_hmac('sha256', self::normalize($v), (string)Config::get('secret_key')); }
  public static function encrypt(string $plain): string {
    $iv = random_bytes(12);
    $ct = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $ct);
  }
  public static function decrypt(string $b64): string {
    $raw = base64_decode($b64, true);
    if ($raw === false || strlen($raw) < 29) throw new \RuntimeException('bad ciphertext');
    $pt = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    if ($pt === false) throw new \RuntimeException('decrypt failed');
    return $pt;
  }
  public static function randomToken(): string { return bin2hex(random_bytes(32)); }
}

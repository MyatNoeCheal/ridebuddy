<?php
declare(strict_types=1);
namespace RideBuddy\Services;

/** RFC 6238 TOTP (SHA-1, 6 digits, 30s) – compatible with Google Authenticator / Authy. */
final class Totp {
  private const ALPHA = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  public static function newSecret(): string {
    $b = random_bytes(20); $out = ''; $bits = '';
    foreach (str_split($b) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    foreach (str_split($bits, 5) as $chunk) $out .= self::ALPHA[bindec(str_pad($chunk, 5, '0'))];
    return $out;
  }
  public static function decode(string $b32): string {
    $bits = ''; foreach (str_split(strtoupper($b32)) as $c) { $p = strpos(self::ALPHA, $c); if ($p === false) continue; $bits .= str_pad(decbin($p), 5, '0', STR_PAD_LEFT); }
    $out = ''; foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
    return $out;
  }
  public static function code(string $b32, ?int $time = null): string {
    $ctr = intdiv($time ?? time(), 30);
    $h = hash_hmac('sha1', pack('N2', 0, $ctr), self::decode($b32), true);
    $o = ord($h[19]) & 15;
    $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
  }
  public static function verify(string $b32, string $code, ?int $time = null): bool {
    $t = $time ?? time();
    foreach ([-30, 0, 30] as $d) if (hash_equals(self::code($b32, $t + $d), $code)) return true;
    return false;
  }
  public static function uri(string $issuer, string $account, string $secret): string {
    return 'otpauth://totp/' . rawurlencode("$issuer:$account") . "?secret=$secret&issuer=" . rawurlencode($issuer);
  }
}

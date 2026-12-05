<?php
declare(strict_types=1);
namespace RideBuddy\Services;

final class Names {
  public static function full(string $full): string { return trim($full); }
  /** "Daw Hnin Si" -> "Daw S." for explicitly privacy-preserving contexts. */
  public static function short(string $full): string {
    $p = preg_split('/\s+/', trim($full)) ?: [$full];
    if (count($p) < 2) return $p[0];
    return $p[0] . ' ' . mb_substr($p[count($p) - 1], 0, 1) . '.';
  }
  public static function first(string $full): string { return preg_split('/\s+/', trim($full))[0] ?? $full; }
}

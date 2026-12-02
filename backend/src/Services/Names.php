<?php
declare(strict_types=1);
namespace RideBuddy\Services;

final class Names {
  /** "Daw Hnin Si" -> "Daw S." style: first token + last initial. Other families never see full names. */
  public static function short(string $full): string {
    $p = preg_split('/\s+/', trim($full)) ?: [$full];
    if (count($p) < 2) return $p[0];
    return $p[0] . ' ' . mb_substr($p[count($p) - 1], 0, 1) . '.';
  }
  public static function first(string $full): string { return preg_split('/\s+/', trim($full))[0] ?? $full; }
}

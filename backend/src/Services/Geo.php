<?php
declare(strict_types=1);
namespace RideBuddy\Services;

final class Geo {
  public static function km(float $la1, float $lo1, float $la2, float $lo2): float {
    $r = 6371.0; $dLa = deg2rad($la2 - $la1); $dLo = deg2rad($lo2 - $lo1);
    $a = sin($dLa / 2) ** 2 + cos(deg2rad($la1)) * cos(deg2rad($la2)) * sin($dLo / 2) ** 2;
    return 2 * $r * asin(min(1, sqrt($a)));
  }
  /** Never show exact distance to other families – only a coarse band. */
  public static function band(?float $km): ?string {
    if ($km === null) return null;
    if ($km < 1) return 'under 1 km';
    if ($km <= 5) return 'about ' . (int)round($km) . ' km';
    return 'over 5 km';
  }
}

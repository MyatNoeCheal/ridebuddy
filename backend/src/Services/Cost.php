<?php
declare(strict_types=1);
namespace RideBuddy\Services;

final class Cost {
  /** Monthly cost is split equally per CHILD (not per family). Rounded up to the nearest 100 kyat. */
  public static function perChild(int $totalMmk, int $children): int {
    if ($children < 1) return $totalMmk;
    return (int)(ceil($totalMmk / $children / 100) * 100);
  }
  /** Seats for children = capacity minus the driver. Computed server-side only. */
  public static function seatsFree(int $capacity, int $activeChildren): int { return max(0, $capacity - 1 - $activeChildren); }
}

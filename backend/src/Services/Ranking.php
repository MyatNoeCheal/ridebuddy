<?php
declare(strict_types=1);
namespace RideBuddy\Services;

final class Ranking {
  /** Same school first, then proximity, then compatible start times. */
  public static function score(bool $sameSchool, ?float $km, float $timeDiffMin): float {
    return ($sameSchool ? 1000 : 0) + ($km === null ? 0 : max(0, 100 - $km * 10)) + max(0, 20 - $timeDiffMin / 5);
  }
}

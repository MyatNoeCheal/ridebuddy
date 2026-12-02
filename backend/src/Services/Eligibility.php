<?php
declare(strict_types=1);
namespace RideBuddy\Services;
use RideBuddy\Core\{Db, Config};

/**
 * SINGLE source of truth for "can this person drive?".
 * Reuse from: become driver, create group, volunteer for rota, start trip.
 * Never reads a stored can_drive flag – everything is recomputed from current rows.
 */
final class Eligibility {
  public static function driverEligible(int $userId, ?\DateTimeImmutable $now = null): array {
    return self::evaluate(self::loadFacts($userId, $now), $now ?? new \DateTimeImmutable());
  }

  public static function loadFacts(int $userId, ?\DateTimeImmutable $now = null): array {
    $u = Db::one('SELECT id, account_type, status, birth_date, birth_date_source, phone_verified_at FROM users WHERE id = ?', [$userId]);
    return [
      'user' => $u,
      'layers' => Db::all('SELECT layer, status, expires_at, confirmed_birth_date FROM verifications WHERE user_id = ?', [$userId]),
      'guardianships' => Db::all("SELECT status FROM guardianships WHERE parent_user_id = ?", [$userId]),
      'vehicles' => Db::all('SELECT status FROM vehicles WHERE owner_user_id = ?', [$userId]),
      'suspensions' => Db::all('SELECT 1 FROM suspensions WHERE user_id = ? AND lifted_at IS NULL AND (ends_at IS NULL OR ends_at > NOW())', [$userId]),
    ];
  }

  /** Pure function (no DB) so it is unit-testable. Returns every unmet condition with a plain-language message. */
  public static function evaluate(array $f, \DateTimeImmutable $now): array {
    $r = [];                                           // reasons
    $u = $f['user'] ?? null;
    if (!$u) return ['eligible' => false, 'reasons' => [['code' => 'no_user', 'message' => 'Account not found.']]];

    if ($u['status'] !== 'active' || !empty($f['suspensions'])) {
      $r[] = ['code' => 'suspended', 'message' => 'This account is suspended, so driving is switched off.'];
    }
    if ($u['account_type'] !== 'adult') {
      $r[] = ['code' => 'not_adult_account', 'message' => 'Only parent accounts can drive.'];
    }

    $layers = [];
    foreach ($f['layers'] as $l) $layers[$l['layer']] = $l;
    $today = $now->format('Y-m-d');
    foreach ((array)Config::get('driver.required_layers', []) as $layer) {
      $l = $layers[$layer] ?? null;
      $label = str_replace('_', ' ', $layer);
      if (!$l || $l['status'] !== 'approved') {
        $r[] = ['code' => "missing_$layer", 'message' => "Your $label verification is not approved yet."];
      } elseif ($l['expires_at'] !== null && $l['expires_at'] < $today) {
        $r[] = ['code' => "expired_$layer", 'message' => "Your $label verification has expired. Please renew it."];
      }
    }

    // Age: ONLY from an ID-confirmed birthdate – typed dates are never enough.
    $birth = $layers['identity']['confirmed_birth_date'] ?? null;
    if ($birth === null || ($layers['identity']['status'] ?? '') !== 'approved') {
      $r[] = ['code' => 'age_unconfirmed', 'message' => 'We need to confirm your date of birth from your ID before you can drive.'];
    } else {
      $min = (int)Config::get('driver.min_age', 25);
      if ((new \DateTimeImmutable($birth))->diff($now)->y < $min) {
        $r[] = ['code' => 'under_min_age', 'message' => "Drivers must be $min or older."];
      }
    }

    $approvedGuardian = array_filter($f['guardianships'], fn($g) => $g['status'] === 'approved');
    if (!$approvedGuardian) {
      $r[] = ['code' => 'no_guardianship', 'message' => 'Link an approved child to your account first.'];
    }
    $approvedVehicle = array_filter($f['vehicles'], fn($v) => $v['status'] === 'approved');
    if (!$approvedVehicle) {
      $r[] = ['code' => 'no_vehicle', 'message' => 'Add a vehicle and get it approved.'];
    }
    return ['eligible' => !$r, 'reasons' => $r];
  }

  /** Guard helper for controllers: throws 403 with the plain-language reasons. */
  public static function require(int $userId): void {
    $res = self::driverEligible($userId);
    if (!$res['eligible']) {
      throw new \RideBuddy\Core\ApiError(403, 'driver_not_eligible', $res['reasons'][0]['message'], [], ['reasons' => $res['reasons']]);
    }
  }
}

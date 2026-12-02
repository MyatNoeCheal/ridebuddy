<?php
declare(strict_types=1);
namespace RideBuddy\Services;
use RideBuddy\Core\{Db, ApiError, Config};

/** Backend authorization helpers – every controller calls these; nothing is trusted from the client. */
final class Guard {
  public static function isSuspended(int $userId): bool {
    $u = Db::one('SELECT status FROM users WHERE id = ?', [$userId]);
    if (!$u || $u['status'] !== 'active') return true;
    return (bool)Db::one('SELECT 1 FROM suspensions WHERE user_id = ? AND lifted_at IS NULL AND (ends_at IS NULL OR ends_at > NOW())', [$userId]);
  }
  public static function notSuspended(array $u): void {
    if (self::isSuspended((int)$u['id'])) throw new ApiError(403, 'suspended', 'This account is suspended. Contact RideBuddy support if you think this is a mistake.');
  }
  public static function age(array $u): int { return $u['birth_date'] ? Auth::ageOn($u['birth_date']) : 0; }
  /** Adults only (messaging, search, presence). Minors never pass. */
  public static function adult(array $u): void {
    self::notSuspended($u);
    if (self::age($u) < 18) throw new ApiError(403, 'adults_only', 'This feature is only available to adults.');
  }
  public static function parent(array $u): void {
    self::adult($u);
    if ($u['account_type'] !== 'adult') throw new ApiError(403, 'parents_only', 'This feature is for parent accounts.');
  }
  public static function consent(int $userId, string $kind): void {
    $c = Db::one('SELECT granted FROM privacy_consents WHERE user_id = ? AND kind = ? AND student_profile_id IS NULL ORDER BY id DESC LIMIT 1', [$userId, $kind]);
    if (!$c || !(int)$c['granted']) {
      $why = ['messaging' => 'Turn on messaging in Privacy to message other parents.', 'location' => 'Turn on location sharing in Privacy to use this.', 'child_data' => 'Please agree to how we handle your child\'s data first.', 'terms' => 'Please accept the terms first.'][$kind] ?? 'Consent is needed first.';
      throw new ApiError(403, 'consent_required', $why, [], ['kind' => $kind]);
    }
  }
  /** Returns the approved child row if $userId is an approved guardian of it. */
  public static function guardianOf(int $userId, int $childId): array {
    $c = Db::one("SELECT sp.* FROM student_profiles sp JOIN guardianships g ON g.student_profile_id = sp.id
                  WHERE sp.id = ? AND g.parent_user_id = ? AND g.status = 'approved'
                    AND (g.proof_method <> 'adult_student_link' OR g.student_visibility = 1)", [$childId, $userId]);
    if (!$c) throw new ApiError(403, 'not_guardian', 'You are not an approved guardian of this child.');
    return $c;
  }
  public static function staff(array $roles): array { return Auth::requireStaff($roles); }
  public static function blocked(int $a, int $b): bool {
    return (bool)Db::one('SELECT 1 FROM blocks WHERE (blocker_id = ? AND blocked_id = ?) OR (blocker_id = ? AND blocked_id = ?)', [$a, $b, $b, $a]);
  }
  public static function id(string $key): int {
    $v = $_GET[$key] ?? null; return ctype_digit((string)$v) ? (int)$v : 0;
  }
}

<?php
declare(strict_types=1);
namespace RideBuddy\Services;
use RideBuddy\Core\{Db, Config};

final class TripAccess {
  /** Driver, an active-member parent, or a student whose own profile is in the group. */
  public static function participates(int $userId, int $tripId): bool {
    return (bool)Db::one("SELECT 1 FROM trips t WHERE t.id = ? AND (t.driver_user_id = ?
        OR EXISTS (SELECT 1 FROM group_members m WHERE m.group_id = t.group_id AND m.status='active' AND (m.parent_user_id = ?
             OR m.student_profile_id IN (SELECT id FROM student_profiles WHERE user_id = ?))))", [$tripId, $userId, $userId, $userId]);
  }
  /** Users who should hear about a child: approved guardians (adult-student links only if the student shares) + the child's own account. */
  public static function guardians(int $childId): array {
    $ids = array_column(Db::all("SELECT parent_user_id id FROM guardianships WHERE student_profile_id = ? AND status='approved' AND (proof_method <> 'adult_student_link' OR student_visibility = 1)", [$childId]), 'id');
    return array_map('intval', $ids);
  }
  public static function hashCode(int $tripId, int $childId, string $code): string {
    return hash_hmac('sha256', "dropoff|$tripId|$childId|$code", (string)Config::get('secret_key'));
  }
}

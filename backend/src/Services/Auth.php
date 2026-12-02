<?php
declare(strict_types=1);
namespace RideBuddy\Services;
use RideBuddy\Core\{Db, Config, Http, ApiError};

final class Auth {
  public static function ageOn(string $birth, ?\DateTimeImmutable $now = null): int {
    return (new \DateTimeImmutable($birth))->diff($now ?? new \DateTimeImmutable('today'))->y;
  }

  /** Create a new random token; only its SHA-256 is stored. */
  public static function issueToken(string $type, int $subjectId, ?string $device = null): array {
    $raw = bin2hex(random_bytes(32));
    $days = (int)Config::get('token_ttl_days', 14);
    Db::run('INSERT INTO auth_tokens (token_hash, subject_type, subject_id, device_label, ip_hash, expires_at) VALUES (?,?,?,?,?, NOW() + INTERVAL ? DAY)',
      [hash('sha256', $raw), $type, $subjectId, $device ? mb_substr($device, 0, 120) : null, RateLimiter::hash(Http::ip()), $days]);
    return ['token' => $raw, 'expires_in_days' => $days];
  }

  /** Resolve the current user from X-Auth-Token or throw 401. Never trusts client-sent role data. */
  public static function requireUser(): array {
    $t = Http::token();
    if (!$t) throw new ApiError(401, 'unauthenticated', 'Please log in to continue.');
    $u = Db::one("SELECT u.* FROM auth_tokens t JOIN users u ON u.id = t.subject_id
                  WHERE t.token_hash = ? AND t.subject_type = 'user' AND t.revoked_at IS NULL AND t.expires_at > NOW()", [hash('sha256', $t)]);
    if (!$u || $u['status'] === 'deleted') throw new ApiError(401, 'session_expired', 'Your session has ended. Please log in again.');
    return $u;
  }

  /** Staff session. $roles = allowed roles; super_admin is always allowed. Enforced here, not in React. */
  public static function requireStaff(array $roles = []): array {
    $t = Http::token();
    if (!$t) throw new ApiError(401, 'unauthenticated', 'Please log in to continue.');
    $s = Db::one("SELECT s.* FROM auth_tokens t JOIN staff s ON s.id = t.subject_id
                  WHERE t.token_hash = ? AND t.subject_type = 'staff' AND t.revoked_at IS NULL AND t.expires_at > NOW() AND s.active = 1", [hash('sha256', $t)]);
    if (!$s) throw new ApiError(401, 'session_expired', 'Your session has ended. Please log in again.');
    if ($roles && $s['role'] !== 'super_admin' && !in_array($s['role'], $roles, true)) {
      throw new ApiError(403, 'forbidden', 'Your role cannot do this.');
    }
    return $s;
  }

  public static function revokeCurrent(): void {
    $t = Http::token();
    if ($t) Db::run('UPDATE auth_tokens SET revoked_at = NOW() WHERE token_hash = ?', [hash('sha256', $t)]);
  }
  public static function revokeAll(int $userId): void {
    Db::run("UPDATE auth_tokens SET revoked_at = NOW() WHERE subject_type='user' AND subject_id = ? AND revoked_at IS NULL", [$userId]);
  }

  /** Public-safe view of a user (never includes hash or home coordinates). */
  public static function publicUser(array $u): array {
    $age = $u['birth_date'] ? self::ageOn($u['birth_date']) : null;
    return [
      'id' => (int)$u['id'], 'account_type' => $u['account_type'], 'full_name' => $u['full_name'],
      'phone_verified' => $u['phone_verified_at'] !== null, 'is_adult' => $age !== null && $age >= 18,
      'status' => $u['status'], 'locale' => $u['locale'],
    ];
  }
}

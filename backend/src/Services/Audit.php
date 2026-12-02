<?php
declare(strict_types=1);
namespace RideBuddy\Services;
use RideBuddy\Core\{Db, Http};

final class Audit {
  public static function log(int $staffId, string $action, string $targetType, int $targetId, array $detail = []): void {
    Db::run('INSERT INTO audit_log (staff_id, action, target_type, target_id, detail, ip_hash) VALUES (?,?,?,?,?,?)',
      [$staffId, $action, $targetType, $targetId, json_encode($detail, JSON_UNESCAPED_UNICODE), RateLimiter::hash(Http::ip())]);
  }
  public static function docAccess(int $staffId, ?int $docId, ?int $convId, string $purpose): void {
    Db::run('INSERT INTO document_access_log (staff_id, document_id, conversation_id, purpose, ip_hash) VALUES (?,?,?,?,?)',
      [$staffId, $docId, $convId, mb_substr($purpose, 0, 120), RateLimiter::hash(Http::ip())]);
  }
}

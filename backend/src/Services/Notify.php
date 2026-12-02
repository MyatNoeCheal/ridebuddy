<?php
declare(strict_types=1);
namespace RideBuddy\Services;
use RideBuddy\Core\Db;

final class Notify {
  public static function send(int $userId, string $type, string $message, ?string $link = null): void {
    Db::run('INSERT INTO notifications (user_id, type, message, link) VALUES (?,?,?,?)', [$userId, $type, mb_substr($message, 0, 255), $link]);
  }
  public static function many(array $userIds, string $type, string $message, ?string $link = null): void {
    foreach (array_unique($userIds) as $id) self::send((int)$id, $type, $message, $link);
  }
}

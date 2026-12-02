<?php
declare(strict_types=1);
namespace RideBuddy\Controllers;
use RideBuddy\Core\{Db, Http};
use RideBuddy\Services\Auth;

final class NotificationController {
  public static function index(): void {
    $u = Auth::requireUser();
    $unread = (int)Db::one('SELECT COUNT(*) c FROM notifications WHERE user_id = ? AND read_at IS NULL', [$u['id']])['c'];
    Http::json(['unread' => $unread, 'items' => Db::all('SELECT id, type, message, link, created_at, read_at IS NOT NULL AS is_read FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 30', [$u['id']])]);
  }
  public static function unread(): void {
    $u = Auth::requireUser();
    Http::json(['unread' => (int)Db::one('SELECT COUNT(*) c FROM notifications WHERE user_id = ? AND read_at IS NULL', [$u['id']])['c']]);
  }
  public static function read(array $p): void {
    $u = Auth::requireUser();
    Db::run('UPDATE notifications SET read_at = NOW() WHERE id = ? AND user_id = ? AND read_at IS NULL', [(int)$p['id'], $u['id']]);
    Http::json(['read' => true]);
  }
  public static function readAll(): void {
    $u = Auth::requireUser();
    Db::run('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL', [$u['id']]);
    Http::json(['read' => true]);
  }
}

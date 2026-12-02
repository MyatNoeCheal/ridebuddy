<?php
declare(strict_types=1);
namespace RideBuddy\Controllers;
use RideBuddy\Core\{Db, Http, ApiError, Config};
use RideBuddy\Services\{Auth, Guard, Names, Notify, ContactFilter};

final class MessageController {
  private static function conv(int $id, int $me): array {
    $c = Db::one('SELECT * FROM conversations WHERE id = ? AND (user_a_id = ? OR user_b_id = ?)', [$id, $me, $me]);
    if (!$c) throw new ApiError(404, 'not_found', 'Conversation not found.');
    return $c;
  }
  private static function other(array $c, int $me): int { return (int)($c['user_a_id'] == $me ? $c['user_b_id'] : $c['user_a_id']); }
  private static function sharesActiveGroup(int $a, int $b): bool {
    return (bool)Db::one("SELECT 1 FROM group_members x JOIN group_members y ON y.group_id = x.group_id JOIN ride_groups g ON g.id = x.group_id
                          WHERE x.parent_user_id = ? AND y.parent_user_id = ? AND x.status='active' AND y.status='active' AND g.status='active' LIMIT 1", [$a, $b]);
  }
  private static function checkBody(string $body, int $a, int $b): string {
    $body = trim($body);
    if ($body === '' || mb_strlen($body) > 500) throw new ApiError(422, 'validation_failed', 'Messages must be 1–500 characters.', ['body' => '1–500 characters.']);
    if (ContactFilter::containsContact($body) && !self::sharesActiveGroup($a, $b))
      throw new ApiError(422, 'contact_blocked', 'For safety, phone numbers and contact details can be shared once you are in the same active group.', ['body' => 'Remove contact details.']);
    return $body;
  }
  private static function sendOk(int $me): void {
    if ((int)Db::one('SELECT COUNT(*) c FROM messages WHERE sender_id = ? AND created_at > NOW() - INTERVAL 60 SECOND', [$me])['c'] >= 10)
      throw new ApiError(429, 'slow_down', 'You are sending messages too fast. Please wait a moment.');
  }
  private static function store(int $cid, int $me, string $body): int {
    return Db::insert('INSERT INTO messages (conversation_id, sender_id, body, delete_after) VALUES (?,?,?, NOW() + INTERVAL ? DAY)', [$cid, $me, $body, (int)Config::get('retention.messages_days', 30)]);
  }

  /** GET /conversations */
  public static function index(): void {
    $u = Auth::requireUser(); Guard::adult($u); $me = (int)$u['id'];
    $rows = Db::all("SELECT c.id, c.status, c.requested_by_id, IF(c.user_a_id = ?, c.user_b_id, c.user_a_id) other_id FROM conversations c WHERE (c.user_a_id = ? OR c.user_b_id = ?) AND c.status IN ('request','active') ORDER BY c.id DESC", [$me, $me, $me]);
    foreach ($rows as &$r) {
      $o = Db::one('SELECT full_name FROM users WHERE id = ?', [$r['other_id']]);
      $last = Db::one('SELECT body, created_at FROM messages WHERE conversation_id = ? ORDER BY id DESC LIMIT 1', [$r['id']]);
      $r['other_name'] = Names::short($o['full_name'] ?? 'Parent'); $r['last'] = $last; $r['incoming_request'] = $r['status'] === 'request' && (int)$r['requested_by_id'] !== $me;
      unset($r['other_id'], $r['requested_by_id']);
    }
    Http::json(['conversations' => $rows]);
  }

  /** POST /conversations {to_user_id, message} – a short request first. */
  public static function request(): void {
    $u = Auth::requireUser(); Guard::adult($u); Guard::consent((int)$u['id'], 'messaging'); $me = (int)$u['id'];
    $in = Http::body(); $to = (int)($in['to_user_id'] ?? 0);
    $t = Db::one("SELECT id FROM users WHERE id = ? AND account_type = 'adult' AND status = 'active' AND birth_date <= CURDATE() - INTERVAL 18 YEAR", [$to]);
    if (!$t || $to === $me || Guard::blocked($me, $to) || Guard::isSuspended($to)) throw new ApiError(404, 'unavailable', 'This person cannot be messaged.');
    $body = self::checkBody((string)($in['message'] ?? ''), $me, $to);
    if (mb_strlen($body) > 200) throw new ApiError(422, 'validation_failed', 'Keep the first message short (200 characters).', ['message' => 'Max 200 characters.']);
    if ((int)Db::one('SELECT COUNT(*) c FROM conversations WHERE requested_by_id = ? AND created_at > NOW() - INTERVAL 1 DAY', [$me])['c'] >= 10) throw new ApiError(429, 'too_many_requests', 'You have sent many requests today. Try again tomorrow.');
    self::sendOk($me);
    [$a, $b] = [min($me, $to), max($me, $to)];
    $existing = Db::one('SELECT * FROM conversations WHERE user_a_id = ? AND user_b_id = ?', [$a, $b]);
    if ($existing && in_array($existing['status'], ['request', 'active'], true)) throw new ApiError(409, 'exists', 'You already have a conversation with this person.', [], ['conversation_id' => (int)$existing['id']]);
    if ($existing) throw new ApiError(403, 'declined', 'This person is not available for messages.');
    $cid = Db::tx(function () use ($a, $b, $me, $body) { $id = Db::insert("INSERT INTO conversations (user_a_id, user_b_id, requested_by_id, status) VALUES (?,?,?, 'request')", [$a, $b, $me]); self::store($id, $me, $body); return $id; });
    Notify::send($to, 'message_request', Names::short($u['full_name']) . ' sent you a message request.', "/chat/$cid");
    Http::json(['id' => $cid, 'status' => 'request'], 201);
  }

  /** POST /conversations/{id}/respond {accept} */
  public static function respond(array $p): void {
    $u = Auth::requireUser(); Guard::adult($u); $me = (int)$u['id']; $c = self::conv((int)$p['id'], $me);
    if ($c['status'] !== 'request' || (int)$c['requested_by_id'] === $me) throw new ApiError(409, 'not_pending', 'There is no request to answer.');
    $acc = !empty(Http::body()['accept']);
    Db::run('UPDATE conversations SET status = ? WHERE id = ?', [$acc ? 'active' : 'declined', $c['id']]);
    if ($acc) Notify::send((int)$c['requested_by_id'], 'message_accepted', Names::short($u['full_name']) . ' accepted your request.', '/chat/' . $c['id']);
    Http::json(['status' => $acc ? 'active' : 'declined']);
  }

  /** GET /conversations/{id}/messages?after_id= – small polling payload */
  public static function messages(array $p): void {
    $u = Auth::requireUser(); Guard::adult($u); $me = (int)$u['id']; $c = self::conv((int)$p['id'], $me);
    $after = Guard::id('after_id');
    $msgs = Db::all('SELECT id, sender_id = ? AS mine, body, created_at FROM messages WHERE conversation_id = ? AND id > ? ORDER BY id LIMIT 100', [$me, $c['id'], $after]);
    $o = Db::one('SELECT id, full_name FROM users WHERE id = ?', [self::other($c, $me)]);
    Http::json(['status' => $c['status'], 'other' => ['id' => (int)$o['id'], 'name' => Names::short($o['full_name'])], 'can_send' => $c['status'] === 'active', 'incoming_request' => $c['status'] === 'request' && (int)$c['requested_by_id'] !== $me, 'messages' => $msgs]);
  }

  /** POST /conversations/{id}/messages {body} */
  public static function send(array $p): void {
    $u = Auth::requireUser(); Guard::adult($u); Guard::consent((int)$u['id'], 'messaging'); $me = (int)$u['id']; $c = self::conv((int)$p['id'], $me);
    $other = self::other($c, $me);
    if ($c['status'] !== 'active') throw new ApiError(409, 'not_active', 'This conversation is not active yet.');
    if (Guard::blocked($me, $other) || Guard::isSuspended($other)) throw new ApiError(403, 'blocked', 'You cannot message this person.');
    $body = self::checkBody((string)(Http::body()['body'] ?? ''), $me, $other); self::sendOk($me);
    $id = self::store((int)$c['id'], $me, $body);
    Notify::send($other, 'message', Names::short($u['full_name']) . ': ' . mb_substr($body, 0, 60), '/chat/' . $c['id']);
    Http::json(['id' => $id], 201);
  }

  /** POST /blocks {user_id}  /  DELETE /blocks/{id} */
  public static function block(): void {
    $u = Auth::requireUser(); $me = (int)$u['id']; $t = (int)(Http::body()['user_id'] ?? 0);
    if ($t === $me || !Db::one('SELECT 1 FROM users WHERE id = ?', [$t])) throw new ApiError(422, 'validation_failed', 'Unknown user.');
    Db::run('INSERT IGNORE INTO blocks (blocker_id, blocked_id) VALUES (?,?)', [$me, $t]);
    Db::run("UPDATE conversations SET status='blocked' WHERE user_a_id = ? AND user_b_id = ?", [min($me, $t), max($me, $t)]);
    Http::json(['blocked' => true], 201);
  }
  public static function unblock(array $p): void {
    $u = Auth::requireUser(); Db::run('DELETE FROM blocks WHERE blocker_id = ? AND blocked_id = ?', [$u['id'], (int)$p['id']]);
    Db::run("UPDATE conversations SET status='active' WHERE user_a_id = ? AND user_b_id = ? AND status='blocked'", [min((int)$u['id'], (int)$p['id']), max((int)$u['id'], (int)$p['id'])]);
    Http::json(['blocked' => false]);
  }
}

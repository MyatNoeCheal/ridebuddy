<?php
declare(strict_types=1);
namespace RideBuddy\Controllers;
use RideBuddy\Core\{Db, Http, Validator, ApiError};
use RideBuddy\Services\{Auth, Notify, TripAccess};

final class ReportController {
  /** POST /reports {category, details, subject_user_id?, trip_id?, conversation_id?} */
  public static function create(): void {
    $u = Auth::requireUser(); $me = (int)$u['id']; $in = Http::body(); $v = new Validator($in);
    $cat = $v->enum('category', ['safety', 'behaviour', 'trip_problem', 'messaging', 'other'], 'Choose what this is about.');
    $details = $v->str('details', 5, 1000, 'Tell us what happened (at least a few words).'); $v->check();
    $subject = !empty($in['subject_user_id']) ? (int)$in['subject_user_id'] : null;
    $trip = !empty($in['trip_id']) ? (int)$in['trip_id'] : null; $conv = !empty($in['conversation_id']) ? (int)$in['conversation_id'] : null;
    if ($subject !== null && (!Db::one('SELECT 1 FROM users WHERE id = ?', [$subject]) || $subject === $me)) throw new ApiError(422, 'validation_failed', 'Unknown person.');
    if ($conv !== null) {
      $c = Db::one('SELECT user_a_id, user_b_id FROM conversations WHERE id = ? AND (user_a_id = ? OR user_b_id = ?)', [$conv, $me, $me]);
      if (!$c) throw new ApiError(404, 'not_found', 'Conversation not found.');
      $subject ??= (int)($c['user_a_id'] == $me ? $c['user_b_id'] : $c['user_a_id']);
    }
    if ($trip !== null && !TripAccess::participates($me, $trip)) throw new ApiError(404, 'not_found', 'Trip not found.');
    $id = Db::insert('INSERT INTO reports (reporter_user_id, subject_user_id, trip_id, conversation_id, category, details) VALUES (?,?,?,?,?,?)', [$me, $subject, $trip, $conv, $cat, $details]);
    self::maybeAutoSuspend($subject);
    Http::json(['id' => $id, 'message' => 'Thank you. Our safety team will review this.'], 201);
  }

  /** 3 distinct parents reporting the same driver within 30 days → automatic suspension (staff can review/lift). */
  public static function maybeAutoSuspend(?int $subject): void {
    if (!$subject || !Db::one('SELECT 1 FROM group_drivers WHERE user_id = ? LIMIT 1', [$subject])) return;
    $n = (int)Db::one('SELECT COUNT(DISTINCT reporter_user_id) c FROM reports WHERE subject_user_id = ? AND created_at > NOW() - INTERVAL 30 DAY', [$subject])['c'];
    if ($n >= 3 && !Db::one('SELECT 1 FROM suspensions WHERE user_id = ? AND lifted_at IS NULL AND (ends_at IS NULL OR ends_at > NOW())', [$subject])) {
      Db::run("INSERT INTO suspensions (user_id, reason, source) VALUES (?, 'Reports from 3 different parents within 30 days', 'auto_reports')", [$subject]);
      Notify::send($subject, 'suspension', 'Your driving has been paused while our safety team reviews recent reports.', '/profile');
    }
  }
}

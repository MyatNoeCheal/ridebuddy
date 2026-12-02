<?php
declare(strict_types=1);
namespace RideBuddy\Services;

/** Blocks phone numbers / emails / off-platform handles before a group is active. */
final class ContactFilter {
  public static function containsContact(string $s): bool {
    $digits = preg_replace('/\D/', '', $s);
    if (preg_match('/(\+?\d[\s\-.()]*){7,}/', $s) || strlen($digits) >= 8) return true;
    if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+/i', $s)) return true;
    if (preg_match('/\b(viber|telegram|whatsapp|wechat|line\s?id|facebook|fb\.com|t\.me)\b/i', $s)) return true;
    if (preg_match('#https?://#i', $s)) return true;
    return false;
  }
}

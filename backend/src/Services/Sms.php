<?php
declare(strict_types=1);
namespace RideBuddy\Services;
use RideBuddy\Core\Config;

interface SmsProvider { public function send(string $phone, string $text): void; }

/** DEMO provider: sends nothing. Config::guard() refuses it outside local development. */
final class DemoSms implements SmsProvider { public function send(string $phone, string $text): void {} }

/** Placeholder for a real gateway (e.g. a Myanmar SMS aggregator). Implement send() before production. */
final class HttpSms implements SmsProvider {
  public function send(string $phone, string $text): void {
    throw new \RuntimeException('SMS gateway not configured');
  }
}

final class Sms {
  public static function provider(): SmsProvider {
    return Config::get('sms.driver') === 'demo' ? new DemoSms() : new HttpSms();
  }
}

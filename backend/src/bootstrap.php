<?php
declare(strict_types=1);
spl_autoload_register(function (string $cls): void {
  if (!str_starts_with($cls, 'RideBuddy\\')) return;
  $rel = str_replace('\\', '/', substr($cls, 10));
  // Core\Http.php also holds ApiError; Services\Sms.php also holds the SmsProvider classes.
  foreach (["/$rel.php", '/Core/Http.php', '/Services/Sms.php'] as $f) {
    if (is_file(__DIR__ . $f)) { require_once __DIR__ . $f; if (class_exists($cls, false) || interface_exists($cls, false)) return; }
  }
});
ini_set('display_errors', '0');
ini_set('log_errors', '1');

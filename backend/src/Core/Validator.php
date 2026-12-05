<?php
declare(strict_types=1);
namespace RideBuddy\Core;

final class Validator {
  private array $errors = [];
  public function __construct(private array $in) {}

  public function str(string $k, int $min, int $max, string $msg): string {
    $v = isset($this->in[$k]) && is_string($this->in[$k]) ? trim($this->in[$k]) : '';
    $len = mb_strlen($v);
    if ($len < $min || $len > $max) $this->errors[$k] = $msg;
    return $v;
  }
  public function phone(string $k = 'phone', bool $optional = false): string {
    $v = preg_replace('/[\s\-()]/', '', (string)($this->in[$k] ?? ''));
    if ($optional && $v === '') return '';
    if (preg_match('/^(09|\+?959)\d{7,9}$/', $v)) {
      $v = preg_replace('/^(09|959)/', '+959', $v);       // normalise to +959…
      return $v;
    }
    $this->errors[$k] = 'Enter a valid Myanmar mobile number, e.g. 09 770 000 001.';
    return '';
  }
  public function password(string $k = 'password'): string {
    $v = (string)($this->in[$k] ?? '');
    if (strlen($v) < 10 || strlen($v) > 200 || !preg_match('/[A-Za-z]/', $v) || !preg_match('/\d/', $v)) {
      $this->errors[$k] = 'Use at least 10 characters with letters and numbers.';
    }
    return $v;
  }
  public function otp(string $k = 'code'): string {
    $v = (string)($this->in[$k] ?? '');
    if (!preg_match('/^\d{6}$/', $v)) $this->errors[$k] = 'Enter the 6-digit code.';
    return $v;
  }
  public function birthDate(string $k = 'birth_date', string $msg = 'Enter your date of birth.'): string {
    $v = (string)($this->in[$k] ?? '');
    $d = \DateTime::createFromFormat('Y-m-d', $v);
    if (!$d || $d->format('Y-m-d') !== $v || $d > new \DateTime('today') || $d < new \DateTime('1900-01-01')) {
      $this->errors[$k] = $msg; return '';
    }
    return $v;
  }
  public function enum(string $k, array $allowed, string $msg): string {
    $v = (string)($this->in[$k] ?? '');
    if (!in_array($v, $allowed, true)) $this->errors[$k] = $msg;
    return $v;
  }
  public function fail(string $k, string $msg): void { $this->errors[$k] = $msg; }
  public function check(): void {
    if ($this->errors) throw new ApiError(422, 'validation_failed', 'Please check the highlighted fields.', $this->errors);
  }
}

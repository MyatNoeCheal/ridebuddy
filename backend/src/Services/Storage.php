<?php
declare(strict_types=1);
namespace RideBuddy\Services;
use RideBuddy\Core\{Config, ApiError};

/** Documents live OUTSIDE the web root, under random names, and are only served by an authenticated, logged endpoint. */
final class Storage {
  private const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
  private const MAX = 5 * 1024 * 1024;

  public static function dir(): string {
    $d = rtrim((string)Config::get('storage_dir'), '/\\') . '/docs';
    if (!is_dir($d) && !@mkdir($d, 0750, true) && !is_dir($d)) throw new \RuntimeException('storage not writable');
    return $d;
  }
  /** @return array{name:string,mime:string,size:int} */
  public static function saveUpload(array $file, string $field = 'document'): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '') && !Config::get('allow_test_uploads')) {
      throw new ApiError(422, 'upload_failed', 'The file did not upload. Please try again.', [$field => 'Choose a photo or PDF.']);
    }
    if ($file['size'] > self::MAX) throw new ApiError(422, 'file_too_large', 'Files must be 5 MB or smaller.', [$field => 'Max 5 MB.']);
    $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset(self::MIMES[$mime])) throw new ApiError(422, 'bad_file_type', 'Upload a JPG, PNG or PDF.', [$field => 'JPG, PNG or PDF only.']);
    $name = bin2hex(random_bytes(20));                         // no user-controlled filename or extension
    $dest = self::dir() . '/' . $name;
    $ok = Config::get('allow_test_uploads') ? copy($file['tmp_name'], $dest) : move_uploaded_file($file['tmp_name'], $dest);
    if (!$ok) throw new \RuntimeException('could not store upload');
    chmod($dest, 0640);
    return ['name' => $name, 'mime' => $mime, 'size' => (int)$file['size']];
  }
  public static function path(string $name): string {
    if (!preg_match('/^[a-f0-9]{40}$/', $name)) throw new \RuntimeException('bad name');
    return self::dir() . '/' . $name;
  }
  public static function delete(string $name): void { $p = self::path($name); if (is_file($p)) @unlink($p); }
}

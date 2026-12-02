<?php
declare(strict_types=1);
namespace RideBuddy\Core;

final class ApiError extends \Exception {
  public function __construct(public int $status, public string $errCode, string $message, public array $fields = [], public array $extra = []) {
    parent::__construct($message);
  }
}

final class Http {
  public static function json(mixed $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode(['ok' => $status < 400, 'data' => $data, 'server_time' => gmdate('c')], JSON_UNESCAPED_UNICODE);
    exit;
  }
  public static function error(ApiError $e): never {
    http_response_code($e->status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['ok' => false, 'error' => array_merge(
      ['code' => $e->errCode, 'message' => $e->getMessage(), 'fields' => (object)$e->fields], $e->extra
    )], JSON_UNESCAPED_UNICODE);
    exit;
  }
  public static function cors(): void {
    $origin = Config::get('app_origin');
    $req = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($req === $origin) {
      header("Access-Control-Allow-Origin: $origin");
      header('Vary: Origin');
      header('Access-Control-Allow-Headers: Content-Type, X-Auth-Token');
      header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
  }
  public static function body(): array {
    $raw = file_get_contents('php://input');
    if ($raw === '' || $raw === false) return [];
    if (strlen($raw) > 100_000) throw new ApiError(413, 'too_large', 'Request too large.');
    $d = json_decode($raw, true);
    if (!is_array($d)) throw new ApiError(400, 'bad_json', 'Request body must be valid JSON.');
    return $d;
  }
  public static function token(): ?string {
    $t = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? null;
    return ($t && preg_match('/^[a-f0-9]{64}$/', $t)) ? $t : null;
  }
  public static function ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; }
}

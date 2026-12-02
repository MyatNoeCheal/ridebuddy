<?php
declare(strict_types=1);
namespace RideBuddy\Core;

final class Db {
  private static ?\PDO $pdo = null;
  public static function pdo(): \PDO {
    if (self::$pdo) return self::$pdo;
    $d = Config::get('db');
    $dsn = "mysql:host={$d['host']};port={$d['port']};dbname={$d['name']};charset=utf8mb4";
    self::$pdo = new \PDO($dsn, $d['user'], $d['pass'], [
      \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
      \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
      \PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return self::$pdo;
  }
  public static function one(string $sql, array $p = []): ?array {
    $s = self::pdo()->prepare($sql); $s->execute($p); $r = $s->fetch(); return $r ?: null;
  }
  public static function all(string $sql, array $p = []): array {
    $s = self::pdo()->prepare($sql); $s->execute($p); return $s->fetchAll();
  }
  public static function run(string $sql, array $p = []): int {
    $s = self::pdo()->prepare($sql); $s->execute($p); return $s->rowCount();
  }
  public static function insert(string $sql, array $p = []): int {
    self::run($sql, $p); return (int)self::pdo()->lastInsertId();
  }
  /** Run $fn inside a transaction; rolls back on any throwable. */
  public static function tx(callable $fn): mixed {
    $pdo = self::pdo(); $pdo->beginTransaction();
    try { $r = $fn(); $pdo->commit(); return $r; }
    catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
  }
}

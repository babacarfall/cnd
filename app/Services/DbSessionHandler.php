<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use SessionHandlerInterface;

final class DbSessionHandler implements SessionHandlerInterface {
  public function __construct(private PDO $pdo) {}

  public function open($savePath, $sessionName): bool { return true; }
  public function close(): bool { return true; }

  public function read($id): string|false {
    $st = $this->pdo->prepare("SELECT data FROM sessions WHERE id=? AND expire_le > ?");
    $st->execute([$id, time()]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ? (string)$row['data'] : '';
  }

  public function write($id, $data): bool {
    $expire = time() + (int)ini_get('session.gc_maxlifetime');
    $st = $this->pdo->prepare("REPLACE INTO sessions (id, data, expire_le) VALUES (?, ?, ?)");
    return $st->execute([$id, $data, $expire]);
  }

  public function destroy($id): bool {
    $st = $this->pdo->prepare("DELETE FROM sessions WHERE id=?");
    return $st->execute([$id]);
  }

  public function gc($max_lifetime): int|false {
    $st = $this->pdo->prepare("DELETE FROM sessions WHERE expire_le < ?");
    $st->execute([time()]);
    return $st->rowCount();
  }
}
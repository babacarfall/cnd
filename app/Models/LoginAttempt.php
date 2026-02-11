<?php
declare(strict_types=1);

namespace App\Models;
use PDO;

final class LoginAttempt {
  public static function isRateLimited(PDO $pdo, string $ident, string $ip): bool {
    $st = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE identifiant=? AND ip=? AND cree_le >= (NOW() - INTERVAL 15 MINUTE) AND ok=0");
    $st->execute([$ident,$ip]);
    return ((int)$st->fetchColumn() >= 5);
  }
  public static function log(PDO $pdo, string $ident, string $ip, int $ok): void {
    $st = $pdo->prepare("INSERT INTO login_attempts(identifiant, ip, ok) VALUES(?,?,?)");
    $st->execute([$ident,$ip,$ok]);
  }
}
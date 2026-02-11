<?php
declare(strict_types=1);

namespace App\Models;
use PDO;

final class TwoFA {
  public static function create(PDO $pdo, int $userId, string $canal, string $code, int $ttlSec): void {
    $st = $pdo->prepare("INSERT INTO twofa_codes(utilisateur_id, canal, code, expire_le) VALUES(?,?,?, DATE_ADD(NOW(), INTERVAL ? SECOND))");
    $st->execute([$userId,$canal,$code,$ttlSec]);
  }
  public static function verify(PDO $pdo, int $userId, string $code): bool {
    $st = $pdo->prepare("SELECT id FROM twofa_codes WHERE utilisateur_id=? AND code=? AND consommé=0 AND expire_le>=NOW() ORDER BY id DESC LIMIT 1");
    $st->execute([$userId,$code]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) return false;
    $upd = $pdo->prepare("UPDATE twofa_codes SET consommé=1 WHERE id=?");
    $upd->execute([$row['id']]);
    return true;
  }
}
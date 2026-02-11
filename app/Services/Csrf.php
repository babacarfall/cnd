<?php
declare(strict_types=1);

namespace App\Services;

final class Csrf {
  public static function ensure(): void {
    if (empty($_SESSION['csrf'])) {
      $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
  }
  public static function token(): string {
    self::ensure();
    return (string)$_SESSION['csrf'];
  }
  public static function validateOrFail(string $token): void {
    self::ensure();
    if ($token === '' || !hash_equals($_SESSION['csrf'], $token)) {
      http_response_code(419); exit('CSRF token invalide');
    }
  }
}
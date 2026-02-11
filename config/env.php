<?php
declare(strict_types=1);

use Dotenv\Dotenv;

require_once __DIR__ . '/../vendor/autoload.php';

$root = dirname(__DIR__);
if (is_file($root . '/.env')) {
  $dotenv = Dotenv::createImmutable($root);
  $dotenv->safeLoad();
}

function env(string $key, ?string $default = null): ?string {
  $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
  return $val === false || $val === null ? $default : $val;
}
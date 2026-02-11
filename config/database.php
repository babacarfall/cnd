<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

$host    = env('DB_HOST', '127.0.0.1');
$port    = (int)(env('DB_PORT', '3306'));
$dbname  = env('DB_NAME', '');
$user    = env('DB_USER', '');
$pass    = env('DB_PASS', '');
$charset = env('DB_CHARSET', 'utf8mb4');

$dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=$charset";

$options = [
  PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
  $pdo = new PDO($dsn, $user, $pass, $options);
} catch (Throwable $e) {
  // journalise l’erreur (sans l’afficher en prod)
  error_log('PDO CONNECT ERROR: '.$e->getMessage());
  http_response_code(500);
  echo 'Erreur connexion base de données.';
  exit;
}

return $pdo; // ←←← INDISPENSABLE
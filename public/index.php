<?php
declare(strict_types=1);

use PDO;

/* =========================================================================
 *  DEBUG (désactiver en prod)
 *  Active si APP_DEBUG=true dans l’environnement, sinon erreurs silencieuses
 * ========================================================================= */
$debug = filter_var(getenv('APP_DEBUG') ?: '1', FILTER_VALIDATE_BOOL); // défaut ON comme ton code
if ($debug) {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    error_reporting(E_ALL & ~E_NOTICE & ~E_STRICT & ~E_DEPRECATED);
}

set_exception_handler(function (Throwable $e) use ($debug) {
    http_response_code(500);
    if ($debug) {
        echo '<pre style="white-space:pre-wrap;background:#111;color:#eee;padding:12px;border-radius:8px">';
        echo "UNCAUGHT: " . htmlspecialchars($e::class . ' — ' . $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine(), ENT_QUOTES, 'UTF-8');
        echo "\n\n" . htmlspecialchars($e->getTraceAsString(), ENT_QUOTES, 'UTF-8');
        echo '</pre>';
    } else {
        echo 'Erreur interne.';
    }
});

/* =========================================================================
 *  Session (avec quelques sécurités par défaut)
 * ========================================================================= */
if (session_status() !== PHP_SESSION_ACTIVE) {
    // Valeurs par défaut raisonnables (n’écrase pas la config php.ini existante)
    $params = session_get_cookie_params();
    session_set_cookie_params([
        'lifetime' => $params['lifetime'],
        'path'     => $params['path'],
        'domain'   => $params['domain'],
        'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/* =========================================================================
 *  Résolution racine & autoload
 *  Arbo attendue :
 *   - /projet/public/index.php       (ce fichier)
 *   - /projet/vendor/autoload.php
 *   - /projet/config/database.php
 *   - /projet/routes/web.php         (doit retourner $routes)
 *   - /projet/app/Controllers/...
 * ========================================================================= */
$root = dirname(__DIR__);

$autoloader = $root . '/vendor/autoload.php';
if (!is_file($autoloader)) {
    http_response_code(500);
    exit("Autoloader introuvable : {$autoloader}");
}
require_once $autoloader;

/* (optionnel) Helpers globaux */
$helpers = $root . '/app/Support/helpers.php';
if (is_file($helpers)) {
    require_once $helpers;
}

/* =========================================================================
 *  Connexion PDO
 * ========================================================================= */
/** @var PDO $pdo */
$dbFile = $root . '/config/database.php';
if (!is_file($dbFile)) {
    http_response_code(500);
    exit("Fichier DB manquant : {$dbFile}");
}
$pdo = require $dbFile;
if (!$pdo instanceof PDO) {
    http_response_code(500);
    exit("config/database.php doit retourner une instance PDO (return new PDO(...))");
}

/* =========================================================================
 *  Base path (application dans un sous-dossier)
 *  Exemple: si SCRIPT_NAME=/monapp/public/index.php => BASE_PATH=/monapp/public
 * ========================================================================= */
$scriptName = (string)($_SERVER['SCRIPT_NAME'] ?? '/public/index.php');
$basePath   = rtrim(str_replace('/index.php', '', $scriptName), '/');
if ($basePath === '' && str_contains($scriptName, '/index.php')) {
    $basePath = rtrim(dirname($scriptName), '/');
}
define('BASE_PATH', $basePath ?: '');

/* =========================================================================
 *  Chargement des routes
 *  Le fichier doit retourner un tableau $routes avec clés 'GET' et 'POST'
 *  Ex: return ['GET'=>['/cndt'=>[CndtController::class,'index']], 'POST'=>[...]];
 * ========================================================================= */
$routesFile = $root . '/routes/web.php';
if (!is_file($routesFile)) {
    http_response_code(500);
    exit("Fichier de routes introuvable : {$routesFile}");
}
$routes = require $routesFile;
if (!is_array($routes) || !isset($routes['GET'], $routes['POST'])) {
    http_response_code(500);
    exit("routes/web.php doit retourner un tableau \$routes avec les clés 'GET' et 'POST'");
}

/* =========================================================================
 *  Détermination de la requête (URI + méthode)
 * ========================================================================= */
$uriRaw = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

/* Support de l’override (ex: formulaires HTML pouvant simuler PUT/DELETE) */
if ($method === 'POST') {
    $override = $_POST['_method'] ?? $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? null;
    if (is_string($override)) {
        $override = strtoupper(trim($override));
        if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
            $method = $override;
        }
    }
}

/* Retire BASE_PATH en préfixe si présent */
$uri = $uriRaw;
if (BASE_PATH !== '' && $uri !== BASE_PATH && str_starts_with($uri, BASE_PATH . '/')) {
    $uri = substr($uri, strlen(BASE_PATH));
} elseif ($uri === BASE_PATH) {
    $uri = '/';
}

/* Normalisation: pas de slash final (sauf racine) */
if ($uri !== '/' && substr($uri, -1) === '/') {
    $uri = rtrim($uri, '/');
}

/* =========================================================================
 *  Aliases / rétro-compat
 * ========================================================================= */
/* Alias rétro-compat: /cndt/admin-secteur/add (POST) => /cndt/admin-secteur/create (POST) */
if ($method === 'POST' && $uri === '/cndt/admin-secteur/add') {
    header('Location: ' . (BASE_PATH ?: '') . '/cndt/admin-secteur/create', true, 307);
    exit;
}

/* =========================================================================
 *  Garde-fous méthode & route
 * ========================================================================= */
if (!isset($routes[$method])) {
    http_response_code(405);
    header('Allow: ' . implode(', ', array_keys($routes)));
    exit('Méthode non autorisée');
}
if (!array_key_exists($uri, $routes[$method])) {
    http_response_code(404);
    exit("Erreur 404 : Page non trouvée ({$uri})");
}

/* =========================================================================
 *  Dispatch
 *  - Si la cible est [ClassName::class, 'methode'] on instancie avec $pdo
 *  - Si la cible est callable (closure), on l’appelle telle quelle
 * ========================================================================= */
$target = $routes[$method][$uri];

if (is_array($target) && count($target) === 2) {
    [$class, $action] = $target;

    if (!class_exists($class)) {
        http_response_code(500);
        exit("Contrôleur introuvable ({$class})");
    }

    // Tous les contrôleurs reçoivent le PDO dans le constructeur
    $controller = new $class($pdo);

    if (!method_exists($controller, $action)) {
        http_response_code(500);
        exit("Action introuvable ({$class}::{$action})");
    }

    $controller->$action();
    exit;
}

if (is_callable($target)) {
    $target();
    exit;
}

http_response_code(500);
echo 'Erreur 500 : Route mal configurée.';

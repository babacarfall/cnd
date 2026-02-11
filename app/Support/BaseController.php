<?php
declare(strict_types=1);

namespace App\Support;

abstract class BaseController
{
    /**
     * Inclut une vue une seule fois (cherche app/Views ou app/views).
     */
    protected function view(string $path, array $vars = []): void
    {
        $appDir = dirname(__DIR__); // .../app
        $candidates = [
            $appDir . '/Views/' . $path . '.php',
            $appDir . '/views/' . $path . '.php',
        ];

        $file = null;
        foreach ($candidates as $c) {
            if (is_file($c)) { $file = $c; break; }
        }

        if (!$file) {
            http_response_code(500);
            echo '<pre style="white-space:pre-wrap;color:#b91c1c;background:#fee2e2;padding:12px;border-radius:8px">' .
                 htmlspecialchars(
                     "Vue introuvable: {$path}\nTesté:\n- " . implode("\n- ", $candidates),
                     ENT_QUOTES,
                     'UTF-8'
                 ) .
                 '</pre>';
            return;
        }

        // Anti double-inclusion
        static $already = [];
        if (!empty($already[$file])) return;
        $already[$file] = true;

        extract($vars, EXTR_SKIP);
        require $file;
    }

    /**
     * Rend la vue et renvoie la sortie en string.
     */
    protected function render(string $path, array $vars = []): string
    {
        ob_start();
        $this->view($path, $vars);
        return (string) ob_get_clean();
    }

    /**
     * IMPORTANT :
     * On rend flash/redirect/assertPost PRIVATE pour éviter les conflits de visibilité
     * avec des contrôleurs enfants qui auraient défini ces méthodes en private.
     * Les appels $this->flash(...), $this->redirect(...), $this->assertPost()
     * restent compatibles grâce à __call().
     */

    private function flash(string $msg, string $type = 'success'): void
    {
        $this->coreFlash($msg, $type);
    }

    /**
     * @return never
     */
    private function redirect(string $to): never
    {
        $this->coreRedirect($to);
    }

    private function assertPost(): void
    {
        $this->coreAssertPost();
    }

    /**
     * Intercepte les appels vers des méthodes privées/inaccessibles (flash/redirect/assertPost)
     * pour garder la compatibilité avec tous les contrôleurs existants.
     */
    public function __call(string $name, array $arguments)
    {
        if ($name === 'flash') {
            $msg  = (string)($arguments[0] ?? '');
            $type = (string)($arguments[1] ?? 'success');
            $this->coreFlash($msg, $type);
            return null;
        }

        if ($name === 'redirect') {
            $to = (string)($arguments[0] ?? '/');
            $this->coreRedirect($to); // never
        }

        if ($name === 'assertPost') {
            $this->coreAssertPost();
            return null;
        }

        throw new \BadMethodCallException('Méthode inconnue: ' . static::class . '::' . $name . '()');
    }

    /**
     * Implémentation interne flash (compat maximale).
     * - On garde $_SESSION['flash'] en STRING pour ne pas casser les vues existantes.
     * - On ajoute $_SESSION['flash_type'] pour permettre "success/error" sans casser le reste.
     */
    final protected function coreFlash(string $msg, string $type = 'success'): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $_SESSION['flash'] = $msg;
        $_SESSION['flash_type'] = $type;
    }

    /**
     * Implémentation interne redirect.
     * @return never
     */
    final protected function coreRedirect(string $to): never
    {
        header('Location: ' . $to);
        exit;
    }

    /**
     * Implémentation interne assertPost.
     */
    final protected function coreAssertPost(): void
    {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            exit('Méthode non autorisée');
        }
    }
}
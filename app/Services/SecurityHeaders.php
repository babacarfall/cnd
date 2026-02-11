<?php
declare(strict_types=1);

namespace App\Services;

final class SecurityHeaders
{
    public static function apply(): void
    {
        // ---- En-têtes de sécurité (idempotents) ----
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer-when-downgrade');
        header('X-XSS-Protection: 0');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
        // Si tu ajoutes une CSP, adapte-la à tes vues/libs :
        // header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'");

        // ---- Sécurité cookie de session ----
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                   || (($_SERVER['SERVER_PORT'] ?? '') === '443');

        $current = session_get_cookie_params();
        $cookieOptions = [
            'expires'  => 0,
            'path'     => $current['path']   ?? '/',
            'domain'   => $current['domain'] ?? '',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax', // ou 'Strict' selon besoin
        ];

        if (session_status() !== PHP_SESSION_ACTIVE) {
            // Session PAS démarrée : on peut modifier les INI + préparer les params du futur cookie
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.cookie_httponly', '1');
            ini_set('session.cookie_secure', $isHttps ? '1' : '0');
            ini_set('session.cookie_samesite', 'Lax');

            // S’appliquera au prochain session_start()
            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => $cookieOptions['path'],
                'domain'   => $cookieOptions['domain'],
                'secure'   => $cookieOptions['secure'],
                'httponly' => $cookieOptions['httponly'],
                'samesite' => $cookieOptions['samesite'],
            ]);
        } else {
            // Session DÉJÀ active : ne PAS appeler ini_set() ni session_set_cookie_params()
            // 1) régénère l’ID pour invalider l’ancien cookie (optionnel mais recommandé)
            @session_regenerate_id(true);

            // 2) réémet le cookie de session avec les bons attributs
            //    (setcookie() doit être appelé AVANT tout echo/HTML)
            setcookie(session_name(), session_id(), $cookieOptions);
        }
    }
}
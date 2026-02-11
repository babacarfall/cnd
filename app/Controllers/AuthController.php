<?php
declare(strict_types=1);

namespace App\Controllers;

use PDO;
use App\Models\Utilisateur;
use App\Models\TwoFA;
use App\Models\LoginAttempt;
use App\Services\Mailer;
use App\Services\SmsOrange;
use App\Services\Csrf;
use App\Services\SecurityHeaders;

/**
 * Auth 2 étapes (login + OTP 2FA)
 * - Email par défaut
 * - Flash messages (pas de modals)
 * - Renvoi OTP seulement après expiration
 * - ✅ Après 2FA OK : email d'alerte connexion (IP + UA)
 */
final class AuthController
{
    public function __construct(private PDO $pdo) {}

    public function showLoginStep1(): void
    {
        SecurityHeaders::apply();
        Csrf::ensure();

        // Neutralise modals layout
        $_SESSION['error'] = '';
        $_SESSION['info']  = '';

        $_SESSION['flash_error'] = $_SESSION['flash_error'] ?? '';
        $_SESSION['flash_info']  = $_SESSION['flash_info']  ?? '';

        require __DIR__ . '/../Views/layout/head.php';
        require __DIR__ . '/../Views/auth/login_step1.php';
        require __DIR__ . '/../Views/layout/foot.php';

        $_SESSION['flash_error'] = '';
        $_SESSION['flash_info']  = '';
    }

    public function postLoginStep1(): void
    {
        SecurityHeaders::apply();
        Csrf::validateOrFail($_POST['csrf'] ?? '');

        // Neutralise modals layout
        $_SESSION['error'] = '';
        $_SESSION['info']  = '';

        $ident = trim((string)($_POST['identifiant'] ?? ''));
        $pass  = (string)($_POST['password'] ?? '');

        $twofa = strtoupper((string)($_POST['twofa_method'] ?? 'EMAIL'));
        if (!in_array($twofa, ['EMAIL', 'SMS'], true)) {
            $twofa = 'EMAIL';
        }

        $ip = $this->getClientIp();
        if (LoginAttempt::isRateLimited($this->pdo, $ident, $ip)) {
            http_response_code(429);
            exit('Trop de tentatives. Réessayez plus tard.');
        }

        $user = Utilisateur::findByEmailOrPhone($this->pdo, $ident);

        if (!$user) {
            LoginAttempt::log($this->pdo, $ident, $ip, 0);
            $_SESSION['flash_error'] = "Compte introuvable. Vérifiez votre email/téléphone.";
            header('Location: /login'); exit;
        }

        if ((int)($user['actif'] ?? 0) !== 1) {
            LoginAttempt::log($this->pdo, $ident, $ip, 0);
            $_SESSION['flash_error'] = "Compte non activé. Veuillez contacter l’administration pour l’activation.";
            header('Location: /login'); exit;
        }

        $hash = (string)($user['mot_de_passe_hash'] ?? '');
        if ($hash === '' || !password_verify($pass, $hash)) {
            LoginAttempt::log($this->pdo, $ident, $ip, 0);
            $_SESSION['flash_error'] = "Mot de passe incorrect.";
            header('Location: /login'); exit;
        }

        LoginAttempt::log($this->pdo, $ident, $ip, 1);

        // OTP 3 minutes
        $code = random_int(100000, 999999);
        TwoFA::create($this->pdo, (int)$user['id'], $twofa, (string)$code, 180);
        $_SESSION['2fa_expires_at'] = time() + 180;

        $sent = false;

        if ($twofa === 'SMS') {
            $tel = (string)($user['telephone'] ?? '');
            if ($tel === '') {
                $_SESSION['flash_error'] = "Numéro manquant sur votre compte. Choisissez Email ou contactez l’administrateur.";
                header('Location: /login'); exit;
            }

            $digits = preg_replace('/\D+/', '', $tel) ?? '';
            if (strlen($digits) === 12 && str_starts_with($digits, '221')) {
                $digits = substr($digits, 3);
            }
            if (strlen($digits) !== 9) {
                $_SESSION['flash_error'] = "Numéro invalide (attendu 9 chiffres Sénégal).";
                header('Location: /login'); exit;
            }

            $token = SmsOrange::token();
            if ($token) {
                $sent = SmsOrange::send($digits, "Votre code de vérification : $code", $token);
            }
        } else {
            $email = (string)($user['email'] ?? '');
            if ($email === '') {
                $_SESSION['flash_error'] = "Aucune adresse email sur votre compte. Choisissez SMS ou contactez l’administrateur.";
                header('Location: /login'); exit;
            }

            $fullName = trim(((string)($user['prenom'] ?? '')) . ' ' . ((string)($user['nom'] ?? '')));
            $html = $this->buildTwoFaEmailHtml((string)$code, $fullName, 3);
            $sent = Mailer::send($email, 'Votre code de vérification', $html);
        }

        if (!$sent) {
            $_SESSION['flash_error'] = "Échec d’envoi du code. Réessayez ou contactez l’administration.";
            header('Location: /login'); exit;
        }

        $_SESSION['2fa_user'] = [
            'id'    => (int)$user['id'],
            'role'  => (string)$user['role'],
            'etab'  => (int)$user['etablissement_id'],
            'twofa' => $twofa,
        ];

        $_SESSION['flash_info'] = ($twofa === 'SMS')
            ? "Un code a été envoyé par SMS."
            : "Un code a été envoyé par email.";

        header('Location: /login/code'); exit;
    }

    public function showLoginStep2(): void
    {
        SecurityHeaders::apply();

        if (empty($_SESSION['2fa_user']['id'])) {
            header('Location: /login'); exit;
        }

        Csrf::ensure();

        // Neutralise modals layout
        $_SESSION['error'] = '';
        $_SESSION['info']  = '';

        $_SESSION['flash_error'] = $_SESSION['flash_error'] ?? '';
        $_SESSION['flash_info']  = $_SESSION['flash_info']  ?? '';

        require __DIR__ . '/../Views/layout/head.php';
        require __DIR__ . '/../Views/auth/login_step2.php';
        require __DIR__ . '/../Views/layout/foot.php';

        $_SESSION['flash_error'] = '';
        $_SESSION['flash_info']  = '';
    }

    public function postLoginStep2(): void
    {
        SecurityHeaders::apply();
        Csrf::validateOrFail($_POST['csrf'] ?? '');

        // Neutralise modals layout
        $_SESSION['error'] = '';
        $_SESSION['info']  = '';

        $uid  = (int)($_SESSION['2fa_user']['id'] ?? 0);
        $code = trim((string)($_POST['code'] ?? ''));

        if ($uid <= 0) {
            header('Location: /login'); exit;
        }

        if ($code === '' || !preg_match('/^\d{6}$/', $code)) {
            $_SESSION['flash_error'] = "Veuillez saisir un code à 6 chiffres.";
            header('Location: /login/code'); exit;
        }

        if (!TwoFA::verify($this->pdo, $uid, $code)) {
            $_SESSION['flash_error'] = "Code invalide ou expiré.";
            header('Location: /login/code'); exit;
        }

        session_regenerate_id(true);

        $u = Utilisateur::findById($this->pdo, $uid);
        if (!$u) {
            $_SESSION['flash_error'] = "Compte introuvable. Veuillez vous reconnecter.";
            header('Location: /login'); exit;
        }
        if ((int)($u['actif'] ?? 0) !== 1) {
            $_SESSION['flash_error'] = "Compte non activé. Veuillez contacter l’administration.";
            header('Location: /login'); exit;
        }

        // ✅ Session connectée
        $_SESSION['logged_in']        = true;
        $_SESSION['user_id']          = (int)$u['id'];
        $_SESSION['role']             = (string)$u['role'];
        $_SESSION['etablissement_id'] = (int)$u['etablissement_id'];
        $_SESSION['prenom_nom']       = trim(((string)($u['prenom'] ?? '')) . ' ' . ((string)($u['nom'] ?? '')));
        $_SESSION['email']            = (string)($u['email'] ?? '');

        unset($_SESSION['2fa_user'], $_SESSION['2fa_expires_at']);

        // ✅ Email d'alerte connexion (ne bloque jamais)
        $this->sendLoginAlertEmailBestEffort($u);

        $role = strtoupper((string)$u['role']);
        $map = [
            'CNDT'            => '/cndt',
            'DIRECTEUR'       => '/directeur',
            'ETABLISSEMENT'   => '/directeur',
            'ADMIN_SECTORIEL' => '/admin-secteur',
            'MEDECIN'         => '/medecin',
            'LABORATOIRE'     => '/laboratoire',
        ];
        $path = $map[$role] ?? '/login';

        header('Location: ' . $path); exit;
    }

    public function postResendTwoFa(): void
    {
        SecurityHeaders::apply();
        Csrf::validateOrFail($_POST['csrf'] ?? '');

        // Neutralise modals layout
        $_SESSION['error'] = '';
        $_SESSION['info']  = '';

        $uid   = (int)($_SESSION['2fa_user']['id'] ?? 0);
        $twofa = strtoupper((string)($_SESSION['2fa_user']['twofa'] ?? 'EMAIL'));
        if (!in_array($twofa, ['EMAIL', 'SMS'], true)) {
            $twofa = 'EMAIL';
        }

        if ($uid <= 0) {
            header('Location: /login'); exit;
        }

        $expiresAt = (int)($_SESSION['2fa_expires_at'] ?? 0);
        if ($expiresAt > time()) {
            $remain = $expiresAt - time();
            $mm = (int)floor($remain / 60);
            $ss = (int)($remain % 60);
            $_SESSION['flash_info'] = "Veuillez patienter avant de renvoyer le code ({$mm}m {$ss}s).";
            header('Location: /login/code'); exit;
        }

        $u = Utilisateur::findById($this->pdo, $uid);
        if (!$u) {
            $_SESSION['flash_error'] = "Compte introuvable. Veuillez vous reconnecter.";
            header('Location: /login'); exit;
        }
        if ((int)($u['actif'] ?? 0) !== 1) {
            $_SESSION['flash_error'] = "Compte non activé. Veuillez contacter l’administration.";
            header('Location: /login'); exit;
        }

        $code = random_int(100000, 999999);
        TwoFA::create($this->pdo, (int)$u['id'], $twofa, (string)$code, 180);
        $_SESSION['2fa_expires_at'] = time() + 180;

        $sent = false;

        if ($twofa === 'SMS') {
            $tel = (string)($u['telephone'] ?? '');
            if ($tel === '') {
                $_SESSION['flash_error'] = "Numéro manquant sur votre compte. Choisissez Email ou contactez l’administrateur.";
                header('Location: /login'); exit;
            }

            $digits = preg_replace('/\D+/', '', $tel) ?? '';
            if (strlen($digits) === 12 && str_starts_with($digits, '221')) {
                $digits = substr($digits, 3);
            }
            if (strlen($digits) !== 9) {
                $_SESSION['flash_error'] = "Numéro invalide (attendu 9 chiffres Sénégal).";
                header('Location: /login'); exit;
            }

            $token = SmsOrange::token();
            if ($token) {
                $sent = SmsOrange::send($digits, "Votre code de vérification : $code", $token);
            }
        } else {
            $email = (string)($u['email'] ?? '');
            if ($email === '') {
                $_SESSION['flash_error'] = "Aucune adresse email sur votre compte. Choisissez SMS ou contactez l’administrateur.";
                header('Location: /login'); exit;
            }

            $fullName = trim(((string)($u['prenom'] ?? '')) . ' ' . ((string)($u['nom'] ?? '')));
            $html = $this->buildTwoFaEmailHtml((string)$code, $fullName, 3);
            $sent = Mailer::send($email, 'Votre nouveau code de vérification', $html);
        }

        if (!$sent) {
            $_SESSION['flash_error'] = "Impossible de renvoyer le code pour le moment.";
            header('Location: /login/code'); exit;
        }

        $_SESSION['flash_info'] = "Un nouveau code vient d’être envoyé.";
        header('Location: /login/code'); exit;
    }

    public function logout(): void
    {
        SecurityHeaders::apply();

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();

        header('Location: /login'); exit;
    }

    // ---------------------------------------------------------------------
    // ✅ Amélioration : email d'alerte connexion (best-effort)
    // ---------------------------------------------------------------------

    private function sendLoginAlertEmailBestEffort(array $userRow): void
    {
        $email = (string)($userRow['email'] ?? '');
        if ($email === '') return;

        $fullName = trim(((string)($userRow['prenom'] ?? '')) . ' ' . ((string)($userRow['nom'] ?? '')));
        $ip = $this->getClientIp();
        $ua = $this->getUserAgent();
        $summary = $this->summarizeUserAgent($ua);

        $when = $this->formatDateTimeDakar(time());

        $html = $this->buildLoginAlertEmailHtml(
            fullName: $fullName,
            when: $when,
            ip: $ip,
            userAgent: $ua,
            deviceSummary: $summary
        );

        // Ne jamais bloquer le login si l'email échoue
        try {
            Mailer::send($email, 'Nouvelle connexion à votre compte', $html);
        } catch (\Throwable $e) {
            // Optionnel : logger serveur si vous avez un logger
            // error_log('[login-alert-email] ' . $e->getMessage());
        }
    }

    private function getClientIp(): string
    {
        // Best-effort (si reverse proxy : adaptez avec une whitelist proxy)
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        if ($ip !== '') return $ip;
        return '0.0.0.0';
    }

    private function getUserAgent(): string
    {
        return (string)($_SERVER['HTTP_USER_AGENT'] ?? 'N/A');
    }

    private function formatDateTimeDakar(int $ts): string
    {
        $dt = new \DateTimeImmutable('@' . $ts);
        $dt = $dt->setTimezone(new \DateTimeZone('Africa/Dakar'));
        return $dt->format('d/m/Y H:i:s') . ' (Africa/Dakar)';
    }

    private function summarizeUserAgent(string $ua): string
    {
        $u = strtolower($ua);

        $os = 'Système inconnu';
        if (str_contains($u, 'windows')) $os = 'Windows';
        elseif (str_contains($u, 'mac os') || str_contains($u, 'macintosh')) $os = 'macOS';
        elseif (str_contains($u, 'android')) $os = 'Android';
        elseif (str_contains($u, 'iphone') || str_contains($u, 'ipad') || str_contains($u, 'ios')) $os = 'iOS';
        elseif (str_contains($u, 'linux')) $os = 'Linux';

        $browser = 'Navigateur inconnu';
        if (str_contains($u, 'edg/')) $browser = 'Microsoft Edge';
        elseif (str_contains($u, 'chrome/') && !str_contains($u, 'chromium') && !str_contains($u, 'edg/')) $browser = 'Google Chrome';
        elseif (str_contains($u, 'safari/') && !str_contains($u, 'chrome/')) $browser = 'Safari';
        elseif (str_contains($u, 'firefox/')) $browser = 'Mozilla Firefox';

        $device = 'Ordinateur';
        if (str_contains($u, 'mobile')) $device = 'Mobile';
        elseif (str_contains($u, 'tablet') || str_contains($u, 'ipad')) $device = 'Tablette';

        return $device . ' • ' . $os . ' • ' . $browser;
    }

    // ---------------------------------------------------------------------
    // ✅ Email templates
    // ---------------------------------------------------------------------

    /**
     * Email 2FA (votre existant — conservé)
     */
    private function buildTwoFaEmailHtml(string $code, string $fullName, int $minutes): string
    {
        $name = trim($fullName);
        $nameSafe = htmlspecialchars($name !== '' ? $name : 'Bonjour', ENT_QUOTES, 'UTF-8');
        $codeSafe = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');

        $brand700 = '#4338ca';
        $green600 = '#059669';
        $green700 = '#047857';
        $slate700 = '#334155';
        $slate500 = '#64748b';
        $bg       = '#f8fafc';

        return '
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"></head>
<body style="margin:0;background:'.$bg.';font-family:Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial;">
  <div style="max-width:680px;margin:0 auto;padding:24px;">
    <div style="border-radius:22px;overflow:hidden;box-shadow:0 18px 45px rgba(2,6,23,.12);background:white;">
      <div style="padding:18px 22px;background:linear-gradient(90deg, '.$brand700.', '.$green600.');color:#fff;">
        <div style="display:flex;align-items:center;gap:12px;">
          <div style="width:44px;height:44px;border-radius:14px;background:rgba(255,255,255,.16);display:flex;align-items:center;justify-content:center;font-weight:900;">CNDT</div>
          <div>
            <div style="font-size:15px;font-weight:800;">CORNEE_SI — Sécurité de connexion</div>
            <div style="font-size:12px;opacity:.9;">Code à usage unique (2FA)</div>
          </div>
        </div>
      </div>

      <div style="padding:22px;">
        <div style="font-size:14px;color:'.$slate700.';line-height:1.6;">
          <div style="font-weight:800;margin-bottom:6px;">'.$nameSafe.',</div>
          <div>Voici votre code de vérification :</div>
        </div>

        <div style="margin:18px 0;display:flex;justify-content:center;">
          <div style="font-size:28px;letter-spacing:6px;font-weight:900;color:#0f172a;
                      padding:14px 18px;border-radius:16px;border:1px solid rgba(2,6,23,.10);
                      background:linear-gradient(180deg,#fff, #f8fafc);">
            '.$codeSafe.'
          </div>
        </div>

        <div style="font-size:12px;color:'.$slate500.';line-height:1.6;">
          <div style="padding:12px 14px;border-radius:16px;border:1px solid rgba(5,150,105,.22);
                      background:rgba(5,150,105,.06);">
            <strong style="color:'.$green700.';">Validité :</strong> '.$minutes.' minutes.
            Ne partagez jamais ce code.
          </div>

          <div style="margin-top:14px;">
            Si vous n’êtes pas à l’origine de cette demande, vous pouvez ignorer cet email.
          </div>

          <div style="margin-top:18px;padding-top:14px;border-top:1px solid rgba(2,6,23,.08);">
            <span style="opacity:.9;">© '.date('Y').' CORNEE_SI — CNDT Sénégal</span>
          </div>
        </div>
      </div>
    </div>
  </div>
</body></html>';
    }

    /**
     * ✅ Email alerte connexion (style aligné à vos autres emails)
     * - wrapper bg #F5F7FB
     * - carte white border #E5E7EB radius 16 + shadow
     * - header gradient (135deg #4C6FFF -> #FF7EB3)
     * - blocs info
     */
   /**
 * ✅ Email alerte connexion — COPIE CONFORME au style 2FA
 * (mêmes couleurs, même header gradient, mêmes arrondis, mêmes ombres)
 */
private function buildLoginAlertEmailHtml(
    string $fullName,
    string $when,
    string $ip,
    string $userAgent,
    string $deviceSummary
): string {
    $name = trim($fullName);
    $nameSafe = htmlspecialchars($name !== '' ? $name : 'Bonjour', ENT_QUOTES, 'UTF-8');

    $whenSafe = htmlspecialchars($when, ENT_QUOTES, 'UTF-8');
    $ipSafe   = htmlspecialchars($ip, ENT_QUOTES, 'UTF-8');
    $uaSafe   = htmlspecialchars($userAgent, ENT_QUOTES, 'UTF-8');
    $sumSafe  = htmlspecialchars($deviceSummary, ENT_QUOTES, 'UTF-8');

    // ✅ EXACTEMENT les mêmes couleurs que buildTwoFaEmailHtml()
    $brand700 = '#4338ca';
    $green600 = '#059669';
    $green700 = '#047857';
    $slate700 = '#334155';
    $slate500 = '#64748b';
    $bg       = '#f8fafc';

    // Petites teintes internes (dans la même vibe que l’email 2FA)
    $dangerBorder = 'rgba(239,68,68,.22)';
    $dangerBg     = 'rgba(239,68,68,.08)';
    $dangerText   = '#9f1239';

    return '
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"></head>
<body style="margin:0;background:'.$bg.';font-family:Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial;">
  <div style="max-width:680px;margin:0 auto;padding:24px;">
    <div style="border-radius:22px;overflow:hidden;box-shadow:0 18px 45px rgba(2,6,23,.12);background:white;">

      <!-- Header identique 2FA -->
      <div style="padding:18px 22px;background:linear-gradient(90deg, '.$brand700.', '.$green600.');color:#fff;">
        <div style="display:flex;align-items:center;gap:12px;">
          <div style="width:44px;height:44px;border-radius:14px;background:rgba(255,255,255,.16);display:flex;align-items:center;justify-content:center;font-weight:900;">
            CNDT
          </div>
          <div>
            <div style="font-size:15px;font-weight:800;">CORNEE_SI — Sécurité de connexion</div>
            <div style="font-size:12px;opacity:.9;">Alerte : nouvelle connexion</div>
          </div>
        </div>
      </div>

      <div style="padding:22px;">
        <div style="font-size:14px;color:'.$slate700.';line-height:1.6;">
          <div style="font-weight:800;margin-bottom:6px;">'.$nameSafe.',</div>
          <div>Votre compte vient d’être connecté avec succès.</div>
        </div>

        <!-- Bloc vert premium (même logique que "Validité") -->
        <div style="margin-top:14px;font-size:12px;color:'.$slate500.';line-height:1.6;">
          <div style="padding:12px 14px;border-radius:16px;border:1px solid rgba(5,150,105,.22);
                      background:rgba(5,150,105,.06);">
            <div style="margin-bottom:8px;">
              <strong style="color:'.$green700.';">Détails de la connexion</strong>
            </div>

            <div style="display:block;">
              <div style="margin:2px 0;"><strong style="color:'.$slate700.';">Date/heure :</strong> '.$whenSafe.'</div>
              <div style="margin:2px 0;"><strong style="color:'.$slate700.';">Adresse IP :</strong> '.$ipSafe.'</div>
              <div style="margin:2px 0;"><strong style="color:'.$slate700.';">Appareil :</strong> '.$sumSafe.'</div>
            </div>
          </div>
        </div>

        <!-- User-Agent dans une "code-box" visuellement cohérente 2FA -->
        <div style="margin-top:14px;font-size:12px;color:'.$slate500.';line-height:1.6;">
          <div style="margin-bottom:8px;">
            <strong style="color:'.$slate700.';">User-Agent</strong>
            <span style="opacity:.85;">(informations techniques)</span>
          </div>

          <div style="font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;
                      font-size:12px;line-height:1.6;color:#0f172a;
                      padding:12px 14px;border-radius:16px;border:1px solid rgba(2,6,23,.10);
                      background:linear-gradient(180deg,#fff, #f8fafc);
                      word-break:break-word;">
            '.$uaSafe.'
          </div>
        </div>

        <!-- Bloc danger dans le même esprit que le mail 2FA -->
        <div style="margin-top:14px;font-size:12px;line-height:1.6;">
          <div style="padding:12px 14px;border-radius:16px;border:1px solid '.$dangerBorder.';
                      background:'.$dangerBg.';color:'.$dangerText.';">
            <strong>Ce n’était pas vous ?</strong>
            Contactez immédiatement l’administration et changez votre mot de passe.
          </div>
        </div>

        <div style="margin-top:18px;padding-top:14px;border-top:1px solid rgba(2,6,23,.08);">
          <span style="opacity:.9;color:'.$slate500.';">© '.date('Y').' CORNEE_SI — CNDT Sénégal</span>
        </div>
      </div>
    </div>
  </div>
</body></html>';
}
}

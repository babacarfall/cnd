<?php
declare(strict_types=1);

namespace App\Services;

use PHPMailer\PHPMailer\PHPMailer;

final class Mailer
{
    /** Envoi générique (conservé, + protections URL/encodage). */
    public static function send(string $to, string $subject, string $html): bool
    {
        if ($to === '') return false;

        $mail = new PHPMailer(true);
        try {
            $mail->CharSet  = 'UTF-8';
            $mail->isSMTP();
            $mail->Host     = env('SMTP_HOST', 'localhost');
            $mail->Port     = (int)env('SMTP_PORT', '25');

            $secure = strtolower((string)env('SMTP_SECURE', 'none'));
            if ($secure === 'tls') $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            if ($secure === 'ssl') $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;

            $user = env('SMTP_USER', '');
            $pass = env('SMTP_PASS', '');
            if ($user !== '' && $pass !== '') {
                $mail->SMTPAuth = true;
                $mail->Username = $user;
                $mail->Password = $pass;
            } else {
                $mail->SMTPAuth = false;
            }

            $fromAddress = env('MAIL_FROM_ADDRESS', 'noreply@cndt.mandicouba.net');
            $fromName    = env('MAIL_FROM_NAME', 'CORNEE_SI');
            $mail->setFrom($fromAddress, $fromName);

            $mail->addAddress($to);
            $mail->isHTML(true);

            // Empêche les coupures de lignes dans les URLs (certains clients cassent les liens en QP)
            $mail->Encoding = PHPMailer::ENCODING_BASE64; // au lieu de quoted-printable
            $mail->WordWrap = 0;                          // pas de wrap forcé

            $prefix = trim((string)env('MAIL_SUBJECT_PREFIX', ''));
            if ($prefix !== '' && !str_starts_with($subject, $prefix)) {
                $subject = $prefix . ' ' . $subject;
            }

            $mail->Subject = $subject;
            $mail->Body    = $html;

            // Texte brut de secours
            $mail->AltBody = self::htmlToText($html);

            return $mail->send();
        } catch (\Throwable $e) {
            // error_log($e->getMessage());
            return false;
        }
    }

    /* --------------------------------------------------------------------
     * Helpers prêts à l’emploi
     * ------------------------------------------------------------------ */

    /** Compte validé */
    public static function sendUserApprovedEmail(string $to, string $fullName): bool
    {
        $login = self::absolutize('/login');

        $title = 'Votre compte a été validé';
        $body  = <<<HTML
            <p>Bonjour <strong>{$fullName}</strong>,</p>
            <p>Votre compte a été <strong>validé</strong> par la CNDT. Vous pouvez maintenant accéder à la plateforme.</p>
            <p>Si vous n’avez pas encore défini de mot de passe, vous recevrez (ou avez déjà reçu) un email séparé avec un lien sécurisé pour le créer.</p>
            <p style="margin:18px 0">
              <a href="{$login}" style="background:#0d9488;color:#fff;text-decoration:none;padding:10px 16px;border-radius:10px;display:inline-block;">
                Se connecter
              </a>
            </p>
            <p style="font-size:12px;color:#64748b">
              Si le bouton ne s’affiche pas, copiez/collez l’URL suivante :<br>
              <span style="overflow-wrap:anywhere;word-break:break-word;">{$login}</span>
            </p>
        HTML;

        return self::send($to, $title, self::layout($title, $body));
    }

    /**
     * Créez votre mot de passe
     * $setupLink peut être relatif ou absolu → on le force en absolu.
     */
    public static function sendPasswordSetup(string $to, string $fullName, string $setupLink): bool
    {
        $setupLink = self::absolutize($setupLink);

        $title = 'Créez votre mot de passe';
        $body  = <<<HTML
            <p>Bonjour <strong>{$fullName}</strong>,</p>
            <p>Bienvenue sur la plateforme CNDT. Pour activer votre compte, <strong>vérifiez votre numéro de téléphone</strong> puis <strong>définissez votre mot de passe</strong> en suivant le lien sécurisé ci-dessous :</p>
            <p style="margin:18px 0">
              <a href="{$setupLink}" style="background:#0d9488;color:#fff;text-decoration:none;padding:10px 16px;border-radius:10px;display:inline-block;">
                Créer mon mot de passe
              </a>
            </p>
            <p style="font-size:12px;color:#64748b">
              Si le bouton ne s’affiche pas, copiez/collez l’URL suivante :<br>
              <span style="overflow-wrap:anywhere;word-break:break-word;">{$setupLink}</span>
            </p>
            <hr style="border:none;border-top:1px solid #e2e8f0;margin:16px 0"/>
            <p style="font-size:12px;color:#64748b">Ce lien est <strong>temporaire</strong> et peut expirer. Si besoin, demandez un nouvel email d’activation.</p>
        HTML;

        return self::send($to, $title, self::layout($title, $body));
    }

    /* --------------------------------------------------------------------
     * Utilitaires internes
     * ------------------------------------------------------------------ */

    /** Force une URL absolue via APP_URL si on reçoit une URL relative ou “nue”. */
    private static function absolutize(string $url): string
    {
        $url = trim($url);
        if ($url === '') return $url;

        // Si déjà http/https → OK
        if (preg_match('~^https?://~i', $url)) {
            return $url;
        }

        $base = rtrim((string)env('APP_URL', ''), '/');
        if ($base === '') {
            // Pas d’APP_URL : on tente au moins de préfixer un slash unique
            return ($url[0] ?? '') === '/' ? $url : '/'.$url;
        }

        // si "login" → "/login"
        if (($url[0] ?? '') !== '/') $url = '/'.$url;

        return $base.$url;
    }

    /** Gabarit HTML minimaliste (inchangé) */
    private static function layout(string $title, string $content): string
    {
        $brand = (string)env('MAIL_FROM_NAME', 'CORNEE_SI');
        return <<<HTML
        <!doctype html>
        <html lang="fr">
        <head>
          <meta charset="utf-8">
          <meta name="viewport" content="width=device-width,initial-scale=1">
          <title>{$title}</title>
        </head>
        <body style="margin:0;padding:0;background:#f8fafc;">
          <table role="presentation" cellspacing="0" cellpadding="0" border="0" align="center" width="100%" style="background:#f8fafc;">
            <tr><td align="center" style="padding:24px 12px;">
              <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="max-width:640px;background:#ffffff;border:1px solid #e2e8f0;border-radius:14px;box-shadow:0 8px 22px rgba(2,6,23,.06);">
                <tr>
                  <td style="padding:18px 20px;border-bottom:1px solid #e2e8f0;">
                    <div style="font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;font-weight:900;color:#0d9488;font-size:16px;">{$brand}</div>
                    <div style="font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#334155;font-size:14px;">{$title}</div>
                  </td>
                </tr>
                <tr>
                  <td style="padding:18px 20px;font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#0f172a;font-size:14px;line-height:1.6;">
                    {$content}
                  </td>
                </tr>
                <tr>
                  <td style="padding:14px 20px;border-top:1px solid #e2e8f0;font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#64748b;font-size:12px;">
                    Message automatique — merci de ne pas répondre.
                  </td>
                </tr>
              </table>
            </td></tr>
          </table>
        </body>
        </html>
        HTML;
    }

    /** HTML → texte (AltBody) */
    private static function htmlToText(string $html): string
    {
        $text = preg_replace('/\s+/', ' ', strip_tags($html));
        return html_entity_decode((string)$text ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}

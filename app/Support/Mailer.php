<?php
declare(strict_types=1);

namespace App\Support;

use PHPMailer\PHPMailer\PHPMailer;

final class Mailer
{
    /* =========================================================================
       ENV / CONFIG (copie conforme logique App\Services\Mailer, mais robuste)
       ========================================================================= */

    /**
     * Lit une variable via env() si dispo (ton projet), sinon fallback getenv().
     * + trim + enlève guillemets "..." / '...'
     */
    private static function env(string $key, ?string $default = null): ?string
    {
        try {
            if (function_exists('env')) {
                $v = env($key, $default);
            } else {
                $v = getenv($key);
                if ($v === false || $v === null) $v = $default;
            }
        } catch (\Throwable $e) {
            $v = $default;
        }

        if ($v === null) return $default;

        $v = trim((string)$v);
        if ($v === '') return $default;

        // enlève guillemets éventuels
        if (
            (str_starts_with($v, '"') && str_ends_with($v, '"')) ||
            (str_starts_with($v, "'") && str_ends_with($v, "'"))
        ) {
            $v = substr($v, 1, -1);
        }

        return $v === '' ? $default : $v;
    }

    /** Force une URL absolue via APP_URL si on reçoit une URL relative ou “nue”. */
    private static function absolutize(string $url): string
    {
        $url = trim($url);
        if ($url === '') return $url;

        if (preg_match('~^https?://~i', $url)) return $url;

        $base = rtrim((string) self::env('APP_URL', ''), '/');
        if ($base === '') {
            return (($url[0] ?? '') === '/') ? $url : ('/' . $url);
        }

        if (($url[0] ?? '') !== '/') $url = '/' . $url;
        return $base . $url;
    }

    private static function appUrl(): string
    {
        $appUrl = self::env('APP_URL');
        if ($appUrl) return rtrim($appUrl, '/');

        $scheme = $_SERVER['REQUEST_SCHEME'] ?? ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http');
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return rtrim($scheme . '://' . $host, '/');
    }

    /**
     * Identité + couleurs : defaults “style dashboard”
     * - primary: indigo (#4338ca)
     * - accent : vert header/boutons (#059669)
     * - dark   : fond sombre premium (#0b1220)
     *
     * (tu peux override via .env si besoin)
     */
    private static function brand(): array
    {
        $from  = self::env('MAIL_FROM_ADDRESS', self::env('MAIL_FROM', 'no-reply@example.com'));
        $name  = self::env('MAIL_FROM_NAME', 'CORNEE_SI');
        $reply = self::env('MAIL_REPLY_TO', $from);

        return [
            'name'     => $name,
            'from'     => $from,
            'reply_to' => $reply,

            // ✅ Defaults alignés “dashboard”
            'primary'  => self::env('MAIL_BRAND_PRIMARY', '#4338ca'), // indigo
            'accent'   => self::env('MAIL_BRAND_ACCENT',  '#059669'), // vert officiel
            'dark'     => self::env('MAIL_BRAND_DARK',    '#0b1220'),

            'muted'    => '#64748b',
            'bg'       => '#f8fafc',
            'card'     => '#ffffff',
            'border'   => '#e5e7eb',
        ];
    }

    /* =========================================================================
       ENVOI (PHPMailer SMTP) — copie conforme à App\Services\Mailer
       ========================================================================= */

    /** Alias utilisé par le contrôleur (sendHtml()). */
    public static function sendHtml(string $to, string $subject, string $html, ?string $text = null): bool
    {
        return self::send($to, $subject, $html, $text);
    }

    /**
     * Envoi HTML via SMTP_* + env() (comme App\Services\Mailer).
     * - SMTP_HOST, SMTP_PORT, SMTP_SECURE (none|tls|ssl), SMTP_USER, SMTP_PASS
     * - MAIL_FROM_ADDRESS, MAIL_FROM_NAME
     * - MAIL_SUBJECT_PREFIX (optionnel)
     */
    public static function send(string $to, string $subject, string $html, ?string $text = null): bool
    {
        $to = trim($to);
        if ($to === '') return false;

        if ($text === null) {
            $text = self::htmlToText($html);
        }

        if (!class_exists(PHPMailer::class)) {
            error_log('[Mailer] PHPMailer introuvable (autoload/composer).');
            return false;
        }

        $b = self::brand();

        $mail = new PHPMailer(true);
        try {
            $mail->CharSet = 'UTF-8';
            $mail->isSMTP();
            $mail->Host = self::env('SMTP_HOST', 'localhost');
            $mail->Port = (int) self::env('SMTP_PORT', '25');

            $secure = strtolower((string) self::env('SMTP_SECURE', 'none'));
            if ($secure === 'tls') $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            if ($secure === 'ssl') $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;

            $user = (string) self::env('SMTP_USER', '');
            $pass = (string) self::env('SMTP_PASS', '');
            if ($user !== '' && $pass !== '') {
                $mail->SMTPAuth = true;
                $mail->Username = $user;
                $mail->Password = $pass;
            } else {
                $mail->SMTPAuth = false;
            }

            $mail->setFrom($b['from'], $b['name']);
            if (!empty($b['reply_to'])) {
                $mail->addReplyTo($b['reply_to'], $b['name']);
            }

            $mail->addAddress($to);
            $mail->isHTML(true);

            // ✅ Anti-URLs cassées (copie conforme Services\Mailer)
            $mail->Encoding = PHPMailer::ENCODING_BASE64;
            $mail->WordWrap = 0;

            $prefix = trim((string) self::env('MAIL_SUBJECT_PREFIX', ''));
            if ($prefix !== '' && !str_starts_with($subject, $prefix)) {
                $subject = $prefix . ' ' . $subject;
            }

            $mail->Subject = $subject;
            $mail->Body    = $html;
            $mail->AltBody = $text;

            return $mail->send();
        } catch (\Throwable $e) {
            error_log('[Mailer][SMTP] Échec envoi à ' . $to . ' (' . $subject . ') : ' . $e->getMessage());
            return false;
        }
    }

    /* =========================================================================
       TEMPLATING PRO (style dashboard-friendly, email-safe)
       ========================================================================= */

    private static function e(?string $s): string
    {
        return htmlspecialchars($s ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function htmlToText(string $html): string
    {
        $t = str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>', '</li>'], "\n", $html);
        $t = strip_tags($t);
        $t = preg_replace("/\n{3,}/", "\n\n", (string)$t);
        $t = trim((string)$t);
        return html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function layout(string $title, string $preheader, string $bodyHtml, ?string $ctaLabel = null, ?string $ctaUrl = null): string
    {
        $b = self::brand();

        $pre = self::e($preheader);

        $cta = '';
        if ($ctaLabel && $ctaUrl) {
            $ctaUrl = self::absolutize($ctaUrl);
            $cta = '
              <div style="margin:22px 0 6px;text-align:center;">
                <a href="' . self::e($ctaUrl) . '"
                   style="display:inline-block;background:' . $b['accent'] . ';color:#ffffff;
                          text-decoration:none;font-weight:800;
                          padding:12px 18px;border-radius:12px;">
                  ' . self::e($ctaLabel) . '
                </a>
              </div>';
        }

        $loginUrl = self::absolutize('/login');

        return '
<!doctype html>
<html lang="fr">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;background:' . $b['bg'] . ';font-family:Inter,Segoe UI,Arial,sans-serif;color:#0f172a;">
  <div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">
    ' . $pre . '
  </div>

  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:' . $b['bg'] . ';padding:24px 10px;">
    <tr>
      <td align="center">
        <table role="presentation" width="640" cellspacing="0" cellpadding="0" style="max-width:640px;width:100%;">
          <tr>
            <td style="border-radius:18px;overflow:hidden;box-shadow:0 10px 30px rgba(2,6,23,.10);">

              <!-- Header: dégradé dashboard -->
              <div style="padding:18px 20px;background:linear-gradient(135deg, ' . $b['dark'] . ', ' . $b['primary'] . ');color:#fff;">
                <div style="font-weight:900;font-size:16px;letter-spacing:.2px;">' . self::e($b['name']) . '</div>
                <div style="opacity:.92;margin-top:6px;font-size:13px;">Notification système — Plateforme CNDT</div>
              </div>

              <div style="background:' . $b['card'] . ';padding:22px 22px 16px;">
                <div style="font-size:18px;font-weight:900;margin:0 0 10px;">' . self::e($title) . '</div>
                ' . $bodyHtml . '
                ' . $cta . '
                <div style="margin-top:18px;border-top:1px solid ' . $b['border'] . ';padding-top:12px;color:' . $b['muted'] . ';font-size:12.5px;line-height:1.5;">
                  <div>Portail : <a href="' . $loginUrl . '" style="color:' . $b['primary'] . ';text-decoration:none;">' . $loginUrl . '</a></div>
                  <div style="margin-top:6px;">Si vous n’êtes pas à l’origine de cette action, contactez l’administration.</div>
                </div>
              </div>

              <div style="background:#ffffff;padding:12px 18px;color:' . $b['muted'] . ';font-size:12px;text-align:center;border-top:1px solid ' . $b['border'] . ';">
                © ' . date('Y') . ' ' . self::e($b['name']) . ' — CNDT • Email automatique
              </div>

            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>';
    }

    private static function kv(string $label, string $value): string
    {
        $b = self::brand();
        return '
          <div style="margin:10px 0;padding:12px 12px;border:1px solid ' . $b['border'] . ';border-radius:14px;background:#fbfdff;">
            <div style="font-size:12px;color:' . $b['muted'] . ';font-weight:800;text-transform:uppercase;letter-spacing:.4px;">' . self::e($label) . '</div>
            <div style="margin-top:4px;font-size:14.5px;font-weight:800;color:#0f172a;">' . self::e($value) . '</div>
          </div>';
    }

    /* ====== composants email (pour rester homogène au style existant) ====== */

    private static function dashedDivider(): string
    {
        $b = self::brand();
        return '<div style="margin:18px 0;border-top:1px dashed ' . $b['border'] . ';"></div>';
    }

    private static function codeBox(string $code): string
    {
        $b = self::brand();
        return '
          <div style="text-align:center;margin:16px 0 18px;">
            <div style="display:inline-block;background:#ffffff;border:1px dashed ' . $b['border'] . ';
                        border-radius:14px;padding:12px 16px;">
              <div style="font-size:22px;font-weight:900;letter-spacing:.14em;color:#0f172a;">' . self::e($code) . '</div>
            </div>
          </div>';
    }

    private static function alertInfo(string $text): string
    {
        return '
          <div style="background:#EFF6FF;border:1px solid #BFDBFE;border-radius:14px;
                      padding:12px 14px;color:#1e3a8a;font-size:13px;line-height:1.6;margin:10px 0 14px;">
            <b>Info :</b> ' . self::e($text) . '
          </div>';
    }

    private static function alertDanger(string $text): string
    {
        return '
          <div style="background:#FEF2F2;border:1px solid #FECACA;border-radius:14px;
                      padding:12px 14px;color:#991b1b;font-size:13px;line-height:1.6;margin:10px 0 14px;">
            <b>Attention :</b> ' . self::e($text) . '
          </div>';
    }

    /* =========================================================================
       NOTIFICATIONS — UTILISATEUR (EXISTANT, conservé)
       ========================================================================= */

    public static function sendNewUserEmail(string $to, string $prenomNom, string $role, string $etabNom): bool
    {
        $body = '
          <p style="margin:0 0 12px;font-size:14.5px;line-height:1.6;">
            Bonjour <b>' . self::e($prenomNom) . '</b>,<br>
            Un compte <b>' . self::e($role) . '</b> a été créé pour l’établissement <b>' . self::e($etabNom) . '</b>.
          </p>
          ' . self::kv('Statut', 'En attente de validation CNDT') . '
          <p style="margin:10px 0 0;color:#334155;font-size:14.2px;line-height:1.6;">
            Vous recevrez un second email dès que votre compte sera activé.
          </p>
        ';

        return self::sendHtml(
            $to,
            'CNDT — Compte créé, en attente de validation',
            self::layout(
                'Compte créé — En attente de validation',
                'Votre compte CNDT a été créé et attend une validation.',
                $body,
                'Accéder au portail',
                self::absolutize('/login')
            )
        );
    }

    public static function sendUserApprovedEmail(string $to, string $prenomNom): bool
    {
        $body = '
          <p style="margin:0 0 12px;font-size:14.5px;line-height:1.6;">
            Bonjour <b>' . self::e($prenomNom) . '</b>,<br>
            Votre compte a été <b>validé par la CNDT</b>. Vous pouvez maintenant vous connecter.
          </p>
          ' . self::kv('Statut', 'Actif') . '
          <p style="font-size:12px;color:#64748b;margin:10px 0 0;">
            Si le bouton ne s’affiche pas, copiez/collez l’URL suivante :<br>
            <span style="overflow-wrap:anywhere;word-break:break-word;">' . self::e(self::absolutize('/login')) . '</span>
          </p>
        ';

        return self::sendHtml(
            $to,
            'CNDT — Compte validé',
            self::layout(
                'Compte validé',
                'Votre compte CNDT est maintenant actif.',
                $body,
                'Se connecter',
                self::absolutize('/login')
            )
        );
    }

    public static function sendUserRejectedEmail(string $to, string $prenomNom, string $reason = ''): bool
    {
        $body = '
          <p style="margin:0 0 12px;font-size:14.5px;line-height:1.6;">
            Bonjour <b>' . self::e($prenomNom) . '</b>,<br>
            Votre demande a été <b>rejetée</b> par la CNDT.
          </p>
          ' . ($reason !== '' ? self::kv('Motif', $reason) : '') . '
          <p style="margin:10px 0 0;color:#334155;font-size:14.2px;line-height:1.6;">
            Pour plus d’informations, contactez l’administration.
          </p>
        ';

        return self::sendHtml(
            $to,
            'CNDT — Demande rejetée',
            self::layout('Demande rejetée', 'Votre demande CNDT a été rejetée.', $body)
        );
    }

    public static function sendUserStatusChangedEmail(string $to, string $prenomNom, string $newStatusLabel): bool
    {
        $body = '
          <p style="margin:0 0 12px;font-size:14.5px;line-height:1.6;">
            Bonjour <b>' . self::e($prenomNom) . '</b>,<br>
            Le statut de votre compte a été mis à jour.
          </p>
          ' . self::kv('Nouveau statut', $newStatusLabel) . '
        ';

        return self::sendHtml(
            $to,
            'CNDT — Statut du compte mis à jour',
            self::layout('Statut du compte mis à jour', 'Votre statut CNDT vient de changer.', $body)
        );
    }

    public static function sendUserUpdatedEmail(string $to, string $prenomNom, string $summary = ''): bool
    {
        $body = '
          <p style="margin:0 0 12px;font-size:14.5px;line-height:1.6;">
            Bonjour <b>' . self::e($prenomNom) . '</b>,<br>
            Les informations de votre compte ont été <b>modifiées</b>.
          </p>
          ' . ($summary !== '' ? self::kv('Détails', $summary) : '') . '
        ';

        return self::sendHtml(
            $to,
            'CNDT — Informations du compte modifiées',
            self::layout('Compte mis à jour', 'Vos informations CNDT ont été modifiées.', $body)
        );
    }

    public static function sendUserArchivedEmail(string $to, string $prenomNom): bool
    {
        $body = '
          <p style="margin:0 0 12px;font-size:14.5px;line-height:1.6;">
            Bonjour <b>' . self::e($prenomNom) . '</b>,<br>
            Votre compte a été <b>archivé</b>. Vous ne pourrez plus vous connecter tant qu’il n’est pas restauré.
          </p>
          ' . self::kv('Statut', 'Archivé') . '
        ';

        return self::sendHtml(
            $to,
            'CNDT — Compte archivé',
            self::layout('Compte archivé', 'Votre compte CNDT a été archivé.', $body)
        );
    }

    public static function sendUserRestoredEmail(string $to, string $prenomNom): bool
    {
        $body = '
          <p style="margin:0 0 12px;font-size:14.5px;line-height:1.6;">
            Bonjour <b>' . self::e($prenomNom) . '</b>,<br>
            Votre compte a été <b>restauré</b>. Vous pouvez à nouveau vous connecter.
          </p>
          ' . self::kv('Statut', 'Actif') . '
          <p style="font-size:12px;color:#64748b;margin:10px 0 0;">
            Si le bouton ne s’affiche pas, copiez/collez l’URL suivante :<br>
            <span style="overflow-wrap:anywhere;word-break:break-word;">' . self::e(self::absolutize('/login')) . '</span>
          </p>
        ';

        return self::sendHtml(
            $to,
            'CNDT — Compte restauré',
            self::layout('Compte restauré', 'Votre compte CNDT est de nouveau actif.', $body, 'Se connecter', self::absolutize('/login'))
        );
    }

    public static function sendUserPasswordResetEmail(string $to, string $prenomNom, string $plainPassword): bool
    {
        $body = '
          <p style="margin:0 0 12px;font-size:14.5px;line-height:1.6;">
            Bonjour <b>' . self::e($prenomNom) . '</b>,<br>
            Une <b>réinitialisation</b> de votre mot de passe a été effectuée.
          </p>
          ' . self::kv('Nouveau mot de passe', $plainPassword) . '
          <p style="margin:10px 0 0;color:#334155;font-size:14.2px;line-height:1.6;">
            Nous vous recommandons de le modifier après connexion.
          </p>
          <p style="font-size:12px;color:#64748b;margin:10px 0 0;">
            Portail : <span style="overflow-wrap:anywhere;word-break:break-word;">' . self::e(self::absolutize('/login')) . '</span>
          </p>
        ';

        return self::sendHtml(
            $to,
            'CNDT — Réinitialisation du mot de passe',
            self::layout('Mot de passe réinitialisé', 'Un nouveau mot de passe a été généré.', $body, 'Se connecter', self::absolutize('/login'))
        );
    }

    /** Email "audit" à l'acteur (admin connecté). */
    public static function sendActorAuditEmail(string $toActor, string $actorName, string $actionLabel, string $targetLabel, array $meta = []): bool
    {
        $metaHtml = '';
        foreach ($meta as $k => $v) {
            $metaHtml .= self::kv((string)$k, (string)$v);
        }

        $body = '
          <p style="margin:0 0 12px;font-size:14.5px;line-height:1.6;">
            Bonjour <b>' . self::e($actorName) . '</b>,<br>
            Action enregistrée : <b>' . self::e($actionLabel) . '</b>
          </p>
          ' . self::kv('Cible', $targetLabel) . '
          ' . $metaHtml . '
        ';

        return self::sendHtml(
            $toActor,
            'CNDT — Journal d’action : ' . $actionLabel,
            self::layout('Journal d’action', 'Confirmation de votre action dans le système CNDT.', $body)
        );
    }

    /** Helper : envoie aux 2 (cible + acteur). */
    public static function notifyTwoPartiesOnUserAction(
        string $targetEmail,
        string $targetFullName,
        string $actorEmail,
        string $actorName,
        string $actionLabel,
        string $context = ''
    ): void {
        $targetBody = '
          <p style="margin:0 0 12px;font-size:14.5px;line-height:1.6;">
            Bonjour <b>' . self::e($targetFullName) . '</b>,<br>
            Une action a été effectuée sur votre compte : <b>' . self::e($actionLabel) . '</b>.
          </p>
          ' . ($context !== '' ? self::kv('Détails', $context) : '') . '
        ';

        self::sendHtml(
            $targetEmail,
            'CNDT — ' . $actionLabel,
            self::layout($actionLabel, 'Une action CNDT a été effectuée sur votre compte.', $targetBody)
        );

        if (trim($actorEmail) !== '') {
            self::sendActorAuditEmail($actorEmail, $actorName, $actionLabel, $targetFullName, [
                'Email cible' => $targetEmail,
            ] + ($context !== '' ? ['Détails' => $context] : []));
        }
    }

    /* =========================================================================
       AJOUTS — ADMIN SECTORIEL / AUTH (2FA + création compte)
       ========================================================================= */

    /** Email 2FA (code OTP). */
    public static function send2FACodeEmail(string $to, string $prenomNom, string $code, int $minutesValid = 10): bool
    {
        $body = '
          <p style="margin:0 0 10px;font-size:14.5px;line-height:1.6;color:#334155;">
            Bonjour <b>' . self::e($prenomNom) . '</b>,<br>
            Voici votre code de vérification :
          </p>
          ' . self::codeBox($code) . '
          ' . self::alertInfo('Ce code expire dans ' . (int)$minutesValid . ' minutes.') . '
          ' . self::alertDanger('Si vous n’êtes pas à l’origine de cette tentative, ignorez ce message et contactez l’administration.') . '
        ';

        return self::sendHtml(
            $to,
            'CNDT — Code de vérification',
            self::layout('Vérification 2FA', 'Votre code de connexion CNDT.', $body)
        );
    }

    /** Email création compte avec mot de passe temporaire (utile Directeur/Médecin). */
    public static function sendUserAccountCreatedWithTempPasswordEmail(
        string $to,
        string $prenomNom,
        string $role,
        string $etabNom,
        string $plainPassword
    ): bool {
        $login = self::absolutize('/login');

        $body = '
          <p style="margin:0 0 10px;font-size:14.5px;line-height:1.6;color:#334155;">
            Bonjour <b>' . self::e($prenomNom) . '</b>,<br>
            Votre compte <b>' . self::e($role) . '</b> a été créé pour l’établissement <b>' . self::e($etabNom) . '</b>.
          </p>
          ' . self::kv('Accès', 'Mot de passe temporaire') . '
          ' . self::codeBox($plainPassword) . '
          ' . self::alertInfo('Connectez-vous puis modifiez votre mot de passe dès que possible.') . '
          ' . self::dashedDivider() . '
          <p style="font-size:12px;color:#64748b;margin:10px 0 0;">
            Portail : <span style="overflow-wrap:anywhere;word-break:break-word;">' . self::e($login) . '</span>
          </p>
        ';

        return self::sendHtml(
            $to,
            'CNDT — Compte créé (' . $role . ')',
            self::layout('Compte créé', 'Votre compte CNDT a été créé.', $body, 'Se connecter', $login)
        );
    }

    /** Variante “pending” (si tu veux un email séparé, sinon tu as déjà sendNewUserEmail). */
    public static function sendRegistrationPendingEmail(string $to, string $prenomNom, string $role, string $etabNom): bool
    {
        $body = '
          <p style="margin:0 0 10px;font-size:14.5px;line-height:1.6;color:#334155;">
            Bonjour <b>' . self::e($prenomNom) . '</b>,<br>
            Votre compte (<b>' . self::e($role) . '</b>) pour <b>' . self::e($etabNom) . '</b> est en attente de validation CNDT.
          </p>
          ' . self::kv('Statut', 'En attente de validation') . '
          ' . self::alertInfo('Vous recevrez un email dès que votre compte sera activé.') . '
        ';

        return self::sendHtml(
            $to,
            'CNDT — En attente de validation',
            self::layout('Compte en attente', 'Votre compte attend une validation.', $body, 'Accéder au portail', self::absolutize('/login'))
        );
    }

    /* =========================================================================
       NOTIFICATIONS — ETABLISSEMENTS / GREFFONS / VALIDATIONS (EXISTANT, conservé)
       ========================================================================= */

    public static function notifyCndt(string $subject, string $messageHtml): void
    {
        $to = trim((string) self::env('CNDT_NOTIFY_EMAIL', ''));
        if ($to === '') {
            error_log('[Mailer] CNDT_NOTIFY_EMAIL non défini ; notification: ' . $subject);
            return;
        }
        self::sendHtml($to, $subject, self::layout($subject, $subject, $messageHtml));
    }

    public static function sendEtablissementActionEmail(string $to, string $recipientName, string $actionLabel, string $etabNom, string $details = ''): bool
    {
        $body = '
          <p style="margin:0 0 12px;font-size:14.5px;line-height:1.6;">
            Bonjour <b>' . self::e($recipientName) . '</b>,<br>
            Mise à jour établissement : <b>' . self::e($actionLabel) . '</b>.
          </p>
          ' . self::kv('Établissement', $etabNom) . '
          ' . ($details !== '' ? self::kv('Détails', $details) : '') . '
        ';

        return self::sendHtml(
            $to,
            'CNDT — Établissement : ' . $actionLabel,
            self::layout('Établissement — ' . $actionLabel, 'Action sur un établissement (CNDT).', $body)
        );
    }

    public static function sendGreffonActionEmail(string $to, string $recipientName, string $actionLabel, string $greffonNom, string $details = ''): bool
    {
        $body = '
          <p style="margin:0 0 12px;font-size:14.5px;line-height:1.6;">
            Bonjour <b>' . self::e($recipientName) . '</b>,<br>
            Mise à jour greffon : <b>' . self::e($actionLabel) . '</b>.
          </p>
          ' . self::kv('Greffon', $greffonNom) . '
          ' . ($details !== '' ? self::kv('Détails', $details) : '') . '
        ';

        return self::sendHtml(
            $to,
            'CNDT — Greffon : ' . $actionLabel,
            self::layout('Greffon — ' . $actionLabel, 'Action sur un greffon (CNDT).', $body)
        );
    }

    public static function sendValidationEmail(string $to, string $recipientName, string $objet, string $decisionLabel, string $details = ''): bool
    {
        $body = '
          <p style="margin:0 0 12px;font-size:14.5px;line-height:1.6;">
            Bonjour <b>' . self::e($recipientName) . '</b>,<br>
            Décision : <b>' . self::e($decisionLabel) . '</b>
          </p>
          ' . self::kv('Objet', $objet) . '
          ' . ($details !== '' ? self::kv('Détails', $details) : '') . '
        ';

        return self::sendHtml(
            $to,
            'CNDT — ' . $objet . ' : ' . $decisionLabel,
            self::layout($objet . ' — ' . $decisionLabel, 'Décision CNDT', $body)
        );
    }
}

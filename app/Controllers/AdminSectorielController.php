<?php
declare(strict_types=1);

namespace App\Controllers;

use PDO;
use PDOException;
use App\Support\BaseController;         // flash(), view(), redirect() si dispo
use App\Services\Mailer;                // Mailer::send($to,$subject,$html)
use App\Services\SecurityHeaders;

final class AdminSectorielController extends BaseController
{
    public function __construct(private PDO $pdo)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();

        if (empty($_SESSION['logged_in'])) { header('Location:/login'); exit; }

        $role = (string)($_SESSION['role'] ?? '');
        if ($role !== 'ADMIN_SECTORIEL') {
            http_response_code(403);
            exit('Accès réservé Admin sectoriel');
        }
    }

    /* ============================================================
     *  DASHBOARD
     * ============================================================ */

    /** Dashboard Admin sectoriel */
    public function index(): void
    {
        SecurityHeaders::apply();

        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        if ($eid <= 0) { http_response_code(403); exit('Établissement non défini'); }

        $etab = $this->fetchEtab($eid);

        // ⚠️ On ramène tout (actifs + archivés) : le filtre est géré côté UI via tabs.
        $uSt = $this->pdo->prepare("
            SELECT u.*
            FROM utilisateurs u
            WHERE u.etablissement_id = :eid
              AND u.role <> 'CNDT'
            ORDER BY u.id DESC
        ");
        $uSt->execute([':eid' => $eid]);
        $users = $uSt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // KPI: on exclut les archivés des compteurs "actifs" logiques
        $qActifs = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM utilisateurs
            WHERE etablissement_id=:eid
              AND COALESCE(archive_le,'') = ''
              AND actif=1
        ");
        $qActifs->execute([':eid' => $eid]);
        $actifs = (int)$qActifs->fetchColumn();

        $qAttente = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM utilisateurs
            WHERE etablissement_id=:eid
              AND COALESCE(archive_le,'') = ''
              AND COALESCE(cndt_validation,0)=0
        ");
        $qAttente->execute([':eid' => $eid]);
        $enAttente = (int)$qAttente->fetchColumn();

        $kpis = [
            'users'      => count($users),
            'actifs'     => $actifs,
            'en_attente' => $enAttente,
        ];

        $this->view('admin_secteur/dashboard', [
            'prenom_nom' => (string)($_SESSION['prenom_nom'] ?? ''),
            'etab'       => $etab,
            'kpis'       => $kpis,
            'users'      => $users,
            'csrf'       => (string)($_SESSION['csrf'] ?? ''),
        ]);
    }

    /* ============================================================
     *  CREATE
     * ============================================================ */

    /** Création Directeur (aucun privilège, 1 seul par établissement) */
    public function storeDirecteur(): void
    {
        $this->storeUserForMyEtab('DIRECTEUR', false, true);
    }

    /** Création Médecin (privilèges limités par l’établissement) */
    public function storeMedecin(): void
    {
        $this->storeUserForMyEtab('MEDECIN', true, false);
    }

    /* ============================================================
     *  UPDATE / ACTIONS
     * ============================================================ */

    /** Mise à jour d’un utilisateur (nom, email, tel, privilèges clampés) */
    public function updateUser(): void
    {
        SecurityHeaders::apply();
        $this->assertPostWithCsrf();

        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $id  = (int)($_POST['id'] ?? 0);
        if ($eid<=0 || $id<=0) { $this->flash('Paramètres invalides.'); $this->redirect('/admin-secteur'); }

        // sécurité établissement + refuse toucher ADMIN_SECTORIEL
        $target = $this->fetchUserInMyEtabOrFail($id, $eid);
        if (strtoupper((string)$target['role']) === 'ADMIN_SECTORIEL') {
            $this->flash("Action non autorisée sur ADMIN_SECTORIEL.");
            $this->redirect('/admin-secteur');
        }

        $etab = $this->fetchEtab($eid);

        $nom    = $this->cleanText($_POST['nom'] ?? '');
        $prenom = $this->cleanText($_POST['prenom'] ?? '');
        $email  = $this->normalizeEmail($_POST['email'] ?? '');
        $tel    = $this->cleanPhone($_POST['telephone'] ?? '');

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flash('Email invalide.'); $this->redirect('/admin-secteur');
        }

        // Directeur : pas de privilèges configurables
        $isDir = (strtoupper((string)$target['role']) === 'DIRECTEUR');

        $flags = [
            'd' => !$isDir && isset($_POST['u_peu_inscrire_donneur'])  ? 1 : 0,
            'r' => !$isDir && isset($_POST['u_peu_inscrire_receveur']) ? 1 : 0,
            'p' => !$isDir && isset($_POST['u_peu_prelever'])          ? 1 : 0,
            't' => !$isDir && isset($_POST['u_peu_transporter'])       ? 1 : 0,
            's' => !$isDir && isset($_POST['u_peu_suivi'])             ? 1 : 0,
        ];
        $flags = $isDir ? ['d'=>0,'r'=>0,'p'=>0,'t'=>0,'s'=>0] : $this->clampByEtab($flags, $etab);

        $sql = "UPDATE utilisateurs
                SET nom=:nom, prenom=:pre, email=:mail, telephone=:tel,
                    u_peu_inscrire_donneur=:d, u_peu_inscrire_receveur=:r,
                    u_peu_prelever=:p, u_peu_transporter=:t, u_peu_suivi=:s
                WHERE id=:id AND etablissement_id=:eid LIMIT 1";

        try {
            $ok = $this->pdo->prepare($sql)->execute([
                ':nom'=>$nom, ':pre'=>$prenom, ':mail'=>$email, ':tel'=>$tel,
                ':d'=>$flags['d'], ':r'=>$flags['r'], ':p'=>$flags['p'], ':t'=>$flags['t'], ':s'=>$flags['s'],
                ':id'=>$id, ':eid'=>$eid
            ]);

            $this->audit('update', 'utilisateurs', $id, 'Maj user + privilèges');
            $this->flash($ok ? 'Utilisateur mis à jour.' : 'Échec mise à jour.');
        } catch (PDOException $e) {
            if ($this->isDuplicateKey($e)) {
                $this->flash('Cet email est déjà utilisé.');
            } else {
                throw $e;
            }
        }

        $this->redirect('/admin-secteur');
    }

    /** Activer/Désactiver un utilisateur (uniquement non archivé) */
    public function toggleUser(): void
    {
        SecurityHeaders::apply();
        $this->assertPostWithCsrf();

        $eid  = (int)($_SESSION['etablissement_id'] ?? 0);
        $id   = (int)($_POST['id'] ?? 0);
        $act  = (int)($_POST['actif'] ?? 0);
        if ($eid<=0 || $id<=0) { $this->flash('Paramètres invalides.'); $this->redirect('/admin-secteur'); }

        $target = $this->fetchUserInMyEtabOrFail($id, $eid);
        if (strtoupper((string)$target['role']) === 'ADMIN_SECTORIEL') {
            $this->flash("Action non autorisée sur ADMIN_SECTORIEL.");
            $this->redirect('/admin-secteur');
        }
        if (!empty($target['archive_le'])) {
            $this->flash("Utilisateur archivé : action impossible.");
            $this->redirect('/admin-secteur');
        }

        $ok = $this->pdo->prepare("UPDATE utilisateurs SET actif=:a WHERE id=:id AND etablissement_id=:eid LIMIT 1")
                        ->execute([':a'=>$act?1:0, ':id'=>$id, ':eid'=>$eid]);

        $this->audit('toggle', 'utilisateurs', $id, 'Toggle actif=' . ($act?1:0));
        $this->flash($ok ? 'Statut mis à jour.' : 'Échec statut.');
        $this->redirect('/admin-secteur');
    }

    /** Archiver (désactive et met archive_le) */
    public function archiveUser(): void
    {
        SecurityHeaders::apply();
        $this->assertPostWithCsrf();

        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $id  = (int)($_POST['id'] ?? 0);
        if ($eid<=0 || $id<=0) { $this->flash('Paramètres invalides.'); $this->redirect('/admin-secteur'); }

        $target = $this->fetchUserInMyEtabOrFail($id, $eid);
        if (strtoupper((string)$target['role']) === 'ADMIN_SECTORIEL') {
            $this->flash("Action non autorisée sur ADMIN_SECTORIEL.");
            $this->redirect('/admin-secteur');
        }

        $ok = $this->pdo->prepare("
            UPDATE utilisateurs
            SET archive_le = COALESCE(archive_le, NOW()),
                actif = 0
            WHERE id = :id AND etablissement_id = :eid
            LIMIT 1
        ")->execute([':id'=>$id, ':eid'=>$eid]);

        $this->audit('archive', 'utilisateurs', $id, 'Archive user');
        $this->flash($ok ? 'Utilisateur archivé.' : 'Échec archivage.');
        $this->redirect('/admin-secteur');
    }

    /** Restaurer (vide archive_le, remet actif=1) */
    public function restoreUser(): void
    {
        SecurityHeaders::apply();
        $this->assertPostWithCsrf();

        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $id  = (int)($_POST['id'] ?? 0);
        if ($eid<=0 || $id<=0) { $this->flash('Paramètres invalides.'); $this->redirect('/admin-secteur'); }

        $target = $this->fetchUserInMyEtabOrFail($id, $eid);
        if (strtoupper((string)$target['role']) === 'ADMIN_SECTORIEL') {
            $this->flash("Action non autorisée sur ADMIN_SECTORIEL.");
            $this->redirect('/admin-secteur');
        }

        $ok = $this->pdo->prepare("
            UPDATE utilisateurs
            SET archive_le = NULL,
                actif = 1
            WHERE id = :id AND etablissement_id = :eid
            LIMIT 1
        ")->execute([':id'=>$id, ':eid'=>$eid]);

        $this->audit('restore', 'utilisateurs', $id, 'Restore user');
        $this->flash($ok ? 'Utilisateur restauré.' : 'Échec restauration.');
        $this->redirect('/admin-secteur');
    }

    /** Suppression d’un utilisateur de l’établissement */
    public function destroyUser(): void
    {
        SecurityHeaders::apply();
        $this->assertPostWithCsrf();

        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $id  = (int)($_POST['id'] ?? 0);
        if ($eid<=0 || $id<=0) { $this->flash('Paramètres invalides.'); $this->redirect('/admin-secteur'); }

        $target = $this->fetchUserInMyEtabOrFail($id, $eid);
        if (strtoupper((string)$target['role']) === 'ADMIN_SECTORIEL') {
            $this->flash("Action non autorisée sur ADMIN_SECTORIEL.");
            $this->redirect('/admin-secteur');
        }

        $ok = $this->pdo->prepare("DELETE FROM utilisateurs WHERE id=:id AND etablissement_id=:eid LIMIT 1")
                        ->execute([':id'=>$id, ':eid'=>$eid]);

        $this->audit('delete', 'utilisateurs', $id, 'Delete user');
        $this->flash($ok ? 'Utilisateur supprimé.' : 'Échec suppression.');
        $this->redirect('/admin-secteur');
    }

    /* ============================================================
     *  RESET PASSWORD (NEW)
     * ============================================================ */

    /** POST /admin-secteur/user/reset-password */
    public function resetPassword(): void
    {
        SecurityHeaders::apply();
        $this->assertPostWithCsrf();

        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $id  = (int)($_POST['id'] ?? 0);
        if ($eid<=0 || $id<=0) { $this->flash('Paramètres invalides.'); $this->redirect('/admin-secteur'); }

        $target = $this->fetchUserInMyEtabOrFail($id, $eid);
        if (strtoupper((string)$target['role']) === 'ADMIN_SECTORIEL') {
            $this->flash("Action non autorisée sur ADMIN_SECTORIEL.");
            $this->redirect('/admin-secteur');
        }
        if (!empty($target['archive_le'])) {
            $this->flash("Utilisateur archivé : reset non autorisé.");
            $this->redirect('/admin-secteur');
        }

        $email = (string)($target['email'] ?? '');
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flash("Email utilisateur invalide.");
            $this->redirect('/admin-secteur');
        }

        // config
        $ttlMin = 30; // tu peux mettre env('RESET_TTL_MIN',30)
        $token  = $this->randomToken(32);
        $hash   = hash('sha256', $token);
        $expire = (new \DateTime('now', new \DateTimeZone('UTC')))
            ->modify("+{$ttlMin} minutes")
            ->format('Y-m-d H:i:s');

        try {
            $this->pdo->beginTransaction();

            // Consommer anciens tokens actifs
            $this->pdo->prepare("UPDATE password_reset_tokens SET consomme=1 WHERE utilisateur_id=:uid AND consomme=0")
                      ->execute([':uid'=>$id]);

            // Insérer nouveau
            $creator = (int)($_SESSION['id'] ?? 0);
            $st = $this->pdo->prepare("
                INSERT INTO password_reset_tokens (utilisateur_id, token_hash, expire_le, consomme, cree_par)
                VALUES (:uid, :th, :exp, 0, :cp)
            ");
            $st->execute([
                ':uid' => $id,
                ':th'  => $hash,
                ':exp' => $expire,
                ':cp'  => $creator > 0 ? $creator : null
            ]);

            $this->audit('reset_password', 'utilisateurs', $id, 'Création token reset');
            $this->pdo->commit();

        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            $this->flash("Erreur création token reset.");
            $this->redirect('/admin-secteur');
        }

        // URL absolue
        $link = $this->absoluteUrl('/reset-password?token=' . urlencode($token));

        // Email
        $subject = "Réinitialisation de votre mot de passe – Plateforme CNDT";
        $html = $this->buildResetEmailHtml(
            trim((string)$target['prenom'] . ' ' . (string)$target['nom']),
            $link,
            $ttlMin
        );

        try {
            Mailer::send($email, $subject, $html);
            $this->flash("Lien de réinitialisation envoyé à {$email}.");
        } catch (\Throwable $e) {
            // Token créé mais mail KO
            $this->flash("Token reset créé mais email non envoyé (vérifier SMTP).");
        }

        $this->redirect('/admin-secteur');
    }

    /* ============================================================
     *  HELPERS PRIVÉS
     * ============================================================ */

    private function assertPostWithCsrf(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            exit('POST requis');
        }

        $sess = (string)($_SESSION['csrf'] ?? '');
        $posted = (string)($_POST['csrf'] ?? '');

        if ($sess === '' || $posted === '' || !hash_equals($sess, $posted)) {
            $this->flash('Session expirée (CSRF). Veuillez réessayer.');
            $this->redirect('/admin-secteur');
        }
    }

    private function fetchEtab(int $eid): array
    {
        $st = $this->pdo->prepare("SELECT * FROM etablissements WHERE id=:id LIMIT 1");
        $st->execute([':id' => $eid]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function fetchUserInMyEtabOrFail(int $uid, int $eid): array
    {
        $st = $this->pdo->prepare("
            SELECT *
            FROM utilisateurs
            WHERE id=:id AND etablissement_id=:eid
            LIMIT 1
        ");
        $st->execute([':id'=>$uid, ':eid'=>$eid]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if (!$u) {
            $this->flash("Utilisateur introuvable / hors établissement.");
            $this->redirect('/admin-secteur');
        }
        return $u;
    }

    /**
     * Crée un utilisateur pour mon établissement :
     * - REFUSE si email existe (global).
     * - Si uniqueDirector=true, REFUSE s’il existe déjà un Directeur pour l’établissement.
     * - allowFlags=false pour DIRECTEUR.
     * - Envoie un email d’invitation avec URL absolue complète.
     */
    private function storeUserForMyEtab(string $role, bool $allowFlags = true, bool $uniqueDirector = false): void
    {
        SecurityHeaders::apply();
        $this->assertPostWithCsrf();

        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        if ($eid<=0) { $this->flash('Établissement manquant.'); $this->redirect('/admin-secteur'); }

        $etab = $this->fetchEtab($eid);

        $prenom = $this->cleanText($_POST['prenom'] ?? '');
        $nom    = $this->cleanText($_POST['nom'] ?? '');
        $email  = $this->normalizeEmail($_POST['email'] ?? '');
        $tel    = $this->cleanPhone($_POST['telephone'] ?? '');

        if ($prenom==='' || $nom==='' || $email==='') {
            $this->flash('Champs requis manquants.'); $this->redirect('/admin-secteur');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flash('Email invalide.'); $this->redirect('/admin-secteur');
        }

        if ($uniqueDirector) {
            $chk = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM utilisateurs
                WHERE etablissement_id=:eid
                  AND role='DIRECTEUR'
                  AND COALESCE(archive_le,'') = ''
            ");
            $chk->execute([':eid'=>$eid]);
            if ((int)$chk->fetchColumn() > 0) {
                $this->flash('Un Directeur existe déjà pour cet établissement.');
                $this->redirect('/admin-secteur');
            }
        }

        $flags = [
            'd' => $allowFlags && isset($_POST['u_peu_inscrire_donneur'])  ? 1 : 0,
            'r' => $allowFlags && isset($_POST['u_peu_inscrire_receveur']) ? 1 : 0,
            'p' => $allowFlags && isset($_POST['u_peu_prelever'])          ? 1 : 0,
            't' => $allowFlags && isset($_POST['u_peu_transporter'])       ? 1 : 0,
            's' => $allowFlags && isset($_POST['u_peu_suivi'])             ? 1 : 0,
        ];
        $flags = $allowFlags ? $this->clampByEtab($flags, $etab) : ['d'=>0,'r'=>0,'p'=>0,'t'=>0,'s'=>0];

        // Unicité email (globale)
        $sel = $this->pdo->prepare("SELECT id FROM utilisateurs WHERE LOWER(email)=:mail LIMIT 1");
        $sel->execute([':mail' => $email]);
        if ($sel->fetch(PDO::FETCH_ASSOC)) {
            $this->flash("Cet email est déjà utilisé par un utilisateur existant.");
            $this->redirect('/admin-secteur');
        }

        // Mot de passe jetable
        $hash = password_hash(bin2hex(random_bytes(6)), PASSWORD_DEFAULT);

        try {
            $this->pdo->beginTransaction();

            $ins = $this->pdo->prepare("
                INSERT INTO utilisateurs
                (nom,prenom,email,telephone,mot_de_passe_hash,role,etablissement_id,actif,
                 u_peu_inscrire_donneur,u_peu_inscrire_receveur,u_peu_prelever,u_peu_transporter,u_peu_suivi,
                 cndt_validation, archive_le)
                VALUES
                (:nom,:pre,:mail,:tel,:hash,:role,:eid,0,:d,:r,:p,:t,:s,0,NULL)
            ");
            $ins->execute([
                ':nom'=>$nom, ':pre'=>$prenom, ':mail'=>$email, ':tel'=>$tel,
                ':hash'=>$hash, ':role'=>$role, ':eid'=>$eid,
                ':d'=>$flags['d'], ':r'=>$flags['r'], ':p'=>$flags['p'], ':t'=>$flags['t'], ':s'=>$flags['s'],
            ]);
            $newId = (int)$this->pdo->lastInsertId();

            // Code email twofa_codes (48h)
            $code = (string)random_int(100000, 999999);
            $expire = (new \DateTime('+48 hours'))->format('Y-m-d H:i:s');

            $st = $this->pdo->prepare("
                INSERT INTO twofa_codes (utilisateur_id, canal, code, expire_le, `consommé`)
                VALUES (:uid, 'EMAIL', :code, :exp, 0)
            ");
            $st->execute([':uid'=>$newId, ':code'=>$code, ':exp'=>$expire]);

            $link = $this->absoluteUrl('/password/setup?uid=' . $newId . '&code=' . urlencode($code));

            $subject = "Créez votre mot de passe – Plateforme CNDT";
            $html = $this->buildInviteEmailHtml(
                $prenom.' '.$nom,
                (string)($etab['nom'] ?? ''),
                $role,
                $link
            );

            Mailer::send($email, $subject, $html);

            $this->notifyCndtCreation($etab, $prenom, $nom, $role, $email);
            $this->audit('create', 'utilisateurs', $newId, 'Création utilisateur + invitation mot de passe');

            $this->pdo->commit();

            $this->flash('Utilisateur créé, invitation envoyée. Dossier soumis à validation CNDT.');
            $this->redirect('/admin-secteur');

        } catch (PDOException $e) {
            $this->pdo->rollBack();
            if ($this->isDuplicateKey($e)) {
                $this->flash('Email déjà utilisé.');
                $this->redirect('/admin-secteur');
            }
            throw $e;
        }
    }

    /** Clamp des privilèges par rapport à l’établissement */
    private function clampByEtab(array $flags, array $etab): array
    {
        $flags['d'] = ($etab['peu_inscrire_donneur']  ?? 0) ? ($flags['d'] ? 1 : 0) : 0;
        $flags['r'] = ($etab['peu_inscrire_receveur'] ?? 0) ? ($flags['r'] ? 1 : 0) : 0;
        $flags['p'] = ($etab['peu_prelever']          ?? 0) ? ($flags['p'] ? 1 : 0) : 0;
        $flags['t'] = ($etab['peu_transporter']       ?? 0) ? ($flags['t'] ? 1 : 0) : 0;
        $flags['s'] = ($etab['peu_suivi']             ?? 0) ? ($flags['s'] ? 1 : 0) : 0;

        if (($etab['type'] ?? '') === 'LABORATOIRE') {
            $flags['d'] = 0; $flags['r'] = 0; $flags['p'] = 0; $flags['s'] = 0;
        }
        return $flags;
    }

    private function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email), 'UTF-8');
    }

    private function cleanText(string $s): string
    {
        $s = trim($s);
        $s = preg_replace('/\s{2,}/u', ' ', $s) ?? $s;
        return $s;
    }

    private function cleanPhone(string $s): string
    {
        $s = trim($s);
        $s = preg_replace('/[^0-9+]/', '', $s) ?? $s;
        return $s;
    }

    private function isDuplicateKey(PDOException $e): bool
    {
        if ($e->getCode() !== '23000') return false;
        $msg = $e->getMessage() ?? '';
        return (strpos($msg, '1062') !== false);
    }

    private function userExists(int $uid): bool
    {
        if ($uid <= 0) return false;
        $st = $this->pdo->prepare("SELECT 1 FROM utilisateurs WHERE id=:id LIMIT 1");
        $st->execute([':id' => $uid]);
        return (bool)$st->fetchColumn();
    }

    private function audit(string $action, string $entite, int $entiteId, string $detail): void
    {
        try {
            $uid = (int)($_SESSION['id'] ?? 0);
            $ip  = ($_SERVER['REMOTE_ADDR'] ?? null);
            $uidParam = $this->userExists($uid) ? $uid : null;

            $st = $this->pdo->prepare("
                INSERT INTO journal_audit (utilisateur_id, action, entite, entite_id, detail, ip)
                VALUES (:uid, :action, :ent, :eid, :detail, :ip)
            ");
            if ($uidParam === null) $st->bindValue(':uid', null, PDO::PARAM_NULL);
            else $st->bindValue(':uid', $uidParam, PDO::PARAM_INT);

            $st->bindValue(':action', $action);
            $st->bindValue(':ent', $entite);
            $st->bindValue(':eid', (string)$entiteId);
            $st->bindValue(':detail', $detail);
            $st->bindValue(':ip', $ip);
            $st->execute();
        } catch (\Throwable $e) {
            // noop
        }
    }

    /** URL absolue complète */
    private function absoluteUrl(string $pathOrQuery): string
    {
        $base = rtrim((string)getenv('APP_URL') ?: '', '/');
        if ($base === '') {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == '443');
            $scheme = $https ? 'https' : 'http';
            $host = (string)($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost'));
            $base = $scheme . '://' . $host;
        }
        if ($pathOrQuery !== '' && $pathOrQuery[0] !== '/') $pathOrQuery = '/' . $pathOrQuery;
        return $base . $pathOrQuery;
    }

    private function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

    private function buildInviteEmailHtml(string $fullName, string $etabNom, string $role, string $link): string
    {
        $accent = '#14b8a6';
        $ink    = '#0f172a';
        $muted  = '#475569';

        return '
<!DOCTYPE html><html><head><meta charset="utf-8"></head>
<body style="background:#f8fafc;padding:24px;font-family:Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:'.$ink.'">
  <table role="presentation" style="max-width:640px;margin:0 auto;background:#ffffff;border-radius:16px;box-shadow:0 8px 22px rgba(2,6,23,.07);overflow:hidden">
    <tr>
      <td style="padding:24px 24px 0 24px;background:linear-gradient(180deg,'.$accent.',#0f766e);color:#fff">
        <h1 style="margin:0;font-size:20px;line-height:1.2">Plateforme CNDT</h1>
        <p style="margin:6px 0 0 0;opacity:.95">Création de votre mot de passe</p>
      </td>
    </tr>
    <tr>
      <td style="padding:24px">
        <p style="margin:0 0 12px 0">Bonjour <strong>'.$this->e($fullName).'</strong>,</p>
        <p style="margin:0 0 12px 0;color:'.$muted.'">
          Un compte <strong>'.$this->e($role).'</strong> vient d\'être créé pour l\'établissement
          <strong>'.$this->e($etabNom).'</strong>.
        </p>
        <p style="margin:0 0 12px 0;color:'.$muted.'">Veuillez définir votre mot de passe en cliquant sur le bouton ci-dessous :</p>
        <p style="margin:18px 0">
          <a href="'.$this->e($link).'"
             style="display:inline-block;background:'.$accent.';color:#fff;text-decoration:none;font-weight:700;
                    padding:12px 18px;border-radius:12px;box-shadow:0 10px 24px rgba(20,184,166,.25)">
            Créer mon mot de passe
          </a>
        </p>
        <p style="margin:12px 0 0 0;font-size:13px;color:'.$muted.'">
          Si le bouton ne fonctionne pas, copiez-collez ce lien dans votre navigateur :<br>
          <span style="word-break:break-all">'.$this->e($link).'</span>
        </p>
        <hr style="border:none;border-top:1px solid #e2e8f0;margin:24px 0">
        <p style="margin:0;font-size:12px;color:'.$muted.'">Ce lien est valable 48 heures.</p>
      </td>
    </tr>
  </table>
</body></html>';
    }

    /** Email reset (même style premium) */
    private function buildResetEmailHtml(string $fullName, string $link, int $ttlMin): string
    {
        $name = $this->e($fullName ?: 'Bonjour');
        $url  = $this->e($link);

        return '
<!doctype html><html><head><meta charset="utf-8"></head>
<body style="margin:0;background:#F5F7FB;font-family:Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#111827;">
  <div style="max-width:640px;margin:0 auto;padding:24px;">
    <div style="background:linear-gradient(135deg,#4C6FFF,#FF7EB3);border-radius:16px;padding:18px 20px;color:#fff;box-shadow:0 12px 30px rgba(17,24,39,.18);">
      <div style="font-weight:800;font-size:16px;">CNDT</div>
      <div style="font-weight:900;font-size:22px;margin-top:6px;">Réinitialisation du mot de passe</div>
      <div style="opacity:.92;margin-top:4px;">Lien sécurisé • valable '.$ttlMin.' minutes</div>
    </div>

    <div style="background:#fff;border:1px solid #E5E7EB;border-radius:16px;margin-top:14px;padding:18px 20px;box-shadow:0 10px 22px rgba(2,6,23,.06);">
      <p style="margin:0 0 10px 0;">Bonjour <b>'.$name.'</b>,</p>
      <p style="margin:0 0 12px 0;color:#374151;line-height:1.55;">
        Une demande de réinitialisation de mot de passe a été lancée pour votre compte.
        Cliquez ci-dessous pour définir un nouveau mot de passe.
      </p>

      <div style="text-align:center;margin:16px 0;">
        <a href="'.$url.'" style="display:inline-block;background:linear-gradient(135deg,#4C6FFF,#FF7EB3);color:#fff;text-decoration:none;font-weight:800;padding:12px 18px;border-radius:12px;">
          Réinitialiser mon mot de passe
        </a>
      </div>

      <div style="border-top:1px dashed #E5E7EB;margin:16px 0;"></div>

      <p style="margin:0;color:#6B7280;font-size:13px;line-height:1.55;">
        Si le bouton ne s’ouvre pas, copiez-collez ce lien :<br>
        <span style="word-break:break-all;color:#374151;">'.$url.'</span>
      </p>

      <div style="margin-top:14px;padding:12px;border-radius:12px;background:#FEF2F2;border:1px solid #FECACA;color:#991B1B;font-size:13px;">
        <b>Important :</b> si vous n’êtes pas à l’origine de cette demande, ignorez cet email.
      </div>
    </div>

    <div style="text-align:center;color:#9CA3AF;font-size:12px;margin-top:14px;">
      © CNDT • Email automatique
    </div>
  </div>
</body></html>';
    }

    private function randomToken(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    private function notifyCndtCreation(array $etab, string $prenom, string $nom, string $role, string $email): void
    {
        $msg = '<p>Nouvel utilisateur en attente de validation :</p>
                <ul>
                  <li><b>Nom</b> : '.htmlspecialchars($prenom.' '.$nom, ENT_QUOTES, 'UTF-8').'</li>
                  <li><b>Rôle</b> : '.htmlspecialchars($role, ENT_QUOTES, 'UTF-8').'</li>
                  <li><b>Établissement</b> : '.htmlspecialchars((string)($etab['nom'] ?? ''), ENT_QUOTES, 'UTF-8').'</li>
                  <li><b>Email</b> : '.htmlspecialchars($email, ENT_QUOTES, 'UTF-8').'</li>
                </ul>
                <p>Aller au tableau CNDT : <a href="'.$this->absoluteUrl('/cndt').'">'.$this->absoluteUrl('/cndt').'</a></p>';

        $to = (string)(function_exists('env') ? env('MAIL_CNDT_TO','cndt@exemple.tld') : 'cndt@exemple.tld');
        Mailer::send($to, 'Validation requise : nouvel utilisateur en attente', $msg);
    }
}

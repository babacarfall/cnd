<?php
declare(strict_types=1);

namespace App\Controllers;

use PDO;
use App\Support\BaseController;
use App\Support\Mailer;

final class DirecteurController extends BaseController
{
    public function __construct(private PDO $pdo)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        if (empty($_SESSION['logged_in'])) { $this->redirect('/login'); }
        if (($_SESSION['role'] ?? '') !== 'DIRECTEUR') { http_response_code(403); exit; }
        if (empty($_SESSION['etablissement_id'])) { http_response_code(403); exit; }
    }

    /** GET /directeur?tab=validation|medecins|valides_donneurs|valides_receveurs */
    public function index(): void
    {
        $eid        = (int)($_SESSION['etablissement_id'] ?? 0);
        $uid        = (int)($_SESSION['user_id'] ?? 0);
        $prenom_nom = (string)($_SESSION['prenom_nom'] ?? '');
        if ($eid <= 0 || $uid <= 0) { http_response_code(403); exit; }

        $_SESSION['csrf'] ??= bin2hex(random_bytes(16));

        $tab = (string)($_GET['tab'] ?? 'validation');
        $tab = in_array($tab, ['validation','medecins','valides_donneurs','valides_receveurs'], true) ? $tab : 'validation';

        $q       = trim((string)($_GET['q'] ?? ''));
        $page    = max(1, (int)($_GET['page'] ?? 1));
        $perPage = (int)($_GET['per_page'] ?? 15);
        $perPage = ($perPage < 5) ? 5 : (($perPage > 50) ? 50 : $perPage);

        $etab = $this->fetchEtab($eid);

        // ================== KPIs (corrigés + attente CNDT) ==================
        $kpis = [
            'donneurs_total' => $this->countBy(
                "SELECT COUNT(*) FROM donneurs WHERE etablissement_id=:eid",
                [':eid'=>$eid]
            ),

            'donneurs_a_valider' => $this->countBy("
                SELECT COUNT(*)
                FROM donneurs d
                JOIN decisions_consentement dc
                  ON dc.identite=d.identite AND dc.etablissement_id=d.etablissement_id
                WHERE d.etablissement_id=:eid
                  AND dc.choix_exprime='Don'
                  AND dc.signature_directeur=0
            ", [':eid'=>$eid]),

            'receveurs_total' => $this->countBy("
                SELECT COUNT(*)
                FROM inscriptions_attente ia
                JOIN patients p ON p.id=ia.patient_id
                WHERE p.etablissement_id=:eid
            ", [':eid'=>$eid]),

            // ✅ Receveurs à valider directeur = NON SIGNÉS (PJ inexistante)
            'receveurs_a_valider' => $this->countBy("
                SELECT COUNT(*)
                FROM inscriptions_attente ia
                JOIN patients p ON p.id=ia.patient_id
                WHERE p.etablissement_id=:eid
                  AND (
                    SELECT COUNT(1)
                    FROM pieces_jointes pj
                    WHERE pj.entite='inscription'
                      AND pj.entite_id=ia.id
                      AND pj.nom_fichier LIKE 'signature_directeur_otp%'
                  ) = 0
            ", [':eid'=>$eid]),

            // ✅ Receveurs signés mais ENCORE pas validés CNDT (pas EN_ATTENTE)
            'receveurs_en_attente_cndt' => $this->countBy("
                SELECT COUNT(*)
                FROM inscriptions_attente ia
                JOIN patients p ON p.id=ia.patient_id
                WHERE p.etablissement_id=:eid
                  AND ia.statut <> 'EN_ATTENTE'
                  AND (
                    SELECT COUNT(1)
                    FROM pieces_jointes pj
                    WHERE pj.entite='inscription'
                      AND pj.entite_id=ia.id
                      AND pj.nom_fichier LIKE 'signature_directeur_otp%'
                  ) > 0
            ", [':eid'=>$eid]),

            'donneurs_valides_cndt' => $this->countBy("
                SELECT COUNT(*)
                FROM decisions_consentement dc
                WHERE dc.etablissement_id=:eid
                  AND dc.transmission_cndt=1
            ", [':eid'=>$eid]),

            'receveurs_valides_cndt' => $this->countBy("
                SELECT COUNT(*)
                FROM inscriptions_attente ia
                JOIN patients p ON p.id=ia.patient_id
                WHERE p.etablissement_id=:eid
                  AND ia.statut='EN_ATTENTE'
                  AND (
                    SELECT COUNT(1)
                    FROM pieces_jointes pj
                    WHERE pj.entite='inscription'
                      AND pj.entite_id=ia.id
                      AND pj.nom_fichier LIKE 'signature_directeur_otp%'
                  ) > 0
            ", [':eid'=>$eid]),
        ];

        $data = [
            'donneurs_validation' => [],
            'receveurs_validation'=> [],
            'medecins'           => [],
            'valides'            => ['rows'=>[], 'total'=>0],
        ];

        if ($tab === 'validation') {
            $data['donneurs_validation']  = $this->listDonneursAValider($eid);

            // ✅ IMPORTANT : dans le tab Receveur du Directeur, on veut afficher :
            //  - ceux NON signés (action Valider)
            //  - ceux SIGNÉS mais ENCORE pas validés CNDT (info “En attente CNDT”, sans action)
            //  - on exclut ceux SIGNÉS + EN_ATTENTE (déjà validés CNDT) => onglet “Validés CNDT”
            $data['receveurs_validation'] = $this->listReceveursValidationOuAttenteCndt($eid);
        } elseif ($tab === 'medecins') {
            $data['medecins'] = $this->listMedecinsHabilites($eid);
        } elseif ($tab === 'valides_donneurs') {
            $data['valides'] = $this->paginateDonneursValidesCndt($eid, $q, $page, $perPage);
        } elseif ($tab === 'valides_receveurs') {
            $data['valides'] = $this->paginateReceveursValidesCndt($eid, $q, $page, $perPage);
        }

        $this->view('directeur/dashboard', [
            'tab'        => $tab,
            'q'          => $q,
            'page'       => $page,
            'per_page'   => $perPage,

            'prenom_nom' => $prenom_nom,
            'etab'       => $etab,
            'kpis'       => $kpis,

            'donneurs_validation'  => $data['donneurs_validation'],
            'receveurs_validation' => $data['receveurs_validation'],
            'medecins'             => $data['medecins'],
            'valides'              => $data['valides'],

            'csrf' => $_SESSION['csrf'],
            'BP'   => defined('BASE_PATH') ? rtrim(BASE_PATH, '/') : '',
        ]);
    }

    /** POST /directeur/valider/init — envoi OTP email */
    public function initValidation(): void
    {
        $this->assertPost();
        if (!$this->verifyCsrf($_POST['csrf'] ?? null)) { $this->jsonError('CSRF invalide'); }

        $type = strtolower((string)($_POST['type'] ?? ''));
        if (!in_array($type, ['donneur','receveur'], true)) { $this->jsonError('Type invalide'); }

        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) { $this->jsonError('Session invalide'); }

        $st = $this->pdo->prepare("SELECT email, prenom, nom FROM utilisateurs WHERE id=:id LIMIT 1");
        $st->execute([':id'=>$uid]);
        $u = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$u) { $this->jsonError('Utilisateur introuvable'); }

        $toEmail = trim((string)($u['email'] ?? ''));
        $toName  = trim(((string)($u['prenom'] ?? '')).' '.((string)($u['nom'] ?? '')));
        if ($toEmail === '') { $this->jsonError("Votre adresse email n'est pas renseignée."); }

        $code = (string)random_int(100000, 999999);
        $ok = $this->pdo->prepare("
            INSERT INTO twofa_codes (utilisateur_id, canal, code, expire_le, `consommé`, cree_le)
            VALUES (:uid, 'EMAIL', :code, DATE_ADD(NOW(), INTERVAL 10 MINUTE), 0, NOW())
        ")->execute([':uid'=>$uid, ':code'=>$code]);
        if (!$ok) { $this->jsonError('Impossible de générer le code'); }

        $subject = 'Code de validation — Espace Directeur';
        $html    = '<p>Bonjour '.htmlspecialchars($toName, ENT_QUOTES, 'UTF-8').',</p>'
                 . '<p>Votre code de validation est : <strong style="font-size:18px">'.$code.'</strong></p>'
                 . '<p>Ce code est valable <strong>10 minutes</strong>.</p>';

        $sent = false; $path = 'none'; $err = '';
        try {
            if (class_exists(Mailer::class) && method_exists(Mailer::class, 'sendGeneric')) {
                $path = 'Mailer::sendGeneric';
                $sent = (bool)Mailer::sendGeneric($toEmail, $subject, $html);
            } elseif (class_exists(Mailer::class) && method_exists(Mailer::class, 'sendTwofaCode')) {
                $path = 'Mailer::sendTwofaCode';
                $sent = (bool)Mailer::sendTwofaCode($toEmail, $toName, $code);
            } else {
                $path = 'mail()';
                $sent = $this->mailFallback($toEmail, $subject, $html);
            }
        } catch (\Throwable $e) {
            $err  = $e->getMessage();
            $sent = false;
        }

        $this->audit('email_send', 'twofa', 0, "OTP path=$path email=$toEmail sent=".($sent?'1':'0').($err? " err=$err":''));
        if (!$sent) {
            $msg = "L'email n'a pas pu être envoyé (chemin: $path).";
            if ($err !== '') { $msg .= " Détail: $err"; }
            $this->jsonError($msg);
        }

        $this->jsonOk(['message' => 'Code envoyé à votre email.']);
    }

    /** POST /directeur/valider/confirmer — consomme OTP + signature */
    public function confirmValidation(): void
    {
        $this->assertPost();
        if (!$this->verifyCsrf($_POST['csrf'] ?? null)) {
            $_SESSION['flash_type']='error'; $this->flash('CSRF invalide'); $this->redirect('/directeur');
        }

        $type = strtolower((string)($_POST['type'] ?? ''));
        $code = trim((string)($_POST['code'] ?? ''));
        $eid  = (int)($_SESSION['etablissement_id'] ?? 0);
        $uid  = (int)($_SESSION['user_id'] ?? 0);

        if (!in_array($type, ['donneur','receveur'], true) || !preg_match('/^\d{6}$/', $code)) {
            $_SESSION['flash_type']='error'; $this->flash('Paramètres invalides.'); $this->redirect('/directeur');
        }

        // Consommer OTP
        $this->pdo->beginTransaction();
        $st = $this->pdo->prepare("
            SELECT id FROM twofa_codes
            WHERE utilisateur_id=:uid AND canal='EMAIL' AND code=:c
              AND `consommé`=0 AND expire_le>NOW()
            ORDER BY id DESC LIMIT 1
        ");
        $st->execute([':uid'=>$uid, ':c'=>$code]);
        $otpId = (int)($st->fetchColumn() ?: 0);
        if ($otpId <= 0) {
            $this->pdo->rollBack();
            $_SESSION['flash_type']='error'; $this->flash('Code incorrect ou expiré.');
            $this->redirect('/directeur');
        }
        $this->pdo->prepare("UPDATE twofa_codes SET `consommé`=1 WHERE id=:id")->execute([':id'=>$otpId]);
        $this->pdo->commit();

        try {
            if ($type === 'donneur') {
                $identite = $this->cleanText((string)($_POST['identite'] ?? ''));
                if ($identite==='') { $_SESSION['flash_type']='error'; $this->flash('Identité manquante.'); $this->redirect('/directeur'); }

                $st2 = $this->pdo->prepare("
                    SELECT id, choix_exprime, signature_directeur
                    FROM decisions_consentement
                    WHERE identite=:i AND etablissement_id=:eid
                    ORDER BY cree_le DESC
                    LIMIT 1
                ");
                $st2->execute([':i'=>$identite, ':eid'=>$eid]);
                $dc = $st2->fetch(PDO::FETCH_ASSOC);
                if (!$dc) { $_SESSION['flash_type']='error'; $this->flash('Décision introuvable.'); $this->redirect('/directeur'); }
                if (($dc['choix_exprime'] ?? '') !== 'Don') {
                    $_SESSION['flash_type']='error'; $this->flash('La dernière décision n’est pas « Don ».'); $this->redirect('/directeur');
                }
                if ((int)$dc['signature_directeur'] === 1) {
                    $this->flash('Déjà validée par le Directeur.'); $this->redirect('/directeur');
                }

                $ok = $this->pdo->prepare("
                    UPDATE decisions_consentement
                    SET signature_directeur=1, maj_le=NOW()
                    WHERE id=:id
                ")->execute([':id'=>(int)$dc['id']]);

                if ($ok) {
                    $this->audit('sign', 'decisions_consentement', (int)$dc['id'], "Validation Directeur (OTP) identité $identite — file CNDT");
                    $this->flash('Donneur validé par le Directeur : envoyé en file d’attente CNDT.');
                } else {
                    $_SESSION['flash_type']='error'; $this->flash('Échec de la validation (donneur).');
                }
            } else {
                $iid = (int)($_POST['inscription_id'] ?? 0);
                if ($iid<=0) { $_SESSION['flash_type']='error'; $this->flash('Inscription invalide.'); $this->redirect('/directeur'); }

                $own = $this->existsBy("
                    SELECT 1
                    FROM inscriptions_attente ia
                    JOIN patients p ON p.id = ia.patient_id
                    WHERE ia.id=:iid AND p.etablissement_id=:eid
                ", [':iid'=>$iid, ':eid'=>$eid]);
                if (!$own) { $_SESSION['flash_type']='error'; $this->flash('Inscription hors périmètre.'); $this->redirect('/directeur'); }

                // ✅ Sécurité : si déjà signé, ne rien refaire
                $alreadySigned = $this->countBy("
                    SELECT COUNT(1)
                    FROM pieces_jointes pj
                    WHERE pj.entite='inscription'
                      AND pj.entite_id=:iid
                      AND pj.nom_fichier LIKE 'signature_directeur_otp%'
                ", [':iid'=>$iid]) > 0;

                if ($alreadySigned) {
                    $this->flash('Déjà signé par le Directeur.'); 
                    $this->redirect('/directeur?tab=validation');
                }

                $name    = 'signature_directeur_otp_'.date('Ymd_His').'.txt';
                $content = "Attestation Directeur via OTP — ".date('c');
                $uploads = rtrim((string)(getenv('UPLOAD_DIR') ?: (__DIR__ . '/../../public/uploads')), '/');
                if (!is_dir($uploads)) { @mkdir($uploads, 0775, true); }
                $dest = $uploads . '/' . $name;
                @file_put_contents($dest, $content);
                $url = '/uploads/' . basename($dest);

                $this->pdo->prepare("
                    INSERT INTO pieces_jointes (entite, entite_id, nom_fichier, type_mime, taille_octets, url_storage, cree_le)
                    VALUES ('inscription', :iid, :n, 'text/plain', :s, :u, NOW())
                ")->execute([
                    ':iid' => $iid,
                    ':n'   => $name,
                    ':s'   => strlen($content),
                    ':u'   => $url,
                ]);

                // Statut conservé (comme ton existant)
                $this->pdo->prepare("
                    UPDATE inscriptions_attente
                    SET statut='INACTIF', maj_le=NOW()
                    WHERE id=:id LIMIT 1
                ")->execute([':id'=>$iid]);

                $this->audit('sign', 'inscriptions_attente', $iid, 'Attestation Directeur (OTP) — signature PJ créée — en attente validation CNDT');
                $this->flash('Receveur signé par le Directeur : en attente de validation CNDT.');
            }
        } catch (\Throwable $e) {
            $_SESSION['flash_type']='error'; $this->flash('Erreur : '.$e->getMessage());
        }

        $this->redirect('/directeur?tab=validation');
    }

    // ======================= LISTINGS =======================

    private function listDonneursAValider(int $eid): array
    {
        $st = $this->pdo->prepare("
            SELECT
              d.id,
              d.identite,
              dc.choix_exprime,
              dc.signature_directeur,
              dc.transmission_cndt,
              dc.date_inscription,
              dc.cree_le AS dc_cree
            FROM donneurs d
            JOIN decisions_consentement dc
              ON dc.identite=d.identite AND dc.etablissement_id=d.etablissement_id
            WHERE d.etablissement_id=:eid
              AND dc.choix_exprime='Don'
              AND dc.signature_directeur=0
            ORDER BY d.identite ASC
            LIMIT 800
        ");
        $st->execute([':eid'=>$eid]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * ✅ Receveurs affichés dans l’onglet Validation (Directeur) :
     *  - NON signés => action Valider
     *  - SIGNÉS mais pas encore validés CNDT => info “En attente validation CNDT” (pas d’action)
     *  - EXCLUS : SIGNÉS + EN_ATTENTE (déjà validés CNDT) => onglet "Validés CNDT"
     */
    private function listReceveursValidationOuAttenteCndt(int $eid): array
    {
        $st = $this->pdo->prepare("
            SELECT
              ia.id AS inscription_id,
              ia.patient_id,
              ia.age,
              ia.type_pathologie,
              ia.acuite_visuelle,
              ia.bilateralite,
              ia.monophthalmie,
              ia.date_inscription,
              ia.statut,
              p.identite, p.nom, p.prenom,
              (
                SELECT COUNT(1)
                FROM pieces_jointes pj
                WHERE pj.entite='inscription'
                  AND pj.entite_id=ia.id
                  AND pj.nom_fichier LIKE 'signature_directeur_otp%'
              ) AS pj_sign_count
            FROM inscriptions_attente ia
            JOIN patients p ON p.id=ia.patient_id
            WHERE p.etablissement_id=:eid
              AND (
                   -- Cas 1 : à signer (pas de PJ)
                   (
                     (SELECT COUNT(1)
                      FROM pieces_jointes pj
                      WHERE pj.entite='inscription'
                        AND pj.entite_id=ia.id
                        AND pj.nom_fichier LIKE 'signature_directeur_otp%') = 0
                   )
                   OR
                   -- Cas 2 : déjà signé mais CNDT pas encore validé (donc pas EN_ATTENTE)
                   (
                     (SELECT COUNT(1)
                      FROM pieces_jointes pj
                      WHERE pj.entite='inscription'
                        AND pj.entite_id=ia.id
                        AND pj.nom_fichier LIKE 'signature_directeur_otp%') > 0
                     AND ia.statut <> 'EN_ATTENTE'
                   )
              )
            ORDER BY
              -- On met d’abord ceux à signer, puis ceux en attente CNDT
              (CASE WHEN (
                SELECT COUNT(1)
                FROM pieces_jointes pj
                WHERE pj.entite='inscription'
                  AND pj.entite_id=ia.id
                  AND pj.nom_fichier LIKE 'signature_directeur_otp%'
              ) = 0 THEN 0 ELSE 1 END) ASC,
              p.nom ASC, p.prenom ASC, p.identite ASC
            LIMIT 800
        ");
        $st->execute([':eid'=>$eid]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function listMedecinsHabilites(int $eid): array
    {
        $st = $this->pdo->prepare("
            SELECT id, nom, prenom, email, telephone, actif,
                   u_peu_inscrire_donneur, u_peu_inscrire_receveur, u_peu_prelever, u_peu_suivi, u_peu_transporter
            FROM utilisateurs
            WHERE role='MEDECIN'
              AND etablissement_id=:eid
              AND archive_le IS NULL
            ORDER BY nom ASC, prenom ASC
        ");
        $st->execute([':eid'=>$eid]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

private function paginateDonneursValidesCndt(int $eid, string $q, int $page, int $perPage): array
{
    // On s’appuie sur la vue : dernière décision transmise CNDT par identite
    $where  = "v.etablissement_id=:eid";
    $params = [':eid'=>$eid];

    if ($q !== '') {
        $where .= " AND (
            v.identite LIKE :q
            OR v.nom LIKE :q
            OR v.prenom LIKE :q
            OR CONCAT(v.nom,' ',v.prenom) LIKE :q
        )";
        $params[':q'] = '%'.$q.'%';
    }

    $total = $this->countBy("SELECT COUNT(*) FROM vue_consentement_actif v WHERE $where", $params);

    $offset = max(0, ($page - 1) * $perPage);

    $sql = "
        SELECT
            v.id,
            v.nom,
            v.prenom,
            v.identite,
            v.date_inscription,
            v.signature_directeur,
            v.transmission_cndt
        FROM vue_consentement_actif v
        WHERE $where
        ORDER BY v.nom ASC, v.prenom ASC, v.identite ASC
        LIMIT $perPage OFFSET $offset
    ";

    $st = $this->pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

    return ['rows'=>$rows, 'total'=>$total];
}


    private function paginateReceveursValidesCndt(int $eid, string $q, int $page, int $perPage): array
    {
        $where = "
            p.etablissement_id=:eid
            AND ia.statut='EN_ATTENTE'
            AND (
              SELECT COUNT(1)
              FROM pieces_jointes pj
              WHERE pj.entite='inscription'
                AND pj.entite_id=ia.id
                AND pj.nom_fichier LIKE 'signature_directeur_otp%'
            ) > 0
        ";
        $params = [':eid'=>$eid];

        if ($q !== '') {
            $where .= " AND (p.identite LIKE :q OR p.nom LIKE :q OR p.prenom LIKE :q)";
            $params[':q'] = '%'.$q.'%';
        }

        $total = $this->countBy("
            SELECT COUNT(*)
            FROM inscriptions_attente ia
            JOIN patients p ON p.id=ia.patient_id
            WHERE $where
        ", $params);

        $offset = max(0, ($page - 1) * $perPage);

        $sql = "
            SELECT ia.id AS inscription_id, ia.age, ia.type_pathologie, ia.acuite_visuelle,
                   ia.bilateralite, ia.monophthalmie, ia.date_inscription,
                   p.identite, p.nom, p.prenom, ia.type_pathologie
            FROM inscriptions_attente ia
            JOIN patients p ON p.id=ia.patient_id
            WHERE $where
            ORDER BY p.nom ASC, p.prenom ASC, p.identite ASC
            LIMIT $perPage OFFSET $offset
        ";
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return ['rows'=>$rows, 'total'=>$total];
    }

    // ========================= Helpers =========================

    private function fetchEtab(int $eid): array
    {
        $st = $this->pdo->prepare("SELECT * FROM etablissements WHERE id=:id LIMIT 1");
        $st->execute([':id' => $eid]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function existsBy(string $sql, array $params = []): bool
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return (bool)$st->fetchColumn();
    }

    private function countBy(string $sql, array $params = []): int
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return (int)$st->fetchColumn();
    }

    private function cleanText(string $s): string
    {
        $s = trim($s);
        return (string)preg_replace('/\s{2,}/u', ' ', $s);
    }

    private function verifyCsrf(?string $t): bool
    {
        return is_string($t) && $t !== '' && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t);
    }

    private function audit(string $action, string $entite, int $entiteId, string $detail): void
    {
        try {
            $uid = (int)($_SESSION['user_id'] ?? 0);
            $ip  = (string)($_SERVER['REMOTE_ADDR'] ?? '');
            $st = $this->pdo->prepare("
                INSERT INTO journal_audit (utilisateur_id, action, entite, entite_id, detail, ip, cree_le)
                VALUES (:uid, :a, :e, :eid, :d, :ip, NOW())
            ");
            $st->execute([
                ':uid' => $uid ?: null,
                ':a'   => $action,
                ':e'   => $entite,
                ':eid' => (string)$entiteId,
                ':d'   => $detail,
                ':ip'  => $ip,
            ]);
        } catch (\Throwable) { }
    }

    private function mailFallback(string $to, string $subject, string $html): bool
    {
        if ($to === '') return false;
        $fromEmail = (string)(getenv('MAIL_FROM') ?: 'no-reply@cndt.local');
        $fromName  = (string)(getenv('MAIL_FROM_NAME') ?: 'CNDT');

        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        $headers .= "From: ".$fromName." <".$fromEmail.">\r\n";

        return mail($to, $subject, $html, $headers);
    }

    private function jsonOk(array $payload = []): never
    {
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true] + $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function jsonError(string $msg, int $code = 400): never
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
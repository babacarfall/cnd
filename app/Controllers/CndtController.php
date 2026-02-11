<?php
declare(strict_types=1);

namespace App\Controllers;

use PDO;
use PDOException;
use App\Support\BaseController;
use App\Support\Mailer;

final class CndtController extends BaseController
{
    private const GREFFON_ALLOWED = ['CORNEE','REIN','FOIE','COEUR','POUMON','PANCREAS','MULTI','AUTRE'];
    private const GREFFON_STATUT_ALLOWED = ['EN_EVALUATION','DISPONIBLE','ATTRIBUE','NON_CONFORME'];

    public function __construct(private PDO $pdo)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        if (empty($_SESSION['logged_in'])) { header('Location:/login'); exit; }

        $role = (string)($_SESSION['role'] ?? '');
        if (!in_array($role, ['CNDT','ADMIN'], true)) {
            http_response_code(403);
            exit('Accès réservé CNDT');
        }

        $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
    }

    /* ========================= Dashboard ========================= */
    public function index(): void
    {
        // KPIs
        $totalEtabs   = (int)$this->pdo->query("SELECT COUNT(*) FROM etablissements")->fetchColumn();
        $totalUsers   = (int)$this->pdo->query("SELECT COUNT(*) FROM utilisateurs")->fetchColumn();
        $pendingUsersCount = (int)$this->pdo
            ->query("SELECT COUNT(*) FROM utilisateurs WHERE COALESCE(cndt_validation,0)=0")
            ->fetchColumn();

        $hasEtabArchive   = $this->hasColumn('etablissements', 'archive_le');
        $hasUserArchive   = $this->hasColumn('utilisateurs', 'archive_le');
        $hasGreffonArchive = $this->hasColumn('greffons_cornees', 'archive_le');

        // Établissements (+ nb users) : on renvoie TOUT, la vue split actives/archives
        $sqlEtabs = "
            SELECT e.*,
                   (SELECT COUNT(*) FROM utilisateurs u WHERE u.etablissement_id = e.id) AS nb_users" .
                   ($hasEtabArchive ? ", (e.archive_le IS NOT NULL) AS archived" : ", 0 AS archived") . "
            FROM etablissements e
            ORDER BY e.id DESC
        ";
        $etabs = $this->pdo->query($sqlEtabs)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $etabs = $this->normalizeEtabRows($etabs);

        // Utilisateurs en attente
        $pendingUsers = $this->pdo->query("
            SELECT u.*, e.nom AS etab_nom
            FROM utilisateurs u
            LEFT JOIN etablissements e ON e.id = u.etablissement_id
            WHERE COALESCE(u.cndt_validation,0)=0
            ORDER BY u.id DESC
            LIMIT 200
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Tous les utilisateurs (listing) : on renvoie TOUT, la vue split actives/archives
        $sqlUsers = "
            SELECT u.id, u.nom, u.prenom, u.email, u.role, u.actif, u.cndt_validation,
                   u.etablissement_id,
                   e.nom AS etab_nom, e.type AS etab_type" .
                   ($hasUserArchive ? ", u.archive_le, (u.archive_le IS NOT NULL) AS archived" : ", NULL AS archive_le, 0 AS archived") . "
            FROM utilisateurs u
            LEFT JOIN etablissements e ON e.id = u.etablissement_id
            ORDER BY u.id DESC
            LIMIT 500
        ";
        $utilisateurs = $this->pdo->query($sqlUsers)->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Donneurs validés
        $donneurs = $this->pdo->query("
            SELECT d.*, e.nom AS etab_nom, v.date_inscription AS dc_date
            FROM donneurs d
            JOIN etablissements e ON e.id = d.etablissement_id
            JOIN vue_consentement_actif v
              ON v.identite = d.identite
             AND v.etablissement_id = d.etablissement_id
            WHERE v.choix_exprime = 'Don'
            ORDER BY d.id DESC
            LIMIT 50
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Receveurs (liste nationale)
        $receveurs = $this->pdo->query("
            SELECT * FROM vue_liste_nationale
            ORDER BY score_total DESC, date_inscription
            LIMIT 50
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Greffons : on renvoie TOUT, la vue split actives/archives si archive_le existe
        if ($hasGreffonArchive) {
            $greffons = $this->pdo->query("
                SELECT
                    g.id AS greffon_id,
                    g.prelevement_id,
                    g.statut,
                    pr.date_heure_deces_constate,
                    d.identite AS donneur_identite,
                    g.archive_le,
                    (g.archive_le IS NOT NULL) AS archived
                FROM greffons_cornees g
                JOIN prelevements pr ON pr.id = g.prelevement_id
                JOIN donneurs d ON d.id = pr.donneur_id
                ORDER BY pr.date_heure_deces_constate DESC
                LIMIT 250
            ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } else {
            // fallback: vue existante "disponibles" seulement
            $greffons = $this->pdo->query("
                SELECT *, 0 AS archived
                FROM vue_greffons_disponibles
                ORDER BY date_heure_deces_constate DESC
                LIMIT 50
            ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        /* ====== FILE D’ATTENTE -> Validations ====== */
        $queueDonneurs = $this->pdo->query("
            SELECT
                dc.id AS decision_id,
                dc.identite AS donneur_identite,
                e.nom AS etab_nom,
                COALESCE(dc.maj_le, dc.cree_le) AS date_maj,
                dc.cree_le AS date_decision
            FROM decisions_consentement dc
            JOIN etablissements e ON e.id = dc.etablissement_id
            JOIN (
                SELECT identite, etablissement_id, MAX(cree_le) AS last_cree
                FROM decisions_consentement
                GROUP BY identite, etablissement_id
            ) x ON x.identite = dc.identite
               AND x.etablissement_id = dc.etablissement_id
               AND x.last_cree = dc.cree_le
            WHERE dc.choix_exprime='Don'
              AND dc.signature_directeur=1
              AND dc.transmission_cndt=0
            ORDER BY dc.cree_le DESC
            LIMIT 200
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $queueReceveurs = $this->pdo->query("
            SELECT
                ia.id AS inscription_id,
                p.identite AS patient_identite,
                e.nom AS etab_nom,
                ia.maj_le AS date_maj
            FROM inscriptions_attente ia
            JOIN patients p       ON p.id = ia.patient_id
            JOIN etablissements e ON e.id = p.etablissement_id
            WHERE ia.statut='INACTIF'
              AND EXISTS (
                SELECT 1 FROM pieces_jointes pj
                WHERE pj.entite='inscription'
                  AND pj.entite_id=ia.id
                  AND pj.nom_fichier LIKE 'signature_directeur_otp%'
              )
            ORDER BY ia.id DESC
            LIMIT 200
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $this->view('cndt/dashboard', [
            'prenom_nom'    => (string)($_SESSION['prenom_nom'] ?? ''),
            'kpis'          => ['etabs'=>$totalEtabs, 'users'=>$totalUsers, 'pending'=>$pendingUsersCount],
            'etabs'         => $etabs,
            'pendingUsers'  => $pendingUsers,
            'utilisateurs'  => $utilisateurs,
            'donneurs'      => $donneurs,
            'receveurs'     => $receveurs,
            'greffons'      => $greffons,
            'queueDonneurs'  => $queueDonneurs,
            'queueReceveurs' => $queueReceveurs,
            'profil'        => [
                'prenom'    => (string)($_SESSION['prenom'] ?? ''),
                'nom'       => (string)($_SESSION['nom'] ?? ''),
                'email'     => (string)($_SESSION['email'] ?? ''),
                'telephone' => (string)($_SESSION['telephone'] ?? ''),
            ],
        ]);
    }

    /* ==================== Validations (donneurs/receveurs) ==================== */
    public function approveConsentement(): void
    {
        $this->assertPost(); $this->assertCsrf();
        $id = (int)($_POST['decision_id'] ?? 0);
        if ($id <= 0) { $this->errorBack('ID décision invalide.'); }

        $ok = $this->pdo->prepare("
            UPDATE decisions_consentement
               SET transmission_cndt=1, maj_le=NOW()
             WHERE id=:id AND signature_directeur=1
             LIMIT 1
        ")->execute([':id'=>$id]);

        if ($ok) $this->audit('CONSENTEMENT_TRANSMIS', 'decisions_consentement', (string)$id, null);

        $this->flashDone($ok, 'Consentement transmis (CNDT).', 'Échec transmission.');
    }

    public function rejectConsentement(): void
    {
        $this->assertPost(); $this->assertCsrf();
        $id = (int)($_POST['decision_id'] ?? 0);
        if ($id <= 0) { $this->errorBack('ID décision invalide.'); }

        $ok = $this->pdo->prepare("
            UPDATE decisions_consentement
               SET transmission_cndt=0, maj_le=NOW()
             WHERE id=:id
             LIMIT 1
        ")->execute([':id'=>$id]);

        if ($ok) $this->audit('CONSENTEMENT_ANNULE', 'decisions_consentement', (string)$id, null);

        $this->flashDone($ok, 'Consentement annulé côté CNDT.', 'Échec de rejet.');
    }

    public function approveInscription(): void
    {
        $this->assertPost(); $this->assertCsrf();
        $iid = (int)($_POST['inscription_id'] ?? 0);
        if ($iid <= 0) { $this->errorBack('ID inscription invalide.'); }

        $ok = $this->pdo->prepare("
            UPDATE inscriptions_attente
               SET statut='EN_ATTENTE', maj_le=NOW()
             WHERE id=:id AND statut='INACTIF'
             LIMIT 1
        ")->execute([':id'=>$iid]);

        if ($ok) $this->audit('INSCRIPTION_EN_ATTENTE', 'inscriptions_attente', (string)$iid, null);

        $this->flashDone($ok, 'Validation réussie.', 'Échec de validation.');
    }

    public function rejectInscription(): void
    {
        $this->assertPost(); $this->assertCsrf();
        $iid = (int)($_POST['inscription_id'] ?? 0);
        if ($iid <= 0) { $this->errorBack('ID inscription invalide.'); }

        // si l'ENUM n'accepte pas REJETEE -> fallback INACTIF
        try {
            $ok = $this->pdo->prepare("
                UPDATE inscriptions_attente
                   SET statut='REJETEE', maj_le=NOW()
                 WHERE id=:id
                 LIMIT 1
            ")->execute([':id'=>$iid]);
        } catch (\Throwable $e) {
            $ok = $this->pdo->prepare("
                UPDATE inscriptions_attente
                   SET statut='INACTIF', maj_le=NOW()
                 WHERE id=:id
                 LIMIT 1
            ")->execute([':id'=>$iid]);
        }

        if ($ok) $this->audit('INSCRIPTION_REJETEE', 'inscriptions_attente', (string)$iid, null);

        $this->flashDone($ok, 'Inscription rejetée.', 'Échec du rejet.');
    }

    /* ========================= Établissements ========================= */
    public function storeEtab(): void
    {
        $this->assertPost(); $this->assertCsrf();

        $nom  = trim((string)($_POST['nom'] ?? ''));
        $type = strtoupper(trim((string)($_POST['type'] ?? 'HOPITAL')));

        $typeEtab = 'SANITAIRE';
        if ($type === 'LABORATOIRE') {
            $typeEtab = strtoupper(trim((string)($_POST['type_etablissement'] ?? 'SANITAIRE')));
            if (!in_array($typeEtab, ['SANITAIRE','LABORATOIRE','CNDT'], true)) $this->errorBack('Nature invalide.');
        }

        if ($nom === '' || !in_array($type, ['HOPITAL','LABORATOIRE'], true)) $this->errorBack('Paramètres invalides.');

        $agr = isset($_POST['agrement']) ? 1 : 0;

        $d = 0; $r = 0; $t = 0; $s = 0;
        $donorSet = []; $receiverSet = [];

        if ($type === 'HOPITAL') {
            $d = isset($_POST['peu_inscrire_donneur']) ? 1 : 0;
            $r = isset($_POST['peu_inscrire_receveur']) ? 1 : 0;

            if ($d === 1) {
                $donorSet = $this->sanitizeGreffonMulti($_POST['donor_greffons'] ?? []);
                if (!$donorSet) $this->errorBack('Sélectionner au moins 1 organe pour Donneur.');
            }
            if ($r === 1) {
                $receiverSet = $this->sanitizeGreffonMulti($_POST['receiver_greffons'] ?? []);
                if (!$receiverSet) $this->errorBack('Sélectionner au moins 1 organe pour Receveur.');
            }
        } else {
            if ($typeEtab === 'SANITAIRE') $t = isset($_POST['peu_transporter']) ? 1 : 0;
        }

        $hasDG = $this->hasColumn('etablissements', 'donor_greffons_set');
        $hasRG = $this->hasColumn('etablissements', 'receiver_greffons_set');

        $cols = "nom, type, type_etablissement, agrement, peu_inscrire_donneur, peu_inscrire_receveur, peu_transporter, peu_suivi";
        $vals = ":nom, :type, :type_etab, :agr, :d, :r, :t, :s";
        $params = [
            ':nom'=>$nom, ':type'=>$type, ':type_etab'=>$typeEtab,
            ':agr'=>$agr, ':d'=>$d, ':r'=>$r, ':t'=>$t, ':s'=>$s,
        ];

        if ($hasDG) { $cols .= ", donor_greffons_set";    $vals .= ", :dg"; $params[':dg'] = $donorSet ? implode(',', $donorSet) : null; }
        if ($hasRG) { $cols .= ", receiver_greffons_set"; $vals .= ", :rg"; $params[':rg'] = $receiverSet ? implode(',', $receiverSet) : null; }

        try {
            $ok = $this->pdo->prepare("INSERT INTO etablissements ($cols) VALUES ($vals)")->execute($params);
        } catch (PDOException $e) {
            $this->errorBack('Échec création établissement: '.$e->getMessage());
        }

        if (!empty($ok)) $this->audit('ETAB_CREATE', 'etablissements', (string)$this->pdo->lastInsertId(), $nom);

        $this->flashDone(true, 'Établissement créé.', 'Échec de création.');
    }

    public function updateEtab(): void
    {
        $this->assertPost(); $this->assertCsrf();

        $id   = (int)($_POST['id'] ?? 0);
        $nom  = trim((string)($_POST['nom'] ?? ''));
        $type = strtoupper(trim((string)($_POST['type'] ?? 'HOPITAL')));

        if ($id<=0 || $nom==='' || !in_array($type, ['HOPITAL','LABORATOIRE'], true)) $this->errorBack('Paramètres invalides.');

        $agr = isset($_POST['agrement']) ? 1 : 0;

        $typeEtab = 'SANITAIRE';
        if ($type === 'LABORATOIRE') {
            $typeEtab = strtoupper(trim((string)($_POST['type_etablissement'] ?? 'SANITAIRE')));
            if (!in_array($typeEtab, ['SANITAIRE','LABORATOIRE','CNDT'], true)) $this->errorBack('Nature invalide.');
        }

        $d = 0; $r = 0; $t = 0; $s = 0;
        $donorSet = []; $receiverSet = [];

        if ($type === 'HOPITAL') {
            $d = isset($_POST['peu_inscrire_donneur']) ? 1 : 0;
            $r = isset($_POST['peu_inscrire_receveur']) ? 1 : 0;

            if ($d === 1) {
                $donorSet = $this->sanitizeGreffonMulti($_POST['donor_greffons'] ?? []);
                if (!$donorSet) $this->errorBack('Sélectionner au moins 1 organe pour Donneur.');
            }
            if ($r === 1) {
                $receiverSet = $this->sanitizeGreffonMulti($_POST['receiver_greffons'] ?? []);
                if (!$receiverSet) $this->errorBack('Sélectionner au moins 1 organe pour Receveur.');
            }
        } else {
            if ($typeEtab === 'SANITAIRE') $t = isset($_POST['peu_transporter']) ? 1 : 0;
        }

        $hasDG = $this->hasColumn('etablissements', 'donor_greffons_set');
        $hasRG = $this->hasColumn('etablissements', 'receiver_greffons_set');

        $sets = "nom=:n, type=:t, type_etablissement=:te, agrement=:a,
                 peu_inscrire_donneur=:d, peu_inscrire_receveur=:r, peu_transporter=:tr, peu_suivi=:s";
        $params = [':n'=>$nom, ':t'=>$type, ':te'=>$typeEtab, ':a'=>$agr, ':d'=>$d, ':r'=>$r, ':tr'=>$t, ':s'=>$s, ':id'=>$id];

        if ($hasDG) { $sets .= ", donor_greffons_set=:dg"; $params[':dg'] = $donorSet ? implode(',', $donorSet) : null; }
        if ($hasRG) { $sets .= ", receiver_greffons_set=:rg"; $params[':rg'] = $receiverSet ? implode(',', $receiverSet) : null; }

        try {
            $ok = $this->pdo->prepare("UPDATE etablissements SET $sets WHERE id=:id LIMIT 1")->execute($params);
        } catch (PDOException $e) {
            $this->errorBack('Échec mise à jour: '.$e->getMessage());
        }

        if (!empty($ok)) $this->audit('ETAB_UPDATE', 'etablissements', (string)$id, $nom);

        $this->flashDone(true, 'Établissement mis à jour.', 'Échec de mise à jour.');
    }

    public function deleteEtab(): void
    {
        $this->assertPost(); $this->assertCsrf();
        $id = (int)($_POST['id'] ?? 0);
        if ($id<=0) $this->errorBack('ID invalide.');

        $count = (int)$this->pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE etablissement_id=".(int)$id)->fetchColumn();
        if ($count > 0) $this->errorBack('Suppression impossible : des utilisateurs y sont rattachés.');

        $ok = $this->pdo->prepare("DELETE FROM etablissements WHERE id=:id LIMIT 1")->execute([':id'=>$id]);
        if ($ok) $this->audit('ETAB_DELETE', 'etablissements', (string)$id, null);

        $this->flashDone($ok, 'Établissement supprimé.', 'Échec de suppression.');
    }

    public function archiveEtab(): void
    {
        $this->assertPost(); $this->assertCsrf();
        $id = (int)($_POST['id'] ?? 0);
        if ($id<=0) $this->errorBack('ID invalide.');

        if (!$this->hasColumn('etablissements', 'archive_le')) $this->errorBack("Archivage indisponible: colonne archive_le manquante.");

        $ok = $this->pdo->prepare("UPDATE etablissements SET archive_le=NOW() WHERE id=:id LIMIT 1")->execute([':id'=>$id]);
        if ($ok) $this->audit('ETAB_ARCHIVE', 'etablissements', (string)$id, null);

        $this->flashDone($ok, 'Établissement archivé.', 'Échec archivage.');
    }

    public function unarchiveEtab(): void
    {
        $this->assertPost(); $this->assertCsrf();
        $id = (int)($_POST['id'] ?? 0);
        if ($id<=0) $this->errorBack('ID invalide.');

        if (!$this->hasColumn('etablissements', 'archive_le')) $this->errorBack("Restauration indisponible: colonne archive_le manquante.");

        $ok = $this->pdo->prepare("UPDATE etablissements SET archive_le=NULL WHERE id=:id LIMIT 1")->execute([':id'=>$id]);
        if ($ok) $this->audit('ETAB_UNARCHIVE', 'etablissements', (string)$id, null);

        $this->flashDone($ok, 'Établissement restauré.', 'Échec restauration.');
    }

    // Alias pour matcher les routes /restore
    public function restoreEtab(): void { $this->unarchiveEtab(); }

    /* ========================= Utilisateurs ========================= */
    public function toggleUser(): void
    {
        $this->assertPost(); $this->assertCsrf();
        $id = (int)($_POST['id'] ?? 0);
        if ($id<=0) $this->errorBack('ID invalide.');

        if ((int)($_SESSION['user_id'] ?? 0) === $id) $this->errorBack('Impossible de désactiver votre propre compte.');

        $st = $this->pdo->prepare("SELECT actif FROM utilisateurs WHERE id=:id");
        $st->execute([':id'=>$id]);
        $cur = $st->fetch(PDO::FETCH_ASSOC);
        if (!$cur) $this->errorBack('Utilisateur introuvable.');

        $new = ((int)$cur['actif'] === 1) ? 0 : 1;
        $ok  = $this->pdo->prepare("UPDATE utilisateurs SET actif=:a WHERE id=:id")->execute([':a'=>$new, ':id'=>$id]);

        if ($ok) {
            $this->audit('USER_TOGGLE', 'utilisateurs', (string)$id, 'actif='.$new);
            $this->notifyTwoUsersOnUserAction($id, $new ? "Compte activé" : "Compte désactivé", $new ? "ACTIF" : "BLOQUÉ");
        }

        $this->flashDone($ok, $new ? 'Utilisateur activé.' : 'Utilisateur désactivé.', 'Échec de mise à jour du statut.');
    }

    public function forceDeleteUser(): void
    {
        $this->assertPost(); $this->assertCsrf();
        $id = (int)($_POST['id'] ?? 0);
        if ($id<=0) $this->errorBack('ID invalide.');
        if ((int)($_SESSION['user_id'] ?? 0) === $id) $this->errorBack('Vous ne pouvez pas vous supprimer vous-même.');

        $ok = $this->pdo->prepare("DELETE FROM utilisateurs WHERE id=:id LIMIT 1")->execute([':id'=>$id]);
        if ($ok) $this->audit('USER_FORCE_DELETE', 'utilisateurs', (string)$id, null);

        $this->flashDone($ok, 'Utilisateur supprimé définitivement.', 'Échec de suppression.');
    }

    public function storeAdminSecteur(): void
    {
        $this->assertPost(); $this->assertCsrf();

        $prenom = trim((string)($_POST['prenom'] ?? ''));
        $nom    = trim((string)($_POST['nom'] ?? ''));
        $email  = trim((string)($_POST['email'] ?? ''));
        $tel    = trim((string)($_POST['telephone'] ?? ''));
        $eid    = (int)($_POST['etablissement_id'] ?? 0);
        $actif  = isset($_POST['actif']) ? 1 : 0;
        $pass   = (string)($_POST['password'] ?? '');

        if ($prenom==='' || $nom==='' || $email==='' || $eid<=0) $this->errorBack('Champs obligatoires manquants.');

        $plainPass = ($pass !== '') ? $pass : $this->generatePassword(10);
        $hash = password_hash($plainPass, PASSWORD_DEFAULT);

        $sql = "INSERT INTO utilisateurs
                (nom, prenom, email, telephone, mot_de_passe_hash, role, etablissement_id, actif,
                 u_peu_inscrire_donneur, u_peu_inscrire_receveur, u_peu_prelever, u_peu_transporter, u_peu_suivi,
                 cndt_validation)
                VALUES
                (:nom,:pre,:mail,:tel,:hash,'ADMIN_SECTORIEL',:eid,:act,0,0,0,0,0,1)";

        $ok = $this->pdo->prepare($sql)->execute([
            ':nom'=>$nom, ':pre'=>$prenom, ':mail'=>$email, ':tel'=>$tel ?: null,
            ':hash'=>$hash, ':eid'=>$eid, ':act'=>$actif
        ]);

        if ($ok) {
            $this->audit('ADMIN_SECTORIEL_CREATE', 'utilisateurs', (string)$this->pdo->lastInsertId(), $email);
            Mailer::sendUserApprovedEmail($email, trim("$prenom $nom"));
            $this->notifyEmailToActor("Admin sectoriel créé", "Création de compte ADMIN_SECTORIEL : {$email}", "ADMIN_SECTORIEL");
        }

        $this->flashDone($ok, 'Administrateur sectoriel créé (validé).', 'Échec de création.');
    }
    public function storeAdminSect(): void { $this->storeAdminSecteur(); }

    public function approveUser(): void
    {
        $this->assertPost(); $this->assertCsrf();
        $id = (int)($_POST['id'] ?? 0);
        if ($id<=0) $this->errorBack('ID invalide.');

        $stmt = $this->pdo->prepare("SELECT prenom, nom, email FROM utilisateurs WHERE id=:id LIMIT 1");
        $stmt->execute([':id'=>$id]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $ok = $this->pdo->prepare("UPDATE utilisateurs SET cndt_validation=1, actif=1 WHERE id=:id LIMIT 1")
                        ->execute([':id'=>$id]);

        if ($ok) $this->audit('USER_APPROVE', 'utilisateurs', (string)$id, null);

        if ($ok && $u) {
            Mailer::sendUserApprovedEmail((string)$u['email'], trim(((string)$u['prenom'].' '.(string)$u['nom'])));
            $this->notifyEmailToActor("Utilisateur validé", "Validation CNDT : ".$u['email'], "APPROUVÉ");
        }

        $this->flashDone($ok, 'Utilisateur validé.', 'Échec de validation.');
    }

    public function rejectUser(): void
    {
        $this->assertPost(); $this->assertCsrf();
        $id = (int)($_POST['id'] ?? 0);
        if ($id<=0) $this->errorBack('ID invalide.');

        $ok = $this->pdo->prepare("UPDATE utilisateurs SET actif=0, cndt_validation=0 WHERE id=:id LIMIT 1")
                        ->execute([':id'=>$id]);

        if ($ok) {
            $this->audit('USER_REJECT', 'utilisateurs', (string)$id, null);
            $this->notifyTwoUsersOnUserAction($id, "Compte rejeté", "REJETÉ");
        }

        $this->flashDone($ok, 'Utilisateur rejeté.', 'Échec de rejet.');
    }

    public function updateUser(): void
    {
        $this->assertPost(); $this->assertCsrf();
        $id = (int)($_POST['id'] ?? 0);
        if ($id<=0) $this->errorBack('ID invalide.');

        $nom    = trim((string)($_POST['nom'] ?? ''));
        $prenom = trim((string)($_POST['prenom'] ?? ''));
        $email  = trim((string)($_POST['email'] ?? ''));
        $tel    = trim((string)($_POST['telephone'] ?? ''));
        $role   = trim((string)($_POST['role'] ?? ''));
        $eidRaw = $_POST['etablissement_id'] ?? null;
        $eid    = ($eidRaw === '' || $eidRaw === null) ? null : (int)$eidRaw;

        if ($nom==='' || $prenom==='' || $email==='' || $role==='') $this->errorBack('Champs obligatoires manquants.');

        if ((int)($_SESSION['user_id'] ?? 0) === $id && $role !== (string)($_SESSION['role'] ?? '')) {
            $this->errorBack('Vous ne pouvez pas changer votre propre rôle ici.');
        }

        $sql = "UPDATE utilisateurs
                SET nom=:nom, prenom=:pre, email=:mail, telephone=:tel, role=:role, etablissement_id=:eid
                WHERE id=:id LIMIT 1";

        try {
            $ok = $this->pdo->prepare($sql)->execute([
                ':nom'=>$nom, ':pre'=>$prenom, ':mail'=>$email, ':tel'=>$tel ?: null,
                ':role'=>$role, ':eid'=>$eid, ':id'=>$id
            ]);
        } catch (\Throwable $e) {
            $this->errorBack("Échec modification: ".$e->getMessage());
        }

        if ($ok) {
            $this->audit('USER_UPDATE', 'utilisateurs', (string)$id, $email);
            $this->notifyTwoUsersOnUserAction($id, "Profil modifié par CNDT", "MODIFIÉ");
        }

        $this->flashDone($ok, 'Utilisateur modifié.', 'Échec de modification.');
    }

    public function resetUserPassword(): void
    {
        $this->assertPost(); $this->assertCsrf();
        $id = (int)($_POST['id'] ?? 0);
        if ($id<=0) $this->errorBack('ID invalide.');

        $stmt = $this->pdo->prepare("SELECT prenom, nom, email FROM utilisateurs WHERE id=:id LIMIT 1");
        $stmt->execute([':id'=>$id]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$u) $this->errorBack('Utilisateur introuvable.');

        $newPass = $this->generatePassword(10);
        $hash = password_hash($newPass, PASSWORD_DEFAULT);

        $ok = $this->pdo->prepare("UPDATE utilisateurs SET mot_de_passe_hash=:h WHERE id=:id LIMIT 1")
                        ->execute([':h'=>$hash, ':id'=>$id]);

        if ($ok) {
            $this->audit('USER_RESET_PASSWORD', 'utilisateurs', (string)$id, null);
            $this->sendUserPasswordResetEmailSafe((string)$u['email'], trim(((string)$u['prenom'].' '.(string)$u['nom'])), $newPass);
            $this->notifyEmailToActor("Reset mot de passe", "Mot de passe réinitialisé pour ".$u['email'], "RESET");
        }

        $this->flashDone($ok, 'Mot de passe réinitialisé (email envoyé).', 'Échec reset mot de passe.');
    }

    public function archiveUser(): void
    {
        $this->assertPost(); $this->assertCsrf();
        $id = (int)($_POST['id'] ?? 0);
        if ($id<=0) $this->errorBack('ID invalide.');

        if (!$this->hasColumn('utilisateurs', 'archive_le')) $this->errorBack("Archivage indisponible: colonne archive_le manquante.");
        if ((int)($_SESSION['user_id'] ?? 0) === $id) $this->errorBack('Impossible d’archiver votre propre compte.');

        $ok = $this->pdo->prepare("UPDATE utilisateurs SET archive_le=NOW(), actif=0 WHERE id=:id LIMIT 1")
                        ->execute([':id'=>$id]);

        if ($ok) {
            $this->audit('USER_ARCHIVE', 'utilisateurs', (string)$id, null);
            $this->notifyTwoUsersOnUserAction($id, "Compte archivé", "ARCHIVÉ");
        }

        $this->flashDone($ok, 'Utilisateur archivé.', 'Échec archivage.');
    }

    public function unarchiveUser(): void
    {
        $this->assertPost(); $this->assertCsrf();
        $id = (int)($_POST['id'] ?? 0);
        if ($id<=0) $this->errorBack('ID invalide.');

        if (!$this->hasColumn('utilisateurs', 'archive_le')) $this->errorBack("Restauration indisponible: colonne archive_le manquante.");

        $ok = $this->pdo->prepare("UPDATE utilisateurs SET archive_le=NULL WHERE id=:id LIMIT 1")
                        ->execute([':id'=>$id]);

        if ($ok) {
            $this->audit('USER_UNARCHIVE', 'utilisateurs', (string)$id, null);
            $this->notifyTwoUsersOnUserAction($id, "Compte restauré", "RESTAURÉ");
        }

        $this->flashDone($ok, 'Utilisateur restauré.', 'Échec restauration.');
    }

    public function restoreUser(): void { $this->unarchiveUser(); }

    /* ========================= Greffons (CNDT) ========================= */
    public function updateGreffonStatut(): void
    {
        $this->assertPost(); $this->assertCsrf();
        $gid = (int)($_POST['greffon_id'] ?? $_POST['id'] ?? 0);
        $statut = strtoupper(trim((string)($_POST['statut'] ?? '')));
        if ($gid<=0 || $statut==='') $this->errorBack('Paramètres invalides.');

        if (!in_array($statut, self::GREFFON_STATUT_ALLOWED, true)) $this->errorBack('Statut greffon invalide.');

        $ok = $this->pdo->prepare("UPDATE greffons_cornees SET statut=:s, maj_le=NOW() WHERE id=:id LIMIT 1")
                        ->execute([':s'=>$statut, ':id'=>$gid]);

        if ($ok) $this->audit('GREFFON_STATUS', 'greffons_cornees', (string)$gid, $statut);

        $this->flashDone($ok, 'Statut greffon mis à jour.', 'Échec mise à jour greffon.');
    }

    public function archiveGreffon(): void
    {
        $this->assertPost(); $this->assertCsrf();
        $gid = (int)($_POST['greffon_id'] ?? $_POST['id'] ?? 0);
        if ($gid<=0) $this->errorBack('ID invalide.');

        if (!$this->hasColumn('greffons_cornees', 'archive_le')) $this->errorBack("Archivage indisponible: colonne archive_le manquante.");

        $ok = $this->pdo->prepare("UPDATE greffons_cornees SET archive_le=NOW() WHERE id=:id LIMIT 1")
                        ->execute([':id'=>$gid]);

        if ($ok) $this->audit('GREFFON_ARCHIVE', 'greffons_cornees', (string)$gid, null);

        $this->flashDone($ok, 'Greffon archivé.', 'Échec archivage greffon.');
    }

    public function unarchiveGreffon(): void
    {
        $this->assertPost(); $this->assertCsrf();
        $gid = (int)($_POST['greffon_id'] ?? $_POST['id'] ?? 0);
        if ($gid<=0) $this->errorBack('ID invalide.');

        if (!$this->hasColumn('greffons_cornees', 'archive_le')) $this->errorBack("Restauration indisponible: colonne archive_le manquante.");

        $ok = $this->pdo->prepare("UPDATE greffons_cornees SET archive_le=NULL WHERE id=:id LIMIT 1")
                        ->execute([':id'=>$gid]);

        if ($ok) $this->audit('GREFFON_UNARCHIVE', 'greffons_cornees', (string)$gid, null);

        $this->flashDone($ok, 'Greffon restauré.', 'Échec restauration greffon.');
    }

    public function restoreGreffon(): void { $this->unarchiveGreffon(); }

    /* ========================= Profil ========================= */
    public function updateProfil(): void
    {
        $this->assertPost(); $this->assertCsrf();

        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) $this->errorBack('Session invalide.');

        $prenom = trim((string)($_POST['prenom'] ?? ''));
        $nom    = trim((string)($_POST['nom'] ?? ''));
        $email  = trim((string)($_POST['email'] ?? ''));
        $tel    = trim((string)($_POST['telephone'] ?? ''));
        $pass   = (string)($_POST['password'] ?? '');

        if ($prenom==='' || $nom==='' || $email==='') $this->errorBack('Champs obligatoires manquants.');

        $args = [':id'=>$uid, ':pre'=>$prenom, ':nom'=>$nom, ':mail'=>$email, ':tel'=>$tel ?: null];

        if ($pass !== '') {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $sql = "UPDATE utilisateurs
                    SET prenom=:pre, nom=:nom, email=:mail, telephone=:tel, mot_de_passe_hash=:pwd
                    WHERE id=:id LIMIT 1";
            $args[':pwd'] = $hash;
        } else {
            $sql = "UPDATE utilisateurs
                    SET prenom=:pre, nom=:nom, email=:mail, telephone=:tel
                    WHERE id=:id LIMIT 1";
        }

        $ok = $this->pdo->prepare($sql)->execute($args);

        if ($ok) {
            $_SESSION['prenom'] = $prenom;
            $_SESSION['nom'] = $nom;
            $_SESSION['email'] = $email;
            $_SESSION['telephone'] = $tel;
            $_SESSION['prenom_nom'] = trim("$prenom $nom");
            $this->audit('CNDT_PROFILE_UPDATE', 'utilisateurs', (string)$uid, $email);
        }

        $this->flashDone($ok, 'Profil mis à jour.', 'Échec de mise à jour du profil.');
    }

    /* ========================= Autocomplete ========================= */
    public function annuaireSearch(): void
    {
        $q     = trim((string)($_GET['q'] ?? ''));
        $limit = (int)($_GET['limit'] ?? 20);
        if ($limit <= 0) $limit = 20;
        if ($limit > 50) $limit = 50;

        if (mb_strlen($q, 'UTF-8') < 2) { $this->jsonResponse(['items' => []]); return; }

        $like   = '%'.$q.'%';
        $prefix = $q.'%';

        $sql = "
            SELECT code, nom, ville, region, type, categorie
            FROM annuaire_hopitaux_sn
            WHERE code   LIKE :like1
               OR nom    LIKE :like2
               OR ville  LIKE :like3
               OR region LIKE :like4
            ORDER BY (CASE WHEN nom LIKE :prefix THEN 0 ELSE 1 END), LENGTH(nom), nom
            LIMIT {$limit}
        ";

        $st = $this->pdo->prepare($sql);
        $ok = $st->execute([
            ':like1'=>$like, ':like2'=>$like, ':like3'=>$like, ':like4'=>$like, ':prefix'=>$prefix,
        ]);

        $rows = $ok ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        $this->jsonResponse(['items' => $rows]);
    }

    public function etablissementsSearch(): void
    {
        $q     = trim((string)($_GET['q'] ?? ''));
        $limit = (int)($_GET['limit'] ?? 20);
        if ($limit <= 0) $limit = 20;
        if ($limit > 50) $limit = 50;

        if (mb_strlen($q, 'UTF-8') < 1) { $this->jsonResponse(['items' => []]); return; }

        $like   = '%'.$q.'%';
        $prefix = $q.'%';

        $sql = "
            SELECT id, nom, type, type_etablissement
            FROM etablissements
            WHERE nom LIKE :like
            ORDER BY (CASE WHEN nom LIKE :prefix THEN 0 ELSE 1 END), LENGTH(nom), nom
            LIMIT {$limit}
        ";
        $st = $this->pdo->prepare($sql);
        $st->execute([':like'=>$like, ':prefix'=>$prefix]);

        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $this->jsonResponse(['items' => $rows]);
    }

    /* ========================= Utils ========================= */
    private function sanitizeGreffonMulti(array $input): array
    {
        $vals = [];
        foreach ($input as $v) {
            $v = strtoupper(trim((string)$v));
            if (in_array($v, self::GREFFON_ALLOWED, true)) $vals[] = $v;
        }
        return array_values(array_unique($vals));
    }

    private function hasColumn(string $table, string $column): bool
    {
        static $cache = [];
        $key = $table.'|'.$column;
        if (array_key_exists($key, $cache)) return $cache[$key];

        try {
            $dbStmt = $this->pdo->query('SELECT DATABASE()');
            $dbName = (string)$dbStmt->fetchColumn();
            $sql = "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
                    WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :t AND COLUMN_NAME = :c";
            $st = $this->pdo->prepare($sql);
            $st->execute([':db'=>$dbName, ':t'=>$table, ':c'=>$column]);
            $exists = (bool)$st->fetchColumn();
        } catch (\Throwable $e) {
            $exists = false;
        }
        return $cache[$key] = $exists;
    }

    private function normalizeEtabRows(array $rows): array
    {
        $hasDG = $this->hasColumn('etablissements', 'donor_greffons_set');
        $hasRG = $this->hasColumn('etablissements', 'receiver_greffons_set');

        foreach ($rows as &$r) {
            if (!$hasDG && !array_key_exists('donor_greffons_set', $r)) $r['donor_greffons_set'] = null;
            if (!$hasRG && !array_key_exists('receiver_greffons_set', $r)) $r['receiver_greffons_set'] = null;
        }
        unset($r);
        return $rows;
    }

    private function jsonResponse(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function flashDone(bool $ok, string $okMsg, string $koMsg): void
    {
        $_SESSION['flash_type'] = $ok ? 'success' : 'error';
        $this->flash($ok ? $okMsg : $koMsg);
        $this->redirectBack('/cndt');
    }

    private function errorBack(string $msg): void
    {
        $_SESSION['flash_type'] = 'error';
        $this->flash($msg);
        $this->redirectBack('/cndt');
    }

    private function redirectBack(string $fallback = '/cndt'): void
    {
        $tab   = (string)($_POST['return_tab'] ?? '');
        $sub   = (string)($_POST['return_subtab'] ?? '');
        $view  = (string)($_POST['return_users_view'] ?? '');
        $hash  = (string)($_POST['return_hash'] ?? '');

        $qs = [];
        if ($tab !== '')  $qs['tab'] = $tab;
        if ($sub !== '')  $qs['subtab'] = $sub;
        if ($view !== '') $qs['users_view'] = $view;

        $url = $fallback;
        if ($qs) $url .= '?'.http_build_query($qs);
        if ($hash) $url .= $hash;

        $this->redirect($url);
    }

    private function assertCsrf(): void
    {
        $p = (string)($_POST['csrf'] ?? '');
        if ($p === '' || !hash_equals((string)($_SESSION['csrf'] ?? ''), $p)) {
            $_SESSION['flash_type']='error';
            $this->flash('CSRF invalide.');
            $this->redirect('/cndt');
        }
    }

    /* ========================= AUDIT ========================= */
    private function audit(string $action, ?string $entite=null, ?string $entiteId=null, ?string $detail=null): void
    {
        try {
            $uid = (int)($_SESSION['user_id'] ?? 0);
            $ip  = (string)($_SERVER['REMOTE_ADDR'] ?? '');
            $st = $this->pdo->prepare("
                INSERT INTO journal_audit(utilisateur_id, action, entite, entite_id, detail, ip)
                VALUES(:uid,:a,:e,:eid,:d,:ip)
            ");
            $st->execute([
                ':uid' => $uid ?: null,
                ':a'   => $action,
                ':e'   => $entite,
                ':eid' => $entiteId,
                ':d'   => $detail,
                ':ip'  => $ip ?: null,
            ]);
        } catch (\Throwable $e) {
            // ne casse jamais le flux
        }
    }

    /* ========================= NOTIFICATIONS EMAIL (SAFE) ========================= */

    private function notifyTwoUsersOnUserAction(int $targetUserId, string $title, string $badge = ''): void
    {
        $target = $this->getUserMini($targetUserId);
        $actorEmail = (string)($_SESSION['email'] ?? '');

        $subject = "CNDT • ".$title;

        $html = $this->buildEmailProHTML(
            $title,
            "Notification CNDT",
            "<p style='margin:0;color:#334155;'>Une action a été effectuée sur votre compte.</p>",
            $badge ?: null
        );

        if ($target && !empty($target['email'])) {
            $this->sendEmailSafe((string)$target['email'], $subject, $html);
        }

        if ($actorEmail !== '') {
            $html2 = $this->buildEmailProHTML(
                $title,
                "Copie pour l’administrateur",
                "<p style='margin:0;color:#334155;'>Action effectuée sur l’utilisateur : <b>".$this->e((string)($target['email'] ?? ''))."</b></p>",
                $badge ?: null
            );
            $this->sendEmailSafe($actorEmail, $subject, $html2);
        }
    }

    private function notifyEmailToActor(string $title, string $message, string $badge = ''): void
    {
        $actorEmail = (string)($_SESSION['email'] ?? '');
        if ($actorEmail === '') return;

        $subject = "CNDT • ".$title;
        $html = $this->buildEmailProHTML(
            $title,
            "Journal CNDT",
            "<p style='margin:0;color:#334155;'>".$this->e($message)."</p>",
            $badge ?: null
        );
        $this->sendEmailSafe($actorEmail, $subject, $html);
    }

    private function getUserMini(int $id): ?array
    {
        $st = $this->pdo->prepare("SELECT id, prenom, nom, email FROM utilisateurs WHERE id=:id LIMIT 1");
        $st->execute([':id'=>$id]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        return $u ?: null;
    }

    private function sendUserPasswordResetEmailSafe(string $to, string $name, string $newPass): void
    {
        $subject = "CNDT • Réinitialisation du mot de passe";
        $login = '/login';

        $body = "
          <p style='margin:0 0 10px 0;font-weight:800;'>Bonjour ".$this->e($name).",</p>
          <p style='margin:0 0 12px 0;color:#334155;'>Votre mot de passe a été réinitialisé par le CNDT.</p>
          <div style='background:#F8FAFC;border:1px solid #E2E8F0;border-radius:14px;padding:14px;'>
            <div style='font-weight:800;margin-bottom:6px;'>Nouveau mot de passe</div>
            <div style='font-family:ui-monospace,Menlo,Consolas,monospace;font-size:16px;'>".$this->e($newPass)."</div>
          </div>
          <p style='margin:12px 0 0 0;color:#64748b;font-size:13px;'>Veuillez le changer après connexion.</p>
          ".$this->emailCta('Se connecter', $login)."
        ";

        $html = $this->buildEmailProHTML("Mot de passe réinitialisé", "Sécurité du compte", $body, "RESET");
        $this->sendEmailSafe($to, $subject, $html);
    }

    private function sendEmailSafe(string $to, string $subject, string $html): void
    {
        $to = trim($to);
        if ($to === '') {
            error_log('[CNDT][MAIL] Destinataire vide: ' . $subject);
            return;
        }

        try {
            $ok = null;

            if (is_callable([Mailer::class, 'sendHtml'])) {
                $ok = Mailer::sendHtml($to, $subject, $html);
            } elseif (is_callable([Mailer::class, 'send'])) {
                $ok = Mailer::send($to, $subject, $html);
            }

            if ($ok === false) {
                error_log('[CNDT][MAIL] ECHEC envoi => ' . $to . ' | ' . $subject);
            } elseif ($ok === null) {
                error_log('[CNDT][MAIL] AUCUN transport mail dispo (Mailer::sendHtml/send introuvables)');
            }
        } catch (\Throwable $e) {
            error_log('[CNDT][MAIL] EXCEPTION => ' . $to . ' | ' . $subject . ' | ' . $e->getMessage());
        }
    }

    /**
     * ✅ CTA “style 2FA” (bouton vert #059669, hover #047857, radius premium)
     * Utilisable dans tes bodies sans changer les signatures.
     */
    private function emailCta(string $label, string $url): string
    {
        $href = $this->e($this->absolutize($url));
        return "
        <div style='margin:18px 0 0 0;'>
          <a href='{$href}'
             style='display:inline-block;background:#059669;color:#ffffff;text-decoration:none;
                    padding:10px 16px;border-radius:12px;font-weight:900;'>
            ".$this->e($label)."
          </a>
          <div style='margin-top:10px;font-size:12px;color:#64748b;'>
            Si le bouton ne s’affiche pas, copiez/collez :<br>
            <span style='overflow-wrap:anywhere;word-break:break-word;'>{$href}</span>
          </div>
        </div>";
    }

    private function absolutize(string $url): string
    {
        $url = trim($url);
        if ($url === '') return $url;
        if (preg_match('~^https?://~i', $url)) return $url;

        $base = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?? ''), '/');
        if ($base === '') {
            return (($url[0] ?? '') === '/') ? $url : ('/' . $url);
        }
        if (($url[0] ?? '') !== '/') $url = '/' . $url;
        return $base . $url;
    }

    /**
     * ✅ TEMPLATE EMAIL PRO (header premium indigo→vert + boutons style 2FA)
     * - Bouton vert = #059669 (comme ton 2FA)
     * - Hover email-safe via “fallback” (les clients mails limitent le hover)
     */
    private function buildEmailProHTML(string $title, string $subtitle, string $bodyHtml, ?string $badge = null): string
    {
        $badgeHtml = $badge
            ? '<span style="display:inline-block;background:#ECFDF5;border:1px solid #A7F3D0;color:#065F46;padding:4px 10px;border-radius:999px;font-weight:900;font-size:12px;">'.$this->e($badge).'</span>'
            : '';

        // Style 2FA : indigo + vert
        $indigo = '#4338ca';
        $green  = '#059669';
        $greenD = '#047857';

        return '
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;background:#F8FAFC;font-family:Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#0f172a;">
  <div style="max-width:680px;margin:0 auto;padding:26px 14px;">
    <div style="background:linear-gradient(135deg,'.$indigo.', '.$green.');border-radius:18px 18px 0 0;padding:22px 22px;color:#fff;box-shadow:0 18px 45px rgba(2,6,23,.14);">
      <div style="display:flex;align-items:center;gap:12px;">
        <div style="width:40px;height:40px;border-radius:14px;background:rgba(255,255,255,.18);display:flex;align-items:center;justify-content:center;font-weight:900;letter-spacing:.5px;">
          CNDT
        </div>
        <div>
          <div style="font-size:18px;font-weight:950;line-height:1.2;">'.$this->e($title).'</div>
          <div style="opacity:.92;font-size:13px;margin-top:2px;">'.$this->e($subtitle).'</div>
        </div>
        <div style="margin-left:auto;">'.$badgeHtml.'</div>
      </div>
    </div>

    <div style="background:#fff;border:1px solid #E2E8F0;border-top:none;border-radius:0 0 18px 18px;padding:22px;box-shadow:0 14px 38px rgba(2,6,23,.10);">
      '.$bodyHtml.'

      <div style="border-top:1px dashed #E2E8F0;margin:18px 0;"></div>

      <div style="text-align:center;color:#64748b;font-size:12px;line-height:1.5;">
        <div style="font-weight:800;color:#334155;">CNDT • Notification automatique</div>
      </div>
    </div>
  </div>
</body></html>';
    }

    private function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    private function generatePassword(int $len = 10): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789@#$%';
        $out = '';
        for ($i=0; $i<$len; $i++) $out .= $alphabet[random_int(0, strlen($alphabet)-1)];
        return $out;
    }
}
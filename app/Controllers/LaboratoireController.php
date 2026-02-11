<?php
declare(strict_types=1);

namespace App\Controllers;

use PDO;
use App\Support\BaseController;

final class LaboratoireController extends BaseController
{
    public function __construct(private PDO $pdo)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start(); // aucune sortie avant !
        }

        if (empty($_SESSION['logged_in'])) {
            http_response_code(302);
            header('Location: /login');
            exit;
        }

        if (($_SESSION['role'] ?? '') !== 'LABORATOIRE') {
            http_response_code(403);
            exit('Accès réservé Laboratoire');
        }

        if (empty($_SESSION['etablissement_id'])) {
            http_response_code(403);
            exit('Établissement non défini');
        }
    }

    /* ======================= Dashboard ======================= */
    public function index(): void
    {
        $uid        = (int)($_SESSION['user_id'] ?? 0);
        $eid        = (int)($_SESSION['etablissement_id'] ?? 0); // = laboratoire_id
        $prenom_nom = trim((string)($_SESSION['prenom_nom'] ?? ''));
        if ($uid <= 0 || $eid <= 0) {
            http_response_code(403);
            exit('Session invalide');
        }

        $lab = $this->fetchEtab($eid);
        if (($lab['type'] ?? '') !== 'LABORATOIRE') {
            http_response_code(403);
            exit('Cet espace est réservé aux établissements de type LABORATOIRE.');
        }

        // KPIs
        $kpis = [
            'receptions' => $this->countBy(
                "SELECT COUNT(*) FROM receptions_banque WHERE laboratoire_id=:eid",
                [':eid' => $eid]
            ),
            'analyses'   => $this->countBy(
                "SELECT COUNT(*) FROM analyses_biologiques WHERE laboratoire_id=:eid",
                [':eid' => $eid]
            ),
            'greffons_ok'=> $this->countBy("
                SELECT COUNT(*)
                FROM greffons_cornees g
                JOIN prelevements p   ON p.id=g.prelevement_id
                JOIN receptions_banque r ON r.prelevement_id=p.id
                WHERE r.laboratoire_id=:eid
                  AND g.statut IN ('EN_EVALUATION','DISPONIBLE')
            ", [':eid' => $eid]),
            'temp_today' => $this->countBy("
                SELECT COUNT(*)
                FROM conservation_temperature t
                JOIN prelevements p   ON p.id=t.prelevement_id
                JOIN receptions_banque r ON r.prelevement_id=p.id
                WHERE r.laboratoire_id=:eid
                  AND DATE(t.date_releve)=CURDATE()
            ", [':eid' => $eid]),
        ];

        // Réceptions récentes (avec donneur et heure de décès)
        $st = $this->pdo->prepare("
            SELECT r.id AS reception_id, r.prelevement_id, r.date_heure_arrivee,
                   p.donneur_id, p.date_heure_deces_constate, d.identite AS donneur_identite
            FROM receptions_banque r
            JOIN prelevements p ON p.id=r.prelevement_id
            JOIN donneurs d     ON d.id=p.donneur_id
            WHERE r.laboratoire_id=:eid
            ORDER BY r.id DESC
            LIMIT 400
        ");
        $st->execute([':eid' => $eid]);
        $receptions = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Greffons liés aux réceptions de ce labo
        $sg = $this->pdo->prepare("
            SELECT g.*, p.id AS prelevement_id, d.identite AS donneur_identite
            FROM greffons_cornees g
            JOIN prelevements p     ON p.id=g.prelevement_id
            JOIN receptions_banque r ON r.prelevement_id=p.id
            JOIN donneurs d         ON d.id=p.donneur_id
            WHERE r.laboratoire_id=:eid
            ORDER BY g.id DESC
            LIMIT 400
        ");
        $sg->execute([':eid' => $eid]);
        $greffons = $sg->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Logs température (dernier 7 jours)
        $temp = $this->pdo->prepare("
            SELECT t.*, d.identite AS donneur_identite
            FROM conservation_temperature t
            JOIN prelevements p     ON p.id=t.prelevement_id
            JOIN receptions_banque r ON r.prelevement_id=p.id
            JOIN donneurs d         ON d.id=p.donneur_id
            WHERE r.laboratoire_id=:eid
              AND t.date_releve >= (NOW() - INTERVAL 7 DAY)
            ORDER BY t.id DESC
            LIMIT 300
        ");
        $temp->execute([':eid' => $eid]);
        $temperatures = $temp->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Colorations (dernier 30 jours)
        $col = $this->pdo->prepare("
            SELECT c.*, d.identite AS donneur_identite
            FROM conservation_coloration c
            JOIN prelevements p     ON p.id=c.prelevement_id
            JOIN receptions_banque r ON r.prelevement_id=p.id
            JOIN donneurs d         ON d.id=p.donneur_id
            WHERE r.laboratoire_id=:eid
              AND c.date_controle >= (CURDATE() - INTERVAL 30 DAY)
            ORDER BY c.id DESC
            LIMIT 300
        ");
        $col->execute([':eid' => $eid]);
        $colorations = $col->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Analyses (dernier 90 jours)
        $an = $this->pdo->prepare("
            SELECT a.*, d.identite AS donneur_identite
            FROM analyses_biologiques a
            JOIN prelevements p     ON p.id=a.prelevement_id
            JOIN receptions_banque r ON r.prelevement_id=p.id
            JOIN donneurs d         ON d.id=p.donneur_id
            WHERE r.laboratoire_id=:eid
              AND a.date_resultats >= (NOW() - INTERVAL 90 DAY)
            ORDER BY a.id DESC
            LIMIT 300
        ");
        $an->execute([':eid' => $eid]);
        $analyses = $an->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $_SESSION['csrf'] ??= bin2hex(random_bytes(16));

        $this->view('laboratoire/dashboard', [
            'prenom_nom'   => $prenom_nom,
            'etab'         => $lab,
            'kpis'         => $kpis,
            'receptions'   => $receptions,
            'greffons'     => $greffons,
            'temperatures' => $temperatures,
            'colorations'  => $colorations,
            'analyses'     => $analyses,
            'csrf'         => $_SESSION['csrf'],
        ]);
    }

    /* ==================== Actions métier ==================== */

    /** Enregistrer la RÉCEPTION d’un prélèvement au labo */
    public function createReception(): void
    {
        $this->assertPost();
        if (!$this->verifyCsrf($_POST['csrf'] ?? null)) { $this->flash('CSRF invalide'); $this->redirect('/laboratoire'); }

        $eid            = (int)($_SESSION['etablissement_id'] ?? 0);
        $prelevementId  = (int)($_POST['prelevement_id'] ?? 0);
        $arrivee        = (string)($_POST['date_heure_arrivee'] ?? date('Y-m-d\TH:i'));

        if ($prelevementId <= 0) { $this->flash('Prélèvement requis.'); $this->redirect('/laboratoire'); }

        // éviter doublon de réception pour ce prélèvement dans CE labo
        $exists = $this->existsBy(
            "SELECT 1 FROM receptions_banque WHERE prelevement_id=:p AND laboratoire_id=:e",
            [':p' => $prelevementId, ':e' => $eid]
        );
        if ($exists) { $this->flash('Prélèvement déjà réceptionné dans ce laboratoire.'); $this->redirect('/laboratoire'); }

        // valider que le prélèvement existe
        $okP = $this->existsBy("SELECT 1 FROM prelevements WHERE id=:p", [':p' => $prelevementId]);
        if (!$okP) { $this->flash('Prélèvement introuvable.'); $this->redirect('/laboratoire'); }

        $this->pdo->prepare("
            INSERT INTO receptions_banque (prelevement_id, laboratoire_id, date_heure_arrivee)
            VALUES (:p,:e,:d)
        ")->execute([':p' => $prelevementId, ':e' => $eid, ':d' => $arrivee]);

        $this->audit('create', 'receptions_banque', (int)$this->pdo->lastInsertId(), "Réception prélèvement #{$prelevementId}");
        $this->flash('Réception enregistrée.');
        $this->redirect('/laboratoire');
    }

    /** Log température (source MANUELLE) */
    public function logTemperature(): void
    {
        $this->assertPost();
        if (!$this->verifyCsrf($_POST['csrf'] ?? null)) { $this->flash('CSRF invalide'); $this->redirect('/laboratoire'); }

        $eid           = (int)($_SESSION['etablissement_id'] ?? 0);
        $prelevementId = (int)($_POST['prelevement_id'] ?? 0);
        $val           = (float)($_POST['valeur_c'] ?? 0);
        $date          = (string)($_POST['date_releve'] ?? date('Y-m-d\TH:i'));
        $obs           = trim((string)($_POST['observations'] ?? ''));

        // le prélèvement doit être réceptionné par CE labo
        $owned = $this->existsBy("
            SELECT 1 FROM receptions_banque WHERE prelevement_id=:p AND laboratoire_id=:e
        ", [':p' => $prelevementId, ':e' => $eid]);
        if (!$owned) { $this->flash('Ce prélèvement n’est pas rattaché à votre laboratoire.'); $this->redirect('/laboratoire'); }

        $this->pdo->prepare("
            INSERT INTO conservation_temperature (prelevement_id, source, valeur_c, date_releve, observations)
            VALUES (:p,'MANUELLE',:v,:d,:o)
        ")->execute([
            ':p' => $prelevementId,
            ':v' => $val,
            ':d' => $date,
            ':o' => ($obs !== '' ? $obs : null),
        ]);

        $this->audit(
            'create',
            'conservation_temperature',
            (int)$this->pdo->lastInsertId(),
            "T°={$val}°C sur prélèvement #{$prelevementId}"
        );
        $this->flash('Température enregistrée.');
        $this->redirect('/laboratoire');
    }

    /** Contrôle de coloration */
    public function saveColoration(): void
    {
        $this->assertPost();
        if (!$this->verifyCsrf($_POST['csrf'] ?? null)) { $this->flash('CSRF invalide'); $this->redirect('/laboratoire'); }

        $eid           = (int)($_SESSION['etablissement_id'] ?? 0);
        $prelevementId = (int)($_POST['prelevement_id'] ?? 0);
        $date          = (string)($_POST['date_controle'] ?? date('Y-m-d'));
        $ok            = isset($_POST['coloration_ok']) ? 1 : 0;
        $obs           = trim((string)($_POST['observations'] ?? ''));

        $owned = $this->existsBy("
            SELECT 1 FROM receptions_banque WHERE prelevement_id=:p AND laboratoire_id=:e
        ", [':p' => $prelevementId, ':e' => $eid]);
        if (!$owned) { $this->flash('Ce prélèvement n’est pas rattaché à votre laboratoire.'); $this->redirect('/laboratoire'); }

        $this->pdo->prepare("
            INSERT INTO conservation_coloration (prelevement_id, date_controle, coloration_ok, observations)
            VALUES (:p,:d,:ok,:o)
        ")->execute([
            ':p'  => $prelevementId,
            ':d'  => $date,
            ':ok' => $ok,
            ':o'  => ($obs !== '' ? $obs : null),
        ]);

        $etat = ($ok ? 'OK' : 'Non conforme');
        $this->audit('create', 'conservation_coloration', (int)$this->pdo->lastInsertId(), "Coloration {$etat} sur prélèvement #{$prelevementId}");
        $this->flash('Contrôle coloration enregistré.');
        $this->redirect('/laboratoire');
    }

    /** Résultats d’analyse biologique */
    public function saveAnalyse(): void
    {
        $this->assertPost();
        if (!$this->verifyCsrf($_POST['csrf'] ?? null)) { $this->flash('CSRF invalide'); $this->redirect('/laboratoire'); }

        $eid           = (int)($_SESSION['etablissement_id'] ?? 0);
        $prelevementId = (int)($_POST['prelevement_id'] ?? 0);
        $res           = trim((string)($_POST['resultats'] ?? ''));
        $date          = (string)($_POST['date_resultats'] ?? date('Y-m-d\TH:i'));
        $papier        = isset($_POST['version_papier']) ? 1 : 0;

        if ($res === '') { $this->flash('Résultats requis.'); $this->redirect('/laboratoire'); }

        $owned = $this->existsBy("
            SELECT 1 FROM receptions_banque WHERE prelevement_id=:p AND laboratoire_id=:e
        ", [':p' => $prelevementId, ':e' => $eid]);
        if (!$owned) { $this->flash('Ce prélèvement n’est pas rattaché à votre laboratoire.'); $this->redirect('/laboratoire'); }

        $this->pdo->prepare("
            INSERT INTO analyses_biologiques (prelevement_id, laboratoire_id, resultats, version_papier, date_resultats)
            VALUES (:p,:e,:r,:pap,:d)
        ")->execute([
            ':p'   => $prelevementId,
            ':e'   => $eid,
            ':r'   => $res,
            ':pap' => $papier,
            ':d'   => $date,
        ]);

        $this->audit('create', 'analyses_biologiques', (int)$this->pdo->lastInsertId(), "Analyse sur prélèvement #{$prelevementId}");
        $this->flash('Analyse enregistrée.');
        $this->redirect('/laboratoire');
    }

    /** Mise à jour du statut de GREFFON (EN_EVALUATION → DISPONIBLE / NON_CONFORME) */
    public function updateGreffonStatus(): void
    {
        $this->assertPost();
        if (!$this->verifyCsrf($_POST['csrf'] ?? null)) { $this->flash('CSRF invalide'); $this->redirect('/laboratoire'); }

        $eid       = (int)($_SESSION['etablissement_id'] ?? 0);
        $greffonId = (int)($_POST['greffon_id'] ?? 0);
        $statut    = (string)($_POST['statut'] ?? 'EN_EVALUATION'); // DISPONIBLE | NON_CONFORME | EN_EVALUATION

        if (!in_array($statut, ['DISPONIBLE', 'NON_CONFORME', 'EN_EVALUATION'], true)) {
            $this->flash('Statut invalide.');
            $this->redirect('/laboratoire');
        }

        // vérifier que le greffon appartient à une réception de CE labo
        $owned = $this->existsBy("
            SELECT 1
            FROM greffons_cornees g
            JOIN prelevements p     ON p.id=g.prelevement_id
            JOIN receptions_banque r ON r.prelevement_id=p.id
            WHERE g.id=:g AND r.laboratoire_id=:e
        ", [':g' => $greffonId, ':e' => $eid]);
        if (!$owned) { $this->flash('Greffon non rattaché à votre laboratoire.'); $this->redirect('/laboratoire'); }

        $ok = $this->pdo->prepare("
            UPDATE greffons_cornees SET statut=:s, maj_le=NOW() WHERE id=:g
        ")->execute([':s' => $statut, ':g' => $greffonId]);

        if ($ok) {
            $this->audit('update', 'greffons_cornees', $greffonId, "Statut => {$statut}");
            $this->flash('Statut du greffon mis à jour.');
        } else {
            $this->flash('Échec mise à jour du greffon.');
        }
        $this->redirect('/laboratoire');
    }

    /** Upload de pièces jointes (ex: scan version papier des résultats) */
    public function uploadPiece(): void
    {
        $this->assertPost();
        if (!$this->verifyCsrf($_POST['csrf'] ?? null)) { $this->flash('CSRF invalide'); $this->redirect('/laboratoire'); }

        $eid    = (int)($_SESSION['etablissement_id'] ?? 0);
        $entite = $this->cleanText((string)($_POST['entite'] ?? '')); // 'prelevement'|'analyse'
        $eidRef = (int)($_POST['entite_id'] ?? 0);

        if (!in_array($entite, ['prelevement', 'analyse'], true) || $eidRef <= 0) {
            $this->flash('Paramètres upload invalides.');
            $this->redirect('/laboratoire');
        }

        // périmètre labo
        if ($entite === 'prelevement') {
            $own = $this->existsBy("
                SELECT 1 FROM receptions_banque WHERE prelevement_id=:id AND laboratoire_id=:e
            ", [':id' => $eidRef, ':e' => $eid]);
        } else { // analyse
            $own = $this->existsBy("
                SELECT 1 FROM analyses_biologiques WHERE id=:id AND laboratoire_id=:e
            ", [':id' => $eidRef, ':e' => $eid]);
        }
        if (!$own) { $this->flash('Objet non autorisé.'); $this->redirect('/laboratoire'); }

        if (empty($_FILES['fichier']['tmp_name'])) {
            $this->flash('Aucun fichier reçu.');
            $this->redirect('/laboratoire');
        }

        $tmp  = (string)$_FILES['fichier']['tmp_name'];
        $name = (string)($_FILES['fichier']['name'] ?? 'pj');
        $type = (string)($_FILES['fichier']['type'] ?? 'application/octet-stream');
        $size = (int)($_FILES['fichier']['size'] ?? 0);
        if ($size <= 0 || $size > 20 * 1024 * 1024) {
            $this->flash('Taille max 20 Mo.');
            $this->redirect('/laboratoire');
        }

        $uploads = rtrim((string)(getenv('UPLOAD_DIR') ?: (__DIR__ . '/../../public/uploads')), '/');
        if (!is_dir($uploads)) { @mkdir($uploads, 0775, true); }

        $base = pathinfo($name, PATHINFO_FILENAME);
        $ext  = pathinfo($name, PATHINFO_EXTENSION);
        $safe = (string)preg_replace('/[^a-zA-Z0-9._-]/', '_', $base);
        $uniq = $safe . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4));
        $dest = $uploads . '/' . $uniq . ($ext ? ('.' . $ext) : '');

        if (!move_uploaded_file($tmp, $dest)) {
            $this->flash('Impossible de déplacer le fichier.');
            $this->redirect('/laboratoire');
        }
        $url = '/uploads/' . basename($dest);

        $this->pdo->prepare("
            INSERT INTO pieces_jointes (entite, entite_id, nom_fichier, type_mime, taille_octets, url_storage)
            VALUES (:e,:id,:n,:m,:s,:u)
        ")->execute([
            ':e'  => $entite,
            ':id' => $eidRef,
            ':n'  => $name,
            ':m'  => $type,
            ':s'  => $size,
            ':u'  => $url,
        ]);

        $this->flash('Pièce jointe ajoutée.');
        $this->redirect('/laboratoire');
    }

    /* ==================== Endpoints JSON (Visualiser) ==================== */

    /** GET /laboratoire/prelevement/show?id=... */
    public function showPrelevement(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $id  = (int)($_GET['id'] ?? 0);

        $q = $this->pdo->prepare("
            SELECT p.*, d.identite AS donneur_identite
            FROM prelevements p
            JOIN donneurs d         ON d.id=p.donneur_id
            JOIN receptions_banque r ON r.prelevement_id=p.id
            WHERE p.id=:id AND r.laboratoire_id=:eid
            LIMIT 1
        ");
        $q->execute([':id' => $id, ':eid' => $eid]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            http_response_code(404);
            echo json_encode(['error' => 'introuvable'], JSON_UNESCAPED_UNICODE);
            return;
        }

        echo json_encode(['data' => $row], JSON_UNESCAPED_UNICODE);
    }

    /** GET /laboratoire/greffon/show?id=... */
    public function showGreffon(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $gid = (int)($_GET['id'] ?? 0);

        $q = $this->pdo->prepare("
            SELECT g.*, d.identite AS donneur_identite
            FROM greffons_cornees g
            JOIN prelevements p     ON p.id=g.prelevement_id
            JOIN donneurs d         ON d.id=p.donneur_id
            JOIN receptions_banque r ON r.prelevement_id=p.id
            WHERE g.id=:g AND r.laboratoire_id=:eid
            LIMIT 1
        ");
        $q->execute([':g' => $gid, ':eid' => $eid]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            http_response_code(404);
            echo json_encode(['error' => 'introuvable'], JSON_UNESCAPED_UNICODE);
            return;
        }

        echo json_encode(['data' => $row], JSON_UNESCAPED_UNICODE);
    }

    /* ========================= Helpers ========================= */

    private function fetchEtab(int $eid): array
    {
        $st = $this->pdo->prepare("SELECT * FROM etablissements WHERE id=:id LIMIT 1");
        $st->execute([':id' => $eid]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function countBy(string $sql, array $params = []): int
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return (int)$st->fetchColumn();
    }

    private function existsBy(string $sql, array $params = []): bool
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return (bool)$st->fetchColumn();
    }

    private function cleanText(string $s): string
    {
        $s = trim($s);
        return (string)preg_replace('/\s{2,}/u', ' ', $s);
    }

    private function verifyCsrf(?string $token): bool
    {
        return is_string($token)
            && $token !== ''
            && isset($_SESSION['csrf'])
            && hash_equals($_SESSION['csrf'], $token);
    }

    private function audit(string $action, string $entite, int $entiteId, string $detail): void
    {
        try {
            $uid = (int)($_SESSION['user_id'] ?? 0);
            $ip  = (string)($_SERVER['REMOTE_ADDR'] ?? '');
            $st = $this->pdo->prepare("
                INSERT INTO journal_audit (utilisateur_id, action, entite, entite_id, detail, ip, cree_le)
                VALUES (:uid,:action,:ent,:eid,:detail,:ip, NOW())
            ");
            $st->execute([
                ':uid'    => $uid ?: null,
                ':action' => $action,
                ':ent'    => $entite,
                ':eid'    => (string)$entiteId,
                ':detail' => $detail,
                ':ip'     => $ip,
            ]);
        } catch (\Throwable $e) {
            // no-op
        }
    }
}

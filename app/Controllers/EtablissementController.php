<?php
declare(strict_types=1);

namespace App\Controllers;

use PDO;

final class EtablissementController
{
    public function __construct(private PDO $pdo)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (empty($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
            header('Location: /login'); exit;
        }

        // Accès au dashboard établissement :
        // ADMIN & CNDT (global), ADMIN_SECTORIEL (scopé), DIRECTEUR (scopé)
        $role = (string)($_SESSION['role'] ?? '');
        if (!in_array($role, ['ADMIN','CNDT','ADMIN_SECTORIEL','DIRECTEUR'], true)) {
            http_response_code(403);
            echo "<h2>Accès refusé</h2><p>Vous n’avez pas les droits pour accéder à ce tableau de bord.</p>";
            exit;
        }
    }

    /** Dashboard + listing établissements + modale CRUD */
    public function index(): void
    {
        $role     = (string)($_SESSION['role'] ?? '');
        $myEtabId = (int)($_SESSION['etablissement_id'] ?? 0);

        // Scope d’affichage (ADMIN/CNDT: tout ; ADMIN_SECTORIEL/DIRECTEUR: son établissement uniquement)
        $scopeSql = '';
        $scopeParams = [];
        if (in_array($role, ['ADMIN_SECTORIEL','DIRECTEUR'], true)) {
            $scopeSql = 'WHERE e.id = :eid';
            $scopeParams[':eid'] = $myEtabId;
        }

        // Listing établissements (avec nb utilisateurs rattachés)
        $sql = "
            SELECT e.*,
                   (SELECT COUNT(*) FROM utilisateurs u WHERE u.etablissement_id = e.id) AS nb_users
            FROM etablissements e
            $scopeSql
            ORDER BY e.id DESC
        ";
        $st = $this->pdo->prepare($sql);
        $st->execute($scopeParams);
        $etabs = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // ========= KPIs / Files d’attente / Historique (placeholders) =========
        $kpi = [
            'consent_total'       => 0,
            'consent_signes'      => 0,
            'consent_envoyes'     => 0,
            'consent_integres'    => 0,
            'receveurs_total'     => 0,
            'receveurs_actifs'    => 0,
            'prelevements_total'  => 0,
            'transports_transit'  => 0,
            'greffons_stock_ok'   => 0,
            'attributions_total'  => 0,
        ];
        $queues  = [
            'consentements_a_signer' => [],
            'receveurs_a_envoyer'    => [],
            'transports_en_transit'  => [],
        ];
        $history = [
            'cn_dt'   => [],
            'banque'  => [],
            'attribs' => [],
        ];

        echo $this->render('etablissement/dashboard', [
            'role'          => $role,
            'etabId'        => $myEtabId,
            'prenom_nom'    => (string)($_SESSION['prenom_nom'] ?? ''),
            'kpi'           => $kpi,
            'queues'        => $queues,
            'history'       => $history,
            'q'             => (string)($_GET['q'] ?? ''),
            'page'          => 1,
            'perPage'       => 10,
            'searchResults' => [],
            // Section ÉTABLISSEMENTS (CRUD)
            'etabs'         => $etabs,
        ]);
    }

    /** Création d’un établissement (ADMIN & CNDT uniquement) */
    public function store(): void
    {
        $this->assertPost();
        $this->assertAdminLike();

        $nom  = trim((string)($_POST['nom'] ?? ''));
        $type = strtoupper(trim((string)($_POST['type'] ?? 'HOPITAL')));

        if ($nom === '' || !in_array($type, ['HOPITAL','LABORATOIRE'], true)) {
            $this->flashBack('Nom et type requis (HOPITAL ou LABORATOIRE).');
        }

        // Flags peu_* — si LABORATOIRE, seul “transport” est autorisé
        $flags = $this->readFlagsFromPost();
        if ($type === 'LABORATOIRE') {
            $flags = ['d'=>0,'r'=>0,'p'=>0,'t'=>1,'s'=>0];
        }

        $sql = "INSERT INTO etablissements
                  (nom, type,
                   peu_inscrire_donneur, peu_inscrire_receveur, peu_prelever, peu_transporter, peu_suivi,
                   created_at, updated_at)
                VALUES
                  (:nom, :type,
                   :d, :r, :p, :t, :s,
                   NOW(), NOW())";
        $ok = $this->pdo->prepare($sql)->execute([
            ':nom'  => $nom,
            ':type' => $type,
            ':d'    => $flags['d'],
            ':r'    => $flags['r'],
            ':p'    => $flags['p'],
            ':t'    => $flags['t'],
            ':s'    => $flags['s'],
        ]);

        $_SESSION['flash'] = $ok ? 'Établissement créé.' : 'Échec de création.';
        header('Location: /etablissement'); exit;
    }

    /**
     * Mise à jour d’un établissement
     * - ADMIN/CNDT : peuvent modifier n’importe lequel
     * - ADMIN_SECTORIEL/DIRECTEUR : seulement leur propre établissement
     */
    public function update(): void
    {
        $this->assertPost();

        $id   = (int)($_POST['id'] ?? 0);
        $nom  = trim((string)($_POST['nom'] ?? ''));
        $type = strtoupper(trim((string)($_POST['type'] ?? 'HOPITAL')));

        if ($id <= 0 || $nom === '' || !in_array($type, ['HOPITAL','LABORATOIRE'], true)) {
            $this->flashBack('Paramètres invalides.');
        }

        $role     = (string)($_SESSION['role'] ?? '');
        $myEtabId = (int)($_SESSION['etablissement_id'] ?? 0);

        // Si rôle scopé, forcer la cible à son établissement
        $whereScope = '';
        $paramsScope = [];
        if (in_array($role, ['ADMIN_SECTORIEL','DIRECTEUR'], true)) {
            if ($id !== $myEtabId) {
                http_response_code(403); exit('Interdit');
            }
            $whereScope = 'AND id = :scope';
            $paramsScope[':scope'] = $myEtabId;
        }

        // Flags — laboratoire => transport seul
        $flags = $this->readFlagsFromPost();
        if ($type === 'LABORATOIRE') {
            $flags = ['d'=>0,'r'=>0,'p'=>0,'t'=>1,'s'=>0];
        }

        $sql = "UPDATE etablissements
                SET nom=:nom, type=:type,
                    peu_inscrire_donneur=:d,
                    peu_inscrire_receveur=:r,
                    peu_prelever=:p,
                    peu_transporter=:t,
                    peu_suivi=:s,
                    updated_at=NOW()
                WHERE id=:id $whereScope
                LIMIT 1";
        $st = $this->pdo->prepare($sql);
        $params = [
            ':nom'  => $nom,
            ':type' => $type,
            ':d'    => $flags['d'],
            ':r'    => $flags['r'],
            ':p'    => $flags['p'],
            ':t'    => $flags['t'],
            ':s'    => $flags['s'],
            ':id'   => $id,
        ] + $paramsScope;

        $ok = $st->execute($params);
        $_SESSION['flash'] = $ok ? 'Établissement mis à jour.' : 'Échec de mise à jour.';
        header('Location: /etablissement'); exit;
    }

    /** Suppression d’un établissement (ADMIN & CNDT uniquement) */
    public function destroy(): void
    {
        $this->assertPost();
        $this->assertAdminLike();

        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            $this->flashBack('ID invalide.');
        }

        // Protection : s’il existe des utilisateurs rattachés, refuser la suppression
        $stc = $this->pdo->prepare("SELECT COUNT(*) FROM utilisateurs WHERE etablissement_id = :id");
        $stc->execute([':id' => $id]);
        $count = (int)$stc->fetchColumn();
        if ($count > 0) {
            $_SESSION['flash'] = "Impossible de supprimer : des utilisateurs y sont rattachés.";
            header('Location: /etablissement'); exit;
        }

        $ok = $this->pdo->prepare("DELETE FROM etablissements WHERE id=:id LIMIT 1")
                        ->execute([':id' => $id]);

        $_SESSION['flash'] = $ok ? 'Établissement supprimé.' : 'Échec de suppression.';
        header('Location: /etablissement'); exit;
    }

    /* ======================= Helpers ======================= */

    /**
     * Lecture des flags depuis $_POST.
     * @return array{d:int,r:int,p:int,t:int,s:int}
     */
    private function readFlagsFromPost(): array
    {
        return [
            'd' => isset($_POST['peu_inscrire_donneur'])  ? 1 : 0,
            'r' => isset($_POST['peu_inscrire_receveur']) ? 1 : 0,
            'p' => isset($_POST['peu_prelever'])          ? 1 : 0,
            't' => isset($_POST['peu_transporter'])       ? 1 : 0,
            's' => isset($_POST['peu_suivi'])             ? 1 : 0,
        ];
    }

    private function assertPost(): void
    {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405); exit('Méthode non autorisée');
        }
        if (empty($_SESSION['logged_in'])) {
            header('Location: /login'); exit;
        }
    }

    /** Pour operations réservées à ADMIN/CNDT */
    private function assertAdminLike(): void
    {
        $role = (string)($_SESSION['role'] ?? '');
        if (!in_array($role, ['ADMIN','CNDT'], true)) {
            http_response_code(403); exit('Interdit');
        }
    }

    /**
     * Met un message flash puis redirige (ne retourne jamais).
     */
    private function flashBack(string $msg): never
    {
        $_SESSION['flash'] = $msg;
        header('Location: /etablissement');
        exit;
    }

    /**
     * Rendu de vue avec fallback app/views ↔ app/Views.
     */
    private function render(string $view, array $data = []): string
    {
        $appDir    = dirname(__DIR__);
        $candidates = [
            $appDir . '/views/' . $view . '.php',
            $appDir . '/Views/' . $view . '.php',
        ];

        $file = null;
        foreach ($candidates as $c) {
            if (is_file($c)) { $file = $c; break; }
        }

        if (!$file) {
            http_response_code(500);
            return '<pre style="white-space:pre-wrap;color:#b91c1c;background:#fee2e2;padding:12px;border-radius:8px">' .
                htmlspecialchars("Vue introuvable: {$view}\nTesté:\n- " . implode("\n- ", $candidates), ENT_QUOTES, 'UTF-8') .
                '</pre>';
        }

        extract($data, EXTR_SKIP);
        ob_start();
        include $file;
        return (string)ob_get_clean();
    }
}

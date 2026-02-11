<?php
declare(strict_types=1);

namespace App\Controllers;

use PDO;

final class AdminController
{
    public function __construct(private PDO $pdo)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (empty($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
            header('Location: /login'); exit;
        }

        $role = (string)($_SESSION['role'] ?? '');
        // Accès autorisé : ADMIN, CNDT, ADMIN_SECTORIEL (scopé), DIRECTEUR (lecture seule)
        if (!in_array($role, ['ADMIN','CNDT','ADMIN_SECTORIEL','DIRECTEUR'], true)) {
            http_response_code(403);
            echo "<h2>Accès refusé</h2><p>Vous n’avez pas les droits pour accéder à ce tableau de bord.</p>";
            exit;
        }
    }

    /** Page dashboard (listing + stats + recherche + pagination) */
    public function index(): void
    {
        // Recherche & pagination
        $q       = trim((string)($_GET['q'] ?? ''));
        $page    = max(1, (int)($_GET['p'] ?? 1));
        $perPage = 10;
        $offset  = ($page - 1) * $perPage;

        // Contexte session
        $roleSession = (string)($_SESSION['role'] ?? '');
        $etabId      = (int)($_SESSION['etablissement_id'] ?? 0);

        $isAdminGlobal = in_array($roleSession, ['ADMIN','CNDT'], true);
        $isAdminSect   = ($roleSession === 'ADMIN_SECTORIEL');
        $isDirecteur   = ($roleSession === 'DIRECTEUR');

        // WHERE (liste) — scope
        $listConds  = [];
        $listParams = [];

        if ($q !== '') {
            $listConds[]      = '(u.prenom LIKE :q OR u.nom LIKE :q OR u.telephone LIKE :q OR u.email LIKE :q)';
            $listParams[':q'] = "%{$q}%";
        }
        if (($isAdminSect || $isDirecteur) && $etabId > 0) {
            $listConds[]        = 'u.etablissement_id = :eid';
            $listParams[':eid'] = $etabId;
        }
        $listWhere = $listConds ? ('WHERE ' . implode(' AND ', $listConds)) : '';

        // WHERE (stats) — même scope
        $statConds  = [];
        $statParams = [];
        if (($isAdminSect || $isDirecteur) && $etabId > 0) {
            $statConds[]         = 'etablissement_id = :seid';
            $statParams[':seid'] = $etabId;
        }
        $statWhere = $statConds ? ('WHERE ' . implode(' AND ', $statConds)) : '';

        // Stats
        $st = $this->pdo->prepare("SELECT COUNT(*) FROM utilisateurs $statWhere");
        $st->execute($statParams);
        $totalUsers = (int)$st->fetchColumn();

        $actConds   = $statConds; $actConds[] = 'actif = 1';
        $st = $this->pdo->prepare("SELECT COUNT(*) FROM utilisateurs WHERE " . implode(' AND ', $actConds ?: ['1']));
        $st->execute($statParams);
        $activeUsers = (int)$st->fetchColumn();

        $inConds    = $statConds; $inConds[]  = 'actif = 0';
        $st = $this->pdo->prepare("SELECT COUNT(*) FROM utilisateurs WHERE " . implode(' AND ', $inConds  ?: ['1']));
        $st->execute($statParams);
        $inactiveUsers = (int)$st->fetchColumn();

        // Répartition par rôle
        $st = $this->pdo->prepare("SELECT role, COUNT(*) AS c FROM utilisateurs $statWhere GROUP BY role");
        $st->execute($statParams);
        $byRole = $st->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

        // Total filtré & pagination
        $st = $this->pdo->prepare("SELECT COUNT(*) FROM utilisateurs u $listWhere");
        $st->execute($listParams);
        $total = (int)$st->fetchColumn();
        $pages = max(1, (int)ceil($total / $perPage));

        // Listing
        $sql = "
          SELECT u.*,
                 e.nom AS etablissement,
                 e.type AS etab_type,
                 e.peu_inscrire_donneur, e.peu_inscrire_receveur, e.peu_prelever, e.peu_transporter, e.peu_suivi
          FROM utilisateurs u
          LEFT JOIN etablissements e ON e.id = u.etablissement_id
          $listWhere
          ORDER BY u.id DESC
          LIMIT :off, :lim
        ";
        $st = $this->pdo->prepare($sql);
        foreach ($listParams as $k => $v) {
            $st->bindValue($k, $v);
        }
        $st->bindValue(':off', $offset, PDO::PARAM_INT);
        $st->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $st->execute();
        $users = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Établissements disponibles pour les modales (selon scope)
        if ($isAdminGlobal) {
            $st = $this->pdo->query("SELECT id, nom, type,
                     peu_inscrire_donneur, peu_inscrire_receveur, peu_prelever, peu_transporter, peu_suivi
                     FROM etablissements ORDER BY nom ASC");
            $etabs = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } elseif ($etabId > 0) {
            $st = $this->pdo->prepare("SELECT id, nom, type,
                     peu_inscrire_donneur, peu_inscrire_receveur, peu_prelever, peu_transporter, peu_suivi
                     FROM etablissements WHERE id=:id LIMIT 1");
            $st->execute([':id'=>$etabId]);
            $et = $st->fetch(PDO::FETCH_ASSOC);
            $etabs = $et ? [$et] : [];
        } else {
            $etabs = [];
        }

        // (optionnel)
        $pendingCount = 0;
        $editRequests = [];

        // ---- Affichage ----
        $this->view('admin/legacy_dashboard', [
            'q'             => $q,
            'page'          => $page,
            'pages'         => $pages,
            'users'         => $users,
            'etabs'         => $etabs, // pour le clamp côté UI
            'totalUsers'    => $totalUsers,
            'activeUsers'   => $activeUsers,
            'inactiveUsers' => $inactiveUsers,
            'roles'         => $byRole,
            'pendingCount'  => $pendingCount,
            'editRequests'  => $editRequests,
            'isAdmin'       => $isAdminGlobal,
            'isAdminSect'   => $isAdminSect,
            'isDirecteur'   => $isDirecteur,
            'prenom_nom'    => (string)($_SESSION['prenom_nom'] ?? '')
        ]);
    }

    /** Ajout utilisateur */
    public function store(): void
    {
        $this->assertPost();
        $this->assertCanWrite(); // interdit DIRECTEUR

        $roleSession   = (string)($_SESSION['role'] ?? '');
        $creatorEtabId = (int)($_SESSION['etablissement_id'] ?? 0);
        $isAdminGlobal = in_array($roleSession, ['ADMIN','CNDT'], true);
        $isAdminSect   = ($roleSession === 'ADMIN_SECTORIEL');

        $prenom = trim((string)($_POST['prenom'] ?? ''));
        $nom    = trim((string)($_POST['nom'] ?? ''));
        $email  = trim((string)($_POST['email'] ?? ''));
        $role   = trim((string)($_POST['role'] ?? ''));
        $etabId = (int)($_POST['etablissement_id'] ?? 0);
        $actif  = (int)($_POST['actif'] ?? 1);

        // Rôles autorisés selon le créateur
        $allowedByCreator = $isAdminGlobal
            ? ['ADMIN_SECTORIEL','DIRECTEUR','MEDECIN_SUIVI','MEDECIN_PRELEVEMENT','MEDECIN_CONSENTEMENT','MEDECIN_RECEVEUR','MEDECIN_TRANSPORT']
            : ($isAdminSect
                ? ['DIRECTEUR','MEDECIN_SUIVI','MEDECIN_PRELEVEMENT','MEDECIN_CONSENTEMENT','MEDECIN_RECEVEUR','MEDECIN_TRANSPORT']
                : []);
        if (!in_array($role, $allowedByCreator, true)) {
            $this->flashBack('Rôle non autorisé pour votre profil.');
        }

        // Établissement requis pour rôles rattachés
        $needEtab = in_array($role, ['ADMIN_SECTORIEL','DIRECTEUR','MEDECIN_SUIVI','MEDECIN_PRELEVEMENT','MEDECIN_CONSENTEMENT','MEDECIN_RECEVEUR','MEDECIN_TRANSPORT'], true);
        if ($needEtab && $etabId <= 0) {
            $this->flashBack('Établissement obligatoire pour ce rôle.');
        }

        // Scope ADMIN_SECTORIEL
        if ($isAdminSect && $needEtab && $etabId !== $creatorEtabId) {
            $this->flashBack('Vous ne pouvez créer que dans votre établissement.');
        }

        // Charger l’établissement (clamp des u_peu_*)
        $etab = $needEtab ? $this->fetchEtab($isAdminGlobal ? null : $creatorEtabId, $etabId) : null;
        if ($needEtab && !$etab) {
            $this->flashBack('Établissement introuvable ou hors de votre périmètre.');
        }

        // Flags u_peu_* du formulaire
        $flags = [
            'u_peu_inscrire_donneur'  => (int)($_POST['u_peu_inscrire_donneur'] ?? 0),
            'u_peu_inscrire_receveur' => (int)($_POST['u_peu_inscrire_receveur'] ?? 0),
            'u_peu_prelever'          => (int)($_POST['u_peu_prelever'] ?? 0),
            'u_peu_transporter'       => (int)($_POST['u_peu_transporter'] ?? 0),
            'u_peu_suivi'             => (int)($_POST['u_peu_suivi'] ?? 0),
        ];
        $flags = $this->clampUserFlagsByEtab($flags, $etab);

        // Mot de passe
        $pass = (string)($_POST['password'] ?? '');
        if ($pass === '') {
            $pass = bin2hex(random_bytes(6));
        }
        $hash = password_hash($pass, PASSWORD_DEFAULT);

        if ($nom === '' || $prenom === '') {
            $this->flashBack('Nom/Prénom requis.');
        }

        $sql = "INSERT INTO utilisateurs
                (nom, prenom, email, mot_de_passe_hash, role, etablissement_id,
                 u_peu_inscrire_donneur, u_peu_inscrire_receveur, u_peu_prelever, u_peu_transporter, u_peu_suivi,
                 actif, created_at)
                VALUES
                (:nom,:prenom,:email,:hash,:role,:eid,
                 :d,:r,:p,:t,:s,
                 :actif, NOW())";
        $st = $this->pdo->prepare($sql);
        $ok = $st->execute([
            ':nom'    => $nom,
            ':prenom' => $prenom,
            ':email'  => $email !== '' ? $email : null,
            ':hash'   => $hash,
            ':role'   => $role,
            ':eid'    => $needEtab ? $etabId : null,
            ':d'      => $flags['u_peu_inscrire_donneur'],
            ':r'      => $flags['u_peu_inscrire_receveur'],
            ':p'      => $flags['u_peu_prelever'],
            ':t'      => $flags['u_peu_transporter'],
            ':s'      => $flags['u_peu_suivi'],
            ':actif'  => $actif ? 1 : 0
        ]);

        $_SESSION['flash'] = $ok ? "Utilisateur ajouté." : "Échec d’ajout.";
        header('Location: /admin'); exit;
    }

    /** Mise à jour utilisateur */
    public function update(): void
    {
        $this->assertPost();
        $this->assertCanWrite(); // interdit DIRECTEUR

        $roleSession   = (string)($_SESSION['role'] ?? '');
        $creatorEtabId = (int)($_SESSION['etablissement_id'] ?? 0);
        $isAdminGlobal = in_array($roleSession, ['ADMIN','CNDT'], true);
        $isAdminSect   = ($roleSession === 'ADMIN_SECTORIEL');

        $id     = (int)($_POST['id'] ?? 0);
        $prenom = trim((string)($_POST['prenom'] ?? ''));
        $nom    = trim((string)($_POST['nom'] ?? ''));
        $email  = trim((string)($_POST['email'] ?? ''));
        $role   = trim((string)($_POST['role'] ?? ''));
        $etabId = (int)($_POST['etablissement_id'] ?? 0);
        $actif  = (int)($_POST['actif'] ?? 1);

        if ($id <= 0) { $this->flashBack('ID invalide.'); }

        // Cible dans le scope
        $target = $this->fetchUserScoped($isAdminGlobal ? null : $creatorEtabId, $id);
        if (!$target) {
            $this->flashBack("Utilisateur introuvable ou hors de votre périmètre.");
        }

        // Rôles autorisés selon l’éditeur
        $allowedByEditor = $isAdminGlobal
            ? ['ADMIN_SECTORIEL','DIRECTEUR','MEDECIN_SUIVI','MEDECIN_PRELEVEMENT','MEDECIN_CONSENTEMENT','MEDECIN_RECEVEUR','MEDECIN_TRANSPORT']
            : ($isAdminSect
                ? ['DIRECTEUR','MEDECIN_SUIVI','MEDECIN_PRELEVEMENT','MEDECIN_CONSENTEMENT','MEDECIN_RECEVEUR','MEDECIN_TRANSPORT']
                : []);
        if (!in_array($role, $allowedByEditor, true)) {
            $this->flashBack('Rôle non autorisé pour votre profil.');
        }

        // Établissement requis pour rôles rattachés
        $needEtab = in_array($role, ['ADMIN_SECTORIEL','DIRECTEUR','MEDECIN_SUIVI','MEDECIN_PRELEVEMENT','MEDECIN_CONSENTEMENT','MEDECIN_RECEVEUR','MEDECIN_TRANSPORT'], true);
        if ($needEtab && $etabId <= 0) {
            $this->flashBack('Établissement obligatoire pour ce rôle.');
        }

        // Scope ADMIN_SECTORIEL sur nouvelle affectation
        if ($isAdminSect && $needEtab && $etabId !== $creatorEtabId) {
            $this->flashBack('Vous ne pouvez (ré)affecter qu’à votre établissement.');
        }

        // Charger l’établissement cible si nécessaire
        $etab = $needEtab ? $this->fetchEtab($isAdminGlobal ? null : $creatorEtabId, $etabId) : null;
        if ($needEtab && !$etab) {
            $this->flashBack('Établissement introuvable ou hors de votre périmètre.');
        }

        // Flags u_peu_* + clamp
        $flags = [
            'u_peu_inscrire_donneur'  => (int)($_POST['u_peu_inscrire_donneur'] ?? 0),
            'u_peu_inscrire_receveur' => (int)($_POST['u_peu_inscrire_receveur'] ?? 0),
            'u_peu_prelever'          => (int)($_POST['u_peu_prelever'] ?? 0),
            'u_peu_transporter'       => (int)($_POST['u_peu_transporter'] ?? 0),
            'u_peu_suivi'             => (int)($_POST['u_peu_suivi'] ?? 0),
        ];
        $flags = $this->clampUserFlagsByEtab($flags, $etab);

        if ($nom === '' || $prenom === '') { $this->flashBack("Nom/Prénom requis."); }

        $sql = "UPDATE utilisateurs
                SET nom=:nom, prenom=:prenom, email=:email, role=:role, etablissement_id=:eid,
                    u_peu_inscrire_donneur=:d, u_peu_inscrire_receveur=:r, u_peu_prelever=:p, u_peu_transporter=:t, u_peu_suivi=:s,
                    actif=:actif
                WHERE id=:id LIMIT 1";
        $st = $this->pdo->prepare($sql);
        $ok = $st->execute([
            ':nom'    => $nom,
            ':prenom' => $prenom,
            ':email'  => $email !== '' ? $email : null,
            ':role'   => $role,
            ':eid'    => $needEtab ? $etabId : null,
            ':d'      => $flags['u_peu_inscrire_donneur'],
            ':r'      => $flags['u_peu_inscrire_receveur'],
            ':p'      => $flags['u_peu_prelever'],
            ':t'      => $flags['u_peu_transporter'],
            ':s'      => $flags['u_peu_suivi'],
            ':actif'  => $actif ? 1 : 0,
            ':id'     => $id
        ]);

        // Mot de passe (optionnel)
        $newPass = (string)($_POST['password'] ?? '');
        if ($ok && $newPass !== '') {
            $hash = password_hash($newPass, PASSWORD_DEFAULT);
            $this->pdo->prepare("UPDATE utilisateurs SET mot_de_passe_hash=:h WHERE id=:id LIMIT 1")
                      ->execute([':h'=>$hash, ':id'=>$id]);
        }

        $_SESSION['flash'] = $ok ? "Utilisateur mis à jour." : "Échec de mise à jour.";
        header('Location: /admin'); exit;
    }

    /** Activer/Désactiver un compte */
    public function toggleActive(): void
    {
        $this->assertPost();
        $this->assertCanWrite(); // interdit DIRECTEUR

        $roleSession   = (string)($_SESSION['role'] ?? '');
        $editorEtabId  = (int)($_SESSION['etablissement_id'] ?? 0);
        $isAdminGlobal = in_array($roleSession, ['ADMIN','CNDT'], true);
        $isAdminSect   = ($roleSession === 'ADMIN_SECTORIEL');

        $id    = (int)($_POST['id'] ?? 0);
        $actif = (int)($_POST['actif'] ?? 0);
        if ($id <= 0) { $this->flashBack('ID invalide.'); }

        // Vérifier scope si ADMIN_SECTORIEL
        if ($isAdminSect) {
            $target = $this->fetchUserScoped($editorEtabId, $id);
            if (!$target) $this->flashBack("Utilisateur hors de votre périmètre.");
        }

        $ok = $this->pdo->prepare("UPDATE utilisateurs SET actif=:a WHERE id=:id LIMIT 1")
                        ->execute([':a' => $actif ? 1 : 0, ':id' => $id]);

        $_SESSION['flash'] = $ok ? "Statut mis à jour." : "Échec de mise à jour.";
        header('Location: /admin'); exit;
    }

    /** Suppression */
    public function destroy(): void
    {
        $this->assertPost();
        // Suppression réservée à ADMIN/CNDT (global)
        $roleSession = (string)($_SESSION['role'] ?? '');
        if (!in_array($roleSession, ['ADMIN','CNDT'], true)) {
            http_response_code(403); exit('Suppression interdite.');
        }

        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) { $this->flashBack('ID invalide.'); }

        // Interdire la suppression de soi-même
        if ($id === (int)($_SESSION['id'] ?? 0)) {
            $this->flashBack("Vous ne pouvez pas vous supprimer.");
        }

        $ok = $this->pdo->prepare("DELETE FROM utilisateurs WHERE id=:id LIMIT 1")
                        ->execute([':id' => $id]);

        $_SESSION['flash'] = $ok ? "Utilisateur supprimé." : "Échec de suppression.";
        header('Location: /admin'); exit;
    }

    /* ------------------ Helpers ------------------ */

    private function assertPost(): void
    {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            exit('Méthode non autorisée');
        }
        if (empty($_SESSION['logged_in'])) {
            header('Location: /login'); exit;
        }
    }

    /** Interdit les écritures au DIRECTEUR */
    private function assertCanWrite(): void
    {
        $role = (string)($_SESSION['role'] ?? '');
        if ($role === 'DIRECTEUR') {
            http_response_code(403);
            exit('Action interdite pour votre rôle.');
        }
    }

    /** Récupère un établissement, avec contrôle de scope si $scopeEtabId est non-null */
    private function fetchEtab(?int $scopeEtabId, int $etabId): ?array
    {
        if ($etabId <= 0) return null;
        if ($scopeEtabId === null) {
            $st = $this->pdo->prepare("SELECT * FROM etablissements WHERE id=:id");
            $st->execute([':id'=>$etabId]);
        } else {
            $st = $this->pdo->prepare("SELECT * FROM etablissements WHERE id=:id AND id=:scope");
            $st->execute([':id'=>$etabId, ':scope'=>$scopeEtabId]);
        }
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Récupère un utilisateur dans le scope (si $scopeEtabId numérique) */
    private function fetchUserScoped(null|int $scopeEtabId, int $userId): ?array
    {
        if ($scopeEtabId === null) {
            $st = $this->pdo->prepare("SELECT * FROM utilisateurs WHERE id=:id");
            $st->execute([':id'=>$userId]);
        } else {
            $st = $this->pdo->prepare("SELECT * FROM utilisateurs WHERE id=:id AND etablissement_id=:scope");
            $st->execute([':id'=>$userId, ':scope'=>$scopeEtabId]);
        }
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Clamp des privilèges u_peu_* par l’établissement (intersection),
     * ou tout à 0 si établissement nul/non trouvé.
     * @param array{u_peu_inscrire_donneur:int,u_peu_inscrire_receveur:int,u_peu_prelever:int,u_peu_transporter:int,u_peu_suivi:int} $flags
     * @param array|null $etab
     * @return array<string,int>
     */
    private function clampUserFlagsByEtab(array $flags, ?array $etab): array
    {
        if (!$etab) {
            return [
                'u_peu_inscrire_donneur'  => 0,
                'u_peu_inscrire_receveur' => 0,
                'u_peu_prelever'          => 0,
                'u_peu_transporter'       => 0,
                'u_peu_suivi'             => 0,
            ];
        }
        $flags['u_peu_inscrire_donneur']  = ($flags['u_peu_inscrire_donneur']  && (int)$etab['peu_inscrire_donneur']  === 1) ? 1 : 0;
        $flags['u_peu_inscrire_receveur'] = ($flags['u_peu_inscrire_receveur'] && (int)$etab['peu_inscrire_receveur'] === 1) ? 1 : 0;
        $flags['u_peu_prelever']          = ($flags['u_peu_prelever']          && (int)$etab['peu_prelever']          === 1) ? 1 : 0;
        $flags['u_peu_transporter']       = ($flags['u_peu_transporter']       && (int)$etab['peu_transporter']       === 1) ? 1 : 0;
        $flags['u_peu_suivi']             = ($flags['u_peu_suivi']             && (int)$etab['peu_suivi']             === 1) ? 1 : 0;
        return $flags;
    }

    /**
     * Inclusion *une seule fois* de la vue avec variables.
     * Chemins testés : app/Views/{view}.php puis app/views/{view}.php
     */
    private function view(string $path, array $vars = []): void
    {
        $appDir = dirname(__DIR__);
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
            echo '<pre style="white-space:pre-wrap;color:#b91c1c;background:#fee2e2;padding:12px;border-radius:8px">'.
                 htmlspecialchars("Vue introuvable: {$path}\nTesté:\n- " . implode("\n- ", $candidates), ENT_QUOTES, 'UTF-8') .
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
}

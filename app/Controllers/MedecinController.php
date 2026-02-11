<?php 
declare(strict_types=1);

namespace App\Controllers;

use App\Support\BaseController;
use PDO;

final class MedecinController extends BaseController
{
    public function __construct(private PDO $pdo)
    {
        $this->bootSession();
        $this->guardAuthAndRole();
        $this->ensureCsrf();
    }

    /* ======================= BOOT / GUARDS ======================= */

    private function bootSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    private function guardAuthAndRole(): void
    {
        if (empty($_SESSION['logged_in'])) {
            $this->redirect('/login');
        }

        $role = (string)($_SESSION['role'] ?? '');
        if ($role === '' || !str_starts_with($role, 'MEDECIN')) {
            http_response_code(403);
            exit('Accès réservé Médecin');
        }

        if (empty($_SESSION['etablissement_id'])) {
            http_response_code(403);
            exit('Établissement non défini');
        }
    }

    private function ensureCsrf(): void
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
        }
    }

    /* ======================= DASHBOARD ======================= */

    public function index(): void
    {
        $uid = (int)($_SESSION['user_id'] ?? 0);
        $eid = (int)($_SESSION['etablissement_id'] ?? 0);

        if ($uid <= 0 || $eid <= 0) {
            http_response_code(403);
            exit('Session invalide');
        }

        $prenom_nom = trim((string)($_SESSION['prenom_nom'] ?? ''));

        $etab = $this->fetchEtab($eid);
        $user = $this->fetchUser($uid);
        [$canDonneur, $canReceveur, $canPrelever, $canSuivi] = $this->computeCapabilities($etab, $user);

        $qDon = trim((string)($_GET['q_donneurs'] ?? ''));
        $pDon = max(1, (int)($_GET['page_donneurs'] ?? 1));

        $qRec = trim((string)($_GET['q_receveurs'] ?? ''));
        $pRec = max(1, (int)($_GET['page_receveurs'] ?? 1));

        $perDon = (int)($_GET['per_donneurs'] ?? 20);
        $perRec = (int)($_GET['per_receveurs'] ?? 20);
        
        if (!in_array($perDon, [10, 20, 50, 100], true)) $perDon = 20;
        if (!in_array($perRec, [10, 20, 50, 100], true)) $perRec = 20;

        $kpis = [
            'donneurs' => ($canDonneur || $canPrelever)
                ? $this->countBy(
                    "SELECT COUNT(*) FROM donneurs WHERE etablissement_id=:eid AND archived_at IS NULL",
                    [':eid' => $eid]
                )
                : 0,

            'prelevements' => ($canDonneur || $canPrelever)
                ? $this->countBy(
                    "SELECT COUNT(*)
                     FROM prelevements p
                     JOIN donneurs d ON d.id=p.donneur_id
                     WHERE d.etablissement_id=:eid AND d.archived_at IS NULL",
                    [':eid' => $eid]
                )
                : 0,

            'greffons' => ($canDonneur || $canPrelever)
                ? $this->countBy(
                    "SELECT COUNT(*)
                     FROM greffons_cornees g
                     JOIN prelevements p ON p.id=g.prelevement_id
                     JOIN donneurs d ON d.id=p.donneur_id
                     WHERE d.etablissement_id=:eid
                       AND d.archived_at IS NULL
                       AND g.archive_le IS NULL",
                    [':eid' => $eid]
                )
                : 0,
        ];

        $donneurs = [];
        if ($canDonneur || $canPrelever) {
            $donneurs = $this->fetchDonneursLatest($eid);
        }

        $receveurs = [];
        if ($canReceveur) {
            $receveurs = $this->fetchReceveursLatest($eid);
        }

        $suivis = [];
        if ($canSuivi) {
            $suivis = $this->fetchSuivisLatest($eid);
        }

        $servicesParams = $this->fetchServiceParams($eid);
        $alertes = $this->fetchAlertesVisibles($eid, $uid, $canPrelever);

        $listeDonneurs  = ['rows' => [], 'total' => 0, 'page' => $pDon, 'per' => $perDon, 'q' => $qDon];
        $listeReceveurs = ['rows' => [], 'total' => 0, 'page' => $pRec, 'per' => $perRec, 'q' => $qRec];

        if ($canDonneur || $canPrelever) {
            $listeDonneurs = $this->paginateDonneurs($eid, $qDon, $pDon, $perDon);
        }
        if ($canReceveur) {
            $listeReceveurs = $this->paginateReceveurs($eid, $qRec, $pRec, $perRec);
        }

        $this->view('medecin/dashboard', [
            'prenom_nom'     => $prenom_nom,
            'etab'           => $etab,
            'kpis'           => $kpis,
            'donneurs'       => $donneurs,
            'receveurs'      => $receveurs,
            'suivis'         => $suivis,
            'alertes'        => $alertes,
            'servicesParams' => $servicesParams,
            'listeDonneurs'  => $listeDonneurs,
            'listeReceveurs' => $listeReceveurs,
            'canDonneur'     => $canDonneur,
            'canReceveur'    => $canReceveur,
            'canPrelever'    => $canPrelever,
            'canSuivi'       => $canSuivi,
            'csrf'           => (string)$_SESSION['csrf'],
        ]);
    }

    /* ===================== METHODES GET POUR LES MODALES ===================== */

    public function showDonneur(): void
    {
        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $id = (int)($_GET['id'] ?? 0);
        
        if ($id <= 0) {
            echo json_encode(['error' => 'ID invalide']);
            return;
        }

        $donneur = $this->fetchDonneurById($id, $eid);
        
        if (!$donneur) {
            echo json_encode(['error' => 'Donneur non trouvé']);
            return;
        }

        // Récupérer les greffons associés
        $greffons = $this->fetchDonneurGreffons($id);
        $donneur['greffons'] = $greffons;

        // Récupérer la sélection
        $selection = $this->fetchDonneurSelection($id);
        $donneur['selection'] = $selection;

        echo json_encode($donneur);
    }

    public function showReceveur(): void
    {
        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $id = (int)($_GET['id'] ?? 0);
        
        if ($id <= 0) {
            echo json_encode(['error' => 'ID invalide']);
            return;
        }

        $receveur = $this->fetchReceveurById($id, $eid);
        
        if (!$receveur) {
            echo json_encode(['error' => 'Receveur non trouvé']);
            return;
        }

        echo json_encode($receveur);
    }

    public function showAlertePrelevement(): void
    {
        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $uid = (int)($_SESSION['user_id'] ?? 0);
        $id = (int)($_GET['id'] ?? 0);
        
        if ($id <= 0) {
            echo json_encode(['error' => 'ID invalide']);
            return;
        }

        $alerte = $this->fetchAlerteById($id, $eid, $uid);
        
        if (!$alerte) {
            echo json_encode(['error' => 'Alerte non trouvée']);
            return;
        }

        echo json_encode($alerte);
    }

    public function editAlertePrelevement(): void
    {
        $this->showAlertePrelevement(); // Même fonction pour l'instant
    }

    public function archiveAlertePrelevementGet(): void
    {
        echo json_encode(['error' => 'Utilisez la méthode POST']);
    }

    /* ===================== ACTIONS MÉTIER (POST) ===================== */

    /**
     * DONNEUR (FORMULAIRE MULTI-ETAPES DU DASHBOARD)
     */
    public function createDonneur(): void
    {
        $this->assertPost();
        $this->assertCsrf($_POST['csrf'] ?? null);

        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $uid = (int)($_SESSION['user_id'] ?? 0);
        $this->guardSessionIds($eid, $uid);

        $etab = $this->fetchEtab($eid);
        $user = $this->fetchUser($uid);
        [$canDonneur] = $this->computeCapabilities($etab, $user);

        if (!$canDonneur) {
            $this->flash('Autorisation refusée (donneur).', 'error');
            $this->redirect('/medecin');
        }

        // Récupération des données du formulaire (champs du dashboard)
        $identite = trim((string)($_POST['identite'] ?? ''));
        $donneur_nom = trim((string)($_POST['donneur_nom'] ?? ''));
        $donneur_prenom = trim((string)($_POST['donneur_prenom'] ?? ''));
        $donneur_date_naissance = trim((string)($_POST['donneur_date_naissance'] ?? ''));
        $donneur_sexe = trim((string)($_POST['donneur_sexe'] ?? ''));
        $cni = trim((string)($_POST['cni'] ?? ''));
        $numero_dossier = trim((string)($_POST['numero_dossier'] ?? ''));
        $code_greffon = trim((string)($_POST['code_greffon'] ?? ''));
        $hospitalisation = trim((string)($_POST['hospitalisation'] ?? 'oui'));
        $consentement = trim((string)($_POST['consentement'] ?? 'Don'));
        
        // Champs d'hospitalisation (étape 2)
        $hosp_service = trim((string)($_POST['hosp_service'] ?? ''));
        $hosp_date_entree = trim((string)($_POST['hosp_date_entree'] ?? ''));
        $hosp_date_sortie = trim((string)($_POST['hosp_date_sortie'] ?? ''));
        $hosp_motif = trim((string)($_POST['hosp_motif'] ?? ''));
        $chef_service = trim((string)($_POST['chef_service'] ?? ''));
        $hosp_tel_service = trim((string)($_POST['hosp_tel_service'] ?? ''));
        
        // Champs de décès (étape 3)
        $date_deces = trim((string)($_POST['date_deces'] ?? ''));
        $heure_deces = trim((string)($_POST['heure_deces'] ?? ''));
        $lieu_deces = trim((string)($_POST['lieu_deces'] ?? ''));
        $cause_deces = trim((string)($_POST['cause_deces'] ?? ''));
        
        // Champs de circonstances (étape 4)
        $circonstances = trim((string)($_POST['circonstances'] ?? ''));
        $fievre = trim((string)($_POST['fievre'] ?? 'non'));
        $infection = trim((string)($_POST['infection'] ?? 'non'));
        $infection_details = trim((string)($_POST['infection_details'] ?? ''));
        
        // Documents (étape 5)
        $documents_notes = trim((string)($_POST['documents_notes'] ?? ''));
        
        // Antécédents (étape 6)
        $antecedents = trim((string)($_POST['antecedents'] ?? ''));
        $traitements = trim((string)($_POST['traitements'] ?? ''));
        $transfusion = trim((string)($_POST['transfusion'] ?? 'non'));
        $risque_infectieux = trim((string)($_POST['risque_infectieux'] ?? 'non'));
        
        // Tableau de sélection (étape 7)
        $selection_json = trim((string)($_POST['selection_json'] ?? '[]'));
        $selection_data = json_decode($selection_json, true);
        
        // Responsable (étape 8)
        $responsable_nom = trim((string)($_POST['responsable_nom'] ?? ''));
        $responsable_fonction = trim((string)($_POST['responsable_fonction'] ?? ''));
        $responsable_tel = trim((string)($_POST['responsable_tel'] ?? ''));
        
        // Greffons (checkbox)
        $greffons = $_POST['greffons'] ?? [];
        
        // Validation
        if ($identite === '') {
            $this->flash('L\'identité est obligatoire.', 'error');
            $this->redirect('/medecin');
        }
        
        if ($donneur_nom === '' || $donneur_prenom === '') {
            $this->flash('Le nom et prénom sont obligatoires.', 'error');
            $this->redirect('/medecin');
        }
        
        if ($cni === '') {
            $this->flash('Le numéro CNI est obligatoire.', 'error');
            $this->redirect('/medecin');
        }
        
        // Vérifier si le donneur existe déjà
        $exists = $this->existsBy(
            "SELECT 1 FROM donneurs WHERE identite=:identite AND etablissement_id=:eid AND archived_at IS NULL",
            [':identite' => $identite, ':eid' => $eid]
        );
        
        if ($exists) {
            $this->flash('Un donneur avec cette identité existe déjà.', 'error');
            $this->redirect('/medecin');
        }

        // Générer le numéro d'enregistrement
        $codeHopital = $etab['code_hopital'] ?? 'HOP';
        $date = date('Ymd');
        $cni_suffix = substr(preg_replace('/[^0-9]/', '', $cni), -4);
        $numero_enregistrement = $codeHopital . '-' . $date . '-' . $cni_suffix;

        // Déterminer si donneur non concluant
        $selection_has_yes = 0;
        if (is_array($selection_data)) {
            foreach ($selection_data as $item) {
                if (isset($item['answer']) && strtoupper($item['answer']) === 'OUI' && 
                    isset($item['absolute']) && $item['absolute'] == 1) {
                    $selection_has_yes = 1;
                    break;
                }
            }
        }
        
        $statut_donneur = $selection_has_yes ? 'NON_CONCLUANT' : 'ACTIF';

        try {
            $this->pdo->beginTransaction();

            // Insérer le donneur
            $sqlDonneur = "
                INSERT INTO donneurs (
                    identite, donneur_nom, donneur_prenom, donneur_date_naissance, 
                    donneur_sexe, cni, numero_enregistrement, numero_dossier, code_greffon,
                    hospitalisation, hosp_service, date_heure_deces, cause_deces_precision,
                    circonstance_deces, histoire_maladie_actuelle, antecedents_med_chir,
                    responsable_nom, responsable_fonction, medecin_traitant_tel,
                    selection_has_yes, statut_donneur, etablissement_id, cree_le, statut,
                    hosp_date_entree, hosp_date_sortie, hosp_motif, chef_service, hosp_tel_service,
                    lieu_cause_externe, infection_details, documents_notes
                ) VALUES (
                    :identite, :donneur_nom, :donneur_prenom, :donneur_date_naissance,
                    :donneur_sexe, :cni, :numero_enregistrement, :numero_dossier, :code_greffon,
                    :hospitalisation, :hosp_service, :date_heure_deces, :cause_deces,
                    :circonstances, :antecedents, :traitements,
                    :responsable_nom, :responsable_fonction, :responsable_tel,
                    :selection_has_yes, :statut_donneur, :etablissement_id, NOW(), 'ACTIF',
                    :hosp_date_entree, :hosp_date_sortie, :hosp_motif, :chef_service, :hosp_tel_service,
                    :lieu_deces, :infection_details, :documents_notes
                )
            ";
            
            $stmt = $this->pdo->prepare($sqlDonneur);
            $stmt->execute([
                ':identite' => $identite,
                ':donneur_nom' => $donneur_nom,
                ':donneur_prenom' => $donneur_prenom,
                ':donneur_date_naissance' => $donneur_date_naissance ?: null,
                ':donneur_sexe' => $donneur_sexe ?: null,
                ':cni' => $cni,
                ':numero_enregistrement' => $numero_enregistrement,
                ':numero_dossier' => $numero_dossier ?: null,
                ':code_greffon' => $code_greffon ?: null,
                ':hospitalisation' => $hospitalisation,
                ':hosp_service' => $hosp_service ?: null,
                ':date_heure_deces' => ($date_deces && $heure_deces) ? ($date_deces . ' ' . $heure_deces . ':00') : null,
                ':cause_deces' => $cause_deces ?: null,
                ':circonstances' => $circonstances ?: null,
                ':antecedents' => $antecedents ?: null,
                ':traitements' => $traitements ?: null,
                ':responsable_nom' => $responsable_nom ?: null,
                ':responsable_fonction' => $responsable_fonction ?: null,
                ':responsable_tel' => $responsable_tel ?: null,
                ':selection_has_yes' => $selection_has_yes,
                ':statut_donneur' => $statut_donneur,
                ':etablissement_id' => $eid,
                ':hosp_date_entree' => $hosp_date_entree ?: null,
                ':hosp_date_sortie' => $hosp_date_sortie ?: null,
                ':hosp_motif' => $hosp_motif ?: null,
                ':chef_service' => $chef_service ?: null,
                ':hosp_tel_service' => $hosp_tel_service ?: null,
                ':lieu_deces' => $lieu_deces ?: null,
                ':infection_details' => $infection_details ?: null,
                ':documents_notes' => $documents_notes ?: null
            ]);
            
            $donneur_id = (int)$this->pdo->lastInsertId();

            // Insérer dans decisions_consentement
            $choix_exprime = ($consentement === 'Don') ? 'Don' : 'Refus';
            $sqlConsentement = "
                INSERT INTO decisions_consentement (
                    nom, prenom, identite, choix_exprime, date_inscription,
                    choix_revisables, signature_directeur, transmission_cndt,
                    etablissement_id, cree_le
                ) VALUES (
                    :nom, :prenom, :identite, :choix_exprime, CURDATE(),
                    1, 0, 0, :etablissement_id, NOW()
                )
            ";
            
            $stmt = $this->pdo->prepare($sqlConsentement);
            $stmt->execute([
                ':nom' => $donneur_nom,
                ':prenom' => $donneur_prenom,
                ':identite' => $identite,
                ':choix_exprime' => $choix_exprime,
                ':etablissement_id' => $eid
            ]);

            // Insérer les greffons sélectionnés
            if (!empty($greffons) && is_array($greffons)) {
                $sqlGreffon = "INSERT INTO donneur_greffons (donneur_id, greffon, cree_le) VALUES (:donneur_id, :greffon, NOW())";
                $stmt = $this->pdo->prepare($sqlGreffon);
                
                $allowedGreffons = ['CORNEE', 'REIN', 'FOIE', 'COEUR', 'POUMON', 'PANCREAS'];
                foreach ($greffons as $greffon) {
                    if (in_array($greffon, $allowedGreffons)) {
                        $stmt->execute([':donneur_id' => $donneur_id, ':greffon' => $greffon]);
                    }
                }
            }

            // Insérer les données de sélection
            if (is_array($selection_data) && !empty($selection_data)) {
                $sqlSelection = "
                    INSERT INTO donneur_selection_cornees (donneur_id, question_key, answer, info, cree_le)
                    VALUES (:donneur_id, :question_key, :answer, :info, NOW())
                ";
                $stmt = $this->pdo->prepare($sqlSelection);
                
                foreach ($selection_data as $item) {
                    if (isset($item['key']) && isset($item['answer'])) {
                        $stmt->execute([
                            ':donneur_id' => $donneur_id,
                            ':question_key' => $item['key'],
                            ':answer' => $item['answer'],
                            ':info' => $item['comment'] ?? null
                        ]);
                    }
                }
            }

            $this->pdo->commit();
            
            $message = "Donneur créé avec succès. Numéro d'enregistrement: $numero_enregistrement";
            if ($selection_has_yes) {
                $message .= " (Donneur non concluant)";
            }
            
            $this->flash($message);
            
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->flash("Erreur lors de la création du donneur: " . $e->getMessage(), 'error');
        }

        $this->redirect('/medecin');
    }

    /**
     * PRELEVEMENT (modal)
     */
    public function createPrelevement(): void
    {
        $this->assertPost();
        $this->assertCsrf($_POST['csrf'] ?? null);

        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $uid = (int)($_SESSION['user_id'] ?? 0);
        $this->guardSessionIds($eid, $uid);

        $etab = $this->fetchEtab($eid);
        $user = $this->fetchUser($uid);
        [, , $canPrelever] = $this->computeCapabilities($etab, $user);

        if (!$canPrelever) {
            $this->flash('Autorisation refusée (prélèvement).', 'error');
            $this->redirect('/medecin');
        }

        $donneur_id = (int)($_POST['donneur_id'] ?? 0);
        $date_prelevement = trim((string)($_POST['date_prelevement'] ?? ''));
        $heure_prelevement = trim((string)($_POST['heure_prelevement'] ?? ''));
        $observations = trim((string)($_POST['observations'] ?? ''));
        $statut = trim((string)($_POST['statut'] ?? 'ENREGISTRE'));

        // Validation
        if ($donneur_id <= 0) {
            $this->flash('Donneur invalide.', 'error');
            $this->redirect('/medecin');
        }

        if ($date_prelevement === '') {
            $this->flash('La date de prélèvement est obligatoire.', 'error');
            $this->redirect('/medecin');
        }

        // Vérifier que le donneur appartient à l'établissement
        $donneur = $this->existsBy(
            "SELECT 1 FROM donneurs WHERE id=:id AND etablissement_id=:eid AND archived_at IS NULL",
            [':id' => $donneur_id, ':eid' => $eid]
        );

        if (!$donneur) {
            $this->flash('Donneur introuvable ou non autorisé.', 'error');
            $this->redirect('/medecin');
        }

        // Vérifier que le donneur n'est pas non concluant
        $nonConcluant = $this->existsBy(
            "SELECT 1 FROM donneurs WHERE id=:id AND selection_has_yes=1",
            [':id' => $donneur_id]
        );

        if ($nonConcluant) {
            $this->flash('Prélèvement impossible : donneur non concluant.', 'error');
            $this->redirect('/medecin');
        }

        try {
            $this->pdo->beginTransaction();

            // Récupérer la date de décès du donneur
            $stmt = $this->pdo->prepare("SELECT date_heure_deces FROM donneurs WHERE id=:id");
            $stmt->execute([':id' => $donneur_id]);
            $date_heure_deces = $stmt->fetchColumn();
            
            if (!$date_heure_deces) {
                $date_heure_deces = $date_prelevement . ($heure_prelevement ? ' ' . $heure_prelevement . ':00' : ' 00:00:00');
            }

            // Insérer le prélèvement
            $sqlPrelevement = "
                INSERT INTO prelevements (
                    donneur_id, date_prelevement, type_prelevement, observations,
                    date_heure_deces_constate, absence_contre_indication, procedure_prel_action,
                    etiquetage_code, transmission_logistique, cree_le
                ) VALUES (
                    :donneur_id, :date_prelevement, 'CORNEE', :observations,
                    :date_heure_deces_constate, 1, 1,
                    NULL, 0, NOW()
                )
            ";
            
            $dateTimePrelevement = $date_prelevement . ($heure_prelevement ? ' ' . $heure_prelevement . ':00' : ' 00:00:00');
            
            $stmt = $this->pdo->prepare($sqlPrelevement);
            $stmt->execute([
                ':donneur_id' => $donneur_id,
                ':date_prelevement' => $dateTimePrelevement,
                ':observations' => $observations ?: null,
                ':date_heure_deces_constate' => $date_heure_deces
            ]);
            
            $prelevement_id = (int)$this->pdo->lastInsertId();

            // Créer automatiquement un greffon cornéen
            $sqlGreffon = "
                INSERT INTO greffons_cornees (prelevement_id, statut, cree_le)
                VALUES (:prelevement_id, :statut, NOW())
            ";
            
            $stmt = $this->pdo->prepare($sqlGreffon);
            $stmt->execute([
                ':prelevement_id' => $prelevement_id,
                ':statut' => ($statut === 'ENREGISTRE') ? 'EN_EVALUATION' : 'EN_EVALUATION'
            ]);

            $this->pdo->commit();
            $this->flash('Prélèvement enregistré avec succès.');
            
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->flash("Erreur lors de l'enregistrement du prélèvement: " . $e->getMessage(), 'error');
        }

        $this->redirect('/medecin');
    }

    /**
     * RECEVEUR (modal)
     */
    public function createReceveur(): void
    {
        $this->assertPost();
        $this->assertCsrf($_POST['csrf'] ?? null);

        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $uid = (int)($_SESSION['user_id'] ?? 0);
        $this->guardSessionIds($eid, $uid);

        $etab = $this->fetchEtab($eid);
        $user = $this->fetchUser($uid);
        [, $canReceveur] = $this->computeCapabilities($etab, $user);

        if (!$canReceveur) {
            $this->flash('Autorisation refusée (receveur).', 'error');
            $this->redirect('/medecin');
        }

        $nom = trim((string)($_POST['nom'] ?? ''));
        $prenom = trim((string)($_POST['prenom'] ?? ''));
        $identite = trim((string)($_POST['identite'] ?? ''));
        $age = (int)($_POST['age'] ?? 0);
        $type_pathologie = trim((string)($_POST['type_pathologie'] ?? ''));
        $acuite_visuelle = trim((string)($_POST['acuite_visuelle'] ?? ''));
        $notes = trim((string)($_POST['notes'] ?? ''));
        $statut = trim((string)($_POST['statut'] ?? 'EN_ATTENTE'));

        // Validation
        if ($nom === '' || $prenom === '' || $identite === '') {
            $this->flash('Le nom, prénom et identité sont obligatoires.', 'error');
            $this->redirect('/medecin');
        }

        if ($age <= 0) {
            $this->flash('L\'âge doit être supérieur à 0.', 'error');
            $this->redirect('/medecin');
        }

        try {
            $this->pdo->beginTransaction();

            // Insérer le patient
            $sqlPatient = "
                INSERT INTO patients (nom, prenom, identite, etablissement_id, cree_le)
                VALUES (:nom, :prenom, :identite, :etablissement_id, NOW())
            ";
            
            $stmt = $this->pdo->prepare($sqlPatient);
            $stmt->execute([
                ':nom' => $nom,
                ':prenom' => $prenom,
                ':identite' => $identite,
                ':etablissement_id' => $eid
            ]);
            
            $patient_id = (int)$this->pdo->lastInsertId();

            // Calculer le score
            $score = $this->calculateScore($age, $type_pathologie, $acuite_visuelle);

            // Insérer l'inscription en attente
            $sqlInscription = "
                INSERT INTO inscriptions_attente (
                    patient_id, age, type_pathologie, acuite_visuelle, notes,
                    bilateralite, monophthalmie, date_inscription, score_total,
                    statut, cree_le
                ) VALUES (
                    :patient_id, :age, :type_pathologie, :acuite_visuelle, :notes,
                    0, 0, CURDATE(), :score_total,
                    :statut, NOW()
                )
            ";
            
            $stmt = $this->pdo->prepare($sqlInscription);
            $stmt->execute([
                ':patient_id' => $patient_id,
                ':age' => $age,
                ':type_pathologie' => $type_pathologie ?: 'Non spécifiée',
                ':acuite_visuelle' => $acuite_visuelle ?: 'Non spécifiée',
                ':notes' => $notes ?: null,
                ':score_total' => $score,
                ':statut' => $statut
            ]);
            
            $inscription_id = (int)$this->pdo->lastInsertId();

            // Insérer le détail du score
            $sqlScore = "
                INSERT INTO scores_detail (
                    inscription_id, points_age, points_pathologie, points_acuite,
                    points_bilateralite, points_monophthalmie, points_anciennete, score_total
                ) VALUES (
                    :inscription_id, :points_age, :points_pathologie, :points_acuite,
                    0, 0, 0, :score_total
                )
            ";
            
            $points_age = $this->getAgePoints($age);
            $points_pathologie = 2; // Valeur par défaut
            $points_acuite = 2; // Valeur par défaut
            
            $stmt = $this->pdo->prepare($sqlScore);
            $stmt->execute([
                ':inscription_id' => $inscription_id,
                ':points_age' => $points_age,
                ':points_pathologie' => $points_pathologie,
                ':points_acuite' => $points_acuite,
                ':score_total' => $score
            ]);

            $this->pdo->commit();
            $this->flash('Receveur créé avec succès.');
            
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->flash("Erreur lors de la création du receveur: " . $e->getMessage(), 'error');
        }

        $this->redirect('/medecin');
    }

    /**
     * SUIVI (modal)
     */
    public function createSuivi(): void
    {
        $this->assertPost();
        $this->assertCsrf($_POST['csrf'] ?? null);

        $uid = (int)($_SESSION['user_id'] ?? 0);
        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $this->guardSessionIds($eid, $uid);

        $etab = $this->fetchEtab($eid);
        $user = $this->fetchUser($uid);
        [, , , $canSuivi] = $this->computeCapabilities($etab, $user);

        if (!$canSuivi) {
            $this->flash('Autorisation refusée (suivi).', 'error');
            $this->redirect('/medecin');
        }

        $attribution_id = (int)($_POST['attribution_id'] ?? 0);
        $statut_greffe = trim((string)($_POST['statut_greffe'] ?? ''));
        $date_suivi = trim((string)($_POST['date_suivi'] ?? ''));
        $resultats_cliniques = trim((string)($_POST['resultats_cliniques'] ?? ''));

        // Validation
        if ($attribution_id <= 0) {
            $this->flash('ID attribution invalide.', 'error');
            $this->redirect('/medecin');
        }

        if ($date_suivi === '') {
            $this->flash('La date de suivi est obligatoire.', 'error');
            $this->redirect('/medecin');
        }

        try {
            // Insérer le suivi
            $sqlSuivi = "
                INSERT INTO suivi_post_greffe (
                    attribution_id, medecin_id, statut_greffe, resultats_cliniques,
                    date_suivi, cree_le
                ) VALUES (
                    :attribution_id, :medecin_id, :statut_greffe, :resultats_cliniques,
                    :date_suivi, NOW()
                )
            ";
            
            $stmt = $this->pdo->prepare($sqlSuivi);
            $stmt->execute([
                ':attribution_id' => $attribution_id,
                ':medecin_id' => $uid,
                ':statut_greffe' => $statut_greffe ?: 'En cours',
                ':resultats_cliniques' => $resultats_cliniques ?: null,
                ':date_suivi' => $date_suivi . ' 00:00:00'
            ]);

            $this->flash('Suivi enregistré avec succès.');
            
        } catch (\Throwable $e) {
            $this->flash("Erreur lors de l'enregistrement du suivi: " . $e->getMessage(), 'error');
        }

        $this->redirect('/medecin');
    }

    /**
     * ALERTE PRELEVEMENT (modal) - CORRECTION du nom de méthode
     */
    public function createAlertePrelevement(): void
    {
        $this->assertPost();
        $this->assertCsrf($_POST['csrf'] ?? null);

        $uid = (int)($_SESSION['user_id'] ?? 0);
        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $this->guardSessionIds($eid, $uid);

        $date_signalisation = trim((string)($_POST['date_signalisation'] ?? ''));
        $designation_site = trim((string)($_POST['designation_site'] ?? ''));
        $service = trim((string)($_POST['service'] ?? ''));
        $chef_service = trim((string)($_POST['chef_service'] ?? ''));
        $defunt_prenom = trim((string)($_POST['defunt_prenom'] ?? ''));
        $defunt_nom = trim((string)($_POST['defunt_nom'] ?? ''));
        $observations = trim((string)($_POST['observations'] ?? ''));

        // Validation
        if ($date_signalisation === '' || $designation_site === '' || $service === '' || 
            $defunt_prenom === '' || $defunt_nom === '') {
            $this->flash('Tous les champs obligatoires doivent être remplis.', 'error');
            $this->redirect('/medecin');
        }

        try {
            // Insérer l'alerte
            $sqlAlerte = "
                INSERT INTO alertes_prelevement (
                    etablissement_id, cree_par_medecin_id, date_signalisation,
                    designation_site, service, chef_service,
                    defunt_nom, defunt_prenom,
                    observations, statut, cree_le
                ) VALUES (
                    :etablissement_id, :cree_par_medecin_id, :date_signalisation,
                    :designation_site, :service, :chef_service,
                    :defunt_nom, :defunt_prenom,
                    :observations, 'ACTIF', NOW()
                )
            ";
            
            $stmt = $this->pdo->prepare($sqlAlerte);
            $stmt->execute([
                ':etablissement_id' => $eid,
                ':cree_par_medecin_id' => $uid,
                ':date_signalisation' => $date_signalisation . ' 00:00:00',
                ':designation_site' => $designation_site,
                ':service' => $service,
                ':chef_service' => $chef_service ?: 'Non spécifié',
                ':defunt_nom' => $defunt_nom,
                ':defunt_prenom' => $defunt_prenom,
                ':observations' => $observations ?: null
            ]);

            $this->flash('Alerte créée avec succès.');
            
        } catch (\Throwable $e) {
            $this->flash("Erreur lors de la création de l'alerte: " . $e->getMessage(), 'error');
        }

        $this->redirect('/medecin');
    }

    /**
     * MISE A JOUR ALERTE PRELEVEMENT
     */
    public function updateAlertePrelevement(): void
    {
        $this->assertPost();
        $this->assertCsrf($_POST['csrf'] ?? null);

        $uid = (int)($_SESSION['user_id'] ?? 0);
        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $id = (int)($_POST['alerte_id'] ?? 0);
        
        $this->guardSessionIds($eid, $uid);

        $date_signalisation = trim((string)($_POST['date_signalisation'] ?? ''));
        $designation_site = trim((string)($_POST['designation_site'] ?? ''));
        $service = trim((string)($_POST['service'] ?? ''));
        $chef_service = trim((string)($_POST['chef_service'] ?? ''));
        $defunt_prenom = trim((string)($_POST['defunt_prenom'] ?? ''));
        $defunt_nom = trim((string)($_POST['defunt_nom'] ?? ''));
        $observations = trim((string)($_POST['observations'] ?? ''));

        // Validation
        if ($id <= 0) {
            $this->flash('ID alerte invalide.', 'error');
            $this->redirect('/medecin');
        }

        if ($date_signalisation === '' || $designation_site === '' || $service === '' || 
            $defunt_prenom === '' || $defunt_nom === '') {
            $this->flash('Tous les champs obligatoires doivent être remplis.', 'error');
            $this->redirect('/medecin');
        }

        // Vérifier que l'alerte appartient à l'utilisateur ou à l'établissement
        $alerte = $this->existsBy(
            "SELECT 1 FROM alertes_prelevement WHERE id=:id AND etablissement_id=:eid",
            [':id' => $id, ':eid' => $eid]
        );

        if (!$alerte) {
            $this->flash('Alerte non trouvée ou non autorisée.', 'error');
            $this->redirect('/medecin');
        }

        try {
            // Mettre à jour l'alerte
            $sqlAlerte = "
                UPDATE alertes_prelevement SET
                    date_signalisation = :date_signalisation,
                    designation_site = :designation_site,
                    service = :service,
                    chef_service = :chef_service,
                    defunt_nom = :defunt_nom,
                    defunt_prenom = :defunt_prenom,
                    observations = :observations
                WHERE id = :id AND etablissement_id = :etablissement_id
            ";
            
            $stmt = $this->pdo->prepare($sqlAlerte);
            $stmt->execute([
                ':date_signalisation' => $date_signalisation . ' 00:00:00',
                ':designation_site' => $designation_site,
                ':service' => $service,
                ':chef_service' => $chef_service ?: 'Non spécifié',
                ':defunt_nom' => $defunt_nom,
                ':defunt_prenom' => $defunt_prenom,
                ':observations' => $observations ?: null,
                ':id' => $id,
                ':etablissement_id' => $eid
            ]);

            $this->flash('Alerte mise à jour avec succès.');
            
        } catch (\Throwable $e) {
            $this->flash("Erreur lors de la mise à jour de l'alerte: " . $e->getMessage(), 'error');
        }

        $this->redirect('/medecin');
    }

    /**
     * ARCHIVER ALERTE PRELEVEMENT
     */
    public function archiveAlertePrelevement(): void
    {
        $this->assertPost();
        $this->assertCsrf($_POST['csrf'] ?? null);

        $uid = (int)($_SESSION['user_id'] ?? 0);
        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);

        if ($id <= 0) {
            $this->flash('ID invalide.', 'error');
            $this->redirect('/medecin');
        }

        // Vérifier que l'alerte appartient à l'établissement
        $alerte = $this->existsBy(
            "SELECT 1 FROM alertes_prelevement WHERE id=:id AND etablissement_id=:eid",
            [':id' => $id, ':eid' => $eid]
        );

        if (!$alerte) {
            $this->flash('Alerte non trouvée ou non autorisée.', 'error');
            $this->redirect('/medecin');
        }

        try {
            $sql = "UPDATE alertes_prelevement SET archived_at = NOW(), archived_by = :user_id WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':user_id' => $uid, ':id' => $id]);

            $this->flash('Alerte archivée avec succès.');
        } catch (\Throwable $e) {
            $this->flash("Erreur lors de l'archivage: " . $e->getMessage(), 'error');
        }

        $this->redirect('/medecin');
    }

    /**
     * RESTAURER ALERTE PRELEVEMENT
     */
    public function restoreAlertePrelevement(): void
    {
        $this->assertPost();
        $this->assertCsrf($_POST['csrf'] ?? null);

        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);

        if ($id <= 0) {
            $this->flash('ID invalide.', 'error');
            $this->redirect('/medecin');
        }

        try {
            $sql = "UPDATE alertes_prelevement SET archived_at = NULL, archived_by = NULL WHERE id = :id AND etablissement_id = :eid";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':id' => $id, ':eid' => $eid]);

            $this->flash('Alerte restaurée avec succès.');
        } catch (\Throwable $e) {
            $this->flash("Erreur lors de la restauration: " . $e->getMessage(), 'error');
        }

        $this->redirect('/medecin');
    }

    /**
     * ARCHIVER DONNEUR
     */
    public function archiveDonneur(): void
    {
        $this->assertPost();
        $this->assertCsrf($_POST['csrf'] ?? null);

        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $uid = (int)($_SESSION['user_id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);

        if ($id <= 0) {
            $this->flash('ID invalide.', 'error');
            $this->redirect('/medecin');
        }

        // Vérifier que le donneur appartient à l'établissement
        $donneur = $this->existsBy(
            "SELECT 1 FROM donneurs WHERE id=:id AND etablissement_id=:eid",
            [':id' => $id, ':eid' => $eid]
        );

        if (!$donneur) {
            $this->flash('Donneur non trouvé ou non autorisé.', 'error');
            $this->redirect('/medecin');
        }

        try {
            $sql = "UPDATE donneurs SET archived_at = NOW(), archived_by = :user_id WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':user_id' => $uid, ':id' => $id]);

            $this->flash('Donneur archivé avec succès.');
        } catch (\Throwable $e) {
            $this->flash("Erreur lors de l'archivage: " . $e->getMessage(), 'error');
        }

        $this->redirect('/medecin');
    }

    public function restoreDonneur(): void
    {
        $this->assertPost();
        $this->assertCsrf($_POST['csrf'] ?? null);

        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);

        if ($id <= 0) {
            $this->flash('ID invalide.', 'error');
            $this->redirect('/medecin');
        }

        try {
            $sql = "UPDATE donneurs SET archived_at = NULL, archived_by = NULL WHERE id = :id AND etablissement_id = :eid";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':id' => $id, ':eid' => $eid]);

            $this->flash('Donneur restauré avec succès.');
        } catch (\Throwable $e) {
            $this->flash("Erreur lors de la restauration: " . $e->getMessage(), 'error');
        }

        $this->redirect('/medecin');
    }

    /**
     * ARCHIVER RECEVEUR
     */
    public function archiveReceveur(): void
    {
        $this->assertPost();
        $this->assertCsrf($_POST['csrf'] ?? null);

        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $uid = (int)($_SESSION['user_id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);

        if ($id <= 0) {
            $this->flash('ID invalide.', 'error');
            $this->redirect('/medecin');
        }

        try {
            $sql = "UPDATE inscriptions_attente SET archived_at = NOW(), archived_by = :user_id WHERE id = :id AND patient_id IN (SELECT id FROM patients WHERE etablissement_id = :eid)";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':user_id' => $uid, ':id' => $id, ':eid' => $eid]);

            $this->flash('Receveur archivé avec succès.');
        } catch (\Throwable $e) {
            $this->flash("Erreur lors de l'archivage: " . $e->getMessage(), 'error');
        }

        $this->redirect('/medecin');
    }

    public function restoreReceveur(): void
    {
        $this->assertPost();
        $this->assertCsrf($_POST['csrf'] ?? null);

        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);

        if ($id <= 0) {
            $this->flash('ID invalide.', 'error');
            $this->redirect('/medecin');
        }

        try {
            $sql = "UPDATE inscriptions_attente SET archived_at = NULL, archived_by = NULL WHERE id = :id AND patient_id IN (SELECT id FROM patients WHERE etablissement_id = :eid)";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':id' => $id, ':eid' => $eid]);

            $this->flash('Receveur restauré avec succès.');
        } catch (\Throwable $e) {
            $this->flash("Erreur lors de la restauration: " . $e->getMessage(), 'error');
        }

        $this->redirect('/medecin');
    }

    /**
     * ARCHIVER SUIVI
     */
    public function archiveSuivi(): void
    {
        $this->assertPost();
        $this->assertCsrf($_POST['csrf'] ?? null);

        $uid = (int)($_SESSION['user_id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);

        if ($id <= 0) {
            $this->flash('ID invalide.', 'error');
            $this->redirect('/medecin');
        }

        try {
            $sql = "UPDATE suivi_post_greffe SET archived_at = NOW(), archived_by = :user_id WHERE id = :id AND medecin_id = :medecin_id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':user_id' => $uid, ':id' => $id, ':medecin_id' => $uid]);

            $this->flash('Suivi archivé avec succès.');
        } catch (\Throwable $e) {
            $this->flash("Erreur lors de l'archivage: " . $e->getMessage(), 'error');
        }

        $this->redirect('/medecin');
    }

    public function restoreSuivi(): void
    {
        $this->assertPost();
        $this->assertCsrf($_POST['csrf'] ?? null);

        $uid = (int)($_SESSION['user_id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);

        if ($id <= 0) {
            $this->flash('ID invalide.', 'error');
            $this->redirect('/medecin');
        }

        try {
            $sql = "UPDATE suivi_post_greffe SET archived_at = NULL, archived_by = NULL WHERE id = :id AND medecin_id = :medecin_id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':id' => $id, ':medecin_id' => $uid]);

            $this->flash('Suivi restauré avec succès.');
        } catch (\Throwable $e) {
            $this->flash("Erreur lors de la restauration: " . $e->getMessage(), 'error');
        }

        $this->redirect('/medecin');
    }

    /**
     * UPLOAD PIECE JOINTE
     */
    public function uploadPiece(): void
    {
        $this->assertPost();
        $this->assertCsrf($_POST['csrf'] ?? null);

        $eid = (int)($_SESSION['etablissement_id'] ?? 0);
        $uid = (int)($_SESSION['user_id'] ?? 0);
        $this->guardSessionIds($eid, $uid);

        $entite = $this->cleanText((string)($_POST['entite'] ?? ''));
        $refId  = (int)($_POST['entite_id'] ?? 0);

        if (!in_array($entite, ['donneur', 'prelevement', 'greffon', 'inscription'], true) || $refId <= 0) {
            $this->flash('Paramètres upload invalides.', 'error');
            $this->redirect('/medecin');
        }

        if (empty($_FILES['fichier']['tmp_name'])) {
            $this->flash('Aucun fichier reçu.', 'error');
            $this->redirect('/medecin');
        }

        $tmp  = (string)$_FILES['fichier']['tmp_name'];
        $name = (string)($_FILES['fichier']['name'] ?? 'pj');
        $type = (string)($_FILES['fichier']['type'] ?? 'application/octet-stream');
        $size = (int)($_FILES['fichier']['size'] ?? 0);

        if ($size <= 0 || $size > 20 * 1024 * 1024) {
            $this->flash('Taille max 20 Mo.', 'error');
            $this->redirect('/medecin');
        }

        $uploads = rtrim((string)(getenv('UPLOAD_DIR') ?: (__DIR__ . '/../../public/uploads')), '/');
        if (!is_dir($uploads)) {
            @mkdir($uploads, 0775, true);
        }

        $base = pathinfo($name, PATHINFO_FILENAME);
        $ext  = (string)pathinfo($name, PATHINFO_EXTENSION);
        $extLower = strtolower($ext);

        $deny = ['php', 'phtml', 'php3', 'php4', 'php5', 'phar', 'cgi', 'pl', 'exe', 'sh', 'bat', 'cmd'];
        if ($extLower !== '' && in_array($extLower, $deny, true)) {
            $this->flash('Type de fichier interdit.', 'error');
            $this->redirect('/medecin');
        }

        $safe = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string)$base);
        $uniq = $safe . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4));
        $destFs = $uploads . '/' . $uniq . ($ext ? '.' . $ext : '');

        if (!move_uploaded_file($tmp, $destFs)) {
            $this->flash('Impossible de déplacer le fichier.', 'error');
            $this->redirect('/medecin');
        }

        $urlStorage = '/uploads/' . basename($destFs);

        $this->pdo->prepare("
            INSERT INTO pieces_jointes
                (entite, entite_id, nom_fichier, type_mime, taille_octets, url_storage, cree_le)
            VALUES
                (:ent,:id,:name,:mime,:size,:url, NOW())
        ")->execute([
            ':ent' => $entite,
            ':id' => $refId,
            ':name' => $name,
            ':mime' => $type,
            ':size' => $size,
            ':url' => $urlStorage,
        ]);

        $this->flash('Pièce jointe ajoutée.');
        $this->redirect('/medecin');
    }

    /* ======================= HELPERS ======================== */

    private function guardSessionIds(int $eid, int $uid): void
    {
        if ($eid <= 0 || $uid <= 0) {
            $this->flash('Session invalide', 'error');
            $this->redirect('/medecin');
        }
    }

    private function assertPost(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            exit('Method Not Allowed');
        }
    }

    private function assertCsrf(?string $token): void
    {
        if ($token !== ($_SESSION['csrf'] ?? '')) {
            $this->flash('CSRF invalide', 'error');
            $this->redirect('/medecin');
        }
    }

    private function redirect(string $path): void
    {
        header('Location: ' . $path);
        exit;
    }

    private function flash(string $message, string $type = 'success'): void
    {
        $_SESSION['flash'] = $message;
        $_SESSION['flash_type'] = $type;
    }

    private function cleanText(string $s): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');
        return $s;
    }

    /* ===================== FETCH METHODS ===================== */

    private function fetchDonneursLatest(int $eid): array
    {
        $st = $this->pdo->prepare("
            SELECT d.*,
                   dc.choix_exprime, dc.signature_directeur, dc.transmission_cndt
            FROM donneurs d
            LEFT JOIN decisions_consentement dc ON dc.identite=d.identite 
                AND dc.etablissement_id=d.etablissement_id
                AND dc.cree_le = (
                    SELECT MAX(cree_le) 
                    FROM decisions_consentement 
                    WHERE identite=d.identite 
                    AND etablissement_id=d.etablissement_id
                )
            WHERE d.etablissement_id=:eid AND d.archived_at IS NULL
            ORDER BY d.id DESC
            LIMIT 100
        ");
        $st->execute([':eid' => $eid]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function fetchReceveursLatest(int $eid): array
    {
        $st = $this->pdo->prepare("
            SELECT ia.id AS inscription_id, ia.patient_id, ia.age, ia.type_pathologie, 
                   ia.acuite_visuelle, ia.notes, ia.statut,
                   p.identite, p.nom, p.prenom,
                   (
                     SELECT COUNT(1)
                     FROM pieces_jointes pj
                     WHERE pj.entite='inscription' AND pj.entite_id=ia.id
                   ) AS pj_sign_count
            FROM inscriptions_attente ia
            JOIN patients p ON p.id=ia.patient_id
            WHERE p.etablissement_id=:eid AND ia.archived_at IS NULL
            ORDER BY ia.id DESC
            LIMIT 100
        ");
        $st->execute([':eid' => $eid]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function fetchSuivisLatest(int $eid): array
    {
        $st = $this->pdo->prepare("
            SELECT s.*, a.greffon_id, a.inscription_id
            FROM suivi_post_greffe s
            JOIN attributions a ON a.id = s.attribution_id
            JOIN inscriptions_attente ia ON ia.id = a.inscription_id
            JOIN patients p ON p.id = ia.patient_id
            WHERE p.etablissement_id = :eid AND s.archived_at IS NULL
            ORDER BY s.id DESC
            LIMIT 100
        ");
        $st->execute([':eid' => $eid]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function fetchDonneurById(int $id, int $eid): ?array
    {
        $st = $this->pdo->prepare("
            SELECT d.*,
                   dc.choix_exprime, dc.signature_directeur, dc.transmission_cndt
            FROM donneurs d
            LEFT JOIN decisions_consentement dc ON dc.identite=d.identite 
                AND dc.etablissement_id=d.etablissement_id
                AND dc.cree_le = (
                    SELECT MAX(cree_le) 
                    FROM decisions_consentement 
                    WHERE identite=d.identite 
                    AND etablissement_id=d.etablissement_id
                )
            WHERE d.id=:id AND d.etablissement_id=:eid
        ");
        $st->execute([':id' => $id, ':eid' => $eid]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function fetchDonneurGreffons(int $donneur_id): array
    {
        $st = $this->pdo->prepare("
            SELECT greffon FROM donneur_greffons WHERE donneur_id=:donneur_id
        ");
        $st->execute([':donneur_id' => $donneur_id]);
        $result = $st->fetchAll(PDO::FETCH_COLUMN);
        return $result ?: [];
    }

    private function fetchDonneurSelection(int $donneur_id): array
    {
        $st = $this->pdo->prepare("
            SELECT question_key, answer, info 
            FROM donneur_selection_cornees 
            WHERE donneur_id=:donneur_id
        ");
        $st->execute([':donneur_id' => $donneur_id]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function fetchReceveurById(int $id, int $eid): ?array
    {
        $st = $this->pdo->prepare("
            SELECT ia.id AS inscription_id, ia.patient_id, ia.age, ia.type_pathologie, 
                   ia.acuite_visuelle, ia.notes, ia.statut, ia.date_inscription, ia.score_total,
                   p.identite, p.nom, p.prenom
            FROM inscriptions_attente ia
            JOIN patients p ON p.id=ia.patient_id
            WHERE ia.id=:id AND p.etablissement_id=:eid
        ");
        $st->execute([':id' => $id, ':eid' => $eid]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function fetchAlerteById(int $id, int $eid, int $uid): ?array
    {
        $st = $this->pdo->prepare("
            SELECT a.*, u.nom AS creator_nom, u.prenom AS creator_prenom
            FROM alertes_prelevement a
            JOIN utilisateurs u ON u.id=a.cree_par_medecin_id
            WHERE a.id=:id AND a.etablissement_id=:eid
            AND (a.cree_par_medecin_id=:uid OR :uid IN (
                SELECT id FROM utilisateurs WHERE etablissement_id=:eid AND role LIKE '%MEDECIN%' AND u_peu_prelever=1
            ))
        ");
        $st->execute([':id' => $id, ':eid' => $eid, ':uid' => $uid]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function fetchEtab(int $eid): array
    {
        $st = $this->pdo->prepare("SELECT * FROM etablissements WHERE id=:id LIMIT 1");
        $st->execute([':id' => $eid]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function fetchUser(int $uid): array
    {
        $st = $this->pdo->prepare("SELECT * FROM utilisateurs WHERE id=:id LIMIT 1");
        $st->execute([':id' => $uid]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function computeCapabilities(array $etab, array $user): array
    {
        $eDon  = (int)($etab['peu_inscrire_donneur'] ?? 0) === 1;
        $eRec  = (int)($etab['peu_inscrire_receveur'] ?? 0) === 1;
        $ePrel = (int)($etab['peu_prelever'] ?? 0) === 1;
        $eSuiv = (int)($etab['peu_suivi'] ?? 0) === 1;

        $uDon  = (int)($user['u_peu_inscrire_donneur'] ?? 0) === 1;
        $uRec  = (int)($user['u_peu_inscrire_receveur'] ?? 0) === 1;
        $uPrel = (int)($user['u_peu_prelever'] ?? 0) === 1;
        $uSuiv = (int)($user['u_peu_suivi'] ?? 0) === 1;

        return [$eDon && $uDon, $eRec && $uRec, $ePrel && $uPrel, $eSuiv && $uSuiv];
    }

    private function fetchServiceParams(int $eid): array
    {
        $st = $this->pdo->prepare("
            SELECT service, chef_service, chef_service_tel
            FROM param_services_etab
            WHERE etablissement_id=:eid AND actif=1
            ORDER BY service ASC
        ");
        $st->execute([':eid' => $eid]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function fetchAlertesVisibles(int $eid, int $uid, bool $canPrelever): array
    {
        if ($canPrelever) {
            $st = $this->pdo->prepare("
                SELECT a.*, u.nom AS creator_nom, u.prenom AS creator_prenom
                FROM alertes_prelevement a
                JOIN utilisateurs u ON u.id=a.cree_par_medecin_id
                WHERE a.etablissement_id=:eid AND a.archived_at IS NULL
                ORDER BY a.id DESC
                LIMIT 100
            ");
            $st->execute([':eid' => $eid]);
            return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        $st = $this->pdo->prepare("
            SELECT a.*, u.nom AS creator_nom, u.prenom AS creator_prenom
            FROM alertes_prelevement a
            JOIN utilisateurs u ON u.id=a.cree_par_medecin_id
            WHERE a.etablissement_id=:eid AND a.cree_par_medecin_id=:uid AND a.archived_at IS NULL
            ORDER BY a.id DESC
            LIMIT 100
        ");
        $st->execute([':eid' => $eid, ':uid' => $uid]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function paginateDonneurs(int $eid, string $q, int $page, int $per): array
    {
        $page = max(1, $page);
        $per  = max(1, min(200, $per));
        $off  = ($page - 1) * $per;

        $where = "d.etablissement_id=:eid AND d.archived_at IS NULL";
        $params = [':eid' => $eid];

        if ($q !== '') {
            $where .= " AND (d.identite LIKE :q OR d.cni LIKE :q OR d.numero_enregistrement LIKE :q OR d.numero_dossier LIKE :q OR d.donneur_nom LIKE :q OR d.donneur_prenom LIKE :q)";
            $params[':q'] = '%' . $q . '%';
        }

        $total = $this->countBy("SELECT COUNT(*) FROM donneurs d WHERE $where", $params);

        $st = $this->pdo->prepare("
            SELECT d.*,
                   dc.choix_exprime, dc.signature_directeur, dc.transmission_cndt
            FROM donneurs d
            LEFT JOIN decisions_consentement dc ON dc.identite=d.identite 
                AND dc.etablissement_id=d.etablissement_id
                AND dc.cree_le = (
                    SELECT MAX(cree_le) 
                    FROM decisions_consentement 
                    WHERE identite=d.identite 
                    AND etablissement_id=d.etablissement_id
                )
            WHERE $where
            ORDER BY d.id DESC
            LIMIT $per OFFSET $off
        ");
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'per' => $per, 'q' => $q];
    }

    private function paginateReceveurs(int $eid, string $q, int $page, int $per): array
    {
        $page = max(1, $page);
        $per  = max(1, min(200, $per));
        $off  = ($page - 1) * $per;

        $where = "p.etablissement_id=:eid AND ia.archived_at IS NULL";
        $params = [':eid' => $eid];

        if ($q !== '') {
            $where .= " AND (p.identite LIKE :q OR p.nom LIKE :q OR p.prenom LIKE :q OR ia.type_pathologie LIKE :q OR ia.acuite_visuelle LIKE :q)";
            $params[':q'] = '%' . $q . '%';
        }

        $total = $this->countBy("
            SELECT COUNT(*)
            FROM inscriptions_attente ia
            JOIN patients p ON p.id=ia.patient_id
            WHERE $where
        ", $params);

        $st = $this->pdo->prepare("
            SELECT ia.id AS inscription_id, ia.patient_id, ia.age, ia.type_pathologie, ia.acuite_visuelle, ia.notes, ia.statut, ia.date_inscription, ia.score_total,
                   p.identite, p.nom, p.prenom,
                   (
                     SELECT COUNT(1)
                     FROM pieces_jointes pj
                     WHERE pj.entite='inscription' AND pj.entite_id=ia.id
                   ) AS pj_sign_count
            FROM inscriptions_attente ia
            JOIN patients p ON p.id=ia.patient_id
            WHERE $where
            ORDER BY ia.id DESC
            LIMIT $per OFFSET $off
        ");
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'per' => $per, 'q' => $q];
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
        return (int)($st->fetchColumn() ?: 0);
    }

    private function calculateScore(int $age, string $pathologie, string $acuite): float
    {
        $points_age = $this->getAgePoints($age);
        $points_pathologie = $this->getPathologiePoints($pathologie);
        $points_acuite = $this->getAcuitePoints($acuite);
        
        return $points_age + $points_pathologie + $points_acuite;
    }

    private function getAgePoints(int $age): int
    {
        if ($age >= 60) return 3;
        if ($age >= 40) return 2;
        return 1;
    }

    private function getPathologiePoints(string $pathologie): int
    {
        $pathologie = strtolower($pathologie);
        if (strpos($pathologie, 'kératocône') !== false) return 3;
        if (strpos($pathologie, 'cicatrice') !== false) return 2;
        return 1;
    }

    private function getAcuitePoints(string $acuite): int
    {
        $acuite = strtolower($acuite);
        if (strpos($acuite, '0/') !== false || strpos($acuite, 'perte') !== false) return 3;
        if (strpos($acuite, '1/') !== false || strpos($acuite, '2/') !== false) return 2;
        return 1;
    }

    // Méthode legacy pour compatibilité
    public function createConsentement(): void
    {
        $this->flash("Action consentement indisponible dans ce dashboard.", "error");
        $this->redirect('/medecin');
    }
}
<?php
declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\CndtController;
use App\Controllers\AdminSectorielController;
use App\Controllers\DirecteurController;
use App\Controllers\MedecinController;
use App\Controllers\LaboratoireController;
use App\Controllers\PasswordSetupController;

/**
 * IMPORTANT :
 * - Ce fichier DOIT retourner $routes (return $routes;)
 * - Objectif : couvrir TOUTES les URLs utilisées par les dashboards (sans perte) + garder compat anciens chemins
 * - NB: Ne jamais mettre "?>" dans ce fichier.
 */

$routes = [

  // =========================
  // GET
  // =========================
  'GET' => [

    // AUTH
    '/'           => [AuthController::class, 'showLoginStep1'],
    '/login'      => [AuthController::class, 'showLoginStep1'],
    '/login/code' => [AuthController::class, 'showLoginStep2'],
    '/logout'     => [AuthController::class, 'logout'],

    // PASSWORD SETUP / ACTIVATION
    '/password/setup'        => [PasswordSetupController::class, 'show'],
    '/password/setup/verify' => [PasswordSetupController::class, 'verify'],

    // DASHBOARDS
    '/cndt'          => [CndtController::class, 'index'],
    '/admin-secteur' => [AdminSectorielController::class, 'index'],
    '/directeur'     => [DirecteurController::class, 'index'],
    '/medecin'       => [MedecinController::class, 'index'],
    '/laboratoire'   => [LaboratoireController::class, 'index'],

    // DÉTAILS JSON (MODALES / VUES) — conservé (même si certaines méthodes sont ailleurs / à ajouter)
    '/medecin/receveur/show' => [MedecinController::class, 'showReceveur'],
    '/medecin/donneur/show'  => [MedecinController::class, 'showDonneur'],

    // Alertes prélèvement (modales)
    '/medecin/alerte-prelev/show'      => [MedecinController::class, 'showAlertePrelevement'],
    '/medecin/alerte/show'             => [MedecinController::class, 'showAlertePrelevement'],
    '/medecin/alerte-prelevement/show' => [MedecinController::class, 'showAlertePrelevement'],

    // Anti-404 : edit + archive (GET)
    '/medecin/alerte-prelev/edit'      => [MedecinController::class, 'editAlertePrelevement'],
    '/medecin/alerte-prelev/archive'   => [MedecinController::class, 'archiveAlertePrelevementGet'],

    // Alias compat
    '/medecin/alerte-prelevement/edit'    => [MedecinController::class, 'editAlertePrelevement'],
    '/medecin/alerte-prelevement/archive' => [MedecinController::class, 'archiveAlertePrelevementGet'],

    // Laboratoire (modales)
    '/laboratoire/prelevement/show' => [LaboratoireController::class, 'showPrelevement'],
    '/laboratoire/greffon/show'     => [LaboratoireController::class, 'showGreffon'],

    // RECHERCHES / AUTOCOMPLETE
    '/cndt/annuaire-hopitaux/search' => [CndtController::class, 'annuaireSearch'],
    '/cndt/etablissements/search'    => [CndtController::class, 'etablissementsSearch'],

    // API annuaire etabs (alias compat ancien + nouveau)
    '/api/annuaire-etabs'      => [CndtController::class, 'apiAnnuaireEtabs'],
    '/cndt/api/annuaire-etabs' => [CndtController::class, 'apiAnnuaireEtabs'],
    '/cndt/annuaire-etabs'     => [CndtController::class, 'apiAnnuaireEtabs'],

    // Export
    '/cndt/export/csv' => [CndtController::class, 'exportCsv'],
  ],

  // =========================
  // POST
  // =========================
  'POST' => [

    // AUTH (fix 404 POST /login)
    '/login'        => [AuthController::class, 'postLoginStep1'],
    '/login/code'   => [AuthController::class, 'postLoginStep2'],
    '/login/resend' => [AuthController::class, 'postResendTwoFa'],

    // PASSWORD SETUP / ACTIVATION
    '/password/setup'        => [PasswordSetupController::class, 'save'],
    '/password/setup/verify' => [PasswordSetupController::class, 'verify'], // compat

    // CNDT — UTILISATEURS
    '/cndt/utilisateur/approve'        => [CndtController::class, 'approveUser'],
    '/cndt/utilisateur/reject'         => [CndtController::class, 'rejectUser'],
    '/cndt/utilisateur/toggle'         => [CndtController::class, 'toggleUser'],
    '/cndt/utilisateur/reset-password' => [CndtController::class, 'resetUserPassword'],
    '/cndt/utilisateur/update'         => [CndtController::class, 'updateUser'],
    '/cndt/utilisateur/archive'        => [CndtController::class, 'archiveUser'],
    '/cndt/utilisateur/restore'        => [CndtController::class, 'restoreUser'],
    '/cndt/utilisateur/force-delete'   => [CndtController::class, 'forceDeleteUser'],

    // Aliases compat (anciens chemins /cndt/user/*)
    '/cndt/user/update'         => [CndtController::class, 'updateUser'],
    '/cndt/user/archive'        => [CndtController::class, 'archiveUser'],
    '/cndt/user/unarchive'      => [CndtController::class, 'unarchiveUser'],
    '/cndt/user/restore'        => [CndtController::class, 'restoreUser'],
    '/cndt/user/reset-password' => [CndtController::class, 'resetUserPassword'],

    // CNDT — ETABLISSEMENTS
    '/cndt/etablissement/create'         => [CndtController::class, 'storeEtab'],
    '/cndt/etablissement/store'          => [CndtController::class, 'storeEtab'],
    '/cndt/etablissement/update'         => [CndtController::class, 'updateEtab'],
    '/cndt/etablissement/delete'         => [CndtController::class, 'deleteEtab'],
    '/cndt/etablissement/toggle-agrement'=> [CndtController::class, 'toggleEtabAgrement'],
    '/cndt/etablissement/archive'        => [CndtController::class, 'archiveEtab'],
    '/cndt/etablissement/unarchive'      => [CndtController::class, 'unarchiveEtab'],
    '/cndt/etablissement/restore'        => [CndtController::class, 'restoreEtab'],

    // CNDT — GREFFONS
    '/cndt/greffon/create'        => [CndtController::class, 'createGreffon'],
    '/cndt/greffon/update'        => [CndtController::class, 'updateGreffon'],
    '/cndt/greffon/delete'        => [CndtController::class, 'deleteGreffon'],
    '/cndt/greffon/toggle-statut' => [CndtController::class, 'toggleGreffonStatut'],

    // Compat ancien
    '/cndt/greffon/update-status' => [CndtController::class, 'updateGreffonStatut'],
    '/cndt/greffon/status'        => [CndtController::class, 'updateGreffonStatut'],
    '/cndt/greffon/archive'       => [CndtController::class, 'archiveGreffon'],
    '/cndt/greffon/unarchive'     => [CndtController::class, 'unarchiveGreffon'],
    '/cndt/greffon/restore'       => [CndtController::class, 'restoreGreffon'],

    // CNDT — ADMIN SECTORIEL
    '/cndt/admin-secteur/create' => [CndtController::class, 'storeAdminSecteur'],
    '/cndt/admin-secteur/add'    => [CndtController::class, 'storeAdminSecteur'],

    // CNDT — PROFIL
    '/cndt/profil/update' => [CndtController::class, 'updateProfil'],

    // CNDT — VALIDATIONS
    '/cndt/consentement/valider'    => [CndtController::class, 'approveConsentement'],
    '/cndt/consentement/rejeter'    => [CndtController::class, 'rejectConsentement'],
    '/cndt/consentement/valider-v2' => [CndtController::class, 'validerConsentement'],
    '/cndt/consentement/rejeter-v2' => [CndtController::class, 'rejeterConsentement'],

    '/cndt/inscription/valider'    => [CndtController::class, 'approveInscription'],
    '/cndt/inscription/rejeter'    => [CndtController::class, 'rejectInscription'],
    '/cndt/inscription/valider-v2' => [CndtController::class, 'validerInscriptionReceveur'],
    '/cndt/inscription/rejeter-v2' => [CndtController::class, 'rejeterInscriptionReceveur'],

    // ADMIN SECTORIEL
    '/admin-secteur/directeur/create' => [AdminSectorielController::class, 'storeDirecteur'],
    '/admin-secteur/medecin/create'   => [AdminSectorielController::class, 'storeMedecin'],
    '/admin-secteur/user/update'      => [AdminSectorielController::class, 'updateUser'],
    '/admin-secteur/user/toggle'      => [AdminSectorielController::class, 'toggleUser'],
    '/admin-secteur/user/delete'      => [AdminSectorielController::class, 'destroyUser'],
    '/admin-secteur/user/archive'        => [AdminSectorielController::class, 'archiveUser'],
    '/admin-secteur/user/restore'        => [AdminSectorielController::class, 'restoreUser'],
    '/admin-secteur/user/reset-password' => [AdminSectorielController::class, 'resetUserPassword'],
    '/admin-secteur/user/unarchive'      => [AdminSectorielController::class, 'restoreUser'], // alias

    // DIRECTEUR
    '/directeur/etablissement/update' => [DirecteurController::class, 'updateEtab'],
    '/directeur/valider/init'         => [DirecteurController::class, 'initValidation'],
    '/directeur/valider/confirmer'    => [DirecteurController::class, 'confirmValidation'],
    '/directeur/consentement/signer'  => [DirecteurController::class, 'signerConsentement'],
    '/directeur/consentement/unsigner'=> [DirecteurController::class, 'unsignerConsentement'],

    // MEDECIN (d'après le controller fourni)
    '/medecin/donneur/create'      => [MedecinController::class, 'createDonneur'],
    '/medecin/prelevement/create'  => [MedecinController::class, 'createPrelevement'],
    '/medecin/receveur/create'     => [MedecinController::class, 'createReceveur'],
    '/medecin/consentement/create' => [MedecinController::class, 'createConsentement'], // legacy
    '/medecin/suivi/create'        => [MedecinController::class, 'createSuivi'],
    '/medecin/piece/upload'        => [MedecinController::class, 'uploadPiece'],

    // ===== AJOUTS (compat fréquente "store/save/add") — d'après les méthodes existantes du controller =====
    '/medecin/donneur/store'      => [MedecinController::class, 'createDonneur'],
    '/medecin/donneur/save'       => [MedecinController::class, 'createDonneur'],
    '/medecin/donneur/add'        => [MedecinController::class, 'createDonneur'],

    '/medecin/prelevement/store'  => [MedecinController::class, 'createPrelevement'],
    '/medecin/prelevement/save'   => [MedecinController::class, 'createPrelevement'],
    '/medecin/prelevement/add'    => [MedecinController::class, 'createPrelevement'],

    '/medecin/receveur/store'     => [MedecinController::class, 'createReceveur'],
    '/medecin/receveur/save'      => [MedecinController::class, 'createReceveur'],
    '/medecin/receveur/add'       => [MedecinController::class, 'createReceveur'],

    '/medecin/suivi/store'        => [MedecinController::class, 'createSuivi'],
    '/medecin/suivi/save'         => [MedecinController::class, 'createSuivi'],
    '/medecin/suivi/add'          => [MedecinController::class, 'createSuivi'],

    '/medecin/pj/upload'          => [MedecinController::class, 'uploadPiece'],
    '/medecin/piece-jointe/upload'=> [MedecinController::class, 'uploadPiece'],
    '/medecin/pieces/upload'      => [MedecinController::class, 'uploadPiece'],

    // Alertes prélèvement (POST)
    '/medecin/alerte-prelev/create'  => [MedecinController::class, 'createAlertePrelevement'],
    '/medecin/alerte-prelev/update'  => [MedecinController::class, 'updateAlertePrelevement'],
    '/medecin/alerte-prelev/archive' => [MedecinController::class, 'archiveAlertePrelevement'],

    // Alias compat alertes
    '/medecin/alerte-prelevement/create'  => [MedecinController::class, 'createAlertePrelevement'],
    '/medecin/alerte-prelevement/update'  => [MedecinController::class, 'updateAlertePrelevement'],
    '/medecin/alerte-prelevement/archive' => [MedecinController::class, 'archiveAlertePrelevement'],
    '/medecin/alerte/create'              => [MedecinController::class, 'createAlertePrelevement'],
    '/medecin/alerte/update'              => [MedecinController::class, 'updateAlertePrelevement'],
    '/medecin/alerte/archive'             => [MedecinController::class, 'archiveAlertePrelevement'],

    // ===== AJOUTS alertes (compat store/save/add) =====
    '/medecin/alerte-prelev/store'         => [MedecinController::class, 'createAlertePrelevement'],
    '/medecin/alerte-prelev/save'          => [MedecinController::class, 'createAlertePrelevement'],
    '/medecin/alerte-prelevement/store'    => [MedecinController::class, 'createAlertePrelevement'],
    '/medecin/alerte-prelevement/save'     => [MedecinController::class, 'createAlertePrelevement'],
    '/medecin/alerte/store'                => [MedecinController::class, 'createAlertePrelevement'],
    '/medecin/alerte/save'                 => [MedecinController::class, 'createAlertePrelevement'],

    // LABORATOIRE
    '/laboratoire/reception/create' => [LaboratoireController::class, 'createReception'],
    '/laboratoire/temperature/log'  => [LaboratoireController::class, 'logTemperature'],
    '/laboratoire/coloration/save'  => [LaboratoireController::class, 'saveColoration'],
    '/laboratoire/analyse/save'     => [LaboratoireController::class, 'saveAnalyse'],
    '/laboratoire/greffon/status'   => [LaboratoireController::class, 'updateGreffonStatus'],
    '/laboratoire/piece/upload'     => [LaboratoireController::class, 'uploadPiece'],
  ],
];

return $routes;
<?php
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

/**
 * DASHBOARD CNDT (Vue) – VERSION COMPLÈTE (sans head/foot)
 * - Conserve ton style (CSS + UI) copie conforme
 * - Corrige/complète ce qui manquait (ex: checkbox peu_suivi + cohérence JS)
 * - Garde: tabs/subtabs, search, tri, pagination, export CSV, print
 * - Garde: retours sur onglet après action (return_tab/subtab/users_view/hash)
 * - Ajoute actions email explicites: reset mdp, renvoi activation, notif blocage/déblocage
 */

$flash     = $_SESSION['flash'] ?? '';
$flashType = $_SESSION['flash_type'] ?? 'success';
unset($_SESSION['flash'], $_SESSION['flash_type']);

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* =========================================================
   DONNÉES (fallbacks sûrs)
   ========================================================= */
$kpis           = $kpis           ?? ['etabs'=>0,'users'=>0,'pending'=>0];
$etabs          = $etabs          ?? [];
$pendingUsers   = $pendingUsers   ?? [];
$utilisateurs   = $utilisateurs   ?? [];
$donneurs       = $donneurs       ?? [];
$receveurs      = $receveurs      ?? [];
$greffons       = $greffons       ?? [];
$queueDonneurs  = $queueDonneurs  ?? [];
$queueReceveurs = $queueReceveurs ?? [];

$profil = $profil ?? [
  'prenom'    => (string)($_SESSION['prenom'] ?? ''),
  'nom'       => (string)($_SESSION['nom'] ?? ''),
  'email'     => (string)($_SESSION['email'] ?? ''),
  'telephone' => (string)($_SESSION['telephone'] ?? ''),
];

$attentesTotal = count($pendingUsers) + count($queueDonneurs) + count($queueReceveurs);

$prenom_nom = $prenom_nom ?? (string)($_SESSION['prenom_nom'] ?? '');
$BP         = defined('BASE_PATH') ? rtrim(BASE_PATH, '/') : '';
$csrf       = (string)($_SESSION['csrf'] ?? '');
$selfId     = (int)($_SESSION['user_id'] ?? 0);

$GREFFONS = ['CORNEE','REIN','FOIE','COEUR','POUMON','PANCREAS'];

/* =========================================================
   ÉTAT ARCHIVE (sans casser l’existant)
   ========================================================= */
function is_archived_row(array $row): bool {
  foreach (['archived','is_archived','est_archive','archive','is_archive','archivé','is_archivé'] as $k) {
    if (array_key_exists($k, $row)) return ((int)$row[$k] === 1);
  }
  return false;
}

/* Split utilisateurs en Actifs / Archivés */
$usersActive = [];
$usersArch   = [];
foreach ($utilisateurs as $u) {
  if (is_archived_row((array)$u)) $usersArch[] = $u; else $usersActive[] = $u;
}

/* Split établissements en Actifs / Archivés */
$etabsActive = [];
$etabsArch   = [];
foreach ($etabs as $e) {
  if (is_archived_row((array)$e)) $etabsArch[] = $e; else $etabsActive[] = $e;
}

/* Split greffons en Actifs / Archivés */
$greffonsActive = [];
$greffonsArch   = [];
foreach ($greffons as $g) {
  if (is_archived_row((array)$g)) $greffonsArch[] = $g; else $greffonsActive[] = $g;
}

/* ---------- Données JS autocomplete (etabs light) ---------- */
$etabsLight = array_map(fn($e) => [
  'id'     => (int)($e['id'] ?? 0),
  'nom'    => (string)($e['nom'] ?? ''),
  'type'   => (string)($e['type'] ?? ''),
  'nature' => (string)($e['type_etablissement'] ?? ''),
], $etabs);

/* =========================================================
   Helpers "Return to same tab after action"
   ========================================================= */
function hidden_return_fields(string $csrf, string $tab='tab-etabs', string $subtab='', string $users_view='', string $hash='#listings'): string {
  $html = '';
  if ($csrf) $html .= '<input type="hidden" name="csrf" value="'.h($csrf).'">';
  $html .= '<input type="hidden" name="return_tab" value="'.h($tab).'">';
  $html .= '<input type="hidden" name="return_subtab" value="'.h($subtab).'">';
  $html .= '<input type="hidden" name="return_users_view" value="'.h($users_view).'">';
  $html .= '<input type="hidden" name="return_hash" value="'.h($hash).'">';
  return $html;
}

[$p,$n] = array_pad(explode(' ', (string)$prenom_nom, 2), 2, '');
$pn = trim($p.' '.$n);

/* Valeurs par défaut d’ouverture via querystring (fallback) */
$qs_tab        = (string)($_GET['tab'] ?? '');
$qs_subtab     = (string)($_GET['subtab'] ?? '');
$qs_users_view = (string)($_GET['users_view'] ?? '');
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>CNDT – Pilotage national</title>

  <!-- Fonts / Icons (sans head.php) -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800;900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" referrerpolicy="no-referrer">

  <!-- (Optionnel) Tailwind CDN si ton projet ne le charge pas déjà.
       Tu utilises déjà des classes Tailwind dans la vue. Si tu as Tailwind local, tu peux enlever cette ligne. -->
  <script src="https://cdn.tailwindcss.com"></script>

<style>
  :root { color-scheme: light; }

  body{
    background:linear-gradient(135deg,rgba(20,184,166,.08),#fff);
    min-height:100vh;
    font-family:Inter,system-ui,Segoe UI,Roboto,Arial;
    color:#334155
  }

  .sidebar{
    position:fixed;inset:0 auto 0 0;width:17rem;padding:1.75rem 1.2rem;
    background:linear-gradient(180deg,#0ea5a3,#0f766e);
    display:flex;flex-direction:column;z-index:30
  }

  .brand{
    display:flex;align-items:center;gap:.75rem;
    background:rgba(255,255,255,.12);
    padding:.9rem 1rem;border-radius:1rem;color:#fff;
    box-shadow:0 8px 24px rgba(0,0,0,.15)
  }

  .nav-group{margin-top:1rem}
  .nav-title{font-size:.75rem;letter-spacing:.06em;text-transform:uppercase;color:#d1fae5;margin:.8rem .6rem}

  .navlink{
    display:flex;align-items:center;gap:.75rem;
    padding:.65rem .85rem;border-radius:.9rem;
    color:#e6fffb;text-decoration:none;font-weight:800;
    position:relative;transition:.18s
  }

  .navlink i{width:1.1rem;text-align:center}
  .navlink:hover{background:rgba(255,255,255,.18);transform:translateX(2px)}
  .navlink.active{background:#ffffff;color:#0d9488;box-shadow:0 8px 22px rgba(255,255,255,.18)}
  .navlink.active i{color:#0d9488}

  .content{margin-left:17rem;padding:2rem}

  .btn{display:inline-flex;align-items:center;gap:.55rem;font-weight:800;cursor:pointer;transition:.18s;border-radius:1rem}
  .btn-primary{
    background:linear-gradient(135deg,#0d9488,#14b8a6);
    color:#fff;padding:.72rem 1.15rem;
    box-shadow:0 10px 24px rgba(13,148,136,.25)
  }
  .btn-primary:hover{transform:translateY(-1px);box-shadow:0 16px 28px rgba(13,148,136,.32)}
  .btn-secondary{background:#fff;color:#0d9488;padding:.62rem 1.05rem;border:2px solid #14b8a6}
  .btn-ghost{background:#fff;border:1px solid #e2e8f0;color:#0f766e;padding:.55rem .9rem;border-radius:.8rem}

  .btn-ghost-mini{
    width:2.15rem;height:2.15rem;display:inline-grid;place-items:center;
    border:1px solid #e2e8f0;border-radius:999px;background:#fff;transition:.18s
  }
  .btn-ghost-mini:hover{transform:translateY(-1px);box-shadow:0 6px 18px rgba(2,6,23,.08);background:#f8fafc}

  .card{background:#fff;border-radius:1.2rem;box-shadow:0 8px 22px rgba(2,6,23,.07);padding:1.15rem}
  .card-title{display:flex;align-items:center;gap:.6rem;font-weight:900}

  .tbl{width:100%;border-collapse:separate;border-spacing:0}
  .tbl thead th{
    font-size:.75rem;text-transform:uppercase;letter-spacing:.04em;color:#475569;
    text-align:left;padding:.8rem 1rem;
    background:linear-gradient(90deg,rgba(20,184,166,.08),rgba(20,184,166,.02));
    border-bottom:1px solid #e2e8f0;
    user-select:none;cursor:pointer;position:relative
  }
  .tbl thead th.no-sort{cursor:default}
  .tbl thead th::after{
    content:"";position:absolute;inset:auto 0 0 0;height:2px;
    background:linear-gradient(90deg,transparent,#14b8a6,transparent);
    transform:scaleX(0);transform-origin:center;transition:.25s
  }
  .tbl thead th:hover::after{transform:scaleX(1)}
  .tbl tbody td{padding:.9rem 1rem;border-bottom:1px solid #eef2f7;background:#fff}
  .tbl tbody tr:hover td{background:rgba(20,184,166,.06)}

  .pill{
    display:inline-flex;align-items:center;gap:.35rem;
    padding:.25rem .55rem;border-radius:999px;
    font-size:.72rem;font-weight:900;
    border:1px solid #e2e8f0;background:#f8fafc;color:#0f172a
  }
  .pill-ok{background:#ecfdf5;border-color:#a7f3d0;color:#065f46}
  .pill-warn{background:#fffbeb;border-color:#fcd34d;color:#92400e}
  .pill-bad{background:#fff1f2;border-color:#fecdd3;color:#9f1239}

  /* ================================
     ✅ TABS (existant conservé)
     + Compact + 1 seule ligne
     ================================ */
  .tab-btn{
    padding:.42rem .65rem;                 /* réduit un peu => tient sur une ligne */
    border:1px solid #e2e8f0;border-radius:.9rem;background:#fff;
    font-weight:900;position:relative;transition:.18s;
    display:inline-flex;align-items:center;gap:.5rem;
    font-size:.78rem;                      /* réduit un peu */
    white-space:nowrap;                    /* empêche retours à la ligne */
    flex:0 0 auto;                         /* pas d'étirement */
  }
  .tab-btn:hover{box-shadow:0 10px 22px rgba(20,184,166,.15);transform:translateY(-1px)}
  .tab-btn.active{
    background:linear-gradient(135deg,#0d9488,#14b8a6);
    color:#fff;border-color:transparent;
    box-shadow:0 12px 22px rgba(13,148,136,.25)
  }
  /* ✅ Correctif hover/active: les compteurs restent lisibles */
  .tab-btn.active .pill{background:rgba(255,255,255,.92);border-color:rgba(255,255,255,.65);color:#0f766e}
  .tab-btn.active .pill-warn{background:rgba(255,255,255,.92);border-color:rgba(255,255,255,.65);color:#92400e}
  .tab-btn .pill{margin-left:.25rem;font-size:.65rem;padding:.15rem .45rem}

  /* ✅ Conteneur tabs sur une seule ligne (à utiliser sur la DIV des tabs) */
  .tabs-row{
    display:flex;
    flex-wrap:nowrap;
    gap:.45rem;
    overflow-x:auto;
    scrollbar-width:thin;
    -webkit-overflow-scrolling:touch;
  }
  .tabs-row::-webkit-scrollbar{height:6px}
  .tabs-row::-webkit-scrollbar-thumb{
    background:rgba(13,148,136,.35);
    border-radius:999px
  }

  .tab-pane{transition:opacity .2s ease}

  .subtab-btn{
    padding:.4rem .75rem;border:1px solid #e2e8f0;border-radius:.85rem;
    background:#fff;font-weight:900;transition:.18s;white-space:nowrap
  }
  .subtab-btn.active{background:#0f766e;color:#fff;border-color:#0f766e}

  .field{display:grid;gap:.35rem}
  .field label{font-size:.85rem;font-weight:800;color:#334155}
  .input{
    width:100%;border:1px solid #e2e8f0;border-radius:.95rem;
    padding:.72rem 1rem .72rem 2.3rem;background:#fff
  }
  select.input, textarea.input{padding-left:1rem}
  .input:focus, select:focus, textarea:focus{outline:none;box-shadow:0 0 0 3px rgba(20,184,166,.25);border-color:#14b8a6}
  .compact-hide.compact-on{display:none !important;}

  .actions{display:inline-flex;gap:.45rem;align-items:center;justify-content:flex-end;flex-wrap:wrap}
  .act{
    width:2.2rem;height:2.2rem;display:inline-grid;place-items:center;
    border:1px solid #e2e8f0;border-radius:999px;background:#fff;transition:.18s
  }
  .act:hover{transform:translateY(-1px);box-shadow:0 8px 18px rgba(2,6,23,.08);background:#f8fafc}
  .act.danger{border-color:#fecdd3}
  .act.danger:hover{background:#fff1f2}
  .act.primary{border-color:#a7f3d0}
  .act.primary:hover{background:#ecfdf5}
  .act.warn{border-color:#fde68a}
  .act.warn:hover{background:#fffbeb}

  /* ================================
     ✅ Toggle Activer/Désactiver (PRO)
     - vert quand actif
     - rouge quand désactivé
     ================================ */
  .act-toggle-on{
    border-color:#86efac;
    background:#ecfdf5;
    color:#047857;
  }
  .act-toggle-on:hover{background:#d1fae5}

  .act-toggle-off{
    border-color:#fecaca;
    background:#fff1f2;
    color:#9f1239;
  }
  .act-toggle-off:hover{background:#ffe4e6}

  .hidden{display:none !important;}

  @media print{
    body *{visibility:hidden}
    #printScope, #printScope *{visibility:visible}
    #printScope{position:absolute;inset:0;padding:0;margin:0}
    .tbl thead th{background:#f1f5f9 !important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
  }
</style>
</head>
<body>

<div
  data-self-id="<?= (int)$selfId ?>"
  data-qstab="<?= h($qs_tab) ?>"
  data-qssubtab="<?= h($qs_subtab) ?>"
  data-qsusersview="<?= h($qs_users_view) ?>"
></div>

<!-- SIDEBAR -->
<nav class="sidebar">
  <div class="brand mb-4">
    <i class="fa-solid fa-shield-halved text-xl"></i>
    <div>
      <div class="font-extrabold leading-tight"><?= h($pn) ?></div>
      <div class="text-xs opacity-90">CNDT</div>
    </div>
    <button id="openProfile" class="ml-auto btn-ghost-mini" title="Profil"><i class="fa-solid fa-user-gear"></i></button>
  </div>

  <div class="nav-group">
    <div class="nav-title">Navigation</div>
    <a href="<?= $BP ?>/cndt" class="navlink active" id="navDashboard"><i class="fa-solid fa-gauge-high"></i> Tableau de bord</a>
    <a href="#listings" class="navlink nav-listing" id="navListings"><i class="fa-solid fa-table"></i> Listings</a>
  </div>

  <div class="nav-group">
    <div class="nav-title">Sections listing</div>
    <a href="#listings" data-open-tab="tab-etabs" class="navlink sub"><i class="fa-solid fa-building"></i> Établissements</a>
    <a href="#listings" data-open-tab="tab-users" class="navlink sub"><i class="fa-solid fa-users-gear"></i> Utilisateurs</a>
    <a href="#listings" data-open-tab="tab-pending" class="navlink sub"><i class="fa-solid fa-list-check"></i> Validations</a>
    <a href="#listings" data-open-tab="tab-donneurs" class="navlink sub"><i class="fa-solid fa-hand-holding-heart"></i> Donneurs</a>
    <a href="#listings" data-open-tab="tab-receveurs" class="navlink sub"><i class="fa-solid fa-user-injured"></i> Receveurs</a>
    <a href="#listings" data-open-tab="tab-greffons" class="navlink sub"><i class="fa-solid fa-vial"></i> Greffons</a>
  </div>

  <a href="<?= $BP ?>/logout" class="navlink" style="margin-top:auto"><i class="fa-solid fa-right-from-bracket"></i> Déconnexion</a>
</nav>

<!-- MAIN -->
<section class="content">
  <?php if ($flash): ?>
    <div class="mb-4 p-3 rounded-lg border <?= $flashType==='error'?'border-rose-300 bg-rose-50 text-rose-700':'border-emerald-300 bg-emerald-50 text-emerald-700' ?>">
      <i class="fa-solid <?= $flashType==='error'?'fa-triangle-exclamation':'fa-circle-check' ?> mr-2"></i><?= h($flash) ?>
    </div>
  <?php endif; ?>

  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
    <div class="space-y-1">
      <h1 class="text-3xl font-black text-teal-600">CNDT – Pilotage national</h1>
      <div class="text-sm text-slate-500 flex items-center gap-2"><i class="fa-solid fa-location-dot"></i><span>Vue centrale / supervision & gouvernance</span></div>
    </div>
    <div class="flex items-center gap-3 flex-wrap">
      <div class="relative">
        <i class="fa-solid fa-magnifying-glass" style="position:absolute;left:.8rem;top:50%;transform:translateY(-50%);color:#94a3b8"></i>
        <input id="globalSearch" class="input" style="padding-left:2.3rem" placeholder="Rechercher dans l’onglet actif…" autocomplete="off" autocapitalize="off" spellcheck="false">
      </div>
      <button id="openAddEtab" class="btn btn-primary"><i class="fa-solid fa-building-circle-plus"></i> Établissement</button>
      <button id="openAddAdmin" class="btn btn-secondary"><i class="fa-solid fa-user-shield"></i> Admin sectoriel</button>
    </div>
  </div>

  <!-- KPIs -->
  <div class="grid grid-cols-12 gap-4 mb-8">
    <div class="card col-span-12 md:col-span-4">
      <div class="flex items-center justify-between">
        <div><p class="text-slate-600 text-sm">Établissements</p><p class="text-4xl font-black"><?= (int)$kpis['etabs'] ?></p></div>
        <span class="inline-grid place-items-center w-10 h-10 rounded-xl" style="background:#ecfdf5;color:#0d9488"><i class="fa-solid fa-building-columns"></i></span>
      </div>
    </div>
    <div class="card col-span-12 md:col-span-4">
      <div class="flex items-center justify-between">
        <div><p class="text-slate-600 text-sm">Utilisateurs</p><p class="text-4xl font-black"><?= (int)$kpis['users'] ?></p></div>
        <span class="inline-grid place-items-center w-10 h-10 rounded-xl" style="background:#ecfdf5;color:#0d9488"><i class="fa-solid fa-users"></i></span>
      </div>
    </div>
    <div class="card col-span-12 md:col-span-4">
      <div class="flex items-center justify-between">
        <div><p class="text-slate-600 text-sm">Validations en attente</p><p class="text-4xl font-black"><?= (int)$kpis['pending'] ?></p></div>
        <span class="inline-grid place-items-center w-10 h-10 rounded-xl" style="background:#ecfdf5;color:#0d9488"><i class="fa-solid fa-inbox"></i></span>
      </div>
    </div>
  </div>

  <!-- Attentes -->
  <div class="card mb-10">
    <div class="flex items-center justify-between mb-3">
      <h3 class="card-title text-lg"><i class="fa-solid fa-hourglass-half"></i>En Attente de Validation</h3>
      <div class="flex items-center gap-2">
        <span class="pill"><i class="fa-solid fa-inbox"></i> <?= (int)$attentesTotal ?></span>
        <button class="btn btn-ghost" id="gotoValidations"><i class="fa-solid fa-list-check"></i> Voir toutes</button>
      </div>
    </div>

    <?php if ($attentesTotal === 0): ?>
      <p class="text-slate-500 text-sm">Aucune demande en attente pour le moment.</p>
    <?php else: ?>
      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
        <?php foreach (array_slice($pendingUsers,0,3) as $u): ?>
          <div class="border rounded-xl p-3 flex items-start justify-between">
            <div>
              <div class="font-bold"><?= h((string)$u['prenom'].' '.$u['nom']) ?></div>
              <div class="text-sm text-slate-500">Utilisateur • <?= h((string)($u['etab_nom'] ?? '—')) ?></div>
              <div class="text-xs text-slate-400"><?= h((string)$u['email']) ?></div>
            </div>
            <div class="inline-flex gap-2">
              <form method="post" action="<?= $BP ?>/cndt/utilisateur/approve" class="jsReturn">
                <?= hidden_return_fields($csrf,'tab-pending','subtab-pu','', '#listings') ?>
                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                <button class="btn-ghost-mini" title="Valider"><i class="fa-solid fa-check"></i></button>
              </form>
              <form method="post" action="<?= $BP ?>/cndt/utilisateur/reject" class="jsReturn">
                <?= hidden_return_fields($csrf,'tab-pending','subtab-pu','', '#listings') ?>
                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                <button class="btn-ghost-mini" title="Rejeter"><i class="fa-solid fa-xmark"></i></button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>

        <?php foreach (array_slice($queueDonneurs,0,3) as $d):
          $did   = (int)($d['decision_id'] ?? $d['id'] ?? 0);
          $ident = (string)($d['donneur_identite'] ?? $d['identite'] ?? '');
          $etn   = (string)($d['etab_nom'] ?? '—'); ?>
          <div class="border rounded-xl p-3 flex items-start justify-between">
            <div>
              <div class="font-bold"><?= h($ident) ?></div>
              <div class="text-sm text-slate-500">Donneur • <?= h($etn) ?></div>
              <div class="text-xs text-slate-400">Décision #<?= (int)$did ?></div>
            </div>
            <div class="inline-flex gap-2">
              <form method="post" action="<?= $BP ?>/cndt/consentement/valider" class="jsReturn">
                <?= hidden_return_fields($csrf,'tab-pending','subtab-pd','', '#listings') ?>
                <input type="hidden" name="decision_id" value="<?= (int)$did ?>">
                <button class="btn-ghost-mini" title="Valider"><i class="fa-solid fa-check"></i></button>
              </form>
              <form method="post" action="<?= $BP ?>/cndt/consentement/rejeter" class="jsReturn">
                <?= hidden_return_fields($csrf,'tab-pending','subtab-pd','', '#listings') ?>
                <input type="hidden" name="decision_id" value="<?= (int)$did ?>">
                <button class="btn-ghost-mini" title="Rejeter"><i class="fa-solid fa-xmark"></i></button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>

        <?php foreach (array_slice($queueReceveurs,0,3) as $r):
          $iid   = (int)($r['inscription_id'] ?? $r['id'] ?? 0);
          $pat   = (string)($r['patient_identite'] ?? $r['identite'] ?? '');
          $etn   = (string)($r['etab_nom'] ?? '—'); ?>
          <div class="border rounded-xl p-3 flex items-start justify-between">
            <div>
              <div class="font-bold"><?= h($pat) ?></div>
              <div class="text-sm text-slate-500">Receveur • <?= h($etn) ?></div>
              <div class="text-xs text-slate-400">Inscription #<?= (int)$iid ?></div>
            </div>
            <div class="inline-flex gap-2">
              <form method="post" action="<?= $BP ?>/cndt/inscription/valider" class="jsReturn">
                <?= hidden_return_fields($csrf,'tab-pending','subtab-pr','', '#listings') ?>
                <input type="hidden" name="inscription_id" value="<?= (int)$iid ?>">
                <button class="btn-ghost-mini" title="Valider"><i class="fa-solid fa-check"></i></button>
              </form>
              <form method="post" action="<?= $BP ?>/cndt/inscription/rejeter" class="jsReturn">
                <?= hidden_return_fields($csrf,'tab-pending','subtab-pr','', '#listings') ?>
                <input type="hidden" name="inscription_id" value="<?= (int)$iid ?>">
                <button class="btn-ghost-mini" title="Rejeter"><i class="fa-solid fa-xmark"></i></button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- ================= LISTINGS ================= -->
  <a id="listings"></a>
  <div class="card mb-4" id="listingCard">
    <div class="flex items-center gap-2 mb-3 flex-wrap">
      <h3 class="card-title text-lg"><i class="fa-solid fa-table"></i> Listings</h3>
      <span class="pill"><i class="fa-solid fa-database"></i> Vue consolidée</span>

      <div class="ml-auto flex items-center gap-2 flex-wrap">
        <button id="listExportCSV" class="btn btn-ghost"><i class="fa-solid fa-file-csv"></i> Export</button>
        <button id="listPrint" class="btn btn-ghost"><i class="fa-solid fa-print"></i> Print</button>

        <label class="text-sm text-slate-500">Colonnes
          <select id="colVis" class="input py-1 px-2 text-sm w-auto ml-2">
            <option value="all">Toutes</option>
            <option value="compact">Compact</option>
          </select>
        </label>

        <label class="text-sm text-slate-500">Par page
          <select id="perPage" class="input py-1 px-2 text-sm w-auto ml-2">
            <option>10</option><option selected>20</option><option>50</option><option>100</option>
          </select>
        </label>
      </div>
    </div>

    <!-- Onglets -->
    <div class="flex items-center gap-2 mb-4 flex-wrap">
      <button class="tab-btn active" data-tab="tab-etabs">
        <i class="fa-solid fa-building"></i> Établissements
        <span class="pill"><?= (int)count($etabsActive) ?></span>
        <span class="pill pill-warn"><i class="fa-solid fa-box-archive"></i> <?= (int)count($etabsArch) ?></span>
      </button>

      <button class="tab-btn" data-tab="tab-users">
        <i class="fa-solid fa-users-gear"></i> Utilisateurs
        <span class="pill"><?= (int)count($usersActive) ?></span>
        <span class="pill pill-warn"><i class="fa-solid fa-box-archive"></i> <?= (int)count($usersArch) ?></span>
      </button>

      <button class="tab-btn" data-tab="tab-pending">
        <i class="fa-solid fa-list-check"></i> Validations <span class="pill"><?= (int)$attentesTotal ?></span>
      </button>

      <button class="tab-btn" data-tab="tab-donneurs">
        <i class="fa-solid fa-hand-holding-heart"></i> Donneurs <span class="pill"><?= (int)count($donneurs) ?></span>
      </button>

      <button class="tab-btn" data-tab="tab-receveurs">
        <i class="fa-solid fa-user-injured"></i> Receveurs <span class="pill"><?= (int)count($receveurs) ?></span>
      </button>

      <button class="tab-btn" data-tab="tab-greffons">
        <i class="fa-solid fa-vial"></i> Greffons
        <span class="pill"><?= (int)count($greffonsActive) ?></span>
        <span class="pill pill-warn"><i class="fa-solid fa-box-archive"></i> <?= (int)count($greffonsArch) ?></span>
      </button>
    </div>

    <!-- ============= ÉTABLISSEMENTS (Actifs / Archivés) ============= -->
    <div id="tab-etabs" class="tab-pane">
      <div class="flex items-center gap-2 mb-3 flex-wrap">
        <span class="pill"><i class="fa-solid fa-layer-group"></i> Vue</span>
        <div class="ml-auto flex items-center gap-2">
          <button class="subtab-btn active" data-subtab="subtab-etab-active">
            <i class="fa-solid fa-circle-check"></i> Actifs <span class="pill"><?= (int)count($etabsActive) ?></span>
          </button>
          <button class="subtab-btn" data-subtab="subtab-etab-arch">
            <i class="fa-solid fa-box-archive"></i> Archivés <span class="pill"><?= (int)count($etabsArch) ?></span>
          </button>
        </div>
      </div>

      <!-- Actifs -->
      <div id="subtab-etab-active" class="subtab-pane">
        <?php if (empty($etabsActive)): ?>
          <p class="text-slate-500 text-sm">Aucun établissement actif.</p>
        <?php else: ?>
          <div class="overflow-x-auto print-scope" id="printScope">
            <table class="tbl data-table" data-name="etablissements-actifs">
              <thead>
                <tr>
                  <th class="no-sort" style="width:38px"><input type="checkbox" class="selAll" aria-label="Tout sélectionner"></th>
                  <th data-key="id">#</th>
                  <th data-key="nom">Nom</th>
                  <th data-key="type">Type</th>
                  <th data-key="type_etablissement" class="compact-hide">Nature</th>
                  <th data-key="agrement">Agrément</th>
                  <th data-key="priv">Privilèges</th>
                  <th data-key="nb_users" class="compact-hide">Users</th>
                  <th class="no-sort text-right">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($etabsActive as $e): ?>
                <tr>
                  <td><input type="checkbox" class="rowSel" aria-label="Sélectionner la ligne"></td>
                  <td><span class="pill">#<?= (int)$e['id'] ?></span></td>
                  <td><?= h((string)$e['nom']) ?></td>
                  <td><?= h((string)$e['type']) ?></td>
                  <td class="compact-hide"><?= h((string)($e['type_etablissement'] ?? '')) ?></td>
                  <td><?= ((int)($e['agrement'] ?? 0)===1)?'<span class="pill pill-ok">Oui</span>':'<span class="pill pill-bad">Non</span>' ?></td>
                  <td class="text-sm">
                    <?php if ((int)($e['peu_inscrire_donneur'] ?? 0)===1): ?><span class="pill">donneur</span><?php endif; ?>
                    <?php if ((int)($e['peu_inscrire_receveur'] ?? 0)===1): ?><span class="pill">receveur</span><?php endif; ?>
                    <?php if ((int)($e['peu_transporter'] ?? 0)===1): ?><span class="pill">transport</span><?php endif; ?>
                    <?php if ((int)($e['peu_suivi'] ?? 0)===1): ?><span class="pill">suivi</span><?php endif; ?>
                    <?php if (!empty($e['donor_greffons_set'])): ?><span class="pill"><i class="fa-solid fa-dna"></i> D: <?= h((string)$e['donor_greffons_set']) ?></span><?php endif; ?>
                    <?php if (!empty($e['receiver_greffons_set'])): ?><span class="pill"><i class="fa-solid fa-dna"></i> R: <?= h((string)$e['receiver_greffons_set']) ?></span><?php endif; ?>
                  </td>
                  <td class="compact-hide"><?= (int)($e['nb_users'] ?? 0) ?></td>
                  <td class="text-right">
                    <div class="actions">
                      <button class="act primary editEtab" title="Modifier"
                              data-etab='<?= h(json_encode($e, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)) ?>'>
                        <i class="fa-solid fa-pen"></i>
                      </button>

                      <button class="act warn archiveEtab" title="Archiver" data-id="<?= (int)$e['id'] ?>">
                        <i class="fa-solid fa-box-archive"></i>
                      </button>

                      <button class="act danger delEtab" title="Supprimer" data-id="<?= (int)$e['id'] ?>">
                        <i class="fa-solid fa-trash"></i>
                      </button>
                    </div>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <!-- Archivés -->
      <div id="subtab-etab-arch" class="subtab-pane hidden">
        <?php if (empty($etabsArch)): ?>
          <p class="text-slate-500 text-sm">Aucun établissement archivé.</p>
        <?php else: ?>
          <div class="overflow-x-auto print-scope">
            <table class="tbl data-table" data-name="etablissements-archives">
              <thead>
                <tr>
                  <th class="no-sort" style="width:38px"><input type="checkbox" class="selAll" aria-label="Tout sélectionner"></th>
                  <th data-key="id">#</th>
                  <th data-key="nom">Nom</th>
                  <th data-key="type">Type</th>
                  <th data-key="type_etablissement" class="compact-hide">Nature</th>
                  <th data-key="agrement">Agrément</th>
                  <th data-key="priv" class="compact-hide">Privilèges</th>
                  <th class="no-sort text-right">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($etabsArch as $e): ?>
                <tr>
                  <td><input type="checkbox" class="rowSel"></td>
                  <td><span class="pill pill-warn">#<?= (int)$e['id'] ?></span></td>
                  <td><?= h((string)$e['nom']) ?></td>
                  <td><?= h((string)$e['type']) ?></td>
                  <td class="compact-hide"><?= h((string)($e['type_etablissement'] ?? '')) ?></td>
                  <td><?= ((int)($e['agrement'] ?? 0)===1)?'<span class="pill pill-ok">Oui</span>':'<span class="pill pill-bad">Non</span>' ?></td>
                  <td class="compact-hide text-sm">
                    <?php if ((int)($e['peu_inscrire_donneur'] ?? 0)===1): ?><span class="pill">donneur</span><?php endif; ?>
                    <?php if ((int)($e['peu_inscrire_receveur'] ?? 0)===1): ?><span class="pill">receveur</span><?php endif; ?>
                    <?php if ((int)($e['peu_transporter'] ?? 0)===1): ?><span class="pill">transport</span><?php endif; ?>
                    <?php if ((int)($e['peu_suivi'] ?? 0)===1): ?><span class="pill">suivi</span><?php endif; ?>
                  </td>
                  <td class="text-right">
                    <div class="actions">
                      <button class="act primary restoreEtab" title="Rendre actif" data-id="<?= (int)$e['id'] ?>">
                        <i class="fa-solid fa-rotate-left"></i>
                      </button>
                      <button class="act editEtab" title="Modifier"
                              data-etab='<?= h(json_encode($e, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)) ?>'>
                        <i class="fa-solid fa-pen"></i>
                      </button>
                    </div>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- ============= UTILISATEURS (Actifs / Archivés) ============= -->
    <div id="tab-users" class="tab-pane hidden">
      <div class="flex items-center gap-2 mb-3 flex-wrap">
        <span class="pill"><i class="fa-solid fa-layer-group"></i> Vue</span>
        <div class="ml-auto flex items-center gap-2">
          <button class="subtab-btn active" data-subtab="subtab-users-active" data-users-view="active">
            <i class="fa-solid fa-circle-check"></i> Actifs <span class="pill"><?= (int)count($usersActive) ?></span>
          </button>
          <button class="subtab-btn" data-subtab="subtab-users-arch" data-users-view="archived">
            <i class="fa-solid fa-box-archive"></i> Archivés <span class="pill"><?= (int)count($usersArch) ?></span>
          </button>
        </div>
      </div>

      <!-- Actifs -->
      <div id="subtab-users-active" class="subtab-pane">
        <?php if (empty($usersActive)): ?>
          <p class="text-slate-500 text-sm">Aucun utilisateur actif.</p>
        <?php else: ?>
          <div class="overflow-x-auto print-scope">
            <table class="tbl data-table" data-name="utilisateurs-actifs">
              <thead>
                <tr>
                  <th class="no-sort" style="width:38px"><input type="checkbox" class="selAll" aria-label="Tout sélectionner"></th>
                  <th data-key="id">#</th>
                  <th data-key="nom">Nom</th>
                  <th data-key="prenom">Prénom</th>
                  <th data-key="email" class="compact-hide">Email</th>
                  <th data-key="role">Rôle</th>
                  <th data-key="etab_nom" class="compact-hide">Établissement</th>
                  <th data-key="actif">Statut</th>
                  <th class="no-sort text-right">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($usersActive as $u):
                  $uid     = (int)($u['id'] ?? 0);
                  $actif   = ((int)($u['actif'] ?? 0)===1);
                  $pending = ((int)($u['cndt_validation'] ?? 1) === 0);
                  $email   = (string)($u['email'] ?? '');
                ?>
                <tr data-user-id="<?= $uid ?>">
                  <td><input type="checkbox" class="rowSel" aria-label="Sélectionner la ligne"></td>
                  <td><span class="pill">#<?= $uid ?></span></td>
                  <td><?= h((string)($u['nom'] ?? '')) ?></td>
                  <td><?= h((string)($u['prenom'] ?? '')) ?></td>
                  <td class="compact-hide"><?= h($email) ?></td>
                  <td><?= h((string)($u['role'] ?? '')) ?></td>
                  <td class="compact-hide"><?= h((string)($u['etab_nom'] ?? '—')) ?></td>
                  <td>
                    <?php if ($pending): ?>
                      <span class="pill pill-warn"><i class="fa-solid fa-hourglass-half"></i> En attente</span>
                    <?php else: ?>
                      <?= $actif ? '<span class="pill pill-ok"><i class="fa-solid fa-check"></i> Actif</span>' : '<span class="pill pill-bad"><i class="fa-solid fa-ban"></i> Bloqué</span>' ?>
                    <?php endif; ?>
                  </td>
                  <td class="text-right">
                    <div class="actions">
                      <?php if ($pending): ?>
                        <form method="post" action="<?= $BP ?>/cndt/utilisateur/approve" class="inline jsReturn">
                          <?= hidden_return_fields($csrf,'tab-users','subtab-users-active','active','#listings') ?>
                          <input type="hidden" name="id" value="<?= $uid ?>">
                          <button class="act primary" title="Approuver"><i class="fa-solid fa-user-check"></i></button>
                        </form>

                        <!-- ✅ Email activation (renvoi) -->
                        <button class="act warn sendActivationUser" title="Renvoyer email d’activation" data-id="<?= $uid ?>" data-email="<?= h($email) ?>">
                          <i class="fa-solid fa-envelope-circle-check"></i>
                        </button>
                      <?php endif; ?>

                      <!-- Activer/Bloquer (doit envoyer l’email côté contrôleur) -->
                      <form method="post" action="<?= $BP ?>/cndt/utilisateur/toggle" class="inline jsReturn">
                        <?= hidden_return_fields($csrf,'tab-users','subtab-users-active','active','#listings') ?>
                        <input type="hidden" name="id" value="<?= $uid ?>">
                        <button class="act <?= $actif?'warn':'primary' ?>" title="<?= $actif?'Bloquer':'Activer' ?>">
                          <i class="fa-solid <?= $actif?'fa-user-lock':'fa-user-check' ?>"></i>
                        </button>
                      </form>
                      <!-- Reset MdP -->
                      <button class="act warn resetPwdUser" title="Reset MdP" data-id="<?= $uid ?>" data-email="<?= h($email) ?>">
                        <i class="fa-solid fa-key"></i>
                      </button>

                      <!-- Modifier -->
                      <button class="act primary editUser" title="Modifier"
                              data-user='<?= h(json_encode($u, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)) ?>'>
                        <i class="fa-solid fa-pen"></i>
                      </button>

                      <!-- Archiver -->
                      <button class="act warn archiveUser" title="Archiver" data-id="<?= $uid ?>">
                        <i class="fa-solid fa-box-archive"></i>
                      </button>
                    </div>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <!-- Archivés -->
      <div id="subtab-users-arch" class="subtab-pane hidden">
        <?php if (empty($usersArch)): ?>
          <p class="text-slate-500 text-sm">Aucun utilisateur archivé.</p>
        <?php else: ?>
          <div class="overflow-x-auto print-scope">
            <table class="tbl data-table" data-name="utilisateurs-archives">
              <thead>
                <tr>
                  <th class="no-sort" style="width:38px"><input type="checkbox" class="selAll"></th>
                  <th data-key="id">#</th>
                  <th data-key="nom">Nom</th>
                  <th data-key="prenom">Prénom</th>
                  <th data-key="email" class="compact-hide">Email</th>
                  <th data-key="role">Rôle</th>
                  <th data-key="etab_nom" class="compact-hide">Établissement</th>
                  <th class="no-sort text-right">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($usersArch as $u):
                  $uid   = (int)($u['id'] ?? 0);
                  $email = (string)($u['email'] ?? '');
                ?>
                <tr>
                  <td><input type="checkbox" class="rowSel"></td>
                  <td><span class="pill pill-warn">#<?= $uid ?></span></td>
                  <td><?= h((string)($u['nom'] ?? '')) ?></td>
                  <td><?= h((string)($u['prenom'] ?? '')) ?></td>
                  <td class="compact-hide"><?= h($email) ?></td>
                  <td><?= h((string)($u['role'] ?? '')) ?></td>
                  <td class="compact-hide"><?= h((string)($u['etab_nom'] ?? '—')) ?></td>
                  <td class="text-right">
                    <div class="actions">
                      <button class="act primary restoreUser" title="Rendre actif" data-id="<?= $uid ?>">
                        <i class="fa-solid fa-rotate-left"></i>
                      </button>

                      <button class="act editUser" title="Modifier"
                              data-user='<?= h(json_encode($u, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)) ?>'>
                        <i class="fa-solid fa-pen"></i>
                      </button>

                      <button class="act warn resetPwdUser" title="Reset MdP" data-id="<?= $uid ?>" data-email="<?= h($email) ?>">
                        <i class="fa-solid fa-key"></i>
                      </button>

                      <button class="act warn sendActivationUser" title="Renvoyer email d’activation" data-id="<?= $uid ?>" data-email="<?= h($email) ?>">
                        <i class="fa-solid fa-envelope-circle-check"></i>
                      </button>
                    </div>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- ============= VALIDATIONS ============= -->
    <div id="tab-pending" class="tab-pane hidden">
      <div class="flex items-center gap-2 mb-3 flex-wrap">
        <span class="pill"><i class="fa-solid fa-filter"></i> File d’attente</span>
        <div class="ml-auto flex items-center gap-2">
          <button class="subtab-btn active" data-subtab="subtab-pu"><i class="fa-solid fa-user-check"></i> Utilisateurs <span class="pill"><?= (int)count($pendingUsers) ?></span></button>
          <button class="subtab-btn" data-subtab="subtab-pd"><i class="fa-solid fa-hand-holding-heart"></i> Donneurs <span class="pill"><?= (int)count($queueDonneurs) ?></span></button>
          <button class="subtab-btn" data-subtab="subtab-pr"><i class="fa-solid fa-user-injured"></i> Receveurs <span class="pill"><?= (int)count($queueReceveurs) ?></span></button>
        </div>
      </div>

      <!-- A) Utilisateurs -->
      <div id="subtab-pu" class="subtab-pane">
        <?php if (empty($pendingUsers)): ?>
          <p class="text-slate-500 text-sm">Aucun utilisateur en attente.</p>
        <?php else: ?>
        <div class="overflow-x-auto print-scope">
          <table class="tbl data-table" data-name="validations-utilisateurs">
            <thead>
              <tr>
                <th class="no-sort" style="width:38px"><input type="checkbox" class="selAll"></th>
                <th data-key="id">#</th><th data-key="nom">Nom</th><th data-key="prenom">Prénom</th>
                <th data-key="email" class="compact-hide">Email</th>
                <th data-key="role">Rôle</th>
                <th data-key="etab_nom" class="compact-hide">Établissement</th>
                <th class="no-sort text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($pendingUsers as $u): ?>
              <tr>
                <td><input type="checkbox" class="rowSel"></td>
                <td><span class="pill">#<?= (int)$u['id'] ?></span></td>
                <td><?= h((string)$u['nom']) ?></td>
                <td><?= h((string)$u['prenom']) ?></td>
                <td class="compact-hide"><?= h((string)$u['email']) ?></td>
                <td><?= h((string)$u['role']) ?></td>
                <td class="compact-hide"><?= h((string)($u['etab_nom'] ?? '—')) ?></td>
                <td class="text-right">
                  <div class="actions">
                    <form method="post" action="<?= $BP ?>/cndt/utilisateur/approve" class="inline jsReturn">
                      <?= hidden_return_fields($csrf,'tab-pending','subtab-pu','', '#listings') ?>
                      <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                      <button class="act primary" title="Valider"><i class="fa-solid fa-check"></i></button>
                    </form>
                    <form method="post" action="<?= $BP ?>/cndt/utilisateur/reject" class="inline jsReturn">
                      <?= hidden_return_fields($csrf,'tab-pending','subtab-pu','', '#listings') ?>
                      <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                      <button class="act danger" title="Rejeter"><i class="fa-solid fa-xmark"></i></button>
                    </form>

                    <button class="act warn sendActivationUser" title="Renvoyer email d’activation"
                            data-id="<?= (int)$u['id'] ?>" data-email="<?= h((string)$u['email']) ?>">
                      <i class="fa-solid fa-envelope-circle-check"></i>
                    </button>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>

      <!-- B) Donneurs -->
      <div id="subtab-pd" class="subtab-pane hidden">
        <?php if (empty($queueDonneurs)): ?>
          <p class="text-slate-500 text-sm">Aucun consentement en attente.</p>
        <?php else: ?>
        <div class="overflow-x-auto print-scope">
          <table class="tbl data-table" data-name="validations-donneurs">
            <thead>
              <tr>
                <th class="no-sort" style="width:38px"><input type="checkbox" class="selAll"></th>
                <th data-key="decision_id"># décision</th>
                <th data-key="identite">Identité</th>
                <th data-key="etab_nom" class="compact-hide">Établissement</th>
                <th data-key="date_maj">Dernière maj</th>
                <th class="no-sort text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($queueDonneurs as $d):
                $did   = (int)($d['decision_id'] ?? $d['id'] ?? 0);
                $ident = (string)($d['donneur_identite'] ?? $d['identite'] ?? '');
                $etn   = (string)($d['etab_nom'] ?? '—');
                $maj   = (string)($d['date_maj'] ?? $d['date_decision'] ?? '');
              ?>
              <tr>
                <td><input type="checkbox" class="rowSel"></td>
                <td><span class="pill">#<?= (int)$did ?></span></td>
                <td><?= h($ident) ?></td>
                <td class="compact-hide"><?= h($etn) ?></td>
                <td><?= h($maj) ?></td>
                <td class="text-right">
                  <div class="actions">
                    <form method="post" action="<?= $BP ?>/cndt/consentement/valider" class="inline jsReturn">
                      <?= hidden_return_fields($csrf,'tab-pending','subtab-pd','', '#listings') ?>
                      <input type="hidden" name="decision_id" value="<?= (int)$did ?>">
                      <button class="act primary" title="Valider"><i class="fa-solid fa-check"></i></button>
                    </form>
                    <form method="post" action="<?= $BP ?>/cndt/consentement/rejeter" class="inline jsReturn">
                      <?= hidden_return_fields($csrf,'tab-pending','subtab-pd','', '#listings') ?>
                      <input type="hidden" name="decision_id" value="<?= (int)$did ?>">
                      <button class="act danger" title="Rejeter"><i class="fa-solid fa-xmark"></i></button>
                    </form>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>

      <!-- C) Receveurs -->
      <div id="subtab-pr" class="subtab-pane hidden">
        <?php if (empty($queueReceveurs)): ?>
          <p class="text-slate-500 text-sm">Aucun dossier receveur en attente.</p>
        <?php else: ?>
        <div class="overflow-x-auto print-scope">
          <table class="tbl data-table" data-name="validations-receveurs">
            <thead>
              <tr>
                <th class="no-sort" style="width:38px"><input type="checkbox" class="selAll"></th>
                <th data-key="inscription_id"># inscription</th>
                <th data-key="patient">Patient</th>
                <th data-key="etab_nom" class="compact-hide">Établissement</th>
                <th data-key="date_maj">Dernière maj</th>
                <th class="no-sort text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($queueReceveurs as $r):
                $iid = (int)($r['inscription_id'] ?? $r['id'] ?? 0);
                $pat = (string)($r['patient_identite'] ?? $r['identite'] ?? '');
                $etn = (string)($r['etab_nom'] ?? '—');
                $maj = (string)($r['date_maj'] ?? '');
              ?>
              <tr>
                <td><input type="checkbox" class="rowSel"></td>
                <td><span class="pill">#<?= (int)$iid ?></span></td>
                <td><?= h($pat) ?></td>
                <td class="compact-hide"><?= h($etn) ?></td>
                <td><?= h($maj) ?></td>
                <td class="text-right">
                  <div class="actions">
                    <form method="post" action="<?= $BP ?>/cndt/inscription/valider" class="inline jsReturn">
                      <?= hidden_return_fields($csrf,'tab-pending','subtab-pr','', '#listings') ?>
                      <input type="hidden" name="inscription_id" value="<?= (int)$iid ?>">
                      <button class="act primary" title="Valider"><i class="fa-solid fa-check"></i></button>
                    </form>
                    <form method="post" action="<?= $BP ?>/cndt/inscription/rejeter" class="inline jsReturn">
                      <?= hidden_return_fields($csrf,'tab-pending','subtab-pr','', '#listings') ?>
                      <input type="hidden" name="inscription_id" value="<?= (int)$iid ?>">
                      <button class="act danger" title="Rejeter"><i class="fa-solid fa-xmark"></i></button>
                    </form>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- DONNEURS -->
    <div id="tab-donneurs" class="tab-pane hidden">
      <?php if (empty($donneurs)): ?><p class="text-slate-500 text-sm">—</p>
      <?php else: ?>
      <div class="overflow-x-auto print-scope">
        <table class="tbl data-table" data-name="donneurs">
          <thead>
            <tr>
              <th class="no-sort" style="width:38px"><input type="checkbox" class="selAll"></th>
              <th data-key="id">#</th>
              <th data-key="identite">Identité</th>
              <th data-key="consent">Consentement</th>
              <th data-key="etab_nom" class="compact-hide">Établissement</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($donneurs as $d):
            $consent = (string)($d['consentement_ou_refus_enregistre'] ?? '');
            if ((int)($d['cndt_validation'] ?? 0) === 1) { $consent = 'Validé CNDT'; }
          ?>
            <tr>
              <td><input type="checkbox" class="rowSel"></td>
              <td><span class="pill">#<?= (int)$d['id'] ?></span></td>
              <td><?= h((string)($d['identite'] ?? '')) ?></td>
              <td><?= h($consent) ?></td>
              <td class="compact-hide"><?= h((string)($d['etab_nom'] ?? '—')) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>

    <!-- RECEVEURS -->
    <div id="tab-receveurs" class="tab-pane hidden">
      <?php if (empty($receveurs)): ?><p class="text-slate-500 text-sm">—</p>
      <?php else: ?>
      <div class="overflow-x-auto print-scope">
        <table class="tbl data-table" data-name="receveurs">
          <thead>
            <tr>
              <th class="no-sort" style="width:38px"><input type="checkbox" class="selAll"></th>
              <th data-key="inscription_id">Inscription</th>
              <th data-key="patient_identite">Patient</th>
              <th data-key="score_total">Score</th>
              <th data-key="type_pathologie" class="compact-hide">Pathologie</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($receveurs as $r): ?>
            <tr>
              <td><input type="checkbox" class="rowSel"></td>
              <td><span class="pill">#<?= (int)($r['inscription_id'] ?? 0) ?></span></td>
              <td><?= h((string)($r['patient_identite'] ?? '')) ?></td>
              <td><?= h((string)($r['score_total'] ?? '')) ?></td>
              <td class="compact-hide"><?= h((string)($r['type_pathologie'] ?? '')) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>

    <!-- ============= GREFFONS (Actifs / Archivés) ============= -->
    <div id="tab-greffons" class="tab-pane hidden">
      <div class="flex items-center gap-2 mb-3 flex-wrap">
        <span class="pill"><i class="fa-solid fa-layer-group"></i> Vue</span>
        <div class="ml-auto flex items-center gap-2">
          <button class="subtab-btn active" data-subtab="subtab-greffon-active">
            <i class="fa-solid fa-circle-check"></i> Actifs <span class="pill"><?= (int)count($greffonsActive) ?></span>
          </button>
          <button class="subtab-btn" data-subtab="subtab-greffon-arch">
            <i class="fa-solid fa-box-archive"></i> Archivés <span class="pill"><?= (int)count($greffonsArch) ?></span>
          </button>
        </div>
      </div>

      <!-- Actifs -->
      <div id="subtab-greffon-active" class="subtab-pane">
        <?php if (empty($greffonsActive)): ?>
          <p class="text-slate-500 text-sm">—</p>
        <?php else: ?>
        <div class="overflow-x-auto print-scope">
          <table class="tbl data-table" data-name="greffons-actifs">
            <thead>
              <tr>
                <th class="no-sort" style="width:38px"><input type="checkbox" class="selAll"></th>
                <th data-key="greffon_id">#</th>
                <th data-key="donneur_identite">Donneur</th>
                <th data-key="date_heure_deces_constate" class="compact-hide">Décès constaté</th>
                <th data-key="statut">Statut</th>
                <th class="no-sort text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
            <?php foreach ($greffonsActive as $g):
              $gid = (int)($g['greffon_id'] ?? $g['id'] ?? 0);
            ?>
              <tr>
                <td><input type="checkbox" class="rowSel"></td>
                <td><span class="pill">#<?= $gid ?></span></td>
                <td><?= h((string)($g['donneur_identite'] ?? '')) ?></td>
                <td class="compact-hide"><?= h((string)($g['date_heure_deces_constate'] ?? '')) ?></td>
                <td><?= h((string)($g['statut'] ?? '')) ?></td>
                <td class="text-right">
                  <div class="actions">
                    <button class="act primary editGreffon" title="Modifier"
                            data-greffon='<?= h(json_encode($g, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)) ?>'>
                      <i class="fa-solid fa-pen"></i>
                    </button>
                    <button class="act warn archiveGreffon" title="Archiver" data-id="<?= $gid ?>">
                      <i class="fa-solid fa-box-archive"></i>
                    </button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>

      <!-- Archivés -->
      <div id="subtab-greffon-arch" class="subtab-pane hidden">
        <?php if (empty($greffonsArch)): ?>
          <p class="text-slate-500 text-sm">Aucun greffon archivé.</p>
        <?php else: ?>
        <div class="overflow-x-auto print-scope">
          <table class="tbl data-table" data-name="greffons-archives">
            <thead>
              <tr>
                <th class="no-sort" style="width:38px"><input type="checkbox" class="selAll"></th>
                <th data-key="greffon_id">#</th>
                <th data-key="donneur_identite">Donneur</th>
                <th data-key="statut">Statut</th>
                <th class="no-sort text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
            <?php foreach ($greffonsArch as $g):
              $gid = (int)($g['greffon_id'] ?? $g['id'] ?? 0);
            ?>
              <tr>
                <td><input type="checkbox" class="rowSel"></td>
                <td><span class="pill pill-warn">#<?= $gid ?></span></td>
                <td><?= h((string)($g['donneur_identite'] ?? '')) ?></td>
                <td><?= h((string)($g['statut'] ?? '')) ?></td>
                <td class="text-right">
                  <div class="actions">
                    <button class="act primary restoreGreffon" title="Rendre actif" data-id="<?= $gid ?>">
                      <i class="fa-solid fa-rotate-left"></i>
                    </button>
                    <button class="act editGreffon" title="Modifier"
                            data-greffon='<?= h(json_encode($g, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)) ?>'>
                      <i class="fa-solid fa-pen"></i>
                    </button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Pagination -->
    <div class="flex items-center justify-between pt-4">
      <div class="text-sm text-slate-500"><span id="pageInfo">0–0 / 0</span></div>
      <div class="flex items-center gap-2">
        <button id="prevPage" class="btn-ghost" aria-label="Page précédente"><i class="fa-solid fa-chevron-left"></i></button>
        <button id="nextPage" class="btn-ghost" aria-label="Page suivante"><i class="fa-solid fa-chevron-right"></i></button>
      </div>
    </div>
  </div>
</section>

<!-- ============================== MODALE PROFIL ============================== -->
<div id="profileModal" class="hidden fixed inset-0 bg-black/50 z-50 grid place-items-center p-4" role="dialog" aria-modal="true" aria-labelledby="profileTitle">
  <div class="relative bg-white border-2 border-teal-500 rounded-2xl p-6 w-full max-w-lg">
    <button id="closeProfile" class="absolute top-3 right-3"><i class="fa-solid fa-circle-xmark fa-lg"></i></button>
    <h2 id="profileTitle" class="text-xl mb-4 flex items-center gap-2 text-teal-600">
      <i class="fa-solid fa-user-gear"></i> Mon profil
    </h2>

    <form method="post" action="<?= $BP ?>/cndt/profil/update" class="space-y-3 jsReturn" autocomplete="off">
      <?= hidden_return_fields($csrf,'tab-etabs','subtab-etab-active','', '#') ?>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="field">
          <label for="pfPrenom">Prénom</label>
          <input id="pfPrenom" type="text" name="prenom" class="input" value="<?= h((string)$profil['prenom']) ?>" required style="padding-left:1rem">
        </div>
        <div class="field">
          <label for="pfNom">Nom</label>
          <input id="pfNom" type="text" name="nom" class="input" value="<?= h((string)$profil['nom']) ?>" required style="padding-left:1rem">
        </div>
      </div>

      <div class="field">
        <label for="pfEmail">Email</label>
        <input id="pfEmail" type="email" name="email" class="input" value="<?= h((string)$profil['email']) ?>" required style="padding-left:1rem">
      </div>

      <div class="field">
        <label for="pfTel">Téléphone</label>
        <input id="pfTel" type="tel" name="telephone" class="input" value="<?= h((string)$profil['telephone']) ?>" placeholder="+221XXXXXXXXX" style="padding-left:1rem">
      </div>

      <div class="field">
        <label for="pfPwd">Nouveau mot de passe (optionnel)</label>
        <input id="pfPwd" type="password" name="password" class="input" placeholder="Laisser vide pour ne pas changer" style="padding-left:1rem">
      </div>

      <div class="flex justify-end gap-3 pt-1">
        <button type="button" id="cancelProfile" class="btn-secondary">Annuler</button>
        <button type="submit" class="btn-primary">Enregistrer</button>
      </div>
    </form>
  </div>
</div>

<!-- ============================== MODALE ÉTABLISSEMENT ============================== -->
<div id="etabModal" class="hidden fixed inset-0 bg-black/50 z-50 grid place-items-center p-4" role="dialog" aria-modal="true" aria-labelledby="etabTitle">
  <div class="relative bg-white border-2 border-teal-500 rounded-2xl p-6 w-full max-w-2xl">
    <button id="closeEtab" class="absolute top-3 right-3"><i class="fa-solid fa-circle-xmark fa-lg"></i></button>
    <h2 id="etabTitle" class="text-xl mb-4 flex items-center gap-2 text-teal-600">
      <i class="fa-solid fa-building"></i> <span id="etabTitleText">Nouvel établissement</span>
    </h2>

    <form id="etabForm" method="post" action="<?= $BP ?>/cndt/etablissement/create" class="space-y-3 jsReturn" autocomplete="off" novalidate>
      <?= hidden_return_fields($csrf,'tab-etabs','subtab-etab-active','', '#listings') ?>
      <input type="hidden" name="id" id="etabId">

      <div>
        <label for="etabNom" class="font-semibold">Nom de l’établissement</label>
        <div class="relative mt-1">
          <i class="fa-solid fa-tag" style="position:absolute;left:.8rem;top:50%;transform:translateY(-50%);color:#94a3b8"></i>
          <input type="text" name="nom" id="etabNom" required class="input" style="padding-left:2.3rem" placeholder="Nom établissement">
          <div id="etabNomSuggest"
     class="hidden"
     style="position:absolute;left:0;right:0;top:calc(100% + 6px);z-index:60;
            background:#fff;border:1px solid #e2e8f0;border-radius:14px;
            box-shadow:0 18px 45px rgba(2,6,23,.10);overflow:hidden;">
</div>

        </div>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div>
          <label for="etabType" class="font-semibold">Type</label>
          <select name="type" id="etabType" class="input" required>
            <option value="HOPITAL">Hôpital</option>
            <option value="LABORATOIRE">Laboratoire</option>
          </select>
        </div>

        <div id="natureWrap" style="display:none">
          <label for="etabNature" class="font-semibold">Nature</label>
          <select name="type_etablissement" id="etabNature" class="input">
            <option value="LABORATOIRE">Interne</option>
            <option value="SANITAIRE">Externe</option>
            <option value="CNDT">CNDT</option>
          </select>
        </div>
      </div>

      <label class="inline-flex items-center gap-2 mt-1">
        <input type="checkbox" name="agrement" id="etabAgr" class="accent-teal-600" checked> Agrément accordé
      </label>

      <fieldset class="border p-3 rounded-lg">
        <legend class="text-sm font-semibold text-slate-700">
          <i class="fa-solid fa-key mr-1"></i> Privilèges établissement
        </legend>

        <div id="privHospital" class="grid grid-cols-2 gap-2">
          <label class="inline-flex items-center gap-2">
            <input type="checkbox" name="peu_inscrire_donneur" id="etab_d" class="accent-teal-600"> Donneur
          </label>
          <label class="inline-flex items-center gap-2">
            <input type="checkbox" name="peu_inscrire_receveur" id="etab_r" class="accent-teal-600"> Receveur
          </label>

          <!-- ✅ Correctif: le JS et le listing utilisent peu_suivi → on l’ajoute bien au formulaire -->
          <label class="inline-flex items-center gap-2">
            <input type="checkbox" name="peu_suivi" id="etab_s" class="accent-teal-600"> Suivi
          </label>
        </div>

        <div id="privLab" class="mt-2" style="display:none">
          <label class="inline-flex items-center gap-2" id="labTransportRow">
            <input type="checkbox" name="peu_transporter" id="etab_t" class="accent-teal-600"> Peut transporter
          </label>
          <div id="labInterneInfo" class="text-xs text-slate-600 mt-2 hidden">CNDT assure le transport (interne).</div>
        </div>

        <div id="greffonWrap" class="mt-3 hidden">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div id="donorGreffons" class="border rounded-lg p-3 hidden">
              <div class="font-semibold mb-2"><i class="fa-solid fa-dna"></i> Organes (Donneur)</div>
              <div class="grid grid-cols-2 gap-2 text-sm">
                <?php foreach ($GREFFONS as $g): ?>
                  <label class="inline-flex items-center gap-2"><input type="checkbox" name="donor_greffons[]" value="<?= h($g) ?>"> <?= h($g) ?></label>
                <?php endforeach; ?>
              </div>
            </div>
            <div id="receiverGreffons" class="border rounded-lg p-3 hidden">
              <div class="font-semibold mb-2"><i class="fa-solid fa-dna"></i> Organes (Receveur)</div>
              <div class="grid grid-cols-2 gap-2 text-sm">
                <?php foreach ($GREFFONS as $g): ?>
                  <label class="inline-flex items-center gap-2"><input type="checkbox" name="receiver_greffons[]" value="<?= h($g) ?>"> <?= h($g) ?></label>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
          <p class="text-xs text-slate-600 mt-2">Pour ajouter un organe, contacter l’administrateur CNDT.</p>
        </div>
      </fieldset>

      <div class="flex justify-end gap-3">
        <button type="button" id="cancelEtab" class="btn-secondary">Annuler</button>
        <button type="submit" class="btn-primary">Enregistrer</button>
      </div>
    </form>
  </div>
</div>

<!-- ============================== MODALE ADMIN SECTORIEL ============================== -->
<div id="adminModal" class="hidden fixed inset-0 bg-black/50 z-50 grid place-items-center p-4" role="dialog" aria-modal="true">
  <div class="relative bg-white border-2 border-teal-500 rounded-2xl p-6 w-full max-w-lg">
    <button id="closeAdmin" class="absolute top-3 right-3"><i class="fa-solid fa-circle-xmark fa-lg"></i></button>
    <h2 class="text-xl mb-4 flex items-center gap-2 text-teal-600">
      <i class="fa-solid fa-user-shield"></i> Nouvel admin sectoriel
    </h2>

    <form method="post" action="<?= $BP ?>/cndt/admin-secteur/create" class="space-y-3 jsReturn" autocomplete="off">
      <?= hidden_return_fields($csrf,'tab-users','subtab-users-active','active','#listings') ?>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div>
          <label class="font-semibold" for="admPrenom">Prénom</label>
          <input id="admPrenom" type="text" name="prenom" class="input" required style="padding-left:1rem">
        </div>
        <div>
          <label class="font-semibold" for="admNom">Nom</label>
          <input id="admNom" type="text" name="nom" class="input" required style="padding-left:1rem">
        </div>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div>
          <label class="font-semibold" for="admEmail">Email</label>
          <input id="admEmail" type="email" name="email" class="input" required style="padding-left:1rem">
        </div>
        <div>
          <label class="font-semibold" for="admTel">Téléphone</label>
          <input id="admTel" type="tel" name="telephone" class="input" placeholder="+221XXXXXXXXX" style="padding-left:1rem">
        </div>
      </div>

      <div>
        <label class="font-semibold" for="admPwd">Mot de passe (optionnel)</label>
        <input id="admPwd" type="password" name="password" class="input" placeholder="Laisser vide pour générer" style="padding-left:1rem">
      </div>

      <div class="relative">
        <label class="font-semibold" for="adminEtabAC">Établissement</label>
        <input type="text" id="adminEtabAC" class="input" placeholder="Tapez pour rechercher…" style="padding-left:1rem">
        <div id="adminEtabACList" class="hidden absolute bg-white border rounded-lg mt-1 p-1 max-h-56 overflow-auto w-full" style="z-index:60"></div>
        <input type="hidden" name="etablissement_id" id="adminEtabId" required>
        <div class="text-xs text-slate-600 mt-1">Utilise la liste des établissements déjà créés.</div>
      </div>

      <label class="inline-flex items-center gap-2">
        <input type="checkbox" name="actif" class="accent-teal-600" checked> Activer le compte
      </label>

      <div class="flex justify-end gap-3">
        <button type="button" id="cancelAdmin" class="btn-secondary">Annuler</button>
        <button type="submit" class="btn-primary">Créer</button>
      </div>
    </form>
  </div>
</div>

<!-- ============================== MODALE MODIFIER UTILISATEUR ============================== -->
<div id="userModal" class="hidden fixed inset-0 bg-black/50 z-50 grid place-items-center p-4" role="dialog" aria-modal="true" aria-labelledby="userTitle">
  <div class="relative bg-white border-2 border-teal-500 rounded-2xl p-6 w-full max-w-2xl">
    <button id="closeUser" class="absolute top-3 right-3"><i class="fa-solid fa-circle-xmark fa-lg"></i></button>
    <h2 id="userTitle" class="text-xl mb-4 flex items-center gap-2 text-teal-600">
      <i class="fa-solid fa-users-gear"></i> <span id="userTitleText">Modifier utilisateur</span>
    </h2>

    <form id="userForm" method="post" action="<?= $BP ?>/cndt/utilisateur/update" class="space-y-3 jsReturn" autocomplete="off">
      <?= hidden_return_fields($csrf,'tab-users','subtab-users-active','active','#listings') ?>
      <input type="hidden" name="id" id="userId">

      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="field">
          <label for="uPrenom">Prénom</label>
          <input id="uPrenom" type="text" name="prenom" class="input" required style="padding-left:1rem">
        </div>
        <div class="field">
          <label for="uNom">Nom</label>
          <input id="uNom" type="text" name="nom" class="input" required style="padding-left:1rem">
        </div>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="field">
          <label for="uEmail">Email</label>
          <input id="uEmail" type="email" name="email" class="input" required style="padding-left:1rem">
        </div>
        <div class="field">
          <label for="uTel">Téléphone</label>
          <input id="uTel" type="tel" name="telephone" class="input" placeholder="+221XXXXXXXXX" style="padding-left:1rem">
        </div>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="field">
          <label for="uRole">Rôle</label>
          <select id="uRole" name="role" class="input" required>
            <option value="ADMIN">ADMIN</option>
            <option value="CNDT">CNDT</option>
            <option value="ADMIN_SECTORIEL">ADMIN_SECTORIEL</option>
            <option value="DIRECTEUR">DIRECTEUR</option>
            <option value="MEDECIN_SUIVI">MEDECIN_SUIVI</option>
            <option value="MEDECIN_PRELEVEMENT">MEDECIN_PRELEVEMENT</option>
            <option value="MEDECIN_CONSENTEMENT">MEDECIN_CONSENTEMENT</option>
            <option value="MEDECIN_RECEVEUR">MEDECIN_RECEVEUR</option>
            <option value="MEDECIN_TRANSPORT">MEDECIN_TRANSPORT</option>
          </select>
        </div>

        <div class="field">
          <label for="uActif">Statut</label>
          <label class="inline-flex items-center gap-2 mt-2">
            <input id="uActif" type="checkbox" name="actif" value="1" class="accent-teal-600">
            Compte actif
          </label>
          <p class="text-xs text-slate-500 mt-1">Si décoché: l’utilisateur est bloqué (accès refusé).</p>
        </div>
      </div>

      <div class="relative">
        <label class="font-semibold" for="userEtabAC">Établissement</label>
        <input type="text" id="userEtabAC" class="input" placeholder="Tapez pour rechercher…" style="padding-left:1rem">
        <div id="userEtabACList" class="hidden absolute bg-white border rounded-lg mt-1 p-1 max-h-56 overflow-auto w-full" style="z-index:60"></div>
        <input type="hidden" name="etablissement_id" id="userEtabId">
        <div class="text-xs text-slate-600 mt-1">Obligatoire pour ADMIN_SECTORIEL / DIRECTEUR. Optionnel pour MEDECIN_*.</div>
      </div>

      <fieldset class="border p-3 rounded-lg">
        <legend class="text-sm font-semibold text-slate-700">
          <i class="fa-solid fa-key mr-1"></i> Privilèges utilisateur
        </legend>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-sm">
          <label class="inline-flex items-center gap-2">
            <input type="checkbox" name="u_peu_inscrire_donneur" id="u_pd" class="accent-teal-600">
            Peut inscrire donneur
          </label>
          <label class="inline-flex items-center gap-2">
            <input type="checkbox" name="u_peu_inscrire_receveur" id="u_pr" class="accent-teal-600">
            Peut inscrire receveur
          </label>
          <label class="inline-flex items-center gap-2">
            <input type="checkbox" name="u_peu_prelever" id="u_pp" class="accent-teal-600">
            Peut prélever
          </label>
          <label class="inline-flex items-center gap-2">
            <input type="checkbox" name="u_peu_transporter" id="u_pt" class="accent-teal-600">
            Peut transporter
          </label>
          <label class="inline-flex items-center gap-2">
            <input type="checkbox" name="u_peu_suivi" id="u_ps" class="accent-teal-600">
            Peut faire le suivi
          </label>
        </div>

        <p class="text-xs text-slate-600 mt-2">
          ⚠️ Les privilèges effectifs doivent être “clampés” côté serveur par intersection avec les privilèges établissement.
        </p>
      </fieldset>

      <div class="flex justify-end gap-3">
        <button type="button" id="cancelUser" class="btn-secondary">Annuler</button>
        <button type="submit" class="btn-primary">Enregistrer</button>
      </div>
    </form>
  </div>
</div>

<!-- ============================== MODALE GREFFON ============================== -->
<div id="greffonModal" class="hidden fixed inset-0 bg-black/50 z-50 grid place-items-center p-4" role="dialog" aria-modal="true" aria-labelledby="greffonTitle">
  <div class="relative bg-white border-2 border-teal-500 rounded-2xl p-6 w-full max-w-2xl">
    <button id="closeGreffon" class="absolute top-3 right-3"><i class="fa-solid fa-circle-xmark fa-lg"></i></button>
    <h2 id="greffonTitle" class="text-xl mb-4 flex items-center gap-2 text-teal-600">
      <i class="fa-solid fa-vial"></i> <span id="greffonTitleText">Modifier greffon</span>
    </h2>

    <form id="greffonForm" method="post" action="<?= $BP ?>/cndt/greffon/update" class="space-y-3 jsReturn" autocomplete="off">
      <?= hidden_return_fields($csrf,'tab-greffons','subtab-greffon-active','', '#listings') ?>
      <input type="hidden" name="greffon_id" id="greffonId">

      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="field">
          <label for="gStatut">Statut</label>
          <input id="gStatut" type="text" name="statut" class="input" style="padding-left:1rem" placeholder="Ex: EN_COURS / LIVRE / UTILISE / ...">
        </div>
        <div class="field">
          <label for="gDonneur">Donneur</label>
          <input id="gDonneur" type="text" class="input" style="padding-left:1rem" disabled>
        </div>
      </div>

      <div class="flex justify-end gap-3">
        <button type="button" id="cancelGreffon" class="btn-secondary">Annuler</button>
        <button type="submit" class="btn-primary">Enregistrer</button>
      </div>
    </form>
  </div>
</div>

<!-- ============================== FORMS “EMAIL ACTIONS” (POST) ============================== -->
<form id="formResetPwd" method="post" action="<?= $BP ?>/cndt/utilisateur/reset-password" class="hidden jsReturn">
  <?= hidden_return_fields($csrf,'tab-users','subtab-users-active','active','#listings') ?>
  <input type="hidden" name="id" id="resetPwdId">
</form>

<form id="formSendActivation" method="post" action="<?= $BP ?>/cndt/utilisateur/send-activation" class="hidden jsReturn">
  <?= hidden_return_fields($csrf,'tab-users','subtab-users-active','active','#listings') ?>
  <input type="hidden" name="id" id="sendActivationId">
</form>

<form id="formNotifyStatus" method="post" action="<?= $BP ?>/cndt/utilisateur/notify-status" class="hidden jsReturn">
  <?= hidden_return_fields($csrf,'tab-users','subtab-users-active','active','#listings') ?>
  <input type="hidden" name="id" id="notifyStatusId">
  <input type="hidden" name="status" id="notifyStatusValue">
</form>

<script>
(() => {
  const $ = (s, r=document) => r.querySelector(s);
  const $$ = (s, r=document) => Array.from(r.querySelectorAll(s));

  const ETABS = <?= json_encode($etabsLight, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;

  const state = {
    tab: 'tab-etabs',
    subtab: 'subtab-etab-active',
    users_view: 'active',
    hash: '#listings',
    perPage: 20,
    page: 1,
    q: '',
    sortKey: '',
    sortDir: 'asc',
    compact: false,
  };

  const meta = document.querySelector('div[data-qstab]');
  const qsTab = meta?.dataset.qstab || '';
  const qsSubtab = meta?.dataset.qssubtab || '';
  const qsUsersView = meta?.dataset.qsusersview || '';

  function show(el){ el && el.classList.remove('hidden'); }
  function hide(el){ el && el.classList.add('hidden'); }
  function clamp(n,min,max){ return Math.max(min, Math.min(max,n)); }

  function syncReturnFields(){
    $$('.jsReturn').forEach(f => {
      const t = f.querySelector('input[name="return_tab"]'); if (t) t.value = state.tab;
      const st = f.querySelector('input[name="return_subtab"]'); if (st) st.value = state.subtab;
      const uv = f.querySelector('input[name="return_users_view"]'); if (uv) uv.value = state.users_view;
      const h = f.querySelector('input[name="return_hash"]'); if (h) h.value = state.hash;
    });
  }

  // Tabs
  const tabBtns = $$('.tab-btn');
  const tabPanes = $$('.tab-pane');

  function openTab(tabId){
    state.tab = tabId;
    state.page = 1;

    tabBtns.forEach(b => b.classList.toggle('active', b.dataset.tab === tabId));
    tabPanes.forEach(p => p.classList.toggle('hidden', p.id !== tabId));

    if(tabId === 'tab-etabs') state.subtab = 'subtab-etab-active';
    if(tabId === 'tab-users') state.subtab = (state.users_view === 'archived') ? 'subtab-users-arch' : 'subtab-users-active';
    if(tabId === 'tab-pending') state.subtab = 'subtab-pu';
    if(tabId === 'tab-greffons') state.subtab = 'subtab-greffon-active';

    syncReturnFields();
    renderTable();
    attachSortHandlers();
  }

  tabBtns.forEach(b => b.addEventListener('click', () => { openTab(b.dataset.tab); location.hash = '#listings'; }));

  // Sidebar open tab
  $$('.navlink.sub').forEach(a => a.addEventListener('click', () => {
    const t = a.dataset.openTab;
    if (t) openTab(t);
  }));

  // Subtabs
  function openSubtab(subId){
    state.subtab = subId;

    const subBtn = document.querySelector(`.subtab-btn[data-subtab="${subId}"]`);
    if(subBtn?.dataset.usersView) state.users_view = subBtn.dataset.usersView;

    const pane = document.getElementById(state.tab);
    if(!pane) return;

    $$('.subtab-btn', pane).forEach(b => b.classList.toggle('active', b.dataset.subtab === subId));
    $$('.subtab-pane', pane).forEach(p => p.classList.toggle('hidden', p.id !== subId));

    state.page = 1;
    syncReturnFields();
    renderTable();
    attachSortHandlers();
  }

  $$('.subtab-btn').forEach(b => b.addEventListener('click', () => openSubtab(b.dataset.subtab)));

  // Search
  const search = $('#globalSearch');
  search?.addEventListener('input', () => {
    state.q = (search.value || '').trim().toLowerCase();
    state.page = 1;
    renderTable();
  });

  // Column visibility
  const colVis = $('#colVis');
  colVis?.addEventListener('change', () => {
    state.compact = (colVis.value === 'compact');
    $$('.compact-hide').forEach(td => td.classList.toggle('compact-on', state.compact));
  });

  // Per page
  const perPage = $('#perPage');
  perPage?.addEventListener('change', () => {
    state.perPage = parseInt(perPage.value,10) || 20;
    state.page = 1;
    renderTable();
  });

  function getActiveTable(){
    const pane = document.getElementById(state.tab);
    if(!pane) return null;
    const sub = pane.querySelector(`.subtab-pane:not(.hidden)`);
    const scope = sub || pane;
    return scope.querySelector('table.data-table');
  }

  function attachSortHandlers(){
    const tbl = getActiveTable();
    if(!tbl) return;
    $$('thead th', tbl).forEach(th => {
      if(th.classList.contains('no-sort')) return;
      th.onclick = () => {
        const key = th.dataset.key || '';
        if(!key) return;
        if(state.sortKey === key) state.sortDir = (state.sortDir === 'asc') ? 'desc' : 'asc';
        else { state.sortKey = key; state.sortDir = 'asc'; }
        state.page = 1;
        renderTable();
      };
    });
  }

  $('#prevPage')?.addEventListener('click', () => { state.page = Math.max(1, state.page - 1); renderTable(); });
  $('#nextPage')?.addEventListener('click', () => { state.page = state.page + 1; renderTable(); });

  function renderTable(){
    const tbl = getActiveTable();
    if(!tbl){ $('#pageInfo') && ($('#pageInfo').textContent = '0–0 / 0'); return; }

    const rows = $$('tbody tr', tbl);
    let list = rows.map(r => ({ el: r, text: r.innerText.toLowerCase() }));

    if(state.q) list = list.filter(x => x.text.includes(state.q));

    if(state.sortKey){
      const allTh = $$('thead th', tbl);
      const realTdIndex = allTh.findIndex(th => th.dataset.key === state.sortKey);
      if(realTdIndex >= 0){
        list.sort((a,b) => {
          const av = (a.el.children[realTdIndex]?.innerText || '').trim();
          const bv = (b.el.children[realTdIndex]?.innerText || '').trim();
          const an = parseFloat(av.replace(/[^\d.-]/g,'')); const bn = parseFloat(bv.replace(/[^\d.-]/g,''));
          const bothNum = !Number.isNaN(an) && !Number.isNaN(bn);
          let cmp = bothNum ? (an - bn) : av.localeCompare(bv, 'fr', {numeric:true, sensitivity:'base'});
          return (state.sortDir === 'asc') ? cmp : -cmp;
        });
      }
    }

    const total = list.length;
    const pp = clamp(state.perPage, 1, 500);
    const pages = Math.max(1, Math.ceil(total / pp));
    state.page = clamp(state.page, 1, pages);

    const start = (state.page - 1) * pp;
    const end = Math.min(total, start + pp);

    rows.forEach(r => r.style.display = 'none');
    list.slice(start, end).forEach(x => x.el.style.display = '');

    $('#pageInfo') && ($('#pageInfo').textContent = total ? `${start+1}–${end} / ${total}` : '0–0 / 0');
  }

  // Export CSV
  $('#listExportCSV')?.addEventListener('click', () => {
    const tbl = getActiveTable();
    if(!tbl) return;
    const name = tbl.dataset.name || 'export';
    const ths = $$('thead th', tbl).map(th => (th.innerText||'').trim());
    const rows = $$('tbody tr', tbl).filter(tr => tr.style.display !== 'none');
    const csv = [
      ths.map(x => `"${x.replaceAll('"','""')}"`).join(';'),
      ...rows.map(tr => Array.from(tr.children).map(td => `"${(td.innerText||'').trim().replaceAll('"','""')}"`).join(';'))
    ].join('\n');

    const blob = new Blob([csv], {type:'text/csv;charset=utf-8'});
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `${name}.csv`;
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(()=>URL.revokeObjectURL(a.href), 800);
  });

  // Print
  $('#listPrint')?.addEventListener('click', () => window.print());

  // Voir toutes -> validations
  $('#gotoValidations')?.addEventListener('click', () => {
    openTab('tab-pending');
    openSubtab('subtab-pu');
    location.hash = '#listings';
  });

  // Modal helper
  function modal(modalEl, open){
    if(!modalEl) return;
    if(open) show(modalEl); else hide(modalEl);
  }

  // Profile modal
  const profileModal = $('#profileModal');
  $('#openProfile')?.addEventListener('click', ()=> modal(profileModal,true));
  $('#closeProfile')?.addEventListener('click', ()=> modal(profileModal,false));
  $('#cancelProfile')?.addEventListener('click', ()=> modal(profileModal,false));
  profileModal?.addEventListener('click', (e)=>{ if(e.target===profileModal) modal(profileModal,false); });

  // Etab modal
  const etabModal = $('#etabModal');
  const etabForm  = $('#etabForm');
  const natureWrap = $('#natureWrap');
  const privHospital = $('#privHospital');
  const privLab = $('#privLab');
  const greffonWrap = $('#greffonWrap');
  const donorGreffons = $('#donorGreffons');
  const receiverGreffons = $('#receiverGreffons');
  const labInterneInfo = $('#labInterneInfo');

  function setEtabTypeUI(type, nature){
    const isLab = (type === 'LABORATOIRE');
    natureWrap.style.display = isLab ? '' : 'none';
    privHospital.style.display = isLab ? 'none' : '';
    privLab.style.display = isLab ? '' : 'none';

    // greffons only for HOPITAL when donor/receveur
    greffonWrap.classList.toggle('hidden', isLab);
    donorGreffons.classList.toggle('hidden', isLab);
    receiverGreffons.classList.toggle('hidden', isLab);

    const isInterne = (nature === 'LABORATOIRE');
    labInterneInfo?.classList.toggle('hidden', !(isLab && isInterne));
  }

  $('#openAddEtab')?.addEventListener('click', ()=>{
    $('#etabTitleText').textContent = 'Nouvel établissement';
    etabForm.action = "<?= $BP ?>/cndt/etablissement/create";
    $('#etabId').value = '';
    etabForm.reset();
    setEtabTypeUI($('#etabType').value, $('#etabNature').value);
    modal(etabModal,true);
  });
  $('#closeEtab')?.addEventListener('click', ()=> modal(etabModal,false));
  $('#cancelEtab')?.addEventListener('click', ()=> modal(etabModal,false));
  etabModal?.addEventListener('click', (e)=>{ if(e.target===etabModal) modal(etabModal,false); });
  $('#etabType')?.addEventListener('change', ()=> setEtabTypeUI($('#etabType').value, $('#etabNature').value));
  $('#etabNature')?.addEventListener('change', ()=> setEtabTypeUI($('#etabType').value, $('#etabNature').value));

  $$('.editEtab').forEach(btn => btn.addEventListener('click', ()=>{
    const e = JSON.parse(btn.dataset.etab || '{}');
    $('#etabTitleText').textContent = 'Modifier établissement';
    etabForm.action = "<?= $BP ?>/cndt/etablissement/update";
    $('#etabId').value = e.id || '';
    $('#etabNom').value = e.nom || '';
    $('#etabType').value = e.type || 'HOPITAL';
    $('#etabNature').value = e.type_etablissement || 'LABORATOIRE';
    $('#etabAgr').checked = (parseInt(e.agrement||0,10)===1);

    $('#etab_d').checked = (parseInt(e.peu_inscrire_donneur||0,10)===1);
    $('#etab_r').checked = (parseInt(e.peu_inscrire_receveur||0,10)===1);
    $('#etab_t').checked = (parseInt(e.peu_transporter||0,10)===1);
    $('#etab_s').checked = (parseInt(e.peu_suivi||0,10)===1);

    const ds = (e.donor_greffons_set||'').split(',').map(x=>x.trim()).filter(Boolean);
    const rs = (e.receiver_greffons_set||'').split(',').map(x=>x.trim()).filter(Boolean);
    $$('input[name="donor_greffons[]"]', etabForm).forEach(cb => cb.checked = ds.includes(cb.value));
    $$('input[name="receiver_greffons[]"]', etabForm).forEach(cb => cb.checked = rs.includes(cb.value));

    setEtabTypeUI($('#etabType').value, $('#etabNature').value);
    modal(etabModal,true);
  }));

  // POST helper
  function postTo(url, fields){
    const f = document.createElement('form');
    f.method = 'post'; f.action = url; f.className = 'hidden jsReturn';
    const add = (k,v)=>{ const i=document.createElement('input'); i.type='hidden'; i.name=k; i.value=v; f.appendChild(i); };
    <?php if ($csrf): ?>
      add('csrf', "<?= h($csrf) ?>");
    <?php endif; ?>
    add('return_tab', state.tab); add('return_subtab', state.subtab); add('return_users_view', state.users_view); add('return_hash', state.hash);
    Object.entries(fields||{}).forEach(([k,v])=>add(k,v));
    document.body.appendChild(f); f.submit();
  }

  $$('.archiveEtab').forEach(b => b.addEventListener('click', ()=> postTo("<?= $BP ?>/cndt/etablissement/archive", {id:b.dataset.id||''})));
  $$('.restoreEtab').forEach(b => b.addEventListener('click', ()=> postTo("<?= $BP ?>/cndt/etablissement/restore", {id:b.dataset.id||''})));
  $$('.delEtab').forEach(b => b.addEventListener('click', ()=>{
    if(confirm("Supprimer définitivement cet établissement ?")) postTo("<?= $BP ?>/cndt/etablissement/delete", {id:b.dataset.id||''});
  }));

  // Admin modal
  const adminModal = $('#adminModal');
  $('#openAddAdmin')?.addEventListener('click', ()=> modal(adminModal,true));
  $('#closeAdmin')?.addEventListener('click', ()=> modal(adminModal,false));
  $('#cancelAdmin')?.addEventListener('click', ()=> modal(adminModal,false));
  adminModal?.addEventListener('click', (e)=>{ if(e.target===adminModal) modal(adminModal,false); });

  // User modal
  const userModal = $('#userModal');
  const userForm = $('#userForm');
  $('#closeUser')?.addEventListener('click', ()=> modal(userModal,false));
  $('#cancelUser')?.addEventListener('click', ()=> modal(userModal,false));
  userModal?.addEventListener('click', (e)=>{ if(e.target===userModal) modal(userModal,false); });

  $$('.editUser').forEach(btn => btn.addEventListener('click', ()=>{
    const u = JSON.parse(btn.dataset.user || '{}');
    $('#userTitleText').textContent = 'Modifier utilisateur';
    userForm.action = "<?= $BP ?>/cndt/utilisateur/update";
    $('#userId').value = u.id || '';
    $('#uPrenom').value = u.prenom || '';
    $('#uNom').value = u.nom || '';
    $('#uEmail').value = u.email || '';
    $('#uTel').value = u.telephone || '';
    $('#uRole').value = u.role || 'MEDECIN_SUIVI';
    $('#uActif').checked = (parseInt(u.actif||0,10)===1);

    $('#userEtabId').value = (u.etablissement_id || u.etab_id || '');
    $('#userEtabAC').value = (u.etab_nom || '');

    $('#u_pd').checked = (parseInt(u.u_peu_inscrire_donneur||0,10)===1);
    $('#u_pr').checked = (parseInt(u.u_peu_inscrire_receveur||0,10)===1);
    $('#u_pp').checked = (parseInt(u.u_peu_prelever||0,10)===1);
    $('#u_pt').checked = (parseInt(u.u_peu_transporter||0,10)===1);
    $('#u_ps').checked = (parseInt(u.u_peu_suivi||0,10)===1);

    modal(userModal,true);
  }));

  $$('.archiveUser').forEach(b => b.addEventListener('click', ()=> postTo("<?= $BP ?>/cndt/utilisateur/archive", {id:b.dataset.id||''})));
  $$('.restoreUser').forEach(b => b.addEventListener('click', ()=> postTo("<?= $BP ?>/cndt/utilisateur/restore", {id:b.dataset.id||''})));

  // Greffon modal
  const greffonModal = $('#greffonModal');
  const greffonForm = $('#greffonForm');
  $('#closeGreffon')?.addEventListener('click', ()=> modal(greffonModal,false));
  $('#cancelGreffon')?.addEventListener('click', ()=> modal(greffonModal,false));
  greffonModal?.addEventListener('click', (e)=>{ if(e.target===greffonModal) modal(greffonModal,false); });

  $$('.editGreffon').forEach(btn => btn.addEventListener('click', ()=>{
    const g = JSON.parse(btn.dataset.greffon || '{}');
    $('#greffonId').value = g.greffon_id || g.id || '';
    $('#gStatut').value = g.statut || '';
    $('#gDonneur').value = g.donneur_identite || '';
    greffonForm.action = "<?= $BP ?>/cndt/greffon/update";
    modal(greffonModal,true);
  }));
  $$('.archiveGreffon').forEach(b => b.addEventListener('click', ()=> postTo("<?= $BP ?>/cndt/greffon/archive", {greffon_id:b.dataset.id||''})));
  $$('.restoreGreffon').forEach(b => b.addEventListener('click', ()=> postTo("<?= $BP ?>/cndt/greffon/restore", {greffon_id:b.dataset.id||''})));

  // Email actions
  $$('.resetPwdUser').forEach(b => b.addEventListener('click', ()=>{
    $('#resetPwdId').value = b.dataset.id || '';
    syncReturnFields();
    $('#formResetPwd').submit();
  }));
  $$('.sendActivationUser').forEach(b => b.addEventListener('click', ()=>{
    $('#sendActivationId').value = b.dataset.id || '';
    syncReturnFields();
    $('#formSendActivation').submit();
  }));
  $$('.notifyStatusUser').forEach(b => b.addEventListener('click', ()=>{
    $('#notifyStatusId').value = b.dataset.id || '';
    $('#notifyStatusValue').value = b.dataset.status || '';
    syncReturnFields();
    $('#formNotifyStatus').submit();
  }));

  // Autocomplete
  function escapeHtml(s){
    return String(s ?? '').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;').replaceAll("'","&#039;");
  }

  function attachEtabAutocomplete(inputId, listId, hiddenId){
    const inp = $('#'+inputId);
    const list = $('#'+listId);
    const hid = $('#'+hiddenId);
    if(!inp || !list || !hid) return;

    function render(items){
      list.innerHTML = '';
      if(!items.length){ hide(list); return; }
      items.forEach(it => {
        const div = document.createElement('div');
        div.className = 'px-3 py-2 rounded-lg hover:bg-slate-50 cursor-pointer';
        div.innerHTML = `<div class="font-bold">${escapeHtml(it.nom)}</div>
                         <div class="text-xs text-slate-500">${escapeHtml(it.type)} • ${escapeHtml(it.nature||'')}</div>`;
        div.addEventListener('click', ()=>{
          inp.value = it.nom;
          hid.value = it.id;
          hide(list);
        });
        list.appendChild(div);
      });
      show(list);
    }

    inp.addEventListener('input', ()=>{
      const q = (inp.value||'').trim().toLowerCase();
      if(!q){ hide(list); return; }
      const items = ETABS.filter(e => (e.nom||'').toLowerCase().includes(q)).slice(0, 12);
      render(items);
    });

    inp.addEventListener('focus', ()=>{ if((inp.value||'').trim()) inp.dispatchEvent(new Event('input')); });
    document.addEventListener('click', (e)=>{ if(!list.contains(e.target) && e.target!==inp) hide(list); });
  }

  attachEtabAutocomplete('adminEtabAC','adminEtabACList','adminEtabId');
  attachEtabAutocomplete('userEtabAC','userEtabACList','userEtabId');

  // Init querystring
  if(qsTab) state.tab = qsTab;
  if(qsUsersView) state.users_view = qsUsersView;

  openTab(state.tab);

  if(qsSubtab){
    try { openSubtab(qsSubtab); } catch(e){}
  }

  $$('.compact-hide').forEach(td => td.classList.toggle('compact-on', state.compact));
  syncReturnFields();
  renderTable();
})();
const BP = "<?= $BP ?>";

const etabNomInput   = document.getElementById('etabNom');
const etabNomSuggest = document.getElementById('etabNomSuggest');

let etabNomAbort = null;
let etabNomTimer = null;

function hideEtabSuggest(){
  if(!etabNomSuggest) return;
  etabNomSuggest.classList.add('hidden');
  etabNomSuggest.innerHTML = '';
}
function renderEtabSuggest(items){
  if(!etabNomSuggest) return;
  if(!items || !items.length){ hideEtabSuggest(); return; }

  // Helpers (escape + normalisation type)
  const esc = (s) => (s ?? '').toString()
    .replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;');

  const normalizeType = (t, nt) => {
    const A = (t  ?? '').toString().toUpperCase();
    const B = (nt ?? '').toString().toUpperCase();
    // Règle simple : si ça ressemble à un labo => LABORATOIRE, sinon HOPITAL
    return (A.includes('LAB') || B.includes('LAB')) ? 'LABORATOIRE' : 'HOPITAL';
  };

  etabNomSuggest.innerHTML = items.slice(0, 12).map(x => {
    const nom    = (x.nom ?? x.name ?? '').toString();
    const region = (x.region ?? '').toString();
    const ville  = (x.ville  ?? '').toString();

    // On essaie plusieurs clés possibles (selon ton JSON)
    const rawType   = (x.type ?? x.etab_type ?? x.category ?? x.kind ?? '').toString();
    const rawNature = (x.nature ?? x.type_etablissement ?? x.nat ?? '').toString();

    // Ligne “extra” lisible (sans casser ton style)
    const extraParts = [region, ville, rawType || rawNature].filter(Boolean);
    const extra = extraParts.join(' • ');

    const safeNom    = esc(nom);
    const safeExtra  = esc(extra);
    const safeType   = esc(rawType);
    const safeNature = esc(rawNature);

    return `
      <button type="button"
              class="w-full text-left"
              style="padding:.65rem .8rem;border-bottom:1px solid #eef2f7;"
              data-nom="${safeNom}"
              data-type="${safeType}"
              data-nature="${safeNature}">
        <div style="font-weight:900;color:#0f172a">${safeNom}</div>
        ${safeExtra ? `<div style="font-size:12px;color:#64748b;margin-top:2px">${safeExtra}</div>` : ``}
      </button>
    `;
  }).join('');

  // click select => remplit Nom + Type (+ refresh UI)
  etabNomSuggest.querySelectorAll('button[data-nom]').forEach(btn => {
    btn.addEventListener('click', () => {
      etabNomInput.value = btn.getAttribute('data-nom') || '';

      const t  = btn.getAttribute('data-type') || '';
      const nt = btn.getAttribute('data-nature') || '';

      const computedType = normalizeType(t, nt);

      const etabTypeEl = document.getElementById('etabType');
      const etabNatEl  = document.getElementById('etabNature');

      if (etabTypeEl) etabTypeEl.value = computedType;

      // Nature : si ton JSON fournit une nature utile, on la met, sinon on laisse
      if (etabNatEl) {
        // Exemple : si labo, tu peux forcer une valeur cohérente
        if (computedType === 'LABORATOIRE') {
          etabNatEl.value = (nt || 'LABORATOIRE');
        } else {
          // pour hopital on ne force pas (ou tu peux mettre nt si tu veux)
          if (nt) etabNatEl.value = nt;
        }
      }

      // Mettre à jour l’UI comme ton dashboard sait déjà le faire
      if (typeof setEtabTypeUI === 'function') {
        setEtabTypeUI(etabTypeEl?.value || 'HOPITAL', etabNatEl?.value || '');
      }

      hideEtabSuggest();
      etabNomInput.focus();
    });
  });

  etabNomSuggest.classList.remove('hidden');
}
async function fetchAnnuaire(q){
  if(etabNomAbort) etabNomAbort.abort();
  etabNomAbort = new AbortController();

  const url = `${BP}/cndt/annuaire-hopitaux/search?q=${encodeURIComponent(q)}`;
  const res = await fetch(url, {
    method: 'GET',
    headers: { 'Accept': 'application/json' },
    signal: etabNomAbort.signal
  });

  // si jamais ton endpoint renvoie du texte, on tente JSON quand même
  const txt = await res.text();
  try { return JSON.parse(txt); } catch { return []; }
}

etabNomInput?.addEventListener('input', () => {
  const q = (etabNomInput.value || '').trim();
  clearTimeout(etabNomTimer);

  if(q.length < 2){ hideEtabSuggest(); return; }

  etabNomTimer = setTimeout(async () => {
    try {
      const data = await fetchAnnuaire(q);
      // data peut être {items:[...]} ou [...]
      const items = Array.isArray(data) ? data : (data.items || data.results || []);
      renderEtabSuggest(items);
    } catch (e) {
      hideEtabSuggest();
    }
  }, 180);
});

// ferme la liste si click dehors
document.addEventListener('click', (e) => {
  if(!etabNomSuggest || !etabNomInput) return;
  if(e.target === etabNomInput) return;
  if(etabNomSuggest.contains(e.target)) return;
  hideEtabSuggest();
});
</script>

</body>
</html>
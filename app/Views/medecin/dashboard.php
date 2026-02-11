<?php
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

$flash     = $_SESSION['flash'] ?? '';
$flashType = $_SESSION['flash_type'] ?? 'success';
unset($_SESSION['flash'], $_SESSION['flash_type']);

/**
 * ✅ IMPORTANT (friendly flash, PAS de JSON)
 * Dans tes controllers, fais toujours :
 *   $_SESSION['flash_type'] = 'success'|'error';
 *   $_SESSION['flash']      = "Alerte archivée.";
 * Et jamais un JSON du style: [{"type":"error","message":"..."}]
 */

function h($s): string {
  if ($s === null) return '';
  if (is_array($s)) {
    $s = json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  } elseif (is_object($s)) {
    $s = method_exists($s, '__toString')
      ? (string)$s
      : json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  }
  return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function toBool($v): bool {
  if (is_bool($v)) return $v;
  if (is_int($v) || is_float($v)) return ((int)$v) === 1;
  $s = strtolower(trim((string)$v));
  return in_array($s, ['1','true','on','yes','y','oui','vrai'], true);
}

/**
 * Détecte si une ligne est archivée, sans casser l’existant.
 * Supporte plusieurs conventions possibles côté DB.
 */
function isArchivedRow(array $row): bool {
  $keysBool = ['is_archived','est_archive','archive','archived','deleted','is_deleted'];
  foreach ($keysBool as $k) {
    if (array_key_exists($k, $row) && toBool($row[$k])) return true;
  }
  $keysDate = ['archived_at','archive_at','archive_le','deleted_at','date_archivage','archivage_le'];
  foreach ($keysDate as $k) {
    if (!empty($row[$k])) return true;
  }
  $keysInt = ['archived_by','archive_by'];
  foreach ($keysInt as $k) {
    if (isset($row[$k]) && (int)$row[$k] > 0) return true;
  }
  if (!empty($row['statut'])) {
    $s = strtoupper(trim((string)$row['statut']));
    if (in_array($s, ['ARCHIVE','ARCHIVEE','ARCHIVÉ','ARCHIVÉE','DELETED','SUPPRIME','SUPPRIMÉ'], true)) return true;
  }
  return false;
}

function splitActiveArchived(array $rows): array {
  $actifs = [];
  $archives = [];
  foreach ($rows as $r) {
    if (is_array($r) && isArchivedRow($r)) $archives[] = $r;
    else $actifs[] = $r;
  }
  return [$actifs, $archives];
}

/**
 * ✅ Donneur "non concluant" (verrouillage si au moins une réponse "Oui" au tableau de sélection)
 * Compatible DB: selection_has_yes / is_locked / selection_non_concluante / selection_status / selection_json / tableau_selection_json
 */
function donorIsNonConclusive(array $row): bool {
  $keysBool = ['selection_has_yes','is_locked','selection_non_concluante','non_concluant','locked'];
  foreach ($keysBool as $k) {
    if (array_key_exists($k, $row) && toBool($row[$k])) return true;
  }
  if (!empty($row['selection_status'])) {
    $s = strtoupper(trim((string)$row['selection_status']));
    if (in_array($s, ['NON_CONCLUANT','NON CONCLUANT','LOCKED','VERROUILLE','VERROUILLÉ'], true)) return true;
  }

  // Parse JSON si présent
  $jsonCandidates = [];
  foreach (['selection_json','tableau_selection_json','donneur_selection_json'] as $k) {
    if (!empty($row[$k]) && is_string($row[$k])) $jsonCandidates[] = $row[$k];
  }
  foreach ($jsonCandidates as $raw) {
    $data = json_decode($raw, true);
    if (!is_array($data)) continue;
    foreach ($data as $v) {
      if (is_array($v)) {
        if (!empty($v['answer']) && strtoupper((string)$v['answer']) === 'OUI') return true;
        if (array_key_exists('oui', $v) && toBool($v['oui'])) return true;
        if (array_key_exists('value', $v) && strtoupper((string)$v['value']) === 'OUI') return true;
      } else {
        if (is_string($v) && strtoupper(trim($v)) === 'OUI') return true;
        if (toBool($v) === true) return true;
      }
    }
  }
  return false;
}

function donorNonConclusiveHint(array $row): string {
  foreach (['selection_lock_reason','lock_reason','selection_reason','non_concluant_reason'] as $k) {
    if (!empty($row[$k])) return (string)$row[$k];
  }
  return "Non concluant (au moins une contre-indication absolue = Oui).";
}

$prenom_nom     = $prenom_nom ?? '';
$etab           = $etab ?? ['nom'=>'—', 'code'=>($etab['code'] ?? null)];
$kpis           = $kpis ?? ['donneurs'=>0,'prelevements'=>0,'greffons'=>0];
$donneurs       = $donneurs ?? [];
$receveurs      = $receveurs ?? [];
$suivis         = $suivis ?? [];
$alertes        = $alertes ?? [];
$servicesParams = $servicesParams ?? [];

$listeDonneurs  = $listeDonneurs ?? ['rows'=>[], 'total'=>0, 'page'=>1, 'per'=>20, 'q'=>''];
$listeReceveurs = $listeReceveurs ?? ['rows'=>[], 'total'=>0, 'page'=>1, 'per'=>20, 'q'=>''];

$csrf        = $csrf ?? '';
$BP          = defined('BASE_PATH') ? rtrim(BASE_PATH, '/') : '';

$canDonneur  = toBool($canDonneur  ?? false);
$canReceveur = toBool($canReceveur ?? false);
$canPrelever = toBool($canPrelever ?? false);
$canSuivi    = toBool($canSuivi    ?? false);

/** section visibilité */
$showDonSection    = ($canDonneur || $canPrelever);
$showRecSection    = $canReceveur;
$showSuiviSection  = $canSuivi;
$showAlertSection  = true;

/** tabs */
$defaultTab =
  $showDonSection ? 'tab-donneurs' :
  ($showRecSection ? 'tab-receveurs' :
  ($showAlertSection ? 'tab-alertes' :
  ($showSuiviSection ? 'tab-suivi' : '')));

function buildPageUrl(array $keep, array $set = []): string {
  $q = array_merge($keep, $set);
  foreach ($q as $k=>$v) { if ($v===null || $v==='') unset($q[$k]); }
  $qs = http_build_query($q);
  return $qs ? ('?'.$qs) : '';
}

/** Pagination intelligente */
function renderSmartPagination(int $total, int $page, int $per, string $baseQuery, string $pageKey): string {
  $maxPage = max(1, (int)ceil($total / max(1,$per)));
  if ($maxPage <= 1) return '';

  $hasStrContains = function_exists('str_contains');
  $mk = function(int $p, string $label, bool $active=false) use ($baseQuery, $pageKey, $hasStrContains) {
    $hasQ = $hasStrContains ? str_contains($baseQuery,'?') : (strpos($baseQuery,'?') !== false);
    $url = $baseQuery.($hasQ ? '&' : '?').$pageKey.'='.$p;
    $cls = $active ? 'tab-btn active' : 'tab-btn';
    return '<a class="'.$cls.'" href="'.h($url).'">'.h($label).'</a>';
  };

  $out = '<div class="flex items-center gap-2 flex-wrap justify-end">';
  $out .= $mk(max(1,$page-1), '‹', false);

  $pages = [];
  $pages[] = 1;
  for ($i=$page-2; $i<=$page+2; $i++) if ($i>=1 && $i<=$maxPage) $pages[] = $i;
  $pages[] = $maxPage;
  $pages = array_values(array_unique($pages));
  sort($pages);

  $prev = 0;
  foreach ($pages as $p) {
    if ($prev && $p > $prev + 1) $out .= '<span class="pill">…</span>';
    $out .= $mk($p, (string)$p, $p===$page);
    $prev = $p;
  }

  $out .= $mk(min($maxPage,$page+1), '›', false);
  $out .= '</div>';
  return $out;
}

$keepQuery = $_GET;

// ✅ Split Actif / Archivé (robuste)
[$donneursActifs, $donneursArchives]   = splitActiveArchived($donneurs);
[$receveursActifs, $receveursArchives] = splitActiveArchived($receveurs);
[$alertesActifs, $alertesArchives]     = splitActiveArchived($alertes);
[$suivisActifs, $suivisArchives]       = splitActiveArchived($suivis);

// Pour preview du N° enregistrement (client-side)
$etabCode = trim((string)($etab['code'] ?? 'HOP'));
if ($etabCode === '') $etabCode = 'HOP';
?>
<!DOCTYPE html>
<html lang="fr" class="scroll-smooth">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Médecin – Dashboard</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = { theme:{ extend:{
      colors:{ accent:'#14b8a6','accent-50':'#ecfdf5','accent-100':'#d1fae5', ink:'#0f172a' },
      boxShadow:{ glow:'0 0 0 2px rgba(20,184,166,.18), 0 18px 52px rgba(13,148,136,.25)', card:'0 8px 22px rgba(2,6,23,.07)' },
      borderRadius:{ 'xl2':'1.25rem' }
    }}}
  </script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css"/>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    :root { color-scheme: light; }
    body{background:linear-gradient(135deg,rgba(20,184,166,.08),#fff);min-height:100vh;font-family:Inter,system-ui,sans-serif;color:#334155}
    .sidebar{position:fixed;inset:0 auto 0 0;width:17rem;padding:1.75rem 1.2rem;background:linear-gradient(180deg,#0ea5a3,#0f766e);display:flex;flex-direction:column}
    .brand{display:flex;align-items:center;gap:.75rem;background:rgba(255,255,255,.12);padding:.9rem 1rem;border-radius:1rem;color:#fff;box-shadow:0 8px 24px rgba(0,0,0,.15)}
    .nav-group{margin-top:1rem}
    .nav-title{font-size:.75rem;letter-spacing:.06em;text-transform:uppercase;color:#d1fae5;margin:.8rem .6rem}
    .navlink{display:flex;align-items:center;gap:.75rem;padding:.65rem .85rem;border-radius:.9rem;color:#e6fffb;text-decoration:none;font-weight:800;position:relative;transition:.18s;border:0;background:transparent;text-align:left;width:100%}
    .navlink i{width:1.1rem;text-align:center}
    .navlink:hover{background:rgba(255,255,255,.18);transform:translateX(2px)}
    .navlink.active{background:#ffffff; color:#0d9488; box-shadow:0 8px 22px rgba(255,255,255,.18)}
    .navlink.active i{color:#0d9488}
    .sidebar .logout{margin-top:auto;background:rgba(255,255,255,.18);justify-content:center}
    .content{margin-left:17rem;padding:2rem}
    .btn{display:inline-flex;align-items:center;gap:.55rem;font-weight:800;cursor:pointer;transition:.18s;border-radius:1rem}
    .btn-primary{background:linear-gradient(135deg,#0d9488,#14b8a6);color:#fff;padding:.72rem 1.15rem;box-shadow:0 10px 24px rgba(13,148,136,.25)}
    .btn-primary:hover{transform:translateY(-1px);box-shadow:0 16px 28px rgba(13,148,136,.32)}
    .btn-secondary{background:#fff;color:#0d9488;padding:.62rem 1.05rem;border:2px solid #14b8a6}
    .btn-ghost{background:#fff;border:1px solid #e2e8f0;color:#0f766e;padding:.55rem .9rem;border-radius:.8rem}
    .btn-ghost-mini{width:2.15rem;height:2.15rem;display:inline-grid;place-items:center;border:1px solid #e2e8f0;border-radius:999px;background:#fff;transition:.18s;position:relative;z-index:2}
    .btn-ghost-mini:hover{transform:translateY(-1px);box-shadow:0 6px 18px rgba(2,6,23,.08);background:#f8fafc}
    .btn-disabled{opacity:.45; pointer-events:none; filter:grayscale(25%)}
    .card{background:#fff;border-radius:1.2rem;box-shadow:var(--shadow,0 8px 22px rgba(2,6,23,.07));padding:1.15rem}
    .card-title{display:flex;align-items:center;gap:.6rem;font-weight:900}
    .tbl{width:100%;border-collapse:separate;border-spacing:0}
    .tbl thead th{font-size:.75rem;text-transform:uppercase;letter-spacing:.04em;color:#475569;text-align:left;padding:.8rem 1rem;background:linear-gradient(90deg,rgba(20,184,166,.08),rgba(20,184,166,.02));border-bottom:1px solid #e2e8f0;user-select:none;cursor:pointer;position:relative;overflow:hidden}
    .tbl thead th::after{content:"";position:absolute;inset:auto 0 0 0;height:2px;background:linear-gradient(90deg,transparent,#14b8a6,transparent);transform:scaleX(0);transform-origin:center;transition:.25s}
    .tbl thead th:hover::after{transform:scaleX(1)}
    .tbl tbody td{padding:.9rem 1rem;border-bottom:1px solid #eef2f7;background:#fff}
    .tbl tbody tr:hover{background:rgba(20,184,166,.06)}
    .pill{display:inline-flex;align-items:center;gap:.35rem;padding:.25rem .55rem;border-radius:999px;font-size:.72rem;font-weight:900;border:1px solid #e2e8f0;background:#f8fafc;position:relative;z-index:3}
    .badge{display:inline-flex;align-items:center;gap:.4rem;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;padding:.15rem .55rem;border-radius:.7rem;font-size:.72rem;font-weight:900}
    .state-no{background:#fff1f2;border-color:#fecdd3;color:#9f1239}
    .state-yes{background:#ecfdf5;border-color:#a7f3d0;color:#065f46}
    .state-wait{background:#fefce8;border-color:#fde68a;color:#92400e}
    .state-lock{background:#fff7ed;border-color:#fdba74;color:#9a3412}
    .tab-btn{padding:.55rem .9rem;border:1px solid #e2e8f0;border-radius:.9rem;background:#fff;font-weight:900;position:relative;transition:.18s;text-decoration:none;display:inline-flex;align-items:center;gap:.4rem}
    .tab-btn:hover{box-shadow:0 10px 22px rgba(20,184,166,.15);transform:translateY(-1px)}
    .tab-btn.active{background:linear-gradient(135deg,#0d9488,#14b8a6);color:#fff;border-color:transparent;box-shadow:0 12px 22px rgba(13,148,136,.25)}
    .tab-btn .pill{margin-left:.35rem;background:#fff;border-color:#e2e8f0}
    .tab-pane{transition:opacity .2s ease}
    .subtab-btn{padding:.45rem .75rem;border:1px solid #e2e8f0;border-radius:.85rem;background:#fff;font-weight:900;display:inline-flex;align-items:center;gap:.45rem;transition:.18s}
    .subtab-btn:hover{transform:translateY(-1px);box-shadow:0 10px 22px rgba(20,184,166,.15)}
    .subtab-btn.active{background:linear-gradient(135deg,#0d9488,#14b8a6);color:#fff;border-color:transparent;box-shadow:0 12px 22px rgba(13,148,136,.25)}
    .field{display:grid;gap:.35rem}
    .field label{font-size:.85rem;font-weight:800;color:#334155}
    .input-wrap{position:relative}
    .input-wrap i{position:absolute;left:.8rem;top:50%;transform:translateY(-50%);color:#94a3b8;pointer-events:none}
    .input, select, textarea{width:100%;border:1px solid #e2e8f0;border-radius:.95rem;padding:.72rem 1rem .72rem 2.3rem;background:#fff}
    .input:focus, select:focus, textarea:focus{outline:none;box-shadow:0 0 0 3px rgba(20,184,166,.25);border-color:#14b8a6}
    .kpi-icon{padding:.65rem;border-radius:.9rem;background:#ecfdf5;color:#047857}

    /* ✅ erreurs validation (inputs) */
    .input.invalid, select.invalid, textarea.invalid { border-color:#fb7185 !important; box-shadow:0 0 0 3px rgba(244,63,94,.20) !important; }
    .field .err { font-size:.78rem; color:#be123c; display:none; }
    .field .err.show { display:block; }

    /* Impression: on imprime uniquement #printArea (un seul) */
    @media print{
      body *{visibility:hidden}
      #printArea, #printArea *{visibility:visible}
      #printArea{position:absolute;inset:0;padding:12px}
      .tbl thead th{background:#f1f5f9 !important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
      .sidebar, .content > :not(#printArea){display:none !important}
    }

    .modal{position:fixed;inset:0;z-index:50;display:none;align-items:center;justify-content:center;padding:1rem;background:rgba(0,0,0,.5)}
    .modal.show{display:flex}

    /* Tabs pills lisibles */
    .tab-btn .pill{ color:#0f172a; }
    .tab-btn .pill i{ color:#0f766e; }
    .tab-btn.active .pill{ color:#0f172a;background:#ffffff;border-color:#e2e8f0; }
    .tab-btn.active .pill i{ color:#0f766e; }
    .tab-btn:hover .pill{ background:#ecfdf5;border-color:#a7f3d0;color:#065f46; }
    .tab-btn:hover .pill i{ color:#0d9488; }
    .tab-btn .pill:nth-of-type(1){ background:#ecfdf5;border-color:#a7f3d0;color:#065f46; }
    .tab-btn .pill:nth-of-type(2){ background:#f1f5f9;border-color:#cbd5e1;color:#334155; }
    .tab-btn:hover .pill:nth-of-type(2){ background:#fff7ed;border-color:#fdba74;color:#9a3412; }

    .subtab-btn .pill{ color:#0f172a;background:#ffffff;border-color:#e2e8f0; }
    .subtab-btn .pill i{ color:#0f766e; }
    .subtab-btn.active .pill{ color:#0f172a;background:#ffffff;border-color:#e2e8f0; }
    .subtab-btn.active .pill i{ color:#0f766e; }
    .subtab-btn:hover .pill{ background:#ecfdf5;border-color:#a7f3d0;color:#065f46; }
    .subtab-btn:hover .pill i{ color:#0d9488; }

    /* ✅ Stepper (multi-étapes donneur) */
    .stepper{display:flex;gap:.55rem;flex-wrap:wrap}
    .step{display:flex;align-items:center;gap:.55rem;padding:.45rem .7rem;border:1px solid #e2e8f0;border-radius:999px;background:#fff;font-weight:900;font-size:.78rem}
    .step .dot{width:1.55rem;height:1.55rem;border-radius:999px;display:grid;place-items:center;border:2px solid #14b8a6;color:#0f766e;background:#ecfdf5}
    .step.active{border-color:transparent;background:linear-gradient(135deg,#0d9488,#14b8a6);color:#fff;box-shadow:0 10px 22px rgba(13,148,136,.18)}
    .step.active .dot{border-color:#fff;color:#0f766e;background:#fff}
    .step.done{border-color:#a7f3d0;background:#ecfdf5;color:#065f46}
    .step.done .dot{border-color:#10b981;color:#065f46;background:#fff}
    .step-pane{display:none}
    .step-pane.show{display:block}
    .helper{font-size:.78rem;color:#64748b}
    .divider{height:1px;background:linear-gradient(90deg,transparent,#e2e8f0,transparent);margin:1rem 0}
    .radio-pill{display:inline-flex;align-items:center;gap:.45rem;border:1px solid #e2e8f0;border-radius:999px;padding:.45rem .7rem;background:#fff;font-weight:900}
    .radio-pill input{accent-color:#14b8a6}
    .yesno{display:flex;gap:.5rem;flex-wrap:wrap}
    .yesno .radio-pill{cursor:pointer}
    .warn-box{border:1px solid #fde68a;background:#fefce8;color:#92400e;border-radius:1rem;padding:.8rem 1rem}
    .danger-box{border:1px solid #fecdd3;background:#fff1f2;color:#9f1239;border-radius:1rem;padding:.8rem 1rem}

    /* ✅ Donneur modal: moins haut + scroll interne + header/footer sticky */
    .modal-card{
      width:100%;
      background:#fff;
      border:2px solid #14b8a6;
      border-radius:1.25rem;
      box-shadow:0 0 0 2px rgba(20,184,166,.18), 0 18px 52px rgba(13,148,136,.25);
      display:flex;
      flex-direction:column;
      max-height:88vh;
      overflow:hidden;
    }
    .modal-head{
      position:sticky; top:0;
      background:#fff;
      z-index:5;
      padding:1.1rem 1.25rem .9rem 1.25rem;
      border-bottom:1px solid #eef2f7;
    }
    .modal-body{
      padding:1rem 1.25rem;
      overflow:auto;
    }
    .modal-foot{
      position:sticky; bottom:0;
      background:#fff;
      z-index:5;
      padding:.9rem 1.25rem 1.1rem 1.25rem;
      border-top:1px solid #eef2f7;
    }

    /* Stepper compact et scrollable */
    .stepper.compact{
      display:flex;
      gap:.45rem;
      flex-wrap:nowrap;
      overflow:auto;
      padding-bottom:.25rem;
      scrollbar-width:thin;
    }
    .stepper.compact .step{
      white-space:nowrap;
      font-size:.75rem;
      padding:.38rem .6rem;
      cursor:pointer;
    }
    .stepper.compact .step .dot{
      width:1.35rem;height:1.35rem;
      font-size:.75rem;
    }

    /* Champs plus denses dans le modal */
    #donneurModal .field label{ font-size:.82rem; }
    #donneurModal .input, #donneurModal select, #donneurModal textarea{
      padding:.62rem 1rem .62rem 2.25rem;
    }
    #donneurModal textarea.input{ padding-left:2.25rem; }
    #donneurModal .divider{ margin:.75rem 0; }
  </style>
</head>
<body>

<nav class="sidebar">
  <div class="brand mb-4">
    <i class="fa-solid fa-stethoscope text-xl"></i>
    <div class="min-w-0">
      <?php
        $prenom_nom_str = trim((string)$prenom_nom);
        $parts = preg_split('/\s+/', $prenom_nom_str, 2);
        $p = $parts[0] ?? '';
        $n = $parts[1] ?? '';
      ?>
      <div class="font-extrabold leading-tight truncate"><?= h(trim($p.' '.$n)) ?></div>
      <div class="text-xs opacity-90 truncate">Médecin • <?= h((string)($etab['nom'] ?? '—')) ?></div>
    </div>
    <a class="ml-auto btn-ghost-mini" href="<?= $BP ?>/profil" title="Profil">
      <i class="fa-solid fa-user-gear"></i>
    </a>
  </div>

  <div class="nav-group">
    <div class="nav-title">Navigation</div>
    <a href="#top" class="navlink active"><i class="fa-solid fa-gauge-high"></i> Tableau de bord</a>
    <a href="#listings" class="navlink"><i class="fa-solid fa-table"></i> Listings</a>
    <a href="#liste-donneurs" class="navlink"><i class="fa-solid fa-list"></i> Liste des donneurs</a>
    <a href="#liste-receveurs" class="navlink"><i class="fa-solid fa-list-check"></i> Liste des receveurs</a>
    <a href="#alertes-prelevement" class="navlink"><i class="fa-solid fa-bell"></i> Alerter Prélèvement</a>
  </div>

  <div class="nav-group">
    <div class="nav-title">Actions rapides</div>
    <?php if ($canDonneur):  ?>
      <button id="openAddDonneur" class="navlink" type="button"><i class="fa-solid fa-hand-holding-heart"></i> Nouveau donneur</button>
    <?php endif; ?>
    <?php if ($canReceveur): ?>
      <button id="openAddReceveur" class="navlink" type="button"><i class="fa-solid fa-user-injured"></i> Nouveau receveur</button>
    <?php endif; ?>
    <?php if ($canPrelever): ?>
      <button id="openAddPrelev" class="navlink" type="button"><i class="fa-solid fa-vial"></i> Enregistrer prélèvement</button>
    <?php endif; ?>
    <?php if ($canSuivi): ?>
      <button id="openAddSuivi" class="navlink" type="button"><i class="fa-solid fa-notes-medical"></i> Ajouter un suivi</button>
    <?php endif; ?>
    <button id="openAlertePrelev" class="navlink" type="button"><i class="fa-solid fa-bell"></i> Alerter Prélèvement</button>
  </div>

  <a href="<?= $BP ?>/logout" class="navlink logout"><i class="fa-solid fa-right-from-bracket"></i> Déconnexion</a>
</nav>

<section id="top" class="content">

  <?php if ($flash): ?>
    <?php if ($flashType === 'error'): ?>
      <div class="mb-4 p-3 rounded-lg border border-rose-300 bg-rose-50 text-rose-700">
        <i class="fa-solid fa-triangle-exclamation mr-2"></i><?= h($flash) ?>
      </div>
    <?php else: ?>
      <div class="mb-4 p-3 rounded-lg border border-emerald-300 bg-emerald-50 text-emerald-700">
        <i class="fa-solid fa-circle-check mr-2"></i><?= h($flash) ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>

  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
    <div class="space-y-1">
      <h1 class="text-3xl font-black text-accent"><?= h((string)($etab['nom'] ?? 'Établissement')) ?> — Espace Médecin</h1>
      <div class="text-sm text-slate-500 flex items-center gap-2">
        <i class="fa-solid fa-location-dot"></i>
        <span>Suivi en temps réel • Vue adaptée à vos autorisations</span>
      </div>
    </div>

    <div class="flex items-center gap-3 flex-wrap">
      <?php if ($canDonneur):  ?>
        <button id="openAddDonneur2" type="button" class="btn btn-primary">
          <i class="fa-solid fa-hand-holding-heart"></i> Donneur
        </button>
      <?php endif; ?>

      <?php if ($canReceveur): ?>
        <button id="openAddReceveur2" type="button" class="btn btn-secondary">
          <i class="fa-solid fa-user-plus"></i> Receveur
        </button>
      <?php endif; ?>

      <button id="openAlertePrelevTop" type="button" class="btn btn-ghost">
        <i class="fa-solid fa-bell"></i> Alerter
      </button>

      <?php if ($canSuivi): ?>
        <button id="openAddSuivi2" type="button" class="btn btn-ghost">
          <i class="fa-solid fa-notes-medical"></i> Suivi
        </button>
      <?php endif; ?>
    </div>
  </div>

  <div class="grid grid-cols-12 gap-4 mb-8">
    <?php if ($canDonneur || $canPrelever): ?>
      <div class="card col-span-12 md:col-span-4">
        <div class="flex items-center justify-between">
          <div><p class="text-slate-600 text-sm">Donneurs</p><p class="text-4xl font-black"><?= (int)($kpis['donneurs'] ?? 0) ?></p></div>
          <span class="kpi-icon"><i class="fa-solid fa-heart-pulse"></i></span>
        </div>
      </div>
      <div class="card col-span-12 md:col-span-4">
        <div class="flex items-center justify-between">
          <div><p class="text-slate-600 text-sm">Prélèvements</p><p class="text-4xl font-black"><?= (int)($kpis['prelevements'] ?? 0) ?></p></div>
          <span class="kpi-icon"><i class="fa-solid fa-syringe"></i></span>
        </div>
      </div>
      <div class="card col-span-12 md:col-span-4">
        <div class="flex items-center justify-between">
          <div><p class="text-slate-600 text-sm">Greffons cornéens</p><p class="text-4xl font-black"><?= (int)($kpis['greffons'] ?? 0) ?></p></div>
          <span class="kpi-icon"><i class="fa-solid fa-vial"></i></span>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($canReceveur): ?>
      <div class="card col-span-12 <?= ($canDonneur || $canPrelever) ? 'md:col-span-4' : '' ?>">
        <div class="flex items-center justify-between">
          <div><p class="text-slate-600 text-sm">Receveurs inscrits</p><p class="text-4xl font-black"><?= (int)count($receveurs) ?></p></div>
          <span class="kpi-icon"><i class="fa-solid fa-user-injured"></i></span>
        </div>
      </div>
    <?php endif; ?>

    <div class="card col-span-12 <?= ($canDonneur || $canPrelever) ? 'md:col-span-4' : '' ?>">
      <div class="flex items-center justify-between">
        <div><p class="text-slate-600 text-sm">Alertes prélèvement</p><p class="text-4xl font-black"><?= (int)count($alertes) ?></p></div>
        <span class="kpi-icon"><i class="fa-solid fa-bell"></i></span>
      </div>
    </div>
  </div>

  <!-- ================= LISTINGS (tabs) ================= -->
  <a id="listings"></a>
  <div class="card mb-6" id="listingCard">
    <div class="flex items-center gap-2 mb-3">
      <h3 class="card-title text-lg"><i class="fa-solid fa-table"></i> Listings</h3>
      <span class="badge"><i class="fa-solid fa-database"></i> Établissement</span>

      <div class="ml-auto flex items-center gap-2 flex-wrap justify-end">
        <div class="relative input-wrap" style="min-width:260px">
          <label for="listSearch" class="sr-only">Rechercher</label>
          <i class="fa-solid fa-magnifying-glass"></i>
          <input id="listSearch" class="input" placeholder="Rechercher… (listing actif)" autocomplete="off">
        </div>

        <button id="listExportCSV" type="button" class="btn btn-ghost"><i class="fa-solid fa-file-csv"></i> Export</button>
        <button id="listPrint" type="button" class="btn btn-ghost"><i class="fa-solid fa-print"></i> Print</button>

        <label class="text-sm text-slate-500">Par page
          <select id="perPage" class="input py-1 px-2 text-sm w-auto ml-2">
            <option value="10">10</option>
            <option value="20" selected>20</option>
            <option value="50">50</option>
            <option value="100">100</option>
          </select>
        </label>
      </div>
    </div>

    <div class="flex items-center gap-2 mb-4 flex-wrap">
      <?php if ($showDonSection): ?>
        <button type="button" class="tab-btn <?= $defaultTab==='tab-donneurs' ? 'active':'' ?>" data-tab="tab-donneurs">
          <i class="fa-solid fa-hand-holding-heart"></i> Donneurs
          <span class="pill"><i class="fa-solid fa-bolt"></i> <?= (int)count($donneursActifs) ?></span>
          <span class="pill"><i class="fa-solid fa-box-archive"></i> <?= (int)count($donneursArchives) ?></span>
        </button>
      <?php endif; ?>

      <?php if ($showRecSection): ?>
        <button type="button" class="tab-btn <?= $defaultTab==='tab-receveurs' ? 'active':'' ?>" data-tab="tab-receveurs">
          <i class="fa-solid fa-user-injured"></i> Receveurs
          <span class="pill"><i class="fa-solid fa-bolt"></i> <?= (int)count($receveursActifs) ?></span>
          <span class="pill"><i class="fa-solid fa-box-archive"></i> <?= (int)count($receveursArchives) ?></span>
        </button>
      <?php endif; ?>

      <?php if ($showAlertSection): ?>
        <button type="button" class="tab-btn <?= $defaultTab==='tab-alertes' ? 'active':'' ?>" data-tab="tab-alertes">
          <i class="fa-solid fa-bell"></i> Alertes
          <span class="pill"><i class="fa-solid fa-bolt"></i> <?= (int)count($alertesActifs) ?></span>
          <span class="pill"><i class="fa-solid fa-box-archive"></i> <?= (int)count($alertesArchives) ?></span>
        </button>
      <?php endif; ?>

      <?php if ($showSuiviSection): ?>
        <button type="button" class="tab-btn <?= $defaultTab==='tab-suivi' ? 'active':'' ?>" data-tab="tab-suivi">
          <i class="fa-solid fa-notes-medical"></i> Suivi post-greffe
          <span class="pill"><i class="fa-solid fa-bolt"></i> <?= (int)count($suivisActifs) ?></span>
          <span class="pill"><i class="fa-solid fa-box-archive"></i> <?= (int)count($suivisArchives) ?></span>
        </button>
      <?php endif; ?>
    </div>

    <!-- Zone impression (un seul id sur la page) -->
    <div id="printArea" class="hidden"></div>

    <!-- ===================== DONNEURS TAB ===================== -->
    <?php if ($showDonSection): ?>
    <div id="tab-donneurs" class="tab-pane <?= $defaultTab==='tab-donneurs' ? '' : 'hidden' ?>" data-has-subtabs="1">
      <div class="flex items-center gap-2 mb-3">
        <button type="button" class="subtab-btn active" data-subtab="actif"><i class="fa-solid fa-bolt"></i> Actifs <span class="pill"><?= (int)count($donneursActifs) ?></span></button>
        <button type="button" class="subtab-btn" data-subtab="archive"><i class="fa-solid fa-box-archive"></i> Archivés <span class="pill"><?= (int)count($donneursArchives) ?></span></button>
      </div>

      <div class="subtab-pane" data-subtab-pane="actif">
        <?php if (empty($donneursActifs)): ?>
          <p class="text-slate-500 text-sm">Aucun donneur actif pour le moment.</p>
        <?php else: ?>
        <div class="overflow-x-auto">
          <table class="tbl data-table" data-name="donneurs_actifs">
            <thead>
              <tr>
                <th style="width:38px"><input type="checkbox" class="selAll"></th>
                <th>#</th>
                <th>Identité</th>
                <th>CNI</th>
                <th>N° Enreg.</th>
                <th>Consentement</th>
                <th>Sélection</th>
                <th>Directeur</th>
                <th>CNDT</th>
                <th>Créé le</th>
                <th class="text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($donneursActifs as $d):
                $sig  = (int)($d['signature_directeur'] ?? 0);
                $cndt = (int)($d['transmission_cndt'] ?? 0);
                $cons = (string)($d['choix_exprime'] ?? ($d['consentement'] ?? '—'));
                $locked = donorIsNonConclusive($d);
                $lockHint = donorNonConclusiveHint($d);
              ?>
              <tr>
                <td><input type="checkbox" class="rowSel"></td>
                <td><span class="pill">#<?= (int)($d['id'] ?? 0) ?></span></td>
                <td><?= h((string)($d['identite'] ?? '')) ?></td>
                <td><?= h((string)($d['cni'] ?? '—')) ?></td>
                <td><?= h((string)($d['numero_enregistrement'] ?? '—')) ?></td>
                <td>
                  <?php if ($cons==='Don'): ?>
                    <span class="badge state-yes"><i class="fa-solid fa-thumbs-up"></i> Don</span>
                  <?php elseif ($cons==='Refus'): ?>
                    <span class="badge state-no"><i class="fa-solid fa-ban"></i> Refus</span>
                  <?php else: ?>
                    <span class="badge state-wait"><i class="fa-solid fa-circle-question"></i> Inconnu</span>
                  <?php endif; ?>
                </td>

                <td>
                  <?php if ($locked): ?>
                    <span class="badge state-lock" title="<?= h($lockHint) ?>"><i class="fa-solid fa-lock"></i> Non concluant</span>
                  <?php else: ?>
                    <span class="badge state-yes"><i class="fa-solid fa-shield-heart"></i> OK</span>
                  <?php endif; ?>
                </td>

                <td>
                  <?php if ($sig===1): ?>
                    <span class="badge state-yes"><i class="fa-solid fa-signature"></i> Signé</span>
                  <?php else: ?>
                    <span class="badge state-wait"><i class="fa-regular fa-clock"></i> En attente</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($cndt===1): ?>
                    <span class="badge state-yes"><i class="fa-solid fa-shield-heart"></i> Validé</span>
                  <?php else: ?>
                    <span class="badge state-wait"><i class="fa-regular fa-hourglass-half"></i> En attente</span>
                  <?php endif; ?>
                </td>
                <td><?= h((string)($d['cree_le'] ?? $d['created_at'] ?? '')) ?></td>
                <td class="text-right">
                  <div class="inline-flex items-center gap-2">
                    <button type="button" class="btn-ghost-mini btnViewDonneur" title="Visualiser" data-id="<?= (int)($d['id'] ?? 0) ?>"><i class="fa-solid fa-eye"></i></button>

                    <button type="button"
                            class="btn-ghost-mini btnEditDonneur <?= $locked ? 'btn-disabled' : '' ?>"
                            title="<?= $locked ? 'Verrouillé: donneur non concluant' : 'Modifier' ?>"
                            data-id="<?= (int)($d['id'] ?? 0) ?>">
                      <i class="fa-solid fa-pen"></i>
                    </button>

                    <button type="button" class="btn-ghost-mini btnArchiveDonneur" title="Archiver" data-id="<?= (int)($d['id'] ?? 0) ?>"><i class="fa-solid fa-box-archive"></i></button>

                    <?php if ($canPrelever): ?>
                      <button type="button"
                              class="btn-ghost-mini openPrelevFromRow <?= $locked ? 'btn-disabled' : '' ?>"
                              title="<?= $locked ? 'Impossible: sélection non concluante' : 'Enregistrer prélèvement' ?>"
                              data-donneur-id="<?= (int)($d['id'] ?? 0) ?>" data-identite="<?= h((string)($d['identite'] ?? '')) ?>">
                        <i class="fa-solid fa-syringe"></i>
                      </button>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>

      <div class="subtab-pane hidden" data-subtab-pane="archive">
        <?php if (empty($donneursArchives)): ?>
          <p class="text-slate-500 text-sm">Aucun donneur archivé.</p>
        <?php else: ?>
        <div class="overflow-x-auto">
          <table class="tbl data-table" data-name="donneurs_archives">
            <thead>
              <tr>
                <th style="width:38px"><input type="checkbox" class="selAll"></th>
                <th>#</th>
                <th>Identité</th>
                <th>CNI</th>
                <th>N° Enreg.</th>
                <th>Consentement</th>
                <th>Sélection</th>
                <th>Directeur</th>
                <th>CNDT</th>
                <th>Créé le</th>
                <th class="text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($donneursArchives as $d):
                $sig  = (int)($d['signature_directeur'] ?? 0);
                $cndt = (int)($d['transmission_cndt'] ?? 0);
                $cons = (string)($d['choix_exprime'] ?? ($d['consentement'] ?? '—'));
                $locked = donorIsNonConclusive($d);
                $lockHint = donorNonConclusiveHint($d);
              ?>
              <tr>
                <td><input type="checkbox" class="rowSel"></td>
                <td><span class="pill">#<?= (int)($d['id'] ?? 0) ?></span></td>
                <td><?= h((string)($d['identite'] ?? '')) ?></td>
                <td><?= h((string)($d['cni'] ?? '—')) ?></td>
                <td><?= h((string)($d['numero_enregistrement'] ?? '—')) ?></td>
                <td>
                  <?php if ($cons==='Don'): ?>
                    <span class="badge state-yes"><i class="fa-solid fa-thumbs-up"></i> Don</span>
                  <?php elseif ($cons==='Refus'): ?>
                    <span class="badge state-no"><i class="fa-solid fa-ban"></i> Refus</span>
                  <?php else: ?>
                    <span class="badge state-wait"><i class="fa-solid fa-circle-question"></i> Inconnu</span>
                  <?php endif; ?>
                </td>

                <td>
                  <?php if ($locked): ?>
                    <span class="badge state-lock" title="<?= h($lockHint) ?>"><i class="fa-solid fa-lock"></i> Non concluant</span>
                  <?php else: ?>
                    <span class="badge state-yes"><i class="fa-solid fa-shield-heart"></i> OK</span>
                  <?php endif; ?>
                </td>

                <td>
                  <?php if ($sig===1): ?>
                    <span class="badge state-yes"><i class="fa-solid fa-signature"></i> Signé</span>
                  <?php else: ?>
                    <span class="badge state-wait"><i class="fa-regular fa-clock"></i> En attente</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($cndt===1): ?>
                    <span class="badge state-yes"><i class="fa-solid fa-shield-heart"></i> Validé</span>
                  <?php else: ?>
                    <span class="badge state-wait"><i class="fa-regular fa-hourglass-half"></i> En attente</span>
                  <?php endif; ?>
                </td>
                <td><?= h((string)($d['cree_le'] ?? $d['created_at'] ?? '')) ?></td>
                <td class="text-right">
                  <div class="inline-flex items-center gap-2">
                    <button type="button" class="btn-ghost-mini btnViewDonneur" title="Visualiser" data-id="<?= (int)($d['id'] ?? 0) ?>"><i class="fa-solid fa-eye"></i></button>
                    <button type="button" class="btn-ghost-mini btnEditDonneur" title="Modifier" data-id="<?= (int)($d['id'] ?? 0) ?>"><i class="fa-solid fa-pen"></i></button>
                    <button type="button" class="btn-ghost-mini btnArchiveDonneur" title="Réintégrer" data-id="<?= (int)($d['id'] ?? 0) ?>" data-mode="restore">
                      <i class="fa-solid fa-rotate-left"></i>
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
    <?php endif; ?>

    <!-- ===================== RECEVEURS TAB ===================== -->
    <?php if ($showRecSection): ?>
    <div id="tab-receveurs" class="tab-pane <?= $defaultTab==='tab-receveurs' ? '' : 'hidden' ?>" data-has-subtabs="1">
      <div class="flex items-center gap-2 mb-3">
        <button type="button" class="subtab-btn active" data-subtab="actif"><i class="fa-solid fa-bolt"></i> Actifs <span class="pill"><?= (int)count($receveursActifs) ?></span></button>
        <button type="button" class="subtab-btn" data-subtab="archive"><i class="fa-solid fa-box-archive"></i> Archivés <span class="pill"><?= (int)count($receveursArchives) ?></span></button>
      </div>

      <div class="subtab-pane" data-subtab-pane="actif">
        <?php if (empty($receveursActifs)): ?>
          <p class="text-slate-500 text-sm">Aucun receveur actif pour le moment.</p>
        <?php else: ?>
        <div class="overflow-x-auto">
          <table class="tbl data-table" data-name="receveurs_actifs">
            <thead>
              <tr>
                <th style="width:38px"><input type="checkbox" class="selAll"></th>
                <th>Inscription</th>
                <th>Patient</th>
                <th>Âge</th>
                <th>Pathologie</th>
                <th>AV</th>
                <th>Sign. Dir.</th>
                <th>Statut CNDT</th>
                <th class="text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($receveursActifs as $r):
                $signed = ((int)($r['pj_sign_count'] ?? 0)) > 0;
                $statut = (string)($r['statut'] ?? 'INACTIF');
              ?>
              <tr>
                <td><input type="checkbox" class="rowSel"></td>
                <td><span class="pill">#<?= (int)($r['inscription_id'] ?? $r['id'] ?? 0) ?></span></td>
                <td><?= h(trim((string)($r['prenom'] ?? '').' '.($r['nom'] ?? '').' • '.($r['identite'] ?? ''))) ?></td>
                <td><?= (int)($r['age'] ?? 0) ?></td>
                <td><?= h((string)($r['type_pathologie'] ?? '')) ?></td>
                <td><?= h((string)($r['acuite_visuelle'] ?? '')) ?></td>
                <td>
                  <?php if ($signed): ?>
                    <span class="badge state-yes"><i class="fa-solid fa-signature"></i> Signé</span>
                  <?php else: ?>
                    <span class="badge state-wait"><i class="fa-regular fa-clock"></i> En attente</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($statut==='EN_ATTENTE'): ?>
                    <span class="badge state-yes"><i class="fa-solid fa-shield-heart"></i> EN_ATTENTE</span>
                  <?php else: ?>
                    <span class="badge state-wait"><i class="fa-regular fa-hourglass-half"></i> INACTIF</span>
                  <?php endif; ?>
                </td>
                <td class="text-right">
                  <div class="inline-flex items-center gap-2">
                    <button type="button" class="btn-ghost-mini btnViewReceveur" title="Visualiser" data-id="<?= (int)($r['inscription_id'] ?? $r['id'] ?? 0) ?>"><i class="fa-solid fa-eye"></i></button>
                    <button type="button" class="btn-ghost-mini btnEditReceveur" title="Modifier" data-id="<?= (int)($r['inscription_id'] ?? $r['id'] ?? 0) ?>"><i class="fa-solid fa-pen"></i></button>
                    <button type="button" class="btn-ghost-mini btnArchiveReceveur" title="Archiver" data-id="<?= (int)($r['inscription_id'] ?? $r['id'] ?? 0) ?>"><i class="fa-solid fa-box-archive"></i></button>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>

      <div class="subtab-pane hidden" data-subtab-pane="archive">
        <?php if (empty($receveursArchives)): ?>
          <p class="text-slate-500 text-sm">Aucun receveur archivé.</p>
        <?php else: ?>
        <div class="overflow-x-auto">
          <table class="tbl data-table" data-name="receveurs_archives">
            <thead>
              <tr>
                <th style="width:38px"><input type="checkbox" class="selAll"></th>
                <th>Inscription</th>
                <th>Patient</th>
                <th>Âge</th>
                <th>Pathologie</th>
                <th>AV</th>
                <th>Sign. Dir.</th>
                <th>Statut CNDT</th>
                <th class="text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($receveursArchives as $r):
                $signed = ((int)($r['pj_sign_count'] ?? 0)) > 0;
                $statut = (string)($r['statut'] ?? 'INACTIF');
              ?>
              <tr>
                <td><input type="checkbox" class="rowSel"></td>
                <td><span class="pill">#<?= (int)($r['inscription_id'] ?? $r['id'] ?? 0) ?></span></td>
                <td><?= h(trim((string)($r['prenom'] ?? '').' '.($r['nom'] ?? '').' • '.($r['identite'] ?? ''))) ?></td>
                <td><?= (int)($r['age'] ?? 0) ?></td>
                <td><?= h((string)($r['type_pathologie'] ?? '')) ?></td>
                <td><?= h((string)($r['acuite_visuelle'] ?? '')) ?></td>
                <td>
                  <?php if ($signed): ?>
                    <span class="badge state-yes"><i class="fa-solid fa-signature"></i> Signé</span>
                  <?php else: ?>
                    <span class="badge state-wait"><i class="fa-regular fa-clock"></i> En attente</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($statut==='EN_ATTENTE'): ?>
                    <span class="badge state-yes"><i class="fa-solid fa-shield-heart"></i> EN_ATTENTE</span>
                  <?php else: ?>
                    <span class="badge state-wait"><i class="fa-regular fa-hourglass-half"></i> INACTIF</span>
                  <?php endif; ?>
                </td>
                <td class="text-right">
                  <div class="inline-flex items-center gap-2">
                    <button type="button" class="btn-ghost-mini btnViewReceveur" title="Visualiser" data-id="<?= (int)($r['inscription_id'] ?? $r['id'] ?? 0) ?>"><i class="fa-solid fa-eye"></i></button>
                    <button type="button" class="btn-ghost-mini btnEditReceveur" title="Modifier" data-id="<?= (int)($r['inscription_id'] ?? $r['id'] ?? 0) ?>"><i class="fa-solid fa-pen"></i></button>
                    <button type="button" class="btn-ghost-mini btnArchiveReceveur" title="Réintégrer" data-id="<?= (int)($r['inscription_id'] ?? $r['id'] ?? 0) ?>" data-mode="restore">
                      <i class="fa-solid fa-rotate-left"></i>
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
    <?php endif; ?>

    <!-- ===================== ALERTES TAB ===================== -->
    <?php if ($showAlertSection): ?>
    <div id="tab-alertes" class="tab-pane <?= $defaultTab==='tab-alertes' ? '' : 'hidden' ?>" data-has-subtabs="1">
      <div class="flex items-center gap-2 mb-3">
        <button type="button" class="subtab-btn active" data-subtab="actif"><i class="fa-solid fa-bolt"></i> Actifs <span class="pill"><?= (int)count($alertesActifs) ?></span></button>
        <button type="button" class="subtab-btn" data-subtab="archive"><i class="fa-solid fa-box-archive"></i> Archivés <span class="pill"><?= (int)count($alertesArchives) ?></span></button>

        <div class="ml-auto">
          <button id="openAlertePrelevTab" type="button" class="btn btn-primary">
            <i class="fa-solid fa-bell"></i> Nouvelle alerte
          </button>
        </div>
      </div>

      <div class="subtab-pane" data-subtab-pane="actif">
        <?php if (empty($alertesActifs)): ?>
          <p class="text-slate-500 text-sm">Aucune alerte active pour le moment.</p>
        <?php else: ?>
        <div class="overflow-x-auto">
          <table class="tbl data-table" data-name="alertes_actives">
            <thead>
              <tr>
                <th style="width:38px"><input type="checkbox" class="selAll"></th>
                <th>#</th>
                <th>Date</th>
                <th>Site</th>
                <th>Service</th>
                <th>Chef de service</th>
                <th>Défunt</th>
                <th>Médecin auteur</th>
                <th class="text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($alertesActifs as $a): ?>
                <tr>
                  <td><input type="checkbox" class="rowSel"></td>
                  <td><span class="pill">#<?= (int)($a['id'] ?? 0) ?></span></td>
                  <td><?= h((string)($a['date_signalisation'] ?? '')) ?></td>
                  <td><?= h((string)($a['designation_site'] ?? '')) ?></td>
                  <td><?= h((string)($a['service'] ?? '')) ?></td>
                  <td><?= h((string)($a['chef_service'] ?? '')) ?></td>
                  <td><?= h(trim((string)($a['defunt_prenom'] ?? '').' '.($a['defunt_nom'] ?? ''))) ?></td>
                  <td><?= h(trim((string)($a['creator_prenom'] ?? '').' '.($a['creator_nom'] ?? ''))) ?></td>
                  <td class="text-right">
                    <div class="inline-flex items-center gap-2">
                      <button type="button" class="btn-ghost-mini btnViewAlerte" data-id="<?= (int)($a['id'] ?? 0) ?>" title="Visualiser"><i class="fa-solid fa-eye"></i></button>
                      <button type="button" class="btn-ghost-mini btnEditAlerte" data-id="<?= (int)($a['id'] ?? 0) ?>" title="Modifier"><i class="fa-solid fa-pen"></i></button>
                      <button type="button" class="btn-ghost-mini btnArchiveAlerte" data-id="<?= (int)($a['id'] ?? 0) ?>" title="Archiver"><i class="fa-solid fa-box-archive"></i></button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>

      <div class="subtab-pane hidden" data-subtab-pane="archive">
        <?php if (empty($alertesArchives)): ?>
          <p class="text-slate-500 text-sm">Aucune alerte archivée.</p>
        <?php else: ?>
        <div class="overflow-x-auto">
          <table class="tbl data-table" data-name="alertes_archivees">
            <thead>
              <tr>
                <th style="width:38px"><input type="checkbox" class="selAll"></th>
                <th>#</th>
                <th>Date</th>
                <th>Site</th>
                <th>Service</th>
                <th>Chef de service</th>
                <th>Défunt</th>
                <th>Médecin auteur</th>
                <th class="text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($alertesArchives as $a): ?>
                <tr>
                  <td><input type="checkbox" class="rowSel"></td>
                  <td><span class="pill">#<?= (int)($a['id'] ?? 0) ?></span></td>
                  <td><?= h((string)($a['date_signalisation'] ?? '')) ?></td>
                  <td><?= h((string)($a['designation_site'] ?? '')) ?></td>
                  <td><?= h((string)($a['service'] ?? '')) ?></td>
                  <td><?= h((string)($a['chef_service'] ?? '')) ?></td>
                  <td><?= h(trim((string)($a['defunt_prenom'] ?? '').' '.($a['defunt_nom'] ?? ''))) ?></td>
                  <td><?= h(trim((string)($a['creator_prenom'] ?? '').' '.($a['creator_nom'] ?? ''))) ?></td>
                  <td class="text-right">
                    <div class="inline-flex items-center gap-2">
                      <button type="button" class="btn-ghost-mini btnViewAlerte" data-id="<?= (int)($a['id'] ?? 0) ?>" title="Visualiser"><i class="fa-solid fa-eye"></i></button>
                      <button type="button" class="btn-ghost-mini btnEditAlerte" data-id="<?= (int)($a['id'] ?? 0) ?>" title="Modifier"><i class="fa-solid fa-pen"></i></button>
                      <button type="button" class="btn-ghost-mini btnArchiveAlerte" data-id="<?= (int)($a['id'] ?? 0) ?>" title="Réintégrer" data-mode="restore">
                        <i class="fa-solid fa-rotate-left"></i>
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
    <?php endif; ?>

    <!-- ===================== SUIVI TAB ===================== -->
    <?php if ($showSuiviSection): ?>
    <div id="tab-suivi" class="tab-pane <?= $defaultTab==='tab-suivi' ? '' : 'hidden' ?>" data-has-subtabs="1">
      <div class="flex items-center gap-2 mb-3">
        <button type="button" class="subtab-btn active" data-subtab="actif"><i class="fa-solid fa-bolt"></i> Actifs <span class="pill"><?= (int)count($suivisActifs) ?></span></button>
        <button type="button" class="subtab-btn" data-subtab="archive"><i class="fa-solid fa-box-archive"></i> Archivés <span class="pill"><?= (int)count($suivisArchives) ?></span></button>

        <?php if ($canSuivi): ?>
          <div class="ml-auto">
            <button id="openAddSuivi3" type="button" class="btn btn-primary">
              <i class="fa-solid fa-notes-medical"></i> Ajouter un suivi
            </button>
          </div>
        <?php endif; ?>
      </div>

      <div class="subtab-pane" data-subtab-pane="actif">
        <?php if (empty($suivisActifs)): ?>
          <p class="text-slate-500 text-sm">Aucun suivi actif saisi pour le moment.</p>
        <?php else: ?>
        <div class="overflow-x-auto">
          <table class="tbl data-table" data-name="suivis_actifs">
            <thead>
              <tr>
                <th style="width:38px"><input type="checkbox" class="selAll"></th>
                <th>#</th>
                <th>Attribution</th>
                <th>Statut greffe</th>
                <th>Date de suivi</th>
                <th>Résultats cliniques</th>
                <th class="text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($suivisActifs as $s): ?>
              <tr>
                <td><input type="checkbox" class="rowSel"></td>
                <td><span class="pill">#<?= (int)($s['id'] ?? 0) ?></span></td>
                <td><?= h((string)($s['attribution_id'] ?? '')) ?></td>
                <td><?= h((string)($s['statut_greffe'] ?? '')) ?></td>
                <td><?= h((string)($s['date_suivi'] ?? '')) ?></td>
                <td><?= h((string)($s['resultats_cliniques'] ?? '')) ?></td>
                <td class="text-right">
                  <div class="inline-flex items-center gap-2">
                    <button type="button" class="btn-ghost-mini btnViewSuivi" title="Visualiser" data-id="<?= (int)($s['id'] ?? 0) ?>"><i class="fa-solid fa-eye"></i></button>
                    <button type="button" class="btn-ghost-mini btnEditSuivi" title="Modifier" data-id="<?= (int)($s['id'] ?? 0) ?>"><i class="fa-solid fa-pen"></i></button>
                    <button type="button" class="btn-ghost-mini btnArchiveSuivi" title="Archiver" data-id="<?= (int)($s['id'] ?? 0) ?>"><i class="fa-solid fa-box-archive"></i></button>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>

      <div class="subtab-pane hidden" data-subtab-pane="archive">
        <?php if (empty($suivisArchives)): ?>
          <p class="text-slate-500 text-sm">Aucun suivi archivé.</p>
        <?php else: ?>
        <div class="overflow-x-auto">
          <table class="tbl data-table" data-name="suivis_archives">
            <thead>
              <tr>
                <th style="width:38px"><input type="checkbox" class="selAll"></th>
                <th>#</th>
                <th>Attribution</th>
                <th>Statut greffe</th>
                <th>Date de suivi</th>
                <th>Résultats cliniques</th>
                <th class="text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($suivisArchives as $s): ?>
              <tr>
                <td><input type="checkbox" class="rowSel"></td>
                <td><span class="pill">#<?= (int)($s['id'] ?? 0) ?></span></td>
                <td><?= h((string)($s['attribution_id'] ?? '')) ?></td>
                <td><?= h((string)($s['statut_greffe'] ?? '')) ?></td>
                <td><?= h((string)($s['date_suivi'] ?? '')) ?></td>
                <td><?= h((string)($s['resultats_cliniques'] ?? '')) ?></td>
                <td class="text-right">
                  <div class="inline-flex items-center gap-2">
                    <button type="button" class="btn-ghost-mini btnViewSuivi" title="Visualiser" data-id="<?= (int)($s['id'] ?? 0) ?>"><i class="fa-solid fa-eye"></i></button>
                    <button type="button" class="btn-ghost-mini btnEditSuivi" title="Modifier" data-id="<?= (int)($s['id'] ?? 0) ?>"><i class="fa-solid fa-pen"></i></button>
                    <button type="button" class="btn-ghost-mini btnArchiveSuivi" title="Réintégrer" data-id="<?= (int)($s['id'] ?? 0) ?>" data-mode="restore">
                      <i class="fa-solid fa-rotate-left"></i>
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
    <?php endif; ?>

    <div class="flex items-center justify-between pt-4">
      <div class="text-sm text-slate-500"><span id="pageInfo">0–0 / 0</span></div>
      <div class="flex items-center gap-2">
        <button id="prevPage" type="button" class="btn-ghost"><i class="fa-solid fa-chevron-left"></i></button>
        <button id="nextPage" type="button" class="btn-ghost"><i class="fa-solid fa-chevron-right"></i></button>
      </div>
    </div>
  </div>

  <!-- ================= LISTE DONNEURS ================= -->
  <a id="liste-donneurs"></a>
  <div class="card mb-6" id="blockListeDonneurs">
    <div class="flex items-center gap-2 mb-3">
      <h3 class="card-title text-lg"><i class="fa-solid fa-list"></i> Liste des donneurs</h3>
      <span class="badge"><i class="fa-solid fa-arrow-down-a-z"></i> Ordre alphabétique</span>
      <div class="ml-auto">
        <?php if ($canDonneur): ?><button class="btn btn-primary" type="button" id="openAddDonneur3"><i class="fa-solid fa-plus"></i> Ajouter</button><?php endif; ?>
      </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-4">
      <div class="field md:col-span-2">
        <label>Recherche</label>
        <div class="input-wrap"><i class="fa-solid fa-magnifying-glass"></i>
          <input class="input js-filter-donneurs" placeholder="Identité / CNI / N° enregistrement / N° dossier">
        </div>
        <div class="text-xs text-slate-500">Filtrage instantané côté navigateur (sur la page courante).</div>
      </div>
      <div class="field">
        <label>Par page</label>
        <div class="input-wrap"><i class="fa-solid fa-list-ol"></i>
          <select class="input js-per-donneurs" data-anchor="#liste-donneurs">
            <?php foreach ([10,20,50,100] as $x): ?>
              <option value="<?= (int)$x ?>" <?= ((int)($listeDonneurs['per'] ?? 20) === (int)$x) ? 'selected' : '' ?>><?= (int)$x ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="md:col-span-3 flex justify-end gap-2">
        <button type="button" class="btn btn-ghost js-reset-donneurs"><i class="fa-solid fa-rotate-left"></i> Reset</button>
      </div>
    </div>

    <?php if (!$showDonSection): ?>
      <p class="text-slate-500 text-sm">Vous n’avez pas l’autorisation d’accéder à cette liste.</p>
    <?php else: ?>
      <?php $rows = $listeDonneurs['rows'] ?? []; ?>
      <?php if (empty($rows)): ?>
        <p class="text-slate-500 text-sm">Aucun donneur trouvé.</p>
      <?php else: ?>
        <div class="overflow-x-auto">
          <table class="tbl js-table-donneurs" data-name="liste_donneurs">
            <thead>
              <tr>
                <th>#</th>
                <th>Identité</th>
                <th>CNI</th>
                <th>N° Enregistrement</th>
                <th>N° Dossier</th>
                <th>Sélection</th>
                <th>Créé le</th>
                <th class="text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $d):
                $locked = donorIsNonConclusive($d);
                $lockHint = donorNonConclusiveHint($d);
              ?>
                <tr>
                  <td><span class="pill">#<?= (int)($d['id'] ?? 0) ?></span></td>
                  <td><?= h((string)($d['identite'] ?? '')) ?></td>
                  <td><?= h((string)($d['cni'] ?? '—')) ?></td>
                  <td><?= h((string)($d['numero_enregistrement'] ?? '—')) ?></td>
                  <td><?= h((string)($d['numero_dossier'] ?? '—')) ?></td>
                  <td>
                    <?php if ($locked): ?>
                      <span class="badge state-lock" title="<?= h($lockHint) ?>"><i class="fa-solid fa-lock"></i> Non concluant</span>
                    <?php else: ?>
                      <span class="badge state-yes"><i class="fa-solid fa-shield-heart"></i> OK</span>
                    <?php endif; ?>
                  </td>
                  <td><?= h((string)($d['cree_le'] ?? $d['created_at'] ?? '')) ?></td>
                  <td class="text-right">
                    <div class="inline-flex items-center gap-2">
                      <button type="button" class="btn-ghost-mini btnViewDonneur" title="Visualiser" data-id="<?= (int)($d['id'] ?? 0) ?>"><i class="fa-solid fa-eye"></i></button>
                      <button type="button" class="btn-ghost-mini btnEditDonneur <?= $locked ? 'btn-disabled':'' ?>" title="<?= $locked?'Verrouillé: non concluant':'Modifier' ?>" data-id="<?= (int)($d['id'] ?? 0) ?>"><i class="fa-solid fa-pen"></i></button>
                      <button type="button" class="btn-ghost-mini btnArchiveDonneur" title="Archiver" data-id="<?= (int)($d['id'] ?? 0) ?>"><i class="fa-solid fa-box-archive"></i></button>
                      <?php if ($canPrelever): ?>
                        <button type="button" class="btn-ghost-mini openPrelevFromRow <?= $locked ? 'btn-disabled':'' ?>" title="<?= $locked?'Impossible: non concluant':'Enregistrer prélèvement' ?>"
                                data-donneur-id="<?= (int)($d['id'] ?? 0) ?>" data-identite="<?= h((string)($d['identite'] ?? '')) ?>">
                          <i class="fa-solid fa-syringe"></i>
                        </button>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <?php
          $total = (int)($listeDonneurs['total'] ?? 0);
          $page  = (int)($listeDonneurs['page'] ?? 1);
          $per   = (int)($listeDonneurs['per'] ?? 20);
          $q     = (string)($listeDonneurs['q'] ?? '');
          $base  = $BP.'/medecin'.buildPageUrl($keepQuery, [
            'q_donneurs' => $q,
            'per_donneurs' => $per,
            'page_donneurs' => null,
          ]);
          $base .= '#liste-donneurs';
        ?>
        <div class="flex items-center justify-between pt-4">
          <div class="text-sm text-slate-500">
            <?= h((string)$total) ?> résultat(s) • Page <?= (int)$page ?>
          </div>
          <?= renderSmartPagination($total, $page, $per, $base, 'page_donneurs') ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <!-- ================= LISTE RECEVEURS ================= -->
  <a id="liste-receveurs"></a>
  <div class="card mb-6" id="blockListeReceveurs">
    <div class="flex items-center gap-2 mb-3">
      <h3 class="card-title text-lg"><i class="fa-solid fa-list-check"></i> Liste des receveurs</h3>
      <span class="badge"><i class="fa-solid fa-arrow-down-a-z"></i> Ordre alphabétique</span>
      <div class="ml-auto">
        <?php if ($canReceveur): ?><button class="btn btn-primary" type="button" id="openAddReceveur3"><i class="fa-solid fa-plus"></i> Ajouter</button><?php endif; ?>
      </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-4">
      <div class="field md:col-span-2">
        <label>Recherche</label>
        <div class="input-wrap"><i class="fa-solid fa-magnifying-glass"></i>
          <input class="input js-filter-receveurs" placeholder="Nom / Prénom / Identité">
        </div>
        <div class="text-xs text-slate-500">Filtrage instantané côté navigateur (sur la page courante).</div>
      </div>
      <div class="field">
        <label>Par page</label>
        <div class="input-wrap"><i class="fa-solid fa-list-ol"></i>
          <select class="input js-per-receveurs" data-anchor="#liste-receveurs">
            <?php foreach ([10,20,50,100] as $x): ?>
              <option value="<?= (int)$x ?>" <?= ((int)($listeReceveurs['per'] ?? 20) === (int)$x) ? 'selected' : '' ?>><?= (int)$x ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="md:col-span-3 flex justify-end gap-2">
        <button type="button" class="btn btn-ghost js-reset-receveurs"><i class="fa-solid fa-rotate-left"></i> Reset</button>
      </div>
    </div>

    <?php if (!$canReceveur): ?>
      <p class="text-slate-500 text-sm">Vous n’avez pas l’autorisation d’accéder à cette liste.</p>
    <?php else: ?>
      <?php $rows = $listeReceveurs['rows'] ?? []; ?>
      <?php if (empty($rows)): ?>
        <p class="text-slate-500 text-sm">Aucun receveur trouvé.</p>
      <?php else: ?>
        <div class="overflow-x-auto">
          <table class="tbl js-table-receveurs" data-name="liste_receveurs">
            <thead>
              <tr>
                <th>Inscription</th>
                <th>Patient</th>
                <th>Âge</th>
                <th>Pathologie</th>
                <th>AV</th>
                <th>Sign. Dir.</th>
                <th>Statut CNDT</th>
                <th class="text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $r):
                $signed = ((int)($r['pj_sign_count'] ?? 0)) > 0;
                $statut = (string)($r['statut'] ?? 'INACTIF');
              ?>
                <tr>
                  <td><span class="pill">#<?= (int)($r['inscription_id'] ?? $r['id'] ?? 0) ?></span></td>
                  <td><?= h(trim((string)($r['prenom'] ?? '').' '.($r['nom'] ?? '').' • '.($r['identite'] ?? ''))) ?></td>
                  <td><?= (int)($r['age'] ?? 0) ?></td>
                  <td><?= h((string)($r['type_pathologie'] ?? '')) ?></td>
                  <td><?= h((string)($r['acuite_visuelle'] ?? '')) ?></td>
                  <td>
                    <?php if ($signed): ?>
                      <span class="badge state-yes"><i class="fa-solid fa-signature"></i> Signé</span>
                    <?php else: ?>
                      <span class="badge state-wait"><i class="fa-regular fa-clock"></i> En attente</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ($statut==='EN_ATTENTE'): ?>
                      <span class="badge state-yes"><i class="fa-solid fa-shield-heart"></i> EN_ATTENTE</span>
                    <?php else: ?>
                      <span class="badge state-wait"><i class="fa-regular fa-hourglass-half"></i> INACTIF</span>
                    <?php endif; ?>
                  </td>
                  <td class="text-right">
                    <div class="inline-flex items-center gap-2">
                      <button type="button" class="btn-ghost-mini btnViewReceveur" title="Visualiser" data-id="<?= (int)($r['inscription_id'] ?? $r['id'] ?? 0) ?>"><i class="fa-solid fa-eye"></i></button>
                      <button type="button" class="btn-ghost-mini btnEditReceveur" title="Modifier" data-id="<?= (int)($r['inscription_id'] ?? $r['id'] ?? 0) ?>"><i class="fa-solid fa-pen"></i></button>
                      <button type="button" class="btn-ghost-mini btnArchiveReceveur" title="Archiver" data-id="<?= (int)($r['inscription_id'] ?? $r['id'] ?? 0) ?>"><i class="fa-solid fa-box-archive"></i></button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <?php
          $total = (int)($listeReceveurs['total'] ?? 0);
          $page  = (int)($listeReceveurs['page'] ?? 1);
          $per   = (int)($listeReceveurs['per'] ?? 20);
          $q     = (string)($listeReceveurs['q'] ?? '');
          $base  = $BP.'/medecin'.buildPageUrl($keepQuery, [
            'q_receveurs' => $q,
            'per_receveurs' => $per,
            'page_receveurs' => null,
          ]);
          $base .= '#liste-receveurs';
        ?>
        <div class="flex items-center justify-between pt-4">
          <div class="text-sm text-slate-500">
            <?= h((string)$total) ?> résultat(s) • Page <?= (int)$page ?>
          </div>
          <?= renderSmartPagination($total, $page, $per, $base, 'page_receveurs') ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <!-- ================= FICHES ALERTES PRELEVEMENT (section) ================= -->
  <a id="alertes-prelevement"></a>
  <div class="card mb-8">
    <div class="flex items-center gap-2 mb-3">
      <h3 class="card-title text-lg"><i class="fa-solid fa-bell"></i> Alerter Prélèvement</h3>
      <span class="badge"><i class="fa-solid fa-eye"></i> Visibilité contrôlée</span>
      <div class="ml-auto">
        <button class="btn btn-primary" type="button" id="openAlertePrelev2"><i class="fa-solid fa-plus"></i> Nouvelle fiche</button>
      </div>
    </div>

    <div class="text-sm text-slate-500 mb-3">
      Visible par <b>le médecin auteur</b> et les <b>médecins préleveurs</b> de l’établissement.
    </div>

    <?php if (empty($alertes)): ?>
      <p class="text-slate-500 text-sm">Aucune fiche alerte pour le moment.</p>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="tbl">
          <thead>
            <tr>
              <th>#</th>
              <th>Date signalisation</th>
              <th>Site</th>
              <th>Service</th>
              <th>Chef de service</th>
              <th>Défunt</th>
              <th>Médecin (auteur)</th>
              <th class="text-right">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($alertes as $a): ?>
              <tr>
                <td><span class="pill">#<?= (int)($a['id'] ?? 0) ?></span></td>
                <td><?= h((string)($a['date_signalisation'] ?? '')) ?></td>
                <td><?= h((string)($a['designation_site'] ?? '')) ?></td>
                <td><?= h((string)($a['service'] ?? '')) ?></td>
                <td><?= h((string)($a['chef_service'] ?? '')) ?></td>
                <td><?= h(trim((string)($a['defunt_prenom'] ?? '').' '.($a['defunt_nom'] ?? ''))) ?></td>
                <td><?= h(trim((string)($a['creator_prenom'] ?? '').' '.($a['creator_nom'] ?? ''))) ?></td>
                <td class="text-right">
                  <div class="inline-flex items-center gap-2">
                    <button type="button" class="btn-ghost-mini btnViewAlerte" data-id="<?= (int)($a['id'] ?? 0) ?>" title="Visualiser"><i class="fa-solid fa-eye"></i></button>
                    <button type="button" class="btn-ghost-mini btnEditAlerte" data-id="<?= (int)($a['id'] ?? 0) ?>" title="Modifier"><i class="fa-solid fa-pen"></i></button>
                    <button type="button" class="btn-ghost-mini btnArchiveAlerte" data-id="<?= (int)($a['id'] ?? 0) ?>" title="Archiver"><i class="fa-solid fa-box-archive"></i></button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

</section>

<!-- =================== MODALES =================== -->

<!-- =================== Modal DONNEUR (MULTI-ETAPES + FICHE SELECTION CORNEES) =================== -->
<?php if ($canDonneur): ?>
<div id="donneurModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="donneurTitle">
  <div class="modal-card max-w-5xl mx-auto">

    <!-- HEADER (sticky) -->
    <div class="modal-head">
      <button class="absolute top-3 right-3 text-gray-700 hover:text-gray-900 close-donneur" type="button" aria-label="Fermer">
        <i class="fa-solid fa-circle-xmark fa-lg"></i>
      </button>

      <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
          <h2 id="donneurTitle" class="text-xl mb-1 flex items-center gap-2 text-accent font-black">
            <i class="fa-solid fa-hand-holding-heart"></i> <span id="donModalTitleTxt">Nouveau donneur</span>
          </h2>
          <div class="text-sm text-slate-500">
            Formulaire multi-étapes • Donneur cornées + tableau de sélection • Récap dynamique
          </div>
        </div>

        <span class="badge shrink-0">
          <i class="fa-solid fa-file-medical"></i> Fiche de sélection cornées
        </span>
      </div>

      <div class="divider"></div>

      <!-- Stepper compact -->
      <div class="stepper compact" id="donStepBar" aria-label="Étapes du formulaire donneur">
        <div class="step active" data-step="1"><span class="dot">1</span> Identité</div>
        <div class="step" data-step="2"><span class="dot">2</span> Hospitalisation</div>
        <div class="step" data-step="3"><span class="dot">3</span> Décès</div>
        <div class="step" data-step="4"><span class="dot">4</span> Circonstances</div>
        <div class="step" data-step="5"><span class="dot">5</span> Documents</div>
        <div class="step" data-step="6"><span class="dot">6</span> Histoire & antécédents</div>
        <div class="step" data-step="7"><span class="dot">7</span> Tableau sélection</div>
        <div class="step" data-step="8"><span class="dot">8</span> Responsable</div>
        <div class="step" data-step="9"><span class="dot">9</span> Récap</div>
      </div>
    </div>

    <form id="donneurForm" method="post" action="<?= $BP ?>/medecin/donneur/create" class="contents" autocomplete="off">
      <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>

      <!-- BODY (scrollable) -->
      <div class="modal-body space-y-3">

        <!-- STEP 1 -->
        <div class="step-pane show" data-step-pane="1">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-3">

            <div class="field md:col-span-2">
              <label>Identité du donneur</label>
              <div class="input-wrap"><i class="fa-solid fa-id-card"></i>
                <input type="text" name="identite" class="input" required placeholder="Numéro / Identifiant unique">
              </div>
              <div class="err">Ce champ est obligatoire.</div>
              <div class="helper">Obligatoire (référence rapide du dossier).</div>
            </div>

            <div class="field">
              <label>Nom</label>
              <div class="input-wrap"><i class="fa-solid fa-user"></i>
                <input type="text" name="donneur_nom" class="input" required placeholder="Nom">
              </div>
              <div class="err">Ce champ est obligatoire.</div>
            </div>

            <div class="field">
              <label>Prénom</label>
              <div class="input-wrap"><i class="fa-solid fa-user"></i>
                <input type="text" name="donneur_prenom" class="input" required placeholder="Prénom">
              </div>
              <div class="err">Ce champ est obligatoire.</div>
            </div>

            <div class="field">
              <label>Date de naissance</label>
              <div class="input-wrap"><i class="fa-regular fa-calendar"></i>
                <input type="date" name="donneur_date_naissance" class="input" required>
              </div>
              <div class="err">Ce champ est obligatoire.</div>
            </div>

            <div class="field">
              <label>Sexe</label>
              <div class="yesno">
                <label class="radio-pill"><input type="radio" name="donneur_sexe" value="F" required checked> Féminin</label>
                <label class="radio-pill"><input type="radio" name="donneur_sexe" value="M" required> Masculin</label>
              </div>
              <div class="err">Sélection obligatoire.</div>
            </div>

            <div class="field">
              <label>Numéro CNI</label>
              <div class="input-wrap"><i class="fa-solid fa-address-card"></i>
                <input type="text" name="cni" id="cniInput" class="input" required placeholder="Ex: 1 2345 67890 1234">
              </div>
              <div class="err">Ce champ est obligatoire.</div>
              <div class="helper">Servira à générer le numéro d’enregistrement.</div>
            </div>

            <div class="field">
              <label>Numéro d’enregistrement (auto)</label>
              <div class="input-wrap"><i class="fa-solid fa-hashtag"></i>
                <input type="text" id="numEnregPreview" class="input" value="" readonly>
                <input type="hidden" name="numero_enregistrement" id="numEnregHidden" value="">
              </div>
              <div class="helper">Pré-rempli automatiquement (le serveur peut recalculer à l’enregistrement).</div>
            </div>

            <div class="field md:col-span-2">
              <label>Dossier (N° dossier patient)</label>
              <div class="input-wrap"><i class="fa-solid fa-folder-open"></i>
                <input type="text" name="numero_dossier" class="input" required placeholder="N° dossier patient">
              </div>
              <div class="err">Ce champ est obligatoire.</div>
            </div>

            <div class="field">
              <label>Code greffon</label>
              <div class="input-wrap"><i class="fa-solid fa-barcode"></i>
                <input type="text" name="code_greffon" class="input" required placeholder="Code greffon">
              </div>
              <div class="err">Ce champ est obligatoire.</div>
            </div>

            <div class="field">
              <label>Hospitalisation</label>
              <div class="yesno">
                <label class="radio-pill"><input type="radio" name="hospitalisation" value="oui" required checked> Oui</label>
                <label class="radio-pill"><input type="radio" name="hospitalisation" value="non" required> Non</label>
              </div>
              <div class="err">Sélection obligatoire.</div>
            </div>

            <div class="field md:col-span-2">
              <label>Consentement</label>
              <div class="input-wrap"><i class="fa-solid fa-file-signature"></i>
                <select name="consentement" class="input" required>
                  <option value="" disabled>— Choisir —</option>
                  <option value="Don" selected>Don</option>
                  <option value="Refus">Refus</option>
                </select>
              </div>
              <div class="err">Sélection obligatoire.</div>
              <div class="warn-box mt-2">
                <b>Rappel :</b> si “Refus”, le donneur ne doit pas être validé pour prélèvement.
              </div>
            </div>

            <div class="field md:col-span-2">
              <label>Greffons (info)</label>
              <div class="grid grid-cols-2 md:grid-cols-3 gap-2 text-sm">
                <?php foreach (['CORNEE','REIN','FOIE','COEUR','POUMON','PANCREAS'] as $g): ?>
                  <label class="inline-flex items-center gap-2">
                    <input type="checkbox" name="greffons[]" value="<?= h($g) ?>"> <?= h($g) ?>
                  </label>
                <?php endforeach; ?>
              </div>
              <div class="helper">Info complémentaire (non bloquant).</div>
            </div>

          </div>
        </div>

               <!-- STEP 2 -->
        <div class="step-pane" data-step-pane="2">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-3">

            <div class="field md:col-span-2">
              <label>Service d’hospitalisation</label>
              <div class="input-wrap"><i class="fa-solid fa-hospital"></i>
                <input type="text" name="hosp_service" class="input" placeholder="Ex: Réanimation / Urgences / Médecine interne">
              </div>
              <div class="helper">Si connu.</div>
            </div>

            <div class="field">
              <label>Date d’entrée</label>
              <div class="input-wrap"><i class="fa-regular fa-calendar"></i>
                <input type="date" name="hosp_date_entree" class="input">
              </div>
            </div>

            <div class="field">
              <label>Date de sortie</label>
              <div class="input-wrap"><i class="fa-regular fa-calendar"></i>
                <input type="date" name="hosp_date_sortie" class="input">
              </div>
              <div class="helper">Si non applicable, laisser vide.</div>
            </div>

            <div class="field md:col-span-2">
              <label>Motif / Diagnostic d’hospitalisation</label>
              <div class="input-wrap"><i class="fa-solid fa-stethoscope"></i>
                <textarea name="hosp_motif" class="input" rows="3" placeholder="Motif, diagnostic, observations…"></textarea>
              </div>
            </div>

            <div class="field">
              <label>Chef de service</label>
              <div class="input-wrap"><i class="fa-solid fa-user-doctor"></i>
                <input type="text" name="chef_service" class="input" placeholder="Nom du chef de service">
              </div>
            </div>

            <div class="field">
              <label>Téléphone (service)</label>
              <div class="input-wrap"><i class="fa-solid fa-phone"></i>
                <input type="text" name="hosp_tel_service" class="input" placeholder="Ex: 77 000 00 00">
              </div>
            </div>

          </div>
        </div>

        <!-- STEP 3 -->
        <div class="step-pane" data-step-pane="3">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-3">

            <div class="field">
              <label>Date du décès</label>
              <div class="input-wrap"><i class="fa-regular fa-calendar"></i>
                <input type="date" name="date_deces" class="input">
              </div>
            </div>

            <div class="field">
              <label>Heure du décès</label>
              <div class="input-wrap"><i class="fa-regular fa-clock"></i>
                <input type="time" name="heure_deces" class="input">
              </div>
            </div>

            <div class="field md:col-span-2">
              <label>Lieu du décès</label>
              <div class="input-wrap"><i class="fa-solid fa-location-dot"></i>
                <input type="text" name="lieu_deces" class="input" placeholder="Ex: Salle d’hospitalisation / Urgences / Réanimation">
              </div>
            </div>

            <div class="field md:col-span-2">
              <label>Cause / circonstances du décès (résumé)</label>
              <div class="input-wrap"><i class="fa-solid fa-notes-medical"></i>
                <textarea name="cause_deces" class="input" rows="4" placeholder="Résumé médical…"></textarea>
              </div>
            </div>

          </div>
        </div>

        <!-- STEP 4 -->
        <div class="step-pane" data-step-pane="4">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-3">

            <div class="field md:col-span-2">
              <label>Circonstances particulières</label>
              <div class="input-wrap"><i class="fa-solid fa-triangle-exclamation"></i>
                <textarea name="circonstances" class="input" rows="4" placeholder="Accident, infection, transfusion, exposition, etc."></textarea>
              </div>
              <div class="helper">Décrire brièvement tout élément pertinent.</div>
            </div>

            <div class="field">
              <label>Fièvre récente</label>
              <div class="yesno">
                <label class="radio-pill"><input type="radio" name="fievre" value="oui"> Oui</label>
                <label class="radio-pill"><input type="radio" name="fievre" value="non" checked> Non</label>
              </div>
            </div>

            <div class="field">
              <label>Infection connue/suspectée</label>
              <div class="yesno">
                <label class="radio-pill"><input type="radio" name="infection" value="oui"> Oui</label>
                <label class="radio-pill"><input type="radio" name="infection" value="non" checked> Non</label>
              </div>
            </div>

            <div class="field md:col-span-2">
              <label>Détails (si Oui)</label>
              <div class="input-wrap"><i class="fa-solid fa-bacteria"></i>
                <input type="text" name="infection_details" class="input" placeholder="Type, site, date, traitement…">
              </div>
              <div class="helper">Optionnel.</div>
            </div>

          </div>
        </div>

        <!-- STEP 5 -->
        <div class="step-pane" data-step-pane="5">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-3">

            <div class="field md:col-span-2">
              <label>Documents disponibles</label>
              <div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-sm">
                <?php foreach ([
                  'certificat_deces' => 'Certificat de décès',
                  'dossier_medical'  => 'Dossier médical',
                  'serologie'        => 'Sérologies',
                  'imagerie'         => 'Imagerie / Comptes rendus',
                  'autre_doc'        => 'Autre'
                ] as $k=>$lbl): ?>
                  <label class="inline-flex items-center gap-2">
                    <input type="checkbox" name="documents[<?= h($k) ?>]" value="1"> <?= h($lbl) ?>
                  </label>
                <?php endforeach; ?>
              </div>
              <div class="helper">Information déclarative (si vous gérez les PJ ailleurs).</div>
            </div>

            <div class="field md:col-span-2">
              <label>Notes documents</label>
              <div class="input-wrap"><i class="fa-solid fa-file-lines"></i>
                <textarea name="documents_notes" class="input" rows="4" placeholder="Références, manquants, remarques…"></textarea>
              </div>
            </div>

          </div>
        </div>

        <!-- STEP 6 -->
        <div class="step-pane" data-step-pane="6">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-3">

            <div class="field md:col-span-2">
              <label>Antécédents (médicaux / chirurgicaux)</label>
              <div class="input-wrap"><i class="fa-solid fa-notes-medical"></i>
                <textarea name="antecedents" class="input" rows="5" placeholder="Diabète, HTA, cancer, VIH, TB, greffe, etc."></textarea>
              </div>
            </div>

            <div class="field md:col-span-2">
              <label>Traitements en cours / récents</label>
              <div class="input-wrap"><i class="fa-solid fa-pills"></i>
                <textarea name="traitements" class="input" rows="4" placeholder="Antibiotiques, immunosuppresseurs, etc."></textarea>
              </div>
            </div>

            <div class="field">
              <label>Transfusion récente</label>
              <div class="yesno">
                <label class="radio-pill"><input type="radio" name="transfusion" value="oui"> Oui</label>
                <label class="radio-pill"><input type="radio" name="transfusion" value="non" checked> Non</label>
              </div>
            </div>

            <div class="field">
              <label>Risque infectieux majeur</label>
              <div class="yesno">
                <label class="radio-pill"><input type="radio" name="risque_infectieux" value="oui"> Oui</label>
                <label class="radio-pill"><input type="radio" name="risque_infectieux" value="non" checked> Non</label>
              </div>
            </div>

          </div>
        </div>

        <!-- STEP 7 -->
        <div class="step-pane" data-step-pane="7">
          <div class="space-y-3">
            <div class="warn-box">
              <b>Important :</b> si au moins une contre-indication absolue = <b>Oui</b>, le donneur est <b>Non concluant</b> (verrouillage).
            </div>

            <input type="hidden" name="selection_json" id="selectionJson" value="[]">

            <div class="overflow-x-auto">
              <table class="tbl" id="selectionTable">
                <thead>
                  <tr>
                    <th>Critère</th>
                    <th style="width:200px">Réponse</th>
                    <th>Commentaire</th>
                  </tr>
                </thead>
                <tbody>
                  <?php
                    $criteria = [
                      ['key'=>'hepatite', 'label'=>'Hépatite B/C connue ou suspectée', 'absolute'=>1],
                      ['key'=>'vih', 'label'=>'VIH connu ou suspecté', 'absolute'=>1],
                      ['key'=>'septicemie', 'label'=>'Septicémie / infection généralisée', 'absolute'=>1],
                      ['key'=>'cancer_hema', 'label'=>'Hémopathie maligne', 'absolute'=>1],
                      ['key'=>'prion', 'label'=>'Suspicion maladie à prion', 'absolute'=>1],
                      ['key'=>'autre', 'label'=>'Autre contre-indication majeure', 'absolute'=>1],
                      ['key'=>'age_extreme', 'label'=>'Âge extrême (à discuter)', 'absolute'=>0],
                      ['key'=>'cause_deces_inconnue', 'label'=>'Cause du décès inconnue', 'absolute'=>0],
                    ];
                    foreach ($criteria as $c):
                  ?>
                    <tr data-crit="<?= h($c['key']) ?>" data-abs="<?= (int)$c['absolute'] ?>">
                      <td>
                        <div class="font-extrabold"><?= h($c['label']) ?></div>
                        <?php if ((int)$c['absolute']===1): ?>
                          <div class="text-xs text-rose-700 font-black">Contre-indication absolue</div>
                        <?php else: ?>
                          <div class="text-xs text-slate-500 font-black">À discuter</div>
                        <?php endif; ?>
                      </td>
                      <td>
                        <div class="yesno">
                          <label class="radio-pill">
                            <input type="radio" name="sel_<?= h($c['key']) ?>" value="OUI"> Oui
                          </label>
                          <label class="radio-pill">
                            <input type="radio" name="sel_<?= h($c['key']) ?>" value="NON" checked> Non
                          </label>
                        </div>
                      </td>
                      <td>
                        <div class="input-wrap"><i class="fa-solid fa-comment-dots"></i>
                          <input type="text" class="input sel-comment" placeholder="Détail / justification (optionnel)">
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>

            <div id="nonConcluantBox" class="danger-box hidden">
              <b>⚠ Donneur Non concluant :</b> au moins une contre-indication absolue est à <b>Oui</b>.
              <div class="text-sm mt-1">La modification/prélèvement pourra être bloqué côté listing.</div>
            </div>
          </div>
        </div>

        <!-- STEP 8 -->
        <div class="step-pane" data-step-pane="8">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-3">

            <div class="field">
              <label>Responsable (nom)</label>
              <div class="input-wrap"><i class="fa-solid fa-user-check"></i>
                <input type="text" name="responsable_nom" class="input" placeholder="Nom du responsable">
              </div>
            </div>

            <div class="field">
              <label>Fonction</label>
              <div class="input-wrap"><i class="fa-solid fa-briefcase-medical"></i>
                <input type="text" name="responsable_fonction" class="input" placeholder="Ex: Médecin / Infirmier / Directeur…">
              </div>
            </div>

            <div class="field">
              <label>Téléphone</label>
              <div class="input-wrap"><i class="fa-solid fa-phone"></i>
                <input type="text" name="responsable_tel" class="input" placeholder="Ex: 77 000 00 00">
              </div>
            </div>

            <div class="field">
              <label>Signature directeur</label>
              <div class="yesno">
                <label class="radio-pill"><input type="radio" name="signature_directeur" value="1"> Oui</label>
                <label class="radio-pill"><input type="radio" name="signature_directeur" value="0" checked> Non</label>
              </div>
            </div>

            <div class="field md:col-span-2">
              <label>Transmission CNDT</label>
              <div class="yesno">
                <label class="radio-pill"><input type="radio" name="transmission_cndt" value="1"> Oui</label>
                <label class="radio-pill"><input type="radio" name="transmission_cndt" value="0" checked> Non</label>
              </div>
              <div class="helper">Indique si la fiche a été transmise/validée CNDT (selon votre workflow).</div>
            </div>

          </div>
        </div>

        <!-- STEP 9 -->
        <div class="step-pane" data-step-pane="9">
          <div class="space-y-3">
            <div class="card" style="box-shadow:none;border:1px solid #e2e8f0">
              <div class="card-title mb-2"><i class="fa-solid fa-clipboard-check"></i> Récapitulatif</div>
              <div class="text-sm text-slate-500">Vérifiez avant d’enregistrer.</div>
              <div class="divider"></div>

              <div id="donRecap" class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
                <!-- Rempli en JS -->
              </div>

              <div id="donRecapWarn" class="danger-box hidden mt-3">
                <b>Attention :</b> donneur <b>Non concluant</b> détecté par la sélection.
              </div>
            </div>
          </div>
        </div>

      </div><!-- /modal-body -->

      <!-- FOOTER (sticky) -->
      <div class="modal-foot">
        <input type="hidden" name="donneur_id" id="donneurId" value="">
        <input type="hidden" name="mode" id="donneurMode" value="create">

        <div class="flex items-center justify-between gap-2">
          <button type="button" class="btn btn-ghost" id="donPrev">
            <i class="fa-solid fa-arrow-left"></i> Précédent
          </button>

          <div class="flex items-center gap-2">
            <button type="button" class="btn btn-secondary close-donneur">
              <i class="fa-solid fa-xmark"></i> Fermer
            </button>

            <button type="button" class="btn btn-ghost" id="donNext">
              Suivant <i class="fa-solid fa-arrow-right"></i>
            </button>

            <button type="submit" class="btn btn-primary" id="donSubmit">
              <i class="fa-solid fa-floppy-disk"></i> Enregistrer
            </button>
          </div>
        </div>
      </div>

    </form>
  </div>
</div>
<?php endif; ?>

<!-- =================== Modal RECEVEUR =================== -->
<?php if ($canReceveur): ?>
<div id="receveurModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="receveurTitle">
  <div class="modal-card max-w-3xl mx-auto">
    <div class="modal-head">
      <button class="absolute top-3 right-3 text-gray-700 hover:text-gray-900 close-receveur" type="button" aria-label="Fermer">
        <i class="fa-solid fa-circle-xmark fa-lg"></i>
      </button>
      <h2 id="receveurTitle" class="text-xl text-accent font-black flex items-center gap-2">
        <i class="fa-solid fa-user-injured"></i> <span id="recModalTitleTxt">Nouveau receveur</span>
      </h2>
      <div class="text-sm text-slate-500">Inscription en attente de greffe.</div>
    </div>

    <form id="receveurForm" method="post" action="<?= $BP ?>/medecin/receveur/create" class="contents" autocomplete="off">
      <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>

      <div class="modal-body space-y-3">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="field">
            <label>Nom</label>
            <div class="input-wrap"><i class="fa-solid fa-user"></i>
              <input type="text" name="nom" class="input" required>
            </div>
            <div class="err">Obligatoire.</div>
          </div>

          <div class="field">
            <label>Prénom</label>
            <div class="input-wrap"><i class="fa-solid fa-user"></i>
              <input type="text" name="prenom" class="input" required>
            </div>
            <div class="err">Obligatoire.</div>
          </div>

          <div class="field md:col-span-2">
            <label>Identité / Dossier</label>
            <div class="input-wrap"><i class="fa-solid fa-id-card"></i>
              <input type="text" name="identite" class="input" placeholder="Identifiant patient / N° dossier" required>
            </div>
            <div class="err">Obligatoire.</div>
          </div>

          <div class="field">
            <label>Âge</label>
            <div class="input-wrap"><i class="fa-solid fa-hashtag"></i>
              <input type="number" name="age" class="input" min="0" max="120">
            </div>
          </div>

          <div class="field">
            <label>Acuité visuelle (AV)</label>
            <div class="input-wrap"><i class="fa-solid fa-eye"></i>
              <input type="text" name="acuite_visuelle" class="input" placeholder="Ex: 2/10">
            </div>
          </div>

          <div class="field md:col-span-2">
            <label>Pathologie</label>
            <div class="input-wrap"><i class="fa-solid fa-disease"></i>
              <input type="text" name="type_pathologie" class="input" placeholder="Ex: Kératocône / Cicatrice cornéenne…">
            </div>
          </div>

          <div class="field md:col-span-2">
            <label>Notes</label>
            <div class="input-wrap"><i class="fa-solid fa-notes-medical"></i>
              <textarea name="notes" class="input" rows="4" placeholder="Remarques cliniques…"></textarea>
            </div>
          </div>

          <div class="field md:col-span-2">
            <label>Statut</label>
            <div class="input-wrap"><i class="fa-solid fa-shield-heart"></i>
              <select name="statut" class="input">
                <option value="EN_ATTENTE">EN_ATTENTE</option>
                <option value="INACTIF">INACTIF</option>
              </select>
            </div>
          </div>
        </div>
      </div>

      <div class="modal-foot">
        <input type="hidden" name="receveur_id" id="receveurId" value="">
        <input type="hidden" name="mode" id="receveurMode" value="create">
        <div class="flex justify-end gap-2">
          <button type="button" class="btn btn-secondary close-receveur"><i class="fa-solid fa-xmark"></i> Fermer</button>
          <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Enregistrer</button>
        </div>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- =================== Modal PRELEVEMENT =================== -->
<?php if ($canPrelever): ?>
<div id="prelevModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="prelevTitle">
  <div class="modal-card max-w-3xl mx-auto">
    <div class="modal-head">
      <button class="absolute top-3 right-3 text-gray-700 hover:text-gray-900 close-prelev" type="button" aria-label="Fermer">
        <i class="fa-solid fa-circle-xmark fa-lg"></i>
      </button>
      <h2 id="prelevTitle" class="text-xl text-accent font-black flex items-center gap-2">
        <i class="fa-solid fa-syringe"></i> Enregistrer prélèvement
      </h2>
      <div class="text-sm text-slate-500">
        Donneur : <b id="prelevDonneurName">—</b>
      </div>
    </div>

    <form id="prelevForm" method="post" action="<?= $BP ?>/medecin/prelevement/create" class="contents" autocomplete="off">
      <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>

      <div class="modal-body space-y-3">
        <input type="hidden" name="donneur_id" id="prelevDonneurId" value="">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="field">
            <label>Date prélèvement</label>
            <div class="input-wrap"><i class="fa-regular fa-calendar"></i>
              <input type="date" name="date_prelevement" class="input" required>
            </div>
            <div class="err">Obligatoire.</div>
          </div>

          <div class="field">
            <label>Heure</label>
            <div class="input-wrap"><i class="fa-regular fa-clock"></i>
              <input type="time" name="heure_prelevement" class="input">
            </div>
          </div>

          <div class="field md:col-span-2">
            <label>Observations</label>
            <div class="input-wrap"><i class="fa-solid fa-notes-medical"></i>
              <textarea name="observations" class="input" rows="4"></textarea>
            </div>
          </div>

          <div class="field md:col-span-2">
            <label>Résultat / Statut</label>
            <div class="input-wrap"><i class="fa-solid fa-circle-check"></i>
              <select name="statut" class="input">
                <option value="ENREGISTRE">ENREGISTRE</option>
                <option value="EN_ATTENTE">EN_ATTENTE</option>
              </select>
            </div>
          </div>

        </div>
      </div>

      <div class="modal-foot">
        <div class="flex justify-end gap-2">
          <button type="button" class="btn btn-secondary close-prelev"><i class="fa-solid fa-xmark"></i> Fermer</button>
          <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Enregistrer</button>
        </div>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- =================== Modal SUIVI =================== -->
<?php if ($canSuivi): ?>
<div id="suiviModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="suiviTitle">
  <div class="modal-card max-w-3xl mx-auto">
    <div class="modal-head">
      <button class="absolute top-3 right-3 text-gray-700 hover:text-gray-900 close-suivi" type="button" aria-label="Fermer">
        <i class="fa-solid fa-circle-xmark fa-lg"></i>
      </button>
      <h2 id="suiviTitle" class="text-xl text-accent font-black flex items-center gap-2">
        <i class="fa-solid fa-notes-medical"></i> <span id="suiviModalTitleTxt">Ajouter un suivi</span>
      </h2>
      <div class="text-sm text-slate-500">Suivi post-greffe.</div>
    </div>

    <form id="suiviForm" method="post" action="<?= $BP ?>/medecin/suivi/create" class="contents" autocomplete="off">
      <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>

      <div class="modal-body space-y-3">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">

          <div class="field">
            <label>Attribution ID</label>
            <div class="input-wrap"><i class="fa-solid fa-link"></i>
              <input type="text" name="attribution_id" class="input" required placeholder="ID attribution">
            </div>
            <div class="err">Obligatoire.</div>
          </div>

          <div class="field">
            <label>Date de suivi</label>
            <div class="input-wrap"><i class="fa-regular fa-calendar"></i>
              <input type="date" name="date_suivi" class="input" required>
            </div>
            <div class="err">Obligatoire.</div>
          </div>

          <div class="field md:col-span-2">
            <label>Statut greffe</label>
            <div class="input-wrap"><i class="fa-solid fa-heart-circle-check"></i>
              <input type="text" name="statut_greffe" class="input" placeholder="Ex: Bonne évolution / Rejet suspecté…">
            </div>
          </div>

          <div class="field md:col-span-2">
            <label>Résultats cliniques</label>
            <div class="input-wrap"><i class="fa-solid fa-stethoscope"></i>
              <textarea name="resultats_cliniques" class="input" rows="5"></textarea>
            </div>
          </div>

        </div>
      </div>

      <div class="modal-foot">
        <input type="hidden" name="suivi_id" id="suiviId" value="">
        <input type="hidden" name="mode" id="suiviMode" value="create">
        <div class="flex justify-end gap-2">
          <button type="button" class="btn btn-secondary close-suivi"><i class="fa-solid fa-xmark"></i> Fermer</button>
          <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Enregistrer</button>
        </div>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- =================== Modal ALERTE PRELEVEMENT =================== -->
<div id="alerteModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="alerteTitle">
  <div class="modal-card max-w-4xl mx-auto">
    <div class="modal-head">
      <button class="absolute top-3 right-3 text-gray-700 hover:text-gray-900 close-alerte" type="button" aria-label="Fermer">
        <i class="fa-solid fa-circle-xmark fa-lg"></i>
      </button>
      <h2 id="alerteTitle" class="text-xl text-accent font-black flex items-center gap-2">
        <i class="fa-solid fa-bell"></i> <span id="alerteModalTitleTxt">Nouvelle alerte prélèvement</span>
      </h2>
      <div class="text-sm text-slate-500">Fiche visible par auteur + médecins préleveurs de l’établissement.</div>
    </div>

    <form id="alerteForm" method="post" action="<?= $BP ?>/medecin/alerte/create" class="contents" autocomplete="off">
      <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>

      <div class="modal-body space-y-3">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">

          <div class="field">
            <label>Date signalisation</label>
            <div class="input-wrap"><i class="fa-regular fa-calendar"></i>
              <input type="date" name="date_signalisation" class="input" required>
            </div>
            <div class="err">Obligatoire.</div>
          </div>

          <div class="field">
            <label>Désignation du site</label>
            <div class="input-wrap"><i class="fa-solid fa-location-dot"></i>
              <input type="text" name="designation_site" class="input" required placeholder="Ex: Hôpital / Site…">
            </div>
            <div class="err">Obligatoire.</div>
          </div>

          <div class="field">
            <label>Service</label>
            <div class="input-wrap"><i class="fa-solid fa-hospital"></i>
              <select name="service" class="input">
                <option value="">— Choisir —</option>
                <?php foreach (($servicesParams ?? []) as $s): ?>
                  <option value="<?= h((string)$s) ?>"><?= h((string)$s) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="helper">Liste configurable.</div>
          </div>

          <div class="field">
            <label>Chef de service</label>
            <div class="input-wrap"><i class="fa-solid fa-user-doctor"></i>
              <input type="text" name="chef_service" class="input" placeholder="Nom">
            </div>
          </div>

          <div class="field">
            <label>Défunt — Prénom</label>
            <div class="input-wrap"><i class="fa-solid fa-user"></i>
              <input type="text" name="defunt_prenom" class="input" required>
            </div>
            <div class="err">Obligatoire.</div>
          </div>

          <div class="field">
            <label>Défunt — Nom</label>
            <div class="input-wrap"><i class="fa-solid fa-user"></i>
              <input type="text" name="defunt_nom" class="input" required>
            </div>
            <div class="err">Obligatoire.</div>
          </div>

          <div class="field md:col-span-2">
            <label>Observations</label>
            <div class="input-wrap"><i class="fa-solid fa-notes-medical"></i>
              <textarea name="observations" class="input" rows="5" placeholder="Contexte, délais, contact, urgence…"></textarea>
            </div>
          </div>

        </div>
      </div>

      <div class="modal-foot">
        <input type="hidden" name="alerte_id" id="alerteId" value="">
        <input type="hidden" name="mode" id="alerteMode" value="create">
        <div class="flex justify-end gap-2">
          <button type="button" class="btn btn-secondary close-alerte"><i class="fa-solid fa-xmark"></i> Fermer</button>
          <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Enregistrer</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
  // ========================= Helpers DOM =========================
  const qs  = (sel, root=document) => root.querySelector(sel);
  const qsa = (sel, root=document) => Array.from(root.querySelectorAll(sel));
  const on  = (el, ev, fn) => el && el.addEventListener(ev, fn);

  const BP = <?= json_encode($BP, JSON_UNESCAPED_SLASHES) ?>;
  const CSRF = <?= json_encode((string)$csrf, JSON_UNESCAPED_SLASHES) ?>;
  const ETAB_CODE = <?= json_encode((string)$etabCode, JSON_UNESCAPED_SLASHES) ?>;

  function showModal(id){ const m=qs(id); if(!m) return; m.classList.add('show'); }
  function hideModal(id){ const m=qs(id); if(!m) return; m.classList.remove('show'); }

  // Click outside close
  function modalBackdropClose(modalSel, closeSel){
    const m = qs(modalSel);
    if(!m) return;
    on(m, 'click', (e)=>{
      if (e.target === m) hideModal(modalSel);
    });
    qsa(closeSel).forEach(btn => on(btn,'click', ()=>hideModal(modalSel)));
  }

  // ========================= Tabs (Listings) =========================
  function activateTab(tabId){
    qsa('.tab-pane').forEach(p => p.classList.add('hidden'));
    const target = qs('#'+tabId);
    if(target) target.classList.remove('hidden');

    qsa('.tab-btn').forEach(b => b.classList.remove('active'));
    const btn = qsa('.tab-btn').find(b => b.dataset.tab === tabId);
    if(btn) btn.classList.add('active');

    // subtab default
    if(target && target.dataset.hasSubtabs === "1"){
      const first = qs('.subtab-btn', target);
      if(first) activateSubtab(target, first.dataset.subtab);
    }
    refreshListingPagination();
  }

  function activateSubtab(tabPane, sub){
    qsa('.subtab-btn', tabPane).forEach(b => b.classList.remove('active'));
    const b = qsa('.subtab-btn', tabPane).find(x => x.dataset.subtab === sub);
    if(b) b.classList.add('active');

    qsa('.subtab-pane', tabPane).forEach(p => p.classList.add('hidden'));
    const pane = qsa('.subtab-pane', tabPane).find(p => p.dataset.subtabPane === sub);
    if(pane) pane.classList.remove('hidden');

    refreshListingPagination();
  }

  qsa('.tab-btn').forEach(btn => on(btn,'click', ()=>activateTab(btn.dataset.tab)));
  qsa('.tab-pane').forEach(tp=>{
    qsa('.subtab-btn', tp).forEach(b => on(b,'click', ()=>activateSubtab(tp, b.dataset.subtab)));
  });

  // ========================= Listing card: search + per-page + nav =========================
  let currentPage = 1;
  let perPage = 20;

  function getActiveTable(){
    const activeTab = qsa('.tab-pane').find(p => !p.classList.contains('hidden'));
    if(!activeTab) return null;
    const sub = qsa('.subtab-pane', activeTab).find(p => !p.classList.contains('hidden'));
    const root = sub || activeTab;
    return qs('table.data-table', root);
  }

  function refreshListingPagination(){
    const table = getActiveTable();
    const info = qs('#pageInfo');
    if(!table || !info) { if(info) info.textContent='0–0 / 0'; return; }

    const q = (qs('#listSearch')?.value || '').trim().toLowerCase();
    const rows = qsa('tbody tr', table);

    // filter rows (client-side)
    let visible = [];
    rows.forEach(r=>{
      const text = r.innerText.toLowerCase();
      const ok = !q || text.includes(q);
      r.style.display = ok ? '' : 'none';
      if(ok) visible.push(r);
    });

    // paginate visible rows
    const total = visible.length;
    const maxPage = Math.max(1, Math.ceil(total / Math.max(1, perPage)));
    currentPage = Math.min(currentPage, maxPage);

    visible.forEach((r, idx)=>{
      const start = (currentPage-1)*perPage;
      const end = start + perPage;
      r.style.display = (idx>=start && idx<end) ? '' : 'none';
    });

    const startN = total ? ((currentPage-1)*perPage + 1) : 0;
    const endN = Math.min(total, currentPage*perPage);
    info.textContent = `${startN}–${endN} / ${total}`;
  }

  on(qs('#listSearch'), 'input', ()=>{ currentPage=1; refreshListingPagination(); });
  on(qs('#perPage'), 'change', (e)=>{ perPage = parseInt(e.target.value||'20',10)||20; currentPage=1; refreshListingPagination(); });
  on(qs('#prevPage'), 'click', ()=>{ currentPage=Math.max(1,currentPage-1); refreshListingPagination(); });
  on(qs('#nextPage'), 'click', ()=>{
    const table=getActiveTable(); if(!table) return;
    const q=(qs('#listSearch')?.value||'').trim().toLowerCase();
    const total=qsa('tbody tr', table).filter(r => !q || r.innerText.toLowerCase().includes(q)).length;
    const maxPage=Math.max(1, Math.ceil(total/Math.max(1,perPage)));
    currentPage=Math.min(maxPage,currentPage+1);
    refreshListingPagination();
  });

  function exportTableToCSV(table, filename){
    const rows = qsa('tr', table).filter(tr => tr.style.display !== 'none');
    const csv = rows.map(tr=>{
      const cells = qsa('th,td', tr).map(td=>{
        let txt = td.innerText.replace(/\s+/g,' ').trim();
        txt = txt.replace(/"/g,'""');
        return `"${txt}"`;
      });
      return cells.join(',');
    }).join('\n');

    const blob = new Blob([csv], {type:'text/csv;charset=utf-8;'});
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
  }

  on(qs('#listExportCSV'),'click', ()=>{
    const table = getActiveTable();
    if(!table) return;
    const name = table.dataset.name || 'export';
    exportTableToCSV(table, `${name}.csv`);
  });

  on(qs('#listPrint'),'click', ()=>{
    const table = getActiveTable();
    const printArea = qs('#printArea');
    if(!table || !printArea) return;
    printArea.innerHTML = '';
    const clone = table.cloneNode(true);
    clone.classList.remove('data-table');
    printArea.appendChild(clone);
    printArea.classList.remove('hidden');
    window.print();
    setTimeout(()=>{ printArea.classList.add('hidden'); printArea.innerHTML=''; }, 300);
  });

  // ========================= Listes (donneurs/receveurs) filter + per-page change (server) =========================
  function applyClientFilter(inputSel, tableSel){
    const input = qs(inputSel);
    const table = qs(tableSel);
    if(!input || !table) return;
    on(input, 'input', ()=>{
      const q = input.value.trim().toLowerCase();
      qsa('tbody tr', table).forEach(tr=>{
        const ok = !q || tr.innerText.toLowerCase().includes(q);
        tr.style.display = ok ? '' : 'none';
      });
    });
  }
  applyClientFilter('.js-filter-donneurs', '.js-table-donneurs');
  applyClientFilter('.js-filter-receveurs', '.js-table-receveurs');

  function redirectWithParam(key, value, anchor){
    const url = new URL(window.location.href);
    url.searchParams.set(key, value);
    window.location.href = url.toString().split('#')[0] + (anchor || '');
  }

  qsa('.js-per-donneurs').forEach(sel => on(sel,'change', (e)=>{
    redirectWithParam('per_donneurs', e.target.value, sel.dataset.anchor || '#liste-donneurs');
  }));
  qsa('.js-per-receveurs').forEach(sel => on(sel,'change', (e)=>{
    redirectWithParam('per_receveurs', e.target.value, sel.dataset.anchor || '#liste-receveurs');
  }));
  qsa('.js-reset-donneurs').forEach(btn => on(btn,'click', ()=>{
    const url = new URL(window.location.href);
    url.searchParams.delete('q_donneurs');
    url.searchParams.delete('page_donneurs');
    window.location.href = url.toString().split('#')[0] + '#liste-donneurs';
  }));
  qsa('.js-reset-receveurs').forEach(btn => on(btn,'click', ()=>{
    const url = new URL(window.location.href);
    url.searchParams.delete('q_receveurs');
    url.searchParams.delete('page_receveurs');
    window.location.href = url.toString().split('#')[0] + '#liste-receveurs';
  }));

  // ========================= Donneur modal: stepper + validation + recap + selection JSON =========================
  modalBackdropClose('#donneurModal', '.close-donneur');
  modalBackdropClose('#receveurModal', '.close-receveur');
  modalBackdropClose('#prelevModal', '.close-prelev');
  modalBackdropClose('#suiviModal', '.close-suivi');
  modalBackdropClose('#alerteModal', '.close-alerte');

  function setActiveStep(step){
    const bar = qs('#donStepBar');
    if(!bar) return;
    qsa('.step', bar).forEach(s=>{
      const n = parseInt(s.dataset.step,10);
      s.classList.toggle('active', n===step);
      s.classList.toggle('done', n<step);
    });
    qsa('.step-pane', qs('#donneurModal')).forEach(p=>{
      p.classList.toggle('show', parseInt(p.dataset.stepPane,10)===step);
    });

    // buttons
    qs('#donPrev').disabled = step<=1;
    qs('#donNext').style.display = (step>=9) ? 'none' : '';
    qs('#donSubmit').style.display = (step>=9) ? '' : 'none';

    // recap when arriving step 9
    if(step===9) buildDonRecap();
  }

  let donStep = 1;

  function markInvalid(field, msg){
    field.classList.add('invalid');
    const err = field.closest('.field')?.querySelector('.err');
    if(err){ err.textContent = msg || err.textContent; err.classList.add('show'); }
  }
  function clearInvalid(field){
    field.classList.remove('invalid');
    const err = field.closest('.field')?.querySelector('.err');
    if(err) err.classList.remove('show');
  }

  function validateStep(step){
    const modal = qs('#donneurModal');
    const pane = qsa('.step-pane', modal).find(p => parseInt(p.dataset.stepPane,10)===step);
    if(!pane) return true;

    let ok = true;
    qsa('input,select,textarea', pane).forEach(el=>{
      // skip readonly/hidden
      if(el.type==='hidden' || el.readOnly) return;
      // only required ones
      if(el.hasAttribute('required')){
        const isRadio = el.type==='radio';
        if(isRadio){
          const name = el.name;
          const group = qsa(`input[type="radio"][name="${CSS.escape(name)}"]`, pane);
          const any = group.some(r => r.checked);
          group.forEach(r=> clearInvalid(r));
          if(!any){ ok=false; markInvalid(el, 'Sélection obligatoire.'); }
        } else {
          clearInvalid(el);
          if(!el.value || !String(el.value).trim()){
            ok=false; markInvalid(el, 'Ce champ est obligatoire.');
          }
        }
      }
    });

    return ok;
  }

  // generate N° enregistrement preview from CNI
  function normalizeCniDigits(cni){
    return String(cni||'').replace(/\D+/g,'').slice(-4);
  }
  function buildNumEnreg(){
    const cni = qs('#cniInput')?.value || '';
    const last4 = normalizeCniDigits(cni);
    const today = new Date();
    const yy = String(today.getFullYear()).slice(-2);
    const mm = String(today.getMonth()+1).padStart(2,'0');
    const dd = String(today.getDate()).padStart(2,'0');
    const tail = last4 || '0000';
    return `${ETAB_CODE}-${yy}${mm}${dd}-${tail}`;
  }
  function refreshNumEnreg(){
    const v = buildNumEnreg();
    const prev = qs('#numEnregPreview');
    const hid  = qs('#numEnregHidden');
    if(prev) prev.value = v;
    if(hid) hid.value = v;
  }
  on(qs('#cniInput'),'input', refreshNumEnreg);

  // selection JSON + non concluant detection
  function computeSelection(){
    const rows = qsa('#selectionTable tbody tr');
    const out = [];
    let hasAbsYes = false;

    rows.forEach(tr=>{
      const key = tr.dataset.crit;
      const abs = parseInt(tr.dataset.abs||'0',10)===1;
      const checked = qs('input[type="radio"]:checked', tr);
      const answer = checked ? checked.value : 'NON';
      const comment = qs('.sel-comment', tr)?.value || '';
      if(abs && String(answer).toUpperCase()==='OUI') hasAbsYes = true;
      out.push({key, absolute: abs, answer, comment});
    });

    qs('#selectionJson').value = JSON.stringify(out);
    qs('#nonConcluantBox')?.classList.toggle('hidden', !hasAbsYes);
    qs('#donRecapWarn')?.classList.toggle('hidden', !hasAbsYes);
    return {out, hasAbsYes};
  }

  // update selection on change
  on(qs('#selectionTable'), 'change', computeSelection);
  qsa('#selectionTable .sel-comment').forEach(i => on(i,'input', computeSelection));

  function buildDonRecap(){
    const form = qs('#donneurForm');
    const recap = qs('#donRecap');
    if(!form || !recap) return;

    computeSelection();

    const fd = new FormData(form);
    const get = (k) => (fd.get(k) || '').toString().trim();

    const items = [
      ['Identité', get('identite')],
      ['Nom', get('donneur_nom')],
      ['Prénom', get('donneur_prenom')],
      ['Naissance', get('donneur_date_naissance')],
      ['Sexe', get('donneur_sexe')],
      ['CNI', get('cni')],
      ['N° Enregistrement', get('numero_enregistrement')],
      ['N° Dossier', get('numero_dossier')],
      ['Code greffon', get('code_greffon')],
      ['Hospitalisation', get('hospitalisation')],
      ['Consentement', get('consentement')],
      ['Service', get('hosp_service')],
      ['Date décès', get('date_deces') + (get('heure_deces') ? (' ' + get('heure_deces')) : '')],
      ['Lieu décès', get('lieu_deces')],
      ['Responsable', get('responsable_nom')],
      ['Fonction', get('responsable_fonction')],
      ['Téléphone', get('responsable_tel')],
      ['Signature directeur', get('signature_directeur')==='1' ? 'Oui' : 'Non'],
      ['Transmission CNDT', get('transmission_cndt')==='1' ? 'Oui' : 'Non'],
    ];

    recap.innerHTML = items.map(([k,v])=>{
      const val = v || '—';
      return `
        <div class="p-3 rounded-xl border border-slate-200 bg-slate-50">
          <div class="text-xs font-black text-slate-500 uppercase tracking-wide">${k}</div>
          <div class="font-extrabold text-slate-800">${escapeHtml(val)}</div>
        </div>
      `;
    }).join('');
  }

  function escapeHtml(str){
    return String(str).replace(/[&<>"']/g, s => ({
      '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'
    }[s]));
  }

  // step clicks
  qsa('#donStepBar .step').forEach(s => on(s,'click', ()=>{
    const n = parseInt(s.dataset.step,10);
    // allow going backward freely; forward only if current step valid
    if(n > donStep && !validateStep(donStep)) return;
    donStep = n;
    setActiveStep(donStep);
  }));

  on(qs('#donPrev'),'click', ()=>{
    donStep = Math.max(1, donStep-1);
    setActiveStep(donStep);
  });

  on(qs('#donNext'),'click', ()=>{
    if(!validateStep(donStep)) return;
    donStep = Math.min(9, donStep+1);
    setActiveStep(donStep);
  });

  on(qs('#donneurForm'),'submit', (e)=>{
    computeSelection();
    // final validation minimal (step 1 required inputs)
    // we validate all required fields globally
    let ok = true;
    qsa('#donneurForm [required]').forEach(el=>{
      if(el.type==='radio') return;
      if(el.type==='hidden') return;
      clearInvalid(el);
      if(!el.value || !String(el.value).trim()){ ok=false; markInvalid(el, 'Ce champ est obligatoire.'); }
    });
    const radios = new Set(qsa('#donneurForm input[type="radio"][required]').map(r=>r.name));
    radios.forEach(name=>{
      const group = qsa(`#donneurForm input[type="radio"][name="${CSS.escape(name)}"]`);
      const any = group.some(r=>r.checked);
      if(!any){ ok=false; markInvalid(group[0], 'Sélection obligatoire.'); }
    });
    if(!ok){
      e.preventDefault();
      Swal.fire({icon:'error', title:'Champs manquants', text:'Veuillez compléter les champs obligatoires.'});
      // go to first pane with invalid
      const firstInvalid = qs('#donneurForm .invalid');
      if(firstInvalid){
        const pane = firstInvalid.closest('.step-pane');
        if(pane){
          donStep = parseInt(pane.dataset.stepPane,10)||1;
          setActiveStep(donStep);
          firstInvalid.scrollIntoView({behavior:'smooth', block:'center'});
        }
      }
    }
  });

  // open Donneur modal buttons
  function openDonneurCreate(){
    const form = qs('#donneurForm');
    if(!form) return;
    form.reset();
    refreshNumEnreg();
    qs('#donneurMode').value = 'create';
    qs('#donneurId').value = '';
    qs('#donModalTitleTxt').textContent = 'Nouveau donneur';
    form.action = BP + '/medecin/donneur/create';
    donStep = 1;
    setActiveStep(donStep);
    computeSelection();
    showModal('#donneurModal');
  }

  ['#openAddDonneur','#openAddDonneur2','#openAddDonneur3'].forEach(sel=>{
    on(qs(sel),'click', openDonneurCreate);
  });

  // ========================= Receveur modal open =========================
  function openReceveurCreate(){
    const form = qs('#receveurForm');
    if(!form) return;
    form.reset();
    qs('#receveurMode').value = 'create';
    qs('#receveurId').value = '';
    qs('#recModalTitleTxt').textContent = 'Nouveau receveur';
    form.action = BP + '/medecin/receveur/create';
    showModal('#receveurModal');
  }
  ['#openAddReceveur','#openAddReceveur2','#openAddReceveur3'].forEach(sel=>{
    on(qs(sel),'click', openReceveurCreate);
  });

  // ========================= Suivi modal open =========================
  function openSuiviCreate(){
    const form = qs('#suiviForm');
    if(!form) return;
    form.reset();
    qs('#suiviMode').value = 'create';
    qs('#suiviId').value = '';
    qs('#suiviModalTitleTxt').textContent = 'Ajouter un suivi';
    form.action = BP + '/medecin/suivi/create';
    showModal('#suiviModal');
  }
  ['#openAddSuivi','#openAddSuivi2','#openAddSuivi3'].forEach(sel=>{
    on(qs(sel),'click', openSuiviCreate);
  });

  // ========================= Alerte modal open =========================
  function openAlerteCreate(){
    const form = qs('#alerteForm');
    if(!form) return;
    form.reset();
    qs('#alerteMode').value = 'create';
    qs('#alerteId').value = '';
    qs('#alerteModalTitleTxt').textContent = 'Nouvelle alerte prélèvement';
    form.action = BP + '/medecin/alerte/create';
    showModal('#alerteModal');
  }
  ['#openAlertePrelev','#openAlertePrelevTop','#openAlertePrelevTab','#openAlertePrelev2'].forEach(sel=>{
    on(qs(sel),'click', openAlerteCreate);
  });

  // ========================= Prelevement modal open from buttons =========================
  function openPrelevFromRow(btn){
    const donorId = btn.dataset.donneurId;
    const identite = btn.dataset.identite || '—';
    qs('#prelevDonneurId').value = donorId || '';
    qs('#prelevDonneurName').textContent = identite;
    // reset
    const form = qs('#prelevForm');
    if(form) form.reset();
    showModal('#prelevModal');
  }

  qsa('.openPrelevFromRow').forEach(btn => on(btn,'click', ()=>{
    if(btn.classList.contains('btn-disabled')) return;
    openPrelevFromRow(btn);
  }));
  on(qs('#openAddPrelev'), 'click', ()=>{
    // opened without row: user will fill donor_id manually only if you add input; here we force a warning
    Swal.fire({icon:'info', title:'Depuis un donneur', text:'Ouvrez le prélèvement depuis la ligne du donneur (bouton seringue).'});
  });

  // ========================= Actions (View/Edit/Archive) - placeholders robustes =========================
  async function postAction(url, data){
    const fd = new FormData();
    Object.entries(data||{}).forEach(([k,v])=>fd.append(k, v));
    if(CSRF) fd.append('csrf', CSRF);

    const res = await fetch(url, {method:'POST', body: fd, headers:{'X-Requested-With':'XMLHttpRequest'}});
    const ct = res.headers.get('content-type') || '';
    if(ct.includes('application/json')) return await res.json();
    const txt = await res.text();
    return {ok: res.ok, message: txt};
  }

  function confirmArchive(kind, id, restore=false){
    const verb = restore ? 'Réintégrer' : 'Archiver';
    const urlMap = {
      donneur:  restore ? (BP+'/medecin/donneur/restore')  : (BP+'/medecin/donneur/archive'),
      receveur: restore ? (BP+'/medecin/receveur/restore') : (BP+'/medecin/receveur/archive'),
      alerte:   restore ? (BP+'/medecin/alerte/restore')   : (BP+'/medecin/alerte/archive'),
      suivi:    restore ? (BP+'/medecin/suivi/restore')    : (BP+'/medecin/suivi/archive'),
    };
    const url = urlMap[kind];
    if(!url) return;

    Swal.fire({
      icon:'warning',
      title: verb + ' ?',
      text: `Confirmer l’action sur ${kind} #${id}`,
      showCancelButton:true,
      confirmButtonText: verb,
      cancelButtonText:'Annuler'
    }).then(async (r)=>{
      if(!r.isConfirmed) return;
      try{
        const out = await postAction(url, {id});
        // si ton backend renvoie {success:true,message:"..."} ou {ok:true,...}
        if(out && (out.success || out.ok)){
          Swal.fire({icon:'success', title:'OK', text: out.message || 'Action effectuée.'})
            .then(()=>window.location.reload());
        } else {
          Swal.fire({icon:'error', title:'Erreur', text: (out && out.message) ? out.message : 'Action échouée.'});
        }
      } catch(err){
        Swal.fire({icon:'error', title:'Erreur réseau', text:'Impossible de contacter le serveur.'});
      }
    });
  }

  qsa('.btnArchiveDonneur').forEach(btn => on(btn,'click', ()=>{
    const id = btn.dataset.id;
    const restore = (btn.dataset.mode === 'restore');
    confirmArchive('donneur', id, restore);
  }));
  qsa('.btnArchiveReceveur').forEach(btn => on(btn,'click', ()=>{
    const id = btn.dataset.id;
    const restore = (btn.dataset.mode === 'restore');
    confirmArchive('receveur', id, restore);
  }));
  qsa('.btnArchiveAlerte').forEach(btn => on(btn,'click', ()=>{
    const id = btn.dataset.id;
    const restore = (btn.dataset.mode === 'restore');
    confirmArchive('alerte', id, restore);
  }));
  qsa('.btnArchiveSuivi').forEach(btn => on(btn,'click', ()=>{
    const id = btn.dataset.id;
    const restore = (btn.dataset.mode === 'restore');
    confirmArchive('suivi', id, restore);
  }));

  // View/Edit placeholders (à brancher sur tes endpoints)
  function notWired(){
    Swal.fire({icon:'info', title:'À brancher', text:'Cette action doit être reliée à ton endpoint (view/edit) côté backend.'});
  }
  qsa('.btnViewDonneur,.btnEditDonneur,.btnViewReceveur,.btnEditReceveur,.btnViewAlerte,.btnEditAlerte,.btnViewSuivi,.btnEditSuivi').forEach(btn=>{
    on(btn,'click', ()=>{
      if(btn.classList.contains('btn-disabled')) return;
      notWired();
    });
  });

  // ========================= Init =========================
  // Set default tab state
  (function init(){
    refreshNumEnreg();
    computeSelection();
    // ensure initial active tab/subtab pagination
    refreshListingPagination();
  })();
</script>

</body>
</html>

<?php
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
$flash     = $_SESSION['flash'] ?? '';
$flashType = $_SESSION['flash_type'] ?? 'success';
unset($_SESSION['flash'], $_SESSION['flash_type']);

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$prenom_nom   = $prenom_nom ?? '';
$etab         = $etab ?? ['nom'=>'—'];
$kpis         = $kpis ?? ['receptions'=>0,'analyses'=>0,'greffons_ok'=>0,'temp_today'=>0];
$receptions   = $receptions ?? [];
$greffons     = $greffons ?? [];
$temperatures = $temperatures ?? [];
$colorations  = $colorations ?? [];
$analyses     = $analyses ?? [];
$csrf         = $csrf ?? '';
$BP           = defined('BASE_PATH') ? rtrim(BASE_PATH, '/') : '';
?>
<!DOCTYPE html>
<html lang="fr" class="scroll-smooth">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Laboratoire — Dashboard</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = { theme:{ extend:{
      colors:{ accent:'#14b8a6','accent-50':'#ecfdf5','accent-100':'#d1fae5', ink:'#0f172a' },
      boxShadow:{ glow:'0 0 0 2px rgba(20,184,166,.18), 0 18px 52px rgba(13,148,136,.25)', card:'0 8px 22px rgba(2,6,23,.07)' },
      borderRadius:{ 'xl2':'1.25rem' }
    }}}
  </script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
  <style>
    body{background:linear-gradient(135deg,rgba(20,184,166,.08),#fff);min-height:100vh;font-family:Inter,sans-serif;color:#334155}
    .sidebar{position:fixed;inset:0 auto 0 0;width:17rem;padding:1.75rem 1.2rem;background:linear-gradient(180deg,#0ea5a3,#0f766e);display:flex;flex-direction:column}
    .brand{display:flex;align-items:center;gap:.75rem;background:rgba(255,255,255,.12);padding:.9rem 1rem;border-radius:1rem;color:#fff;box-shadow:0 8px 24px rgba(0,0,0,.15)}
    .nav-group{margin-top:1rem}
    .nav-title{font-size:.75rem;letter-spacing:.06em;text-transform:uppercase;color:#d1fae5;margin:.8rem .6rem}
    .navlink{display:flex;align-items:center;gap:.75rem;padding:.65rem .85rem;border-radius:.9rem;color:#e6fffb;text-decoration:none;font-weight:700;position:relative;transition:.18s}
    .navlink i{width:1.1rem;text-align:center}
    .navlink:hover{background:rgba(255,255,255,.18);transform:translateX(2px)}
    .navlink.active{background:#ffffff; color:#0d9488; box-shadow:0 8px 22px rgba(255,255,255,.18)}
    .sidebar .logout{margin-top:auto;background:rgba(255,255,255,.18);justify-content:center}
    .content{margin-left:17rem;padding:2rem}
    .btn{display:inline-flex;align-items:center;gap:.55rem;font-weight:700;cursor:pointer;transition:.18s;border-radius:1rem}
    .btn-primary{background:linear-gradient(135deg,#0d9488,#14b8a6);color:#fff;padding:.72rem 1.15rem;box-shadow:0 10px 24px rgba(13,148,136,.25)}
    .btn-secondary{background:#fff;color:#0d9488;padding:.62rem 1.05rem;border:2px solid #14b8a6}
    .btn-ghost{background:#fff;border:1px solid #e2e8f0;color:#0f766e;padding:.55rem .9rem;border-radius:.8rem}
    .btn-ghost-mini{width:2.15rem;height:2.15rem;display:inline-grid;place-items:center;border:1px solid #e2e8f0;border-radius:999px;background:#fff;transition:.18s}
    .btn-ghost-mini:hover{transform:translateY(-1px);box-shadow:0 6px 18px rgba(2,6,23,.08);background:#f8fafc}
    .card{background:#fff;border-radius:1.2rem;box-shadow:0 8px 22px rgba(2,6,23,.07);padding:1.15rem}
    .tbl{width:100%;border-collapse:separate;border-spacing:0}
    .tbl thead th{font-size:.75rem;text-transform:uppercase;letter-spacing:.04em;color:#475569;text-align:left;padding:.8rem 1rem;background:linear-gradient(90deg,rgba(20,184,166,.08),rgba(20,184,166,.02));border-bottom:1px solid #e2e8f0;cursor:pointer}
    .tbl tbody td{padding:.9rem 1rem;border-bottom:1px solid #eef2f7;background:#fff}
    .tbl tbody tr:hover{background:rgba(20,184,166,.06)}
    .pill{display:inline-flex;align-items:center;gap:.35rem;padding:.25rem .55rem;border-radius:999px;font-size:.72rem;font-weight:800;border:1px solid #e2e8f0;background:#f8fafc}
    .badge{display:inline-flex;align-items:center;gap:.4rem;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;padding:.15rem .55rem;border-radius:.7rem;font-size:.72rem;font-weight:800}
  </style>
</head>
<body>

<!-- ================ SIDEBAR ================ -->
<nav class="sidebar">
  <div class="brand mb-4">
    <i class="fa-solid fa-flask text-xl"></i>
    <div>
      <?php [$p,$n] = explode(' ', (string)$prenom_nom, 2) + ['', '']; ?>
      <div class="font-extrabold leading-tight"><?= h(trim($p.' '.$n)) ?></div>
      <div class="text-xs opacity-90">Laboratoire • <?= h((string)($etab['nom'] ?? '—')) ?></div>
    </div>
    <a class="ml-auto btn-ghost-mini" href="<?= $BP ?>/profil" title="Profil">
      <i class="fa-solid fa-user-gear"></i>
    </a>
  </div>

  <div class="nav-group">
    <div class="nav-title">Navigation</div>
    <a href="#top" class="navlink active"><i class="fa-solid fa-gauge-high"></i> Tableau de bord</a>
    <a href="#listings" class="navlink"><i class="fa-solid fa-table"></i> Listings</a>
  </div>

  <div class="nav-group">
    <div class="nav-title">Actions rapides</div>
    <button id="openReception" class="navlink"><i class="fa-solid fa-truck-medical"></i> Réception prélèvement</button>
    <button id="openTemp" class="navlink"><i class="fa-solid fa-temperature-quarter"></i> Log température</button>
    <button id="openColor" class="navlink"><i class="fa-solid fa-palette"></i> Contrôle coloration</button>
    <button id="openAnalyse" class="navlink"><i class="fa-solid fa-microscope"></i> Nouvelle analyse</button>
  </div>

  <a href="<?= $BP ?>/logout" class="navlink logout"><i class="fa-solid fa-right-from-bracket"></i> Déconnexion</a>
</nav>

<!-- ================ MAIN ================ -->
<section id="top" class="content">

  <?php if ($flash): ?>
    <div class="mb-4 p-3 rounded-lg border <?= $flashType==='error'?'border-rose-300 bg-rose-50 text-rose-700':'border-emerald-300 bg-emerald-50 text-emerald-700' ?>">
      <i class="fa-solid <?= $flashType==='error'?'fa-triangle-exclamation':'fa-circle-check' ?> mr-2"></i><?= h($flash) ?>
    </div>
  <?php endif; ?>

  <!-- Header + KPIs -->
  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
    <div class="space-y-1">
      <h1 class="text-3xl font-black text-accent"><?= h((string)($etab['nom'] ?? 'Établissement')) ?> — Espace Laboratoire</h1>
      <div class="text-sm text-slate-500 flex items-center gap-2">
        <i class="fa-solid fa-flask-vial"></i>
        <span>Réceptions, conservation et analyses — contrôles tracés</span>
      </div>
    </div>
    <div class="flex items-center gap-3">
      <div class="relative">
        <input id="globalSearch" class="border rounded-xl px-3 py-2" placeholder="Recherche…">
      </div>
    </div>
  </div>

  <div class="grid grid-cols-12 gap-4 mb-8">
    <div class="card col-span-12 md:col-span-3">
      <p class="text-slate-600 text-sm">Réceptions</p><p class="text-4xl font-black"><?= (int)$kpis['receptions'] ?></p>
    </div>
    <div class="card col-span-12 md:col-span-3">
      <p class="text-slate-600 text-sm">Analyses</p><p class="text-4xl font-black"><?= (int)$kpis['analyses'] ?></p>
    </div>
    <div class="card col-span-12 md:col-span-3">
      <p class="text-slate-600 text-sm">Greffons suivis</p><p class="text-4xl font-black"><?= (int)$kpis['greffons_ok'] ?></p>
    </div>
    <div class="card col-span-12 md:col-span-3">
      <p class="text-slate-600 text-sm">Logs T° (aujourd’hui)</p><p class="text-4xl font-black"><?= (int)$kpis['temp_today'] ?></p>
    </div>
  </div>

  <!-- ================= LISTINGS ================= -->
  <a id="listings"></a>
  <div class="card mb-4" id="listingCard">
    <div class="flex items-center gap-2 mb-3">
      <h3 class="text-lg font-extrabold"><i class="fa-solid fa-table"></i> Listings</h3>
      <span class="badge"><i class="fa-solid fa-database"></i> Laboratoire</span>
      <div class="ml-auto flex items-center gap-2">
        <button id="listPrint" class="btn-ghost"><i class="fa-solid fa-print"></i> Print</button>
      </div>
    </div>

    <!-- Onglets -->
    <div class="flex items-center gap-2 mb-4 flex-wrap">
      <button class="tab-btn btn-ghost active" data-tab="tab-receptions">Réceptions <span class="pill"><?= count($receptions) ?></span></button>
      <button class="tab-btn btn-ghost" data-tab="tab-greffons">Greffons <span class="pill"><?= count($greffons) ?></span></button>
      <button class="tab-btn btn-ghost" data-tab="tab-temperatures">Températures <span class="pill"><?= count($temperatures) ?></span></button>
      <button class="tab-btn btn-ghost" data-tab="tab-colorations">Coloration <span class="pill"><?= count($colorations) ?></span></button>
      <button class="tab-btn btn-ghost" data-tab="tab-analyses">Analyses <span class="pill"><?= count($analyses) ?></span></button>
    </div>

    <!-- Réceptions -->
    <div id="tab-receptions" class="tab-pane">
      <div class="overflow-x-auto">
        <table class="tbl data-table" data-name="receptions">
          <thead><tr>
            <th>#</th><th>Prélèvement</th><th>Donneur</th><th>Décès constaté</th><th>Arrivée labo</th><th class="text-right">Actions</th>
          </tr></thead>
          <tbody>
          <?php foreach ($receptions as $r): ?>
            <tr>
              <td><span class="pill">#<?= (int)$r['reception_id'] ?></span></td>
              <td>#<?= (int)$r['prelevement_id'] ?></td>
              <td><?= h((string)$r['donneur_identite']) ?></td>
              <td><?= h((string)$r['date_heure_deces_constate']) ?></td>
              <td><?= h((string)$r['date_heure_arrivee']) ?></td>
              <td class="text-right">
                <a class="btn-ghost-mini" title="Visualiser" href="<?= $BP ?>/laboratoire/prelevement/show?id=<?= (int)$r['prelevement_id'] ?>">
                  <i class="fa-solid fa-eye"></i>
                </a>
                <button class="btn-ghost-mini openTempFromRow" title="Log T°" data-prel="<?= (int)$r['prelevement_id'] ?>"><i class="fa-solid fa-temperature-three-quarters"></i></button>
                <button class="btn-ghost-mini openColorFromRow" title="Coloration" data-prel="<?= (int)$r['prelevement_id'] ?>"><i class="fa-solid fa-palette"></i></button>
                <button class="btn-ghost-mini openAnalyseFromRow" title="Analyse" data-prel="<?= (int)$r['prelevement_id'] ?>"><i class="fa-solid fa-microscope"></i></button>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Greffons -->
    <div id="tab-greffons" class="tab-pane hidden">
      <div class="overflow-x-auto">
        <table class="tbl data-table" data-name="greffons">
          <thead><tr>
            <th>#</th><th>Prélèvement</th><th>Donneur</th><th>Statut</th><th>Créé le</th><th class="text-right">Actions</th>
          </tr></thead>
          <tbody>
          <?php foreach ($greffons as $g): ?>
            <tr>
              <td><span class="pill">#<?= (int)$g['id'] ?></span></td>
              <td>#<?= (int)$g['prelevement_id'] ?></td>
              <td><?= h((string)$g['donneur_identite']) ?></td>
              <td><?= h((string)$g['statut']) ?></td>
              <td><?= h((string)$g['cree_le']) ?></td>
              <td class="text-right">
                <a class="btn-ghost-mini" href="<?= $BP ?>/laboratoire/greffon/show?id=<?= (int)$g['id'] ?>" title="Visualiser"><i class="fa-solid fa-eye"></i></a>
                <button class="btn-ghost-mini openGreffonStatus" data-gid="<?= (int)$g['id'] ?>"><i class="fa-solid fa-arrows-rotate"></i></button>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Températures -->
    <div id="tab-temperatures" class="tab-pane hidden">
      <div class="overflow-x-auto">
        <table class="tbl data-table" data-name="temperatures">
          <thead><tr><th>#</th><th>Prélèvement</th><th>Donneur</th><th>Source</th><th>Valeur (°C)</th><th>Date</th></tr></thead>
          <tbody>
          <?php foreach ($temperatures as $t): ?>
            <tr>
              <td><span class="pill">#<?= (int)$t['id'] ?></span></td>
              <td>#<?= (int)$t['prelevement_id'] ?></td>
              <td><?= h((string)$t['donneur_identite']) ?></td>
              <td><?= h((string)$t['source']) ?></td>
              <td><strong><?= h((string)$t['valeur_c']) ?></strong></td>
              <td><?= h((string)$t['date_releve']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Colorations -->
    <div id="tab-colorations" class="tab-pane hidden">
      <div class="overflow-x-auto">
        <table class="tbl data-table" data-name="colorations">
          <thead><tr><th>#</th><th>Prélèvement</th><th>Donneur</th><th>OK ?</th><th>Date</th><th>Obs.</th></tr></thead>
        <tbody>
        <?php foreach ($colorations as $c): ?>
          <tr>
            <td><span class="pill">#<?= (int)$c['id'] ?></span></td>
            <td>#<?= (int)$c['prelevement_id'] ?></td>
            <td><?= h((string)$c['donneur_identite']) ?></td>
            <td><?= ((int)$c['coloration_ok']===1?'Oui':'Non') ?></td>
            <td><?= h((string)$c['date_controle']) ?></td>
            <td><?= h((string)($c['observations'] ?? '')) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
        </table>
      </div>
    </div>

    <!-- Analyses -->
    <div id="tab-analyses" class="tab-pane hidden">
      <div class="overflow-x-auto">
        <table class="tbl data-table" data-name="analyses">
          <thead><tr><th>#</th><th>Prélèvement</th><th>Donneur</th><th>Date résultats</th><th>Version</th><th>Résultats (aperçu)</th></tr></thead>
          <tbody>
          <?php foreach ($analyses as $a): ?>
            <tr>
              <td><span class="pill">#<?= (int)$a['id'] ?></span></td>
              <td>#<?= (int)$a['prelevement_id'] ?></td>
              <td><?= h((string)$a['donneur_identite']) ?></td>
              <td><?= h((string)$a['date_resultats']) ?></td>
              <td><?= ((int)$a['version_papier']===1?'Papier':'Numérique') ?></td>
              <td><?= h(mb_strimwidth((string)$a['resultats'], 0, 80, '…', 'UTF-8')) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Pagination simple -->
    <div class="flex items-center justify-between pt-4">
      <div class="text-sm text-slate-500"><span id="pageInfo">0–0 / 0</span></div>
      <div class="flex items-center gap-2">
        <button id="prevPage" class="btn-ghost"><i class="fa-solid fa-chevron-left"></i></button>
        <button id="nextPage" class="btn-ghost"><i class="fa-solid fa-chevron-right"></i></button>
      </div>
    </div>
  </div>
</section>

<!-- =================== MODALES =================== -->

<!-- Réception -->
<div id="receptionModal" class="hidden fixed inset-0 bg-black/50 z-50 grid place-items-center p-4">
  <div class="relative bg-white border-2 border-accent rounded-2xl p-6 w-full max-w-xl">
    <button class="absolute top-3 right-3 text-gray-700 hover:text-gray-900 close-reception"><i class="fa-solid fa-circle-xmark fa-lg"></i></button>
    <h2 class="text-xl mb-4 flex items-center gap-2 text-accent"><i class="fa-solid fa-truck-medical"></i> Réception prélèvement</h2>
    <form method="post" action="<?= $BP ?>/laboratoire/reception/create" class="space-y-3" autocomplete="off">
      <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>
      <div class="field">
        <label>ID Prélèvement</label>
        <input type="number" name="prelevement_id" class="border rounded-xl px-3 py-2" required>
      </div>
      <div class="field">
        <label>Date & heure d’arrivée</label>
        <input type="datetime-local" name="date_heure_arrivee" class="border rounded-xl px-3 py-2" value="<?= date('Y-m-d\TH:i') ?>">
      </div>
      <div class="flex justify-end gap-3">
        <button type="button" class="btn-secondary close-reception">Annuler</button>
        <button type="submit" class="btn-primary">Enregistrer</button>
      </div>
    </form>
  </div>
</div>

<!-- Température -->
<div id="tempModal" class="hidden fixed inset-0 bg-black/50 z-50 grid place-items-center p-4">
  <div class="relative bg-white border-2 border-accent rounded-2xl p-6 w-full max-w-xl">
    <button class="absolute top-3 right-3 text-gray-700 hover:text-gray-900 close-temp"><i class="fa-solid fa-circle-xmark fa-lg"></i></button>
    <h2 class="text-xl mb-4 flex items-center gap-2 text-accent"><i class="fa-solid fa-temperature-three-quarters"></i> Log température</h2>
    <form method="post" action="<?= $BP ?>/laboratoire/temperature/log" class="space-y-3" autocomplete="off">
      <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>
      <div class="field">
        <label>ID Prélèvement</label>
        <input id="tempPrelId" type="number" name="prelevement_id" class="border rounded-xl px-3 py-2" required>
      </div>
      <div class="field">
        <label>Valeur (°C)</label>
        <input type="number" step="0.01" name="valeur_c" class="border rounded-xl px-3 py-2" required>
      </div>
      <div class="field">
        <label>Date de relevé</label>
        <input type="datetime-local" name="date_releve" class="border rounded-xl px-3 py-2" value="<?= date('Y-m-d\TH:i') ?>">
      </div>
      <div class="field">
        <label>Observations</label>
        <textarea name="observations" rows="2" class="border rounded-xl px-3 py-2" placeholder="Optionnel"></textarea>
      </div>
      <div class="flex justify-end gap-3">
        <button type="button" class="btn-secondary close-temp">Annuler</button>
        <button type="submit" class="btn-primary">Enregistrer</button>
      </div>
    </form>
  </div>
</div>

<!-- Coloration -->
<div id="colorModal" class="hidden fixed inset-0 bg-black/50 z-50 grid place-items-center p-4">
  <div class="relative bg-white border-2 border-accent rounded-2xl p-6 w-full max-w-xl">
    <button class="absolute top-3 right-3 text-gray-700 hover:text-gray-900 close-color"><i class="fa-solid fa-circle-xmark fa-lg"></i></button>
    <h2 class="text-xl mb-4 flex items-center gap-2 text-accent"><i class="fa-solid fa-palette"></i> Contrôle coloration</h2>
    <form method="post" action="<?= $BP ?>/laboratoire/coloration/save" class="space-y-3" autocomplete="off">
      <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>
      <div class="field">
        <label>ID Prélèvement</label>
        <input id="colorPrelId" type="number" name="prelevement_id" class="border rounded-xl px-3 py-2" required>
      </div>
      <div class="field">
        <label>Date de contrôle</label>
        <input type="date" name="date_controle" class="border rounded-xl px-3 py-2" value="<?= date('Y-m-d') ?>">
      </div>
      <label class="inline-flex items-center gap-2">
        <input type="checkbox" name="coloration_ok"> Coloration OK
      </label>
      <div class="field">
        <label>Observations</label>
        <textarea name="observations" rows="2" class="border rounded-xl px-3 py-2" placeholder="Optionnel"></textarea>
      </div>
      <div class="flex justify-end gap-3">
        <button type="button" class="btn-secondary close-color">Annuler</button>
        <button type="submit" class="btn-primary">Enregistrer</button>
      </div>
    </form>
  </div>
</div>

<!-- Analyse -->
<div id="analyseModal" class="hidden fixed inset-0 bg-black/50 z-50 grid place-items-center p-4">
  <div class="relative bg-white border-2 border-accent rounded-2xl p-6 w-full max-w-2xl">
    <button class="absolute top-3 right-3 text-gray-700 hover:text-gray-900 close-analyse"><i class="fa-solid fa-circle-xmark fa-lg"></i></button>
    <h2 class="text-xl mb-4 flex items-center gap-2 text-accent"><i class="fa-solid fa-microscope"></i> Nouvelle analyse</h2>
    <form method="post" action="<?= $BP ?>/laboratoire/analyse/save" class="space-y-3" autocomplete="off" enctype="multipart/form-data">
      <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="field">
          <label>ID Prélèvement</label>
          <input id="analysePrelId" type="number" name="prelevement_id" class="border rounded-xl px-3 py-2" required>
        </div>
        <div class="field">
          <label>Date résultats</label>
          <input type="datetime-local" name="date_resultats" class="border rounded-xl px-3 py-2" value="<?= date('Y-m-d\TH:i') ?>">
        </div>
      </div>
      <label class="inline-flex items-center gap-2">
        <input type="checkbox" name="version_papier"> Version papier (une PJ peut être jointe après)
      </label>
      <div class="field">
        <label>Résultats (texte)</label>
        <textarea name="resultats" rows="4" class="border rounded-xl px-3 py-2" required placeholder="Observations, références, etc."></textarea>
      </div>
      <div class="flex justify-end gap-3">
        <button type="button" class="btn-secondary close-analyse">Annuler</button>
        <button type="submit" class="btn-primary">Enregistrer</button>
      </div>
    </form>
  </div>
</div>

<!-- Statut Greffon -->
<div id="greffonStatusModal" class="hidden fixed inset-0 bg-black/50 z-50 grid place-items-center p-4">
  <div class="relative bg-white border-2 border-accent rounded-2xl p-6 w-full max-w-xl">
    <button class="absolute top-3 right-3 text-gray-700 hover:text-gray-900 close-gs"><i class="fa-solid fa-circle-xmark fa-lg"></i></button>
    <h2 class="text-xl mb-4 flex items-center gap-2 text-accent"><i class="fa-solid fa-vial"></i> Statut greffon</h2>
    <form method="post" action="<?= $BP ?>/laboratoire/greffon/status" class="space-y-3">
      <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>
      <input id="gsGreffonId" type="hidden" name="greffon_id" value="">
      <div class="field">
        <label>Nouveau statut</label>
        <select name="statut" class="border rounded-xl px-3 py-2">
          <option value="EN_EVALUATION">EN_EVALUATION</option>
          <option value="DISPONIBLE">DISPONIBLE</option>
          <option value="NON_CONFORME">NON_CONFORME</option>
        </select>
      </div>
      <div class="flex justify-end gap-3">
        <button type="button" class="btn-secondary close-gs">Annuler</button>
        <button type="submit" class="btn-primary">Mettre à jour</button>
      </div>
    </form>
  </div>
</div>

<script>
const $  = (s,root=document)=>root.querySelector(s);
const $$ = (s,root=document)=>Array.from(root.querySelectorAll(s));

/* Tabs */
const tabs  = $$('.tab-btn'); const panes = $$('.tab-pane');
function switchTab(id){
  tabs.forEach(x=>x.classList.toggle('active', x.dataset.tab===id));
  panes.forEach(p=>p.classList.toggle('hidden', p.id!==id));
  updatePagination(true);
}
tabs.forEach(t=>t.addEventListener('click', ()=> switchTab(t.dataset.tab)));

/* Recherche */
$('#globalSearch')?.addEventListener('input', (e)=>{
  const q = e.target.value.toLowerCase().trim();
  const pane = document.querySelector('.tab-pane:not(.hidden)'); if(!pane) return;
  pane.querySelectorAll('tbody tr').forEach(tr=>{
    const txt = tr.innerText.toLowerCase();
    tr.style.display = txt.includes(q) ? '' : 'none';
  });
  updatePagination(true);
});

/* Tri */
$$('.data-table thead th').forEach(th=>{
  if(!th || th.classList.contains('text-right')) return;
  th.addEventListener('click', ()=>{
    const table = th.closest('table'); const idx = Array.from(th.parentNode.children).indexOf(th);
    const asc = th.dataset.asc === '1' ? -1 : 1; th.dataset.asc = asc === 1 ? '1':'-1';
    const tbody = table.querySelector('tbody');
    const rows = Array.from(tbody.querySelectorAll('tr')).filter(r=>r.style.display!=='none');
    const val = (tr,i)=>{ const td = tr.children[i]; const t = td?td.innerText.trim():''; const m=t.match(/^#?(\d+(?:[.,]\d+)?)$/); return m ? parseFloat(m[1].replace(',', '.')) : t.toLowerCase(); };
    const numeric = rows.every(r => typeof val(r,idx)==='number' && !isNaN(val(r,idx)));
    rows.sort((a,b)=>{ const A=val(a,idx),B=val(b,idx); return (numeric?(A-B):(''+A).localeCompare(''+B,'fr',{sensitivity:'base'}))*asc; });
    rows.forEach(r=>tbody.appendChild(r));
    updatePagination(true);
  });
});

/* Pagination (pane courante) */
let currentPage = 1;
function getPerPage(){ return 20; }
function visibleRowsInCurrentPane(){
  const pane = document.querySelector('.tab-pane:not(.hidden)'); if(!pane) return [];
  return Array.from(pane.querySelectorAll('tbody tr')).filter(tr => tr.style.display !== 'none');
}
function updatePagination(reset=false){
  const rows = visibleRowsInCurrentPane(); const per = getPerPage(), total = rows.length;
  if(reset) currentPage = 1;
  const maxPage = Math.max(1, Math.ceil(total/per));
  currentPage = Math.min(currentPage, maxPage);
  rows.forEach((tr,i)=>{ const start=(currentPage-1)*per, end=start+per; tr.style.display = (i>=start && i<end) ? '' : 'none'; });
  const startIdx = total===0 ? 0 : ((currentPage-1)*per + 1);
  const endIdx   = Math.min(currentPage*per, total);
  $('#pageInfo').textContent = `${startIdx}–${endIdx} / ${total}`;
}
$('#prevPage')?.addEventListener('click', ()=>{ if(currentPage>1){ currentPage--; updatePagination(); }});
$('#nextPage')?.addEventListener('click', ()=>{ const total = visibleRowsInCurrentPane().length; const maxPage = Math.max(1, Math.ceil(total / getPerPage())); if(currentPage<maxPage){ currentPage++; updatePagination(); }});
updatePagination(true);

/* Modales */
function show(el){ el?.classList.remove('hidden'); }
function hide(el){ el?.classList.add('hidden'); }

/* Réception */
const receptionModal = $('#receptionModal');
$('#openReception')?.addEventListener('click', ()=>show(receptionModal));
$$('.close-reception').forEach(b=>b.addEventListener('click', ()=>hide(receptionModal)));

/* Température */
const tempModal = $('#tempModal');
$('#openTemp')?.addEventListener('click', ()=>show(tempModal));
$$('.close-temp').forEach(b=>b.addEventListener('click', ()=>hide(tempModal)));
$$('.openTempFromRow').forEach(b=>b.addEventListener('click', ()=>{
  $('#tempPrelId').value = b.getAttribute('data-prel') || '';
  show(tempModal);
}));

/* Coloration */
const colorModal = $('#colorModal');
$('#openColor')?.addEventListener('click', ()=>show(colorModal));
$$('.close-color').forEach(b=>b.addEventListener('click', ()=>hide(colorModal)));
$$('.openColorFromRow').forEach(b=>b.addEventListener('click', ()=>{
  $('#colorPrelId').value = b.getAttribute('data-prel') || '';
  show(colorModal);
}));

/* Analyse */
const analyseModal = $('#analyseModal');
$('#openAnalyse')?.addEventListener('click', ()=>show(analyseModal));
$$('.close-analyse').forEach(b=>b.addEventListener('click', ()=>hide(analyseModal)));
$$('.openAnalyseFromRow').forEach(b=>b.addEventListener('click', ()=>{
  $('#analysePrelId').value = b.getAttribute('data-prel') || '';
  show(analyseModal);
}));

/* Statut greffon */
const gsModal = $('#greffonStatusModal');
$$('.openGreffonStatus').forEach(b=>b.addEventListener('click', ()=>{
  $('#gsGreffonId').value = b.getAttribute('data-gid') || '';
  show(gsModal);
}));
$$('.close-gs').forEach(b=>b.addEventListener('click', ()=>hide(gsModal)));
</script>
</body>
</html>

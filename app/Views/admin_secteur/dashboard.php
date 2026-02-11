<?php
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
$flash = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$prenom_nom = $prenom_nom ?? '';
$etab       = $etab ?? [];
$kpis       = $kpis ?? ['users'=>0,'actifs'=>0,'en_attente'=>0];
$users      = $users ?? [];
$csrf       = $_SESSION['csrf'] ?? '';

// Capacité de l’établissement (pour le rendu de la modale Médecin / édition)
$F = [
  'd'=> (int)($etab['peu_inscrire_donneur']  ?? 0),
  'r'=> (int)($etab['peu_inscrire_receveur'] ?? 0),
  'p'=> (int)($etab['peu_prelever']          ?? 0),
  't'=> (int)($etab['peu_transporter']       ?? 0),
  's'=> (int)($etab['peu_suivi']             ?? 0),
];
if (($etab['type'] ?? '') === 'LABORATOIRE') { $F['d']=$F['r']=$F['p']=$F['s']=0; }

$map = [
  'd'=>'u_peu_inscrire_donneur|Donneur',
  'r'=>'u_peu_inscrire_receveur|Receveur',
  'p'=>'u_peu_prelever|Prélèvement',
  't'=>'u_peu_transporter|Transport',
  's'=>'u_peu_suivi|Suivi',
];

// Y a-t-il déjà un Directeur dans cet établissement ?
$hasDirector = false;

// Compteurs tabs (actifs vs archivés) — en excluant ADMIN_SECTORIEL côté UI
$tabCounts = ['active'=>0,'archived'=>0];

foreach ($users as $u) {
  if (($u['role'] ?? '') === 'DIRECTEUR') { $hasDirector = true; }
  if (($u['role'] ?? '') === 'ADMIN_SECTORIEL') { continue; } // pas afficher
  $isArchived = !empty($u['archive_le']);
  if ($isArchived) $tabCounts['archived']++;
  else $tabCounts['active']++;
}
?>
<!DOCTYPE html>
<html lang="fr" class="scroll-smooth">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Admin sectoriel – Dashboard</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: { extend: {
        colors: { accent:'#14b8a6','accent-50':'#ecfdf5','accent-100':'#d1fae5', ink:'#0f172a' },
        boxShadow: {
          glow:'0 0 0 2px rgba(20,184,166,.18), 0 18px 52px rgba(13,148,136,.25)',
          card:'0 8px 22px rgba(2,6,23,.07)'
        },
        borderRadius: { 'xl2':'1.25rem' }
      } }
    }
  </script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css"/>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    :root { color-scheme: light; }
    body{background:linear-gradient(135deg,rgba(20,184,166,.08),#fff);min-height:100vh;font-family:Inter,sans-serif;color:#334155}
    .sidebar{position:fixed;inset:0 auto 0 0;width:17rem;padding:1.75rem 1.2rem;background:linear-gradient(180deg,#0ea5a3,#0f766e);display:flex;flex-direction:column}
    .brand{display:flex;align-items:center;gap:.75rem;background:rgba(255,255,255,.12);padding:.9rem 1rem;border-radius:1rem;color:#fff;box-shadow:0 8px 24px rgba(0,0,0,.15)}
    .nav-group{margin-top:1rem}
    .nav-title{font-size:.75rem;letter-spacing:.06em;text-transform:uppercase;color:#d1fae5;margin:.8rem .6rem}
    .navlink{display:flex;align-items:center;gap:.75rem;padding:.65rem .85rem;border-radius:.9rem;color:#e6fffb;text-decoration:none;font-weight:700;position:relative;transition:.18s}
    .navlink i{width:1.1rem;text-align:center}
    .navlink:hover{background:rgba(255,255,255,.18);transform:translateX(2px)}
    .navlink.active{background:#ffffff; color:#0d9488; box-shadow:0 8px 22px rgba(255,255,255,.18)}
    .navlink.active i{color:#0d9488}
    .sidebar .logout{margin-top:auto;background:rgba(255,255,255,.18);justify-content:center}
    .content{margin-left:17rem;padding:2rem}
    .btn{display:inline-flex;align-items:center;gap:.55rem;font-weight:700;cursor:pointer;transition:.18s;border-radius:1rem}
    .btn-primary{background:linear-gradient(135deg,#0d9488,#14b8a6);color:#fff;padding:.72rem 1.15rem;box-shadow:0 10px 24px rgba(13,148,136,.25)}
    .btn-primary:hover{transform:translateY(-1px);box-shadow:0 16px 28px rgba(13,148,136,.32)}
    .btn-secondary{background:#fff;color:#0d9488;padding:.62rem 1.05rem;border:2px solid #14b8a6}
    .btn-ghost{background:#fff;border:1px solid #e2e8f0;color:#0f766e;padding:.55rem .9rem;border-radius:.8rem}
    .btn-ghost-mini{width:2.15rem;height:2.15rem;display:inline-grid;place-items:center;border:1px solid #e2e8f0;border-radius:999px;background:#fff;transition:.18s}
    .btn-ghost-mini:hover{transform:translateY(-1px);box-shadow:0 6px 18px rgba(2,6,23,.08);background:#f8fafc}
    .btn[disabled]{opacity:.5;cursor:not-allowed;filter:grayscale(35%)}
    .card{background:#fff;border-radius:1.2rem;box-shadow:var(--shadow,0 8px 22px rgba(2,6,23,.07));padding:1.15rem}
    .kpi-icon{padding:.65rem;border-radius:.9rem;background:#ecfdf5;color:#047857}
    .tbl{width:100%;border-collapse:separate;border-spacing:0}
    .tbl thead th{font-size:.75rem;text-transform:uppercase;letter-spacing:.04em;color:#475569;text-align:left;padding:.9rem 1rem;background:linear-gradient(90deg,rgba(20,184,166,.08),rgba(20,184,166,.02));border-bottom:1px solid #e2e8f0;user-select:none;cursor:pointer;position:relative;overflow:hidden}
    .tbl thead th::after{content:"";position:absolute;inset:auto 0 0 0;height:2px;background:linear-gradient(90deg,transparent,#14b8a6,transparent);transform:scaleX(0);transform-origin:center;transition:.25s}
    .tbl thead th:hover::after{transform:scaleX(1)}
    .tbl tbody td{padding:.95rem 1rem;border-bottom:1px solid #eef2f7;background:#fff}
    .tbl tbody tr:hover{background:rgba(20,184,166,.06)}
    .pill{display:inline-flex;align-items:center;gap:.35rem;padding:.22rem .55rem;border-radius:999px;font-size:.72rem;font-weight:800;border:1px solid #e2e8f0;background:#f8fafc}
    .tab-btn{padding:.55rem .9rem;border:1px solid #e2e8f0;border-radius:.9rem;background:#fff;font-weight:800;position:relative;transition:.18s}
    .tab-btn:hover{box-shadow:0 10px 22px rgba(20,184,166,.15);transform:translateY(-1px)}
    .tab-btn.active{background:linear-gradient(135deg,#0d9488,#14b8a6);color:#fff;border-color:transparent;box-shadow:0 12px 22px rgba(13,148,136,.25)}
    .tab-wrap{display:inline-flex;align-items:center;gap:.45rem;background:#ffffff;border:1px solid #e2e8f0;border-radius:1rem;padding:.35rem;box-shadow:0 10px 22px rgba(2,6,23,.04)}
    .tab-badge{display:inline-flex;align-items:center;justify-content:center;min-width:26px;height:20px;padding:0 8px;border-radius:999px;font-size:11px;font-weight:900;letter-spacing:.02em;background:rgba(20,184,166,.10);color:#0f766e;border:1px solid rgba(20,184,166,.22)}
    .field{display:grid;gap:.35rem}
    .label{font-size:.85rem;font-weight:700;color:#334155}
    .input-wrap{position:relative}
    .input-wrap i{position:absolute;left:.85rem;top:50%;transform:translateY(-50%);color:#94a3b8;pointer-events:none}
    .input, select, textarea{width:100%;border:1px solid #e2e8f0;border-radius:.95rem;padding:.72rem 1rem .72rem 2.5rem;background:#fff}
    .input:focus, select:focus, textarea:focus{outline:none;box-shadow:0 0 0 3px rgba(20,184,166,.25);border-color:#14b8a6}
    @media print{
      body *{visibility:hidden}
      #printScope, #printScope *{visibility:visible}
      #printScope{position:absolute;inset:0;padding:0;margin:0}
      .tbl thead th{background:#f1f5f9 !important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
    }
  </style>
</head>
<body>

<!-- SIDEBAR -->
<nav class="sidebar">
  <div class="brand mb-4">
    <i class="fa-solid fa-user-shield text-xl"></i>
    <div>
      <?php [$p,$n] = explode(' ', (string)$prenom_nom, 2) + ['', '']; ?>
      <div class="font-extrabold leading-tight"><?= h(trim($p.' '.$n)) ?></div>
      <div class="text-xs opacity-90">Admin sectoriel</div>
    </div>
    <button id="openShortcuts" class="ml-auto btn-ghost-mini" title="Aide & raccourcis"><i class="fa-solid fa-circle-question"></i></button>
  </div>

  <div class="nav-group">
    <div class="nav-title">Navigation</div>
    <a href="/admin-secteur" class="navlink active"><i class="fa-solid fa-gauge-high"></i> Tableau de bord</a>
    <a href="#users" class="navlink nav-users"><i class="fa-solid fa-users"></i> Utilisateurs</a>
  </div>

  <div class="nav-group">
    <div class="nav-title">Actions</div>
    <a href="#users" class="navlink sub" data-open="dir"><i class="fa-solid fa-user-tie"></i> Nouveau Directeur</a>
    <a href="#users" class="navlink sub" data-open="med"><i class="fa-solid fa-user-doctor"></i> Nouveau Médecin</a>
  </div>

  <a href="/logout" class="navlink logout"><i class="fa-solid fa-right-from-bracket"></i> Déconnexion</a>
</nav>

<!-- MAIN -->
<section class="content">

  <?php if ($flash): ?>
    <div class="mb-4 p-3 rounded-lg border border-emerald-300 bg-emerald-50 text-emerald-700">
      <i class="fa-solid fa-circle-check mr-2"></i><?= h($flash) ?>
    </div>
  <?php endif; ?>

  <!-- Header -->
  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
    <div>
      <h1 class="text-3xl font-black text-accent">Pilotage établissement</h1>
      <div class="text-sm text-slate-500 flex items-center gap-2 mt-1">
        <i class="fa-solid fa-building"></i>
        <span><?= h((string)($etab['nom'] ?? '')) ?> • <?= h((string)($etab['type'] ?? '')) ?></span>
      </div>
    </div>
    <div class="flex items-center gap-2">
      <?php if ($hasDirector): ?>
        <button id="openAddDir" class="btn btn-primary" disabled title="Un Directeur existe déjà"><i class="fa-solid fa-user-tie"></i> Directeur</button>
      <?php else: ?>
        <button id="openAddDir" class="btn btn-primary"><i class="fa-solid fa-user-tie"></i> Directeur</button>
      <?php endif; ?>
      <button id="openAddMed" class="btn btn-secondary"><i class="fa-solid fa-user-doctor"></i> Médecin</button>
    </div>
  </div>

  <!-- KPIs -->
  <div class="grid grid-cols-12 gap-4 mb-6">
    <div class="card col-span-12 md:col-span-4">
      <div class="flex items-center justify-between">
        <div><p class="text-slate-600 text-sm">Utilisateurs</p><p class="text-4xl font-black"><?= (int)$kpis['users'] ?></p></div>
        <span class="kpi-icon"><i class="fa-solid fa-users"></i></span>
      </div>
    </div>
    <div class="card col-span-12 md:col-span-4">
      <div class="flex items-center justify-between">
        <div><p class="text-slate-600 text-sm">Actifs</p><p class="text-4xl font-black"><?= (int)$kpis['actifs'] ?></p></div>
        <span class="kpi-icon"><i class="fa-solid fa-user-check"></i></span>
      </div>
    </div>
    <div class="card col-span-12 md:col-span-4">
      <div class="flex items-center justify-between">
        <div><p class="text-slate-600 text-sm">En attente CNDT</p><p class="text-4xl font-black"><?= (int)$kpis['en_attente'] ?></p></div>
        <span class="kpi-icon"><i class="fa-solid fa-hourglass-half"></i></span>
      </div>
    </div>
  </div>

  <!-- Infos établissement -->
  <div class="grid grid-cols-12 gap-4 mb-8">
    <div class="card col-span-12 lg:col-span-7">
      <h3 class="text-lg font-bold mb-3"><i class="fa-solid fa-circle-info me-2"></i> Informations établissement</h3>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div><span class="text-slate-500 text-sm">Nom</span><div class="font-semibold"><?= h((string)($etab['nom'] ?? '')) ?></div></div>
        <div><span class="text-slate-500 text-sm">Type</span><div class="font-semibold"><?= h((string)($etab['type'] ?? '')) ?></div></div>
        <div class="md:col-span-2"><span class="text-slate-500 text-sm">Privilèges</span>
          <div class="mt-1 space-x-1">
            <?php if ((int)($etab['peu_inscrire_donneur']  ?? 0)===1): ?><span class="pill">donneur</span><?php endif; ?>
            <?php if ((int)($etab['peu_inscrire_receveur'] ?? 0)===1): ?><span class="pill">receveur</span><?php endif; ?>
            <?php if ((int)($etab['peu_prelever']          ?? 0)===1): ?><span class="pill">prélèvement</span><?php endif; ?>
            <?php if ((int)($etab['peu_transporter']       ?? 0)===1): ?><span class="pill">transport</span><?php endif; ?>
            <?php if ((int)($etab['peu_suivi']             ?? 0)===1): ?><span class="pill">suivi</span><?php endif; ?>
          </div>
        </div>
      </div>
    </div>
    <div class="card col-span-12 lg:col-span-5">
      <h3 class="text-lg font-bold mb-3"><i class="fa-solid fa-lightbulb me-2"></i> Aide rapide</h3>
      <p class="text-sm text-slate-600">
        • 1 seul <b>Directeur</b> par établissement (les privilèges ne s’appliquent pas au Directeur).<br>
        • Les privilèges des <b>Médecins</b> ne peuvent excéder ceux de l’établissement.<br>
        • Si un email existe déjà, la création est refusée (aucune mise à jour silencieuse).
      </p>
    </div>
  </div>

  <!-- LISTING UTILISATEURS -->
  <a id="users"></a>
  <div class="card" id="usersCard">
    <!-- Ligne EXISTANTE (inchangée visuellement) -->
    <div class="flex items-center gap-2 mb-3">
      <h3 class="text-lg font-bold"><i class="fa-solid fa-users me-2"></i> Utilisateurs de l’établissement</h3>
      <span class="pill"><span id="totalPill"><?= count(array_filter($users, fn($u)=>($u['role']??'')!=='ADMIN_SECTORIEL')) ?></span> total</span>

      <div class="ml-auto flex items-center gap-2">
        <div class="input-wrap">
          <i class="fa-solid fa-magnifying-glass"></i>
          <input id="searchUsers" class="input" placeholder="Rechercher un nom, email, rôle…">
        </div>
        <button id="exportCSV" class="btn btn-ghost" title="Exporter (lignes sélectionnées ou visibles)"><i class="fa-solid fa-file-csv"></i> Export</button>
        <button id="printUsers" class="btn btn-ghost" title="Imprimer (lignes sélectionnées ou visibles)"><i class="fa-solid fa-print"></i> Print</button>
        <label class="text-sm text-slate-500">Par page
          <select id="perPage" class="input py-1 px-2 text-sm w-auto ml-2">
            <option>10</option><option selected>20</option><option>50</option><option>100</option>
          </select>
        </label>
      </div>
    </div>

    <!-- ✅ Tabs demandés : JUSTE EN DESSOUS, alignés à droite, élégant -->
    <div class="flex items-center mb-3">
      <div class="ml-auto">
        <div class="tab-wrap" role="tablist" aria-label="Filtre utilisateurs">
          <button id="tabActive" class="tab-btn active" data-tab="active" type="button">
            <i class="fa-solid fa-user-check mr-1"></i> Actifs
            <span class="tab-badge ml-2" id="badgeActive"><?= (int)$tabCounts['active'] ?></span>
          </button>
          <button id="tabArchived" class="tab-btn" data-tab="archived" type="button">
            <i class="fa-solid fa-box-archive mr-1"></i> Archivés
            <span class="tab-badge ml-2" id="badgeArchived"><?= (int)$tabCounts['archived'] ?></span>
          </button>
        </div>
      </div>
    </div>

    <?php
      $uiUsers = array_values(array_filter($users, fn($u)=>($u['role']??'')!=='ADMIN_SECTORIEL'));
    ?>

    <?php if (empty($uiUsers)): ?>
      <p class="text-slate-500 text-sm">Aucun utilisateur pour le moment.</p>
    <?php else: ?>
    <div class="overflow-x-auto" id="printScope">
      <table class="tbl" id="usersTable">
        <thead><tr>
          <th style="width:38px"><input type="checkbox" id="selAll"></th>
          <th data-key="id">#</th>
          <th data-key="nom">Nom</th>
          <th data-key="email">Email</th>
          <th data-key="role">Rôle</th>
          <th data-key="statut">Statut</th>
          <th data-key="priv">Privilèges</th>
          <th class="text-right">Actions</th>
        </tr></thead>
        <tbody>
        <?php foreach ($uiUsers as $u): ?>
          <?php
            $isArchived = !empty($u['archive_le']);
            $isActive   = ((int)($u['actif'] ?? 0) === 1);

            $v = ((int)($u['cndt_validation'] ?? 0)===1 ? 'Validé' : 'En attente');
            $a = ($isActive ? 'Actif' : 'Inactif');
          ?>
          <tr
            data-archived="<?= $isArchived ? '1' : '0' ?>"
            data-active="<?= $isActive ? '1' : '0' ?>"
            style="<?= $isArchived ? 'opacity:.85;' : '' ?>"
          >
            <td><input type="checkbox" class="rowSel"></td>
            <td><span class="pill">#<?= (int)$u['id'] ?></span></td>
            <td><?= h(trim((string)$u['prenom'].' '.(string)$u['nom'])) ?></td>
            <td><?= h((string)$u['email']) ?></td>
            <td><?= h((string)$u['role']) ?></td>
            <td>
              <span class="pill"><?= h($v) ?></span>
              <?php if ($isArchived): ?>
                <span class="pill"><i class="fa-solid fa-box-archive"></i> Archivé</span>
              <?php else: ?>
                <span class="pill"><?= h($a) ?></span>
              <?php endif; ?>
            </td>
            <td class="text-sm">
              <?php if ((int)$u['u_peu_inscrire_donneur']===1): ?><span class="pill">donneur</span><?php endif; ?>
              <?php if ((int)$u['u_peu_inscrire_receveur']===1): ?><span class="pill">receveur</span><?php endif; ?>
              <?php if ((int)$u['u_peu_prelever']===1): ?><span class="pill">prélèvement</span><?php endif; ?>
              <?php if ((int)$u['u_peu_transporter']===1): ?><span class="pill">transport</span><?php endif; ?>
              <?php if ((int)$u['u_peu_suivi']===1): ?><span class="pill">suivi</span><?php endif; ?>
            </td>
            <td class="text-right">
              <div class="inline-flex gap-2">

                <!-- Éditer (inchangé) -->
                <button class="btn-ghost-mini editUser"
                        data-user='<?= h(json_encode($u, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)) ?>'
                        title="Éditer"><i class="fa-solid fa-pen"></i></button>

                <!-- ✅ Reset MdP -->
                <form class="inline resetPwdForm" method="post" action="/admin-secteur/user/reset-password">
                  <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <button class="btn-ghost-mini" title="Reset MdP"><i class="fa-solid fa-key"></i></button>
                </form>

                <?php if (!$isArchived): ?>
                  <!-- ✅ Activer / Désactiver : icône verte si actif, rouge si inactif -->
                  <form class="inline toggleForm" method="post" action="/admin-secteur/user/toggle">
                    <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <input type="hidden" name="actif" value="<?= $isActive ? 0 : 1 ?>">
                    <button class="btn-ghost-mini" title="Activer / Désactiver">
                      <?php if ($isActive): ?>
                        <i class="fa-solid fa-toggle-on" style="color:#16a34a"></i>
                      <?php else: ?>
                        <i class="fa-solid fa-toggle-off" style="color:#ef4444"></i>
                      <?php endif; ?>
                    </button>
                  </form>

                  <!-- ✅ Archiver -->
                  <form class="inline archiveForm" method="post" action="/admin-secteur/user/archive">
                    <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <button class="btn-ghost-mini" title="Archiver"><i class="fa-solid fa-box-archive"></i></button>
                  </form>
                <?php else: ?>
                  <!-- ✅ Restaurer -->
                  <form class="inline restoreForm" method="post" action="/admin-secteur/user/restore">
                    <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <button class="btn-ghost-mini" title="Restaurer (réactiver)"><i class="fa-solid fa-rotate-left"></i></button>
                  </form>
                <?php endif; ?>

                <!-- Supprimer (inchangé) -->
                <form class="inline deleteForm" method="post" action="/admin-secteur/user/delete">
                  <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <button class="btn-ghost-mini" title="Supprimer"><i class="fa-solid fa-trash"></i></button>
                </form>

              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Pagination -->
    <div class="flex items-center justify-between pt-4">
      <div class="text-sm text-slate-500"><span id="pageInfo">0–0 / 0</span></div>
      <div class="flex items-center gap-2">
        <button id="prevPage" class="btn-ghost"><i class="fa-solid fa-chevron-left"></i></button>
        <button id="nextPage" class="btn-ghost"><i class="fa-solid fa-chevron-right"></i></button>
      </div>
    </div>
    <?php endif; ?>
  </div>
</section>

<!-- ================ MODALES ================ -->

<!-- Nouveau Directeur (SANS privilèges) -->
<div id="dirModal" class="hidden fixed inset-0 bg-black/50 z-50 grid place-items-center p-4">
  <div class="relative bg-white/95 border-2 border-accent rounded-2xl p-6 w-full max-w-xl shadow-glow">
    <button class="absolute top-3 right-3 text-gray-700 hover:text-gray-900" onclick="hide('dirModal')"><i class="fa-solid fa-circle-xmark fa-lg"></i></button>
    <h2 class="text-xl mb-4 flex items-center gap-2 text-accent"><i class="fa-solid fa-user-tie"></i> Nouveau Directeur</h2>
    <form method="post" action="/admin-secteur/directeur/create" class="space-y-3">
      <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>
      <div class="field">
        <label class="label">Prénom</label>
        <div class="input-wrap"><i class="fa-solid fa-id-badge"></i><input name="prenom" class="input" required></div>
      </div>
      <div class="field">
        <label class="label">Nom</label>
        <div class="input-wrap"><i class="fa-solid fa-id-badge"></i><input name="nom" class="input" required></div>
      </div>
      <div class="field">
        <label class="label">Email</label>
        <div class="input-wrap"><i class="fa-solid fa-envelope"></i><input type="email" name="email" class="input" required></div>
      </div>
      <div class="field">
        <label class="label">Téléphone</label>
        <div class="input-wrap"><i class="fa-solid fa-phone"></i><input name="telephone" class="input"></div>
      </div>

      <div class="rounded-lg bg-accent-50 px-3 py-2 text-sm text-slate-700 border border-accent/30">
        <i class="fa-solid fa-triangle-exclamation mr-1 text-accent"></i>
        Un seul <b>Directeur</b> par établissement.
      </div>

      <div class="flex justify-end gap-3">
        <button type="button" class="btn-secondary" onclick="hide('dirModal')">Annuler</button>
        <button class="btn-primary">Créer</button>
      </div>
    </form>
  </div>
</div>

<!-- Nouveau Médecin (privilèges possibles selon l’établissement) -->
<div id="medModal" class="hidden fixed inset-0 bg-black/50 z-50 grid place-items-center p-4">
  <div class="relative bg-white/95 border-2 border-accent rounded-2xl p-6 w-full max-w-xl shadow-glow">
    <button class="absolute top-3 right-3 text-gray-700 hover:text-gray-900" onclick="hide('medModal')"><i class="fa-solid fa-circle-xmark fa-lg"></i></button>
    <h2 class="text-xl mb-4 flex items-center gap-2 text-accent"><i class="fa-solid fa-user-doctor"></i> Nouveau Médecin</h2>
    <form method="post" action="/admin-secteur/medecin/create" class="space-y-3">
      <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>
      <div class="field">
        <label class="label">Prénom</label>
        <div class="input-wrap"><i class="fa-solid fa-id-badge"></i><input name="prenom" class="input" required></div>
      </div>
      <div class="field">
        <label class="label">Nom</label>
        <div class="input-wrap"><i class="fa-solid fa-id-badge"></i><input name="nom" class="input" required></div>
      </div>
      <div class="field">
        <label class="label">Email</label>
        <div class="input-wrap"><i class="fa-solid fa-envelope"></i><input type="email" name="email" class="input" required></div>
      </div>
      <div class="field">
        <label class="label">Téléphone</label>
        <div class="input-wrap"><i class="fa-solid fa-phone"></i><input name="telephone" class="input"></div>
      </div>

      <fieldset class="border p-3 rounded-lg">
        <legend class="text-sm font-semibold text-slate-700"><i class="fa-solid fa-key mr-1"></i> Privilèges (limités par l’établissement)</legend>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-2 pt-1">
          <?php foreach ($map as $k=>$row): [$name,$lab] = explode('|',$row); if (!$F[$k]) continue; ?>
            <label class="flex items-center gap-2">
              <input type="checkbox" name="<?= h($name) ?>" class="accent-emerald-500"> <?= h($lab) ?>
            </label>
          <?php endforeach; ?>
        </div>
      </fieldset>

      <div class="flex justify-end gap-3">
        <button type="button" class="btn-secondary" onclick="hide('medModal')">Annuler</button>
        <button class="btn-primary">Créer</button>
      </div>
    </form>
  </div>
</div>

<!-- Éditer utilisateur -->
<div id="editModal" class="hidden fixed inset-0 bg-black/50 z-50 grid place-items-center p-4">
  <div class="relative bg-white/95 border-2 border-accent rounded-2xl p-6 w-full max-w-xl shadow-glow">
    <button class="absolute top-3 right-3 text-gray-700 hover:text-gray-900" onclick="hide('editModal')"><i class="fa-solid fa-circle-xmark fa-lg"></i></button>
    <h2 class="text-xl mb-4 flex items-center gap-2 text-accent"><i class="fa-solid fa-pen-to-square"></i> Éditer l’utilisateur</h2>
    <form method="post" action="/admin-secteur/user/update" class="space-y-3" id="editForm">
      <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>
      <input type="hidden" name="id" id="e_id">
      <div class="field">
        <label class="label">Prénom</label>
        <div class="input-wrap"><i class="fa-solid fa-id-badge"></i><input id="e_pre" name="prenom" class="input" required></div>
      </div>
      <div class="field">
        <label class="label">Nom</label>
        <div class="input-wrap"><i class="fa-solid fa-id-badge"></i><input id="e_nom" name="nom" class="input" required></div>
      </div>
      <div class="field">
        <label class="label">Email</label>
        <div class="input-wrap"><i class="fa-solid fa-envelope"></i><input id="e_mail" name="email" type="email" class="input" required></div>
      </div>
      <div class="field">
        <label class="label">Téléphone</label>
        <div class="input-wrap"><i class="fa-solid fa-phone"></i><input id="e_tel" name="telephone" class="input"></div>
      </div>

      <fieldset class="border p-3 rounded-lg">
        <legend class="text-sm font-semibold text-slate-700"><i class="fa-solid fa-key mr-1"></i> Privilèges (limités par l’établissement)</legend>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-2 pt-1" id="e_priv"></div>
      </fieldset>

      <div class="flex justify-end gap-3">
        <button type="button" class="btn-secondary" onclick="hide('editModal')">Annuler</button>
        <button class="btn-primary">Enregistrer</button>
      </div>
    </form>
  </div>
</div>

<script>
/* ===== Helpers ===== */
const $  = (s,root=document)=>root.querySelector(s);
const $$ = (s,root=document)=>Array.from(root.querySelectorAll(s));
function show(id){ $('#'+id).classList.remove('hidden'); }
function hide(id){ $('#'+id).classList.add('hidden'); }

/* ===== Flash ===== */
<?php if ($flash): ?>
Swal.fire({ icon:'success', title:'Information', text:<?= json_encode($flash) ?>, confirmButtonColor:'#14b8a6' });
<?php endif; ?>

/* ===== Sidebar sub-actions ===== */
$$('.navlink.sub').forEach(a=>{
  a.addEventListener('click', e=>{
    e.preventDefault();
    document.getElementById('users')?.scrollIntoView({behavior:'smooth'});
    const t = a.dataset.open;
    if(t==='dir'){
      const hasDirector = <?= $hasDirector ? 'true':'false' ?>;
      if(hasDirector){
        Swal.fire({icon:'info', title:'Directeur déjà présent', text:"Un seul Directeur est autorisé pour cet établissement.", confirmButtonColor:'#14b8a6'});
        return;
      }
      show('dirModal');
    }
    if(t==='med') show('medModal');
    $$('.navlink').forEach(x=>x.classList.remove('active'));
    $('.nav-users')?.classList.add('active');
  });
});
document.querySelector('.nav-users')?.addEventListener('click', e=>{
  e.preventDefault();
  document.getElementById('users')?.scrollIntoView({behavior:'smooth'});
  $$('.navlink').forEach(x=>x.classList.remove('active'));
  $('.nav-users')?.classList.add('active');
});

/* ===== Shortcuts modal ===== */
$('#openShortcuts')?.addEventListener('click', ()=>{
  Swal.fire({
    title:'Raccourcis',
    html:`<div class="text-left space-y-2">
      <div><b>/</b> : Focus recherche</div>
      <div><b>D</b> : Nouveau Directeur</div>
      <div><b>M</b> : Nouveau Médecin</div>
      <div><b>U</b> : Aller aux utilisateurs</div>
    </div>`,
    confirmButtonColor:'#14b8a6'
  })
});

/* ===== Open modals (header) ===== */
$('#openAddDir')?.addEventListener('click', ()=>{
  const hasDirector = <?= $hasDirector ? 'true':'false' ?>;
  if(hasDirector){
    Swal.fire({icon:'info', title:'Directeur déjà présent', text:"Un seul Directeur est autorisé pour cet établissement.", confirmButtonColor:'#14b8a6'});
    return;
  }
  show('dirModal');
});
$('#openAddMed')?.addEventListener('click', ()=>show('medModal'));

/* ===== Confirmations (actions sensibles) ===== */
function confirmFormSubmit(form, opts){
  form.addEventListener('submit', (e)=>{
    e.preventDefault();
    Swal.fire({
      icon: opts.icon || 'warning',
      title: opts.title || 'Confirmer',
      text: opts.text || 'Confirmer cette action ?',
      showCancelButton: true,
      confirmButtonText: opts.confirmText || 'Oui',
      cancelButtonText: 'Annuler',
      confirmButtonColor: '#14b8a6'
    }).then((r)=>{
      if(r.isConfirmed){ form.submit(); }
    });
  });
}
$$('.deleteForm').forEach(f=>confirmFormSubmit(f,{title:'Supprimer', text:'Supprimer cet utilisateur ?', confirmText:'Supprimer'}));
$$('.archiveForm').forEach(f=>confirmFormSubmit(f,{title:'Archiver', text:'Archiver cet utilisateur ? Il ne pourra plus se connecter.', confirmText:'Archiver'}));
$$('.restoreForm').forEach(f=>confirmFormSubmit(f,{title:'Restaurer', text:'Restaurer cet utilisateur (le rendre actif) ?', confirmText:'Restaurer', icon:'question'}));
$$('.resetPwdForm').forEach(f=>confirmFormSubmit(f,{title:'Reset MdP', text:'Réinitialiser le mot de passe de cet utilisateur ?', confirmText:'Reset'}));

/* ===== Listing users: search, sort, select, pagination, export, print + Tabs ===== */
const table = $('#usersTable');
const search = $('#searchUsers');

let currentTab = 'active'; // default: Actifs

function setActiveTab(tab){
  currentTab = tab;
  $('#tabActive')?.classList.toggle('active', tab==='active');
  $('#tabArchived')?.classList.toggle('active', tab==='archived');
  applyTabFilter();
  applyFilter();
  paginate(true);
}
$('#tabActive')?.addEventListener('click', ()=>setActiveTab('active'));
$('#tabArchived')?.addEventListener('click', ()=>setActiveTab('archived'));

function applyTabFilter(){
  if(!table) return;
  (table.querySelectorAll('tbody tr')||[]).forEach(tr=>{
    const isArchived = (tr.dataset.archived === '1');
    const show = (currentTab === 'archived') ? isArchived : !isArchived;
    tr.dataset.tabHide = show ? '' : '1';
  });
}

function applyFilter(){
  if(!table) return;
  const q = (search?.value||'').toLowerCase().trim();
  (table.querySelectorAll('tbody tr')||[]).forEach(tr=>{
    const txt = tr.innerText.toLowerCase();
    const okSearch = (!q || txt.includes(q));
    tr.dataset.filterHide = okSearch ? '' : '1';
  });
}

let currentPage=1;
function getPerPage(){ const v = parseInt($('#perPage')?.value||'20',10); return isNaN(v)?20:v; }

function rowsMatching(){
  if(!table) return [];
  return Array.from(table.querySelectorAll('tbody tr')).filter(tr => !tr.dataset.tabHide && !tr.dataset.filterHide);
}

function paginate(reset=false){
  if(!table) return;
  if(reset) currentPage=1;
  const rows = rowsMatching();
  const per = getPerPage();
  const total = rows.length;
  const maxPage = Math.max(1, Math.ceil(total/per));
  currentPage = Math.min(currentPage, maxPage);

  // tout cacher par défaut
  Array.from(table.querySelectorAll('tbody tr')).forEach(tr=>tr.style.display='none');

  rows.forEach((tr,i)=>{
    const start=(currentPage-1)*per, end=start+per;
    tr.style.display = (i>=start && i<end) ? '' : 'none';
  });

  const startIdx = total===0 ? 0 : ((currentPage-1)*per+1);
  const endIdx = Math.min(currentPage*per, total);
  $('#pageInfo').textContent = `${startIdx}–${endIdx} / ${total}`;
}

/* sort (inchangé, mais respecte filtres/tabs via paginate()) */
$$('#usersTable thead th[data-key]').forEach(th=>{
  th.addEventListener('click', ()=>{
    if(!table) return;
    const idx = Array.from(th.parentNode.children).indexOf(th);
    const asc = th.dataset.asc==='1' ? -1 : 1; th.dataset.asc = asc===1?'1':'-1';
    const tbody = table.querySelector('tbody');
    const rows = Array.from(tbody.querySelectorAll('tr'));

    const val=(tr,i)=>{
      const td=tr.children[i]; if(!td) return '';
      const t=td.innerText.trim();
      const m=t.match(/^#?(\d+(?:[.,]\d+)?)$/);
      return m?parseFloat(m[1].replace(',','.')):t.toLowerCase();
    };

    const numeric = rows.every(r=>typeof val(r,idx)==='number'&&!isNaN(val(r,idx)));
    rows.sort((a,b)=>{
      const A=val(a,idx), B=val(b,idx);
      return (numeric?(A-B):(''+A).localeCompare(''+B,'fr',{sensitivity:'base'}))*asc;
    });
    rows.forEach(r=>tbody.appendChild(r));
    paginate(true);
  });
});

/* search */
search?.addEventListener('input', ()=>{ applyFilter(); paginate(true); });

/* select all */
$('#selAll')?.addEventListener('change', e=>{
  if(!table) return;
  table.querySelectorAll('tbody .rowSel').forEach(cb=>cb.checked=e.target.checked);
});

/* pagination buttons */
$('#perPage')?.addEventListener('change', ()=>paginate(true));
$('#prevPage')?.addEventListener('click', ()=>{ if(currentPage>1){ currentPage--; paginate(); } });
$('#nextPage')?.addEventListener('click', ()=>{
  const maxPage = Math.max(1, Math.ceil(rowsMatching().length/getPerPage()));
  if(currentPage<maxPage){ currentPage++; paginate(); }
});

/* rows selected or currently visible (respect tabs + search) */
function rowsForExport(){
  if(!table) return [];
  const candidates = rowsMatching().filter(tr=>tr.style.display!=='none');
  const selected = candidates.filter(tr=>tr.querySelector('.rowSel')?.checked);
  if(selected.length) return selected;
  return candidates;
}

/* CSV Export */
function tableToCSV(){
  const rows = rowsForExport();
  const thead = Array.from(table.querySelectorAll('thead th'));
  const visibleIdx = thead.map((th,i)=>({th,i})).filter(x=>getComputedStyle(x.th).display!=='none').map(x=>x.i);

  const head = thead
    .filter((th,i)=>visibleIdx.includes(i) && !th.classList.contains('text-right'))
    .map(th=>`"${th.innerText.replaceAll('"','""').trim()}"`).join(',');

  const body = rows.map(r=>{
    const cells = Array.from(r.children);
    return cells
      .filter((td,i)=>visibleIdx.includes(i) && !td.matches('.text-right'))
      .map(c=>`"${c.innerText.replaceAll('"','""').trim()}"`).join(',');
  });

  return [head,...body].join('\n');
}
$('#exportCSV')?.addEventListener('click', ()=>{
  if(!table) return;
  const csv = tableToCSV();
  const blob = new Blob([csv], {type:'text/csv;charset=utf-8;'});
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = 'utilisateurs.csv';
  a.click();
  URL.revokeObjectURL(a.href);
});

/* Print (only selected or visible rows) */
$('#printUsers')?.addEventListener('click', ()=>{
  if(!table) return;
  const rows = rowsForExport();
  const clone = table.cloneNode(true);

  const headTh = Array.from(clone.querySelectorAll('thead th'));
  const actionsIdx = headTh.length-1;
  headTh[0]?.remove();
  headTh[actionsIdx-1]?.remove();

  const srcRows = Array.from(table.querySelectorAll('tbody tr'));
  Array.from(clone.querySelectorAll('tbody tr')).forEach((tr,i)=>{
    const src = srcRows[i];
    const keep = rows.includes(src);
    if(!keep){ tr.remove(); return; }
    tr.children[0]?.remove();
    tr.lastElementChild?.remove();
  });

  const w = window.open('', 'printwin');
  w.document.write(`
    <html><head>
      <title>Impression – Utilisateurs</title>
      <style>
        body{font-family:Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;padding:24px;color:#0f172a}
        table{width:100%;border-collapse:collapse}
        thead th{font-size:12px;text-transform:uppercase;letter-spacing:.06em;color:#334155;text-align:left;padding:10px;border-bottom:1px solid #e2e8f0;background:#f1f5f9}
        tbody td{padding:10px;border-bottom:1px solid #eef2f7}
      </style>
    </head><body>${clone.outerHTML}</body></html>`);
  w.document.close(); w.focus(); w.print(); w.close();
});

/* ===== Remplir modal d'édition utilisateur ===== */
$$('.editUser').forEach(btn=>{
  btn.addEventListener('click', ()=>{
    const u = JSON.parse(btn.getAttribute('data-user')||'{}');
    $('#e_id').value  = u.id ?? '';
    $('#e_pre').value = u.prenom ?? '';
    $('#e_nom').value = u.nom ?? '';
    $('#e_mail').value= u.email ?? '';
    $('#e_tel').value = u.telephone ?? '';

    const F = {
      d: <?= (int)($etab['peu_inscrire_donneur'] ?? 0) ?>,
      r: <?= (int)($etab['peu_inscrire_receveur'] ?? 0) ?>,
      p: <?= (int)($etab['peu_prelever'] ?? 0) ?>,
      t: <?= (int)($etab['peu_transporter'] ?? 0) ?>,
      s: <?= (int)($etab['peu_suivi'] ?? 0) ?>,
    };
    <?php if (($etab['type'] ?? '') === 'LABORATOIRE'): ?>
      F.d=0;F.r=0;F.p=0;F.s=0;
    <?php endif; ?>

    const map = {
      d:['u_peu_inscrire_donneur','Donneur', (u.u_peu_inscrire_donneur|0)===1],
      r:['u_peu_inscrire_receveur','Receveur', (u.u_peu_inscrire_receveur|0)===1],
      p:['u_peu_prelever','Prélèvement', (u.u_peu_prelever|0)===1],
      t:['u_peu_transporter','Transport', (u.u_peu_transporter|0)===1],
      s:['u_peu_suivi','Suivi', (u.u_peu_suivi|0)===1],
    };

    const box = $('#e_priv'); box.innerHTML='';
    const isDir = (u.role||'').toUpperCase()==='DIRECTEUR';
    if(isDir){
      box.innerHTML = `<div class="text-sm text-slate-600">Aucun privilège configurable pour le rôle <b>Directeur</b>.</div>`;
    } else {
      Object.entries(map).forEach(([k,[name,label,checked]])=>{
        if(!F[k]) return;
        const id = 'chk_'+name;
        box.insertAdjacentHTML('beforeend', `
          <label class="flex items-center gap-2">
            <input type="checkbox" name="${name}" id="${id}" class="accent-emerald-500" ${checked?'checked':''}>
            ${label}
          </label>
        `);
      });
      if(!box.children.length){
        box.innerHTML = `<div class="text-sm text-slate-600">Aucun privilège disponible selon la configuration de l’établissement.</div>`;
      }
    }
    show('editModal');
  });
});

/* ===== Raccourcis clavier ===== */
document.addEventListener('keydown',(e)=>{
  const tag = (e.target.tagName||'').toLowerCase();
  if(['input','textarea','select'].includes(tag)) return;

  if(e.key === '/'){ e.preventDefault(); $('#searchUsers')?.focus(); }
  if(e.key.toLowerCase() === 'u'){
    e.preventDefault();
    document.getElementById('users')?.scrollIntoView({behavior:'smooth'});
    $$('.navlink').forEach(x=>x.classList.remove('active'));
    $('.nav-users')?.classList.add('active');
  }
  if(e.key.toLowerCase() === 'd'){
    e.preventDefault();
    const hasDirector = <?= $hasDirector ? 'true':'false' ?>;
    if(hasDirector){
      Swal.fire({icon:'info', title:'Directeur déjà présent', text:"Un seul Directeur est autorisé pour cet établissement.", confirmButtonColor:'#14b8a6'});
      return;
    }
    show('dirModal');
  }
  if(e.key.toLowerCase() === 'm'){ e.preventDefault(); show('medModal'); }

  // bonus ergonomique: A = Actifs, R = Archivés
  if(e.key.toLowerCase() === 'a'){ setActiveTab('active'); }
  if(e.key.toLowerCase() === 'r'){ setActiveTab('archived'); }
});

/* ===== Init ===== */
applyTabFilter();
applyFilter();
paginate(true);
</script>
</body>
</html>

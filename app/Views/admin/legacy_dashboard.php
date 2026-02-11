<?php
/** Variables attendues:
 * $users, $totalUsers, $activeUsers, $inactiveUsers,
 * $roles (ex: ['CNDT'=>X,'ADMIN_SECTORIEL'=>Y,'DIRECTEUR'=>Z,'MEDECIN_SUIVI'=>A,'MEDECIN_PRELEVEMENT'=>B,'MEDECIN_CONSENTEMENT'=>C,'MEDECIN_RECEVEUR'=>D,'MEDECIN_TRANSPORT'=>E]),
 * $pages, $page, $q,
 * $etabs (facultatif, liste des établissements pour un <select>),
 * $isCndt (bool), $isAdminSect (bool), $isDirecteur (bool),
 * $prenom_nom
 */

if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
$flash = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);

$isCndt       = isset($isCndt) ? (bool)$isCndt : false;
$isAdminSect  = isset($isAdminSect) ? (bool)$isAdminSect : false;
$isDirecteur  = isset($isDirecteur) ? (bool)$isDirecteur : false;

if (!function_exists('h')) {
  function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('initials')) {
  function initials(string $prenom='', string $nom=''): string {
    $a = mb_substr($prenom,0,1).mb_substr($nom,0,1);
    return $a !== '' ? mb_strtoupper($a) : 'U';
  }
}
if (!function_exists('rolePretty')) {
  function rolePretty(string $r): string {
    return [
      'CNDT'                  => 'CNDT',
      'ADMIN_SECTORIEL'       => 'Administrateur sectoriel',
      'DIRECTEUR'             => 'Directeur',
      'MEDECIN_SUIVI'         => 'Médecin (Suivi)',
      'MEDECIN_PRELEVEMENT'   => 'Médecin (Prélèvement)',
      'MEDECIN_CONSENTEMENT'  => 'Médecin (Consentement)',
      'MEDECIN_RECEVEUR'      => 'Médecin (Receveur)',
      'MEDECIN_TRANSPORT'     => 'Médecin (Transport)',
    ][$r] ?? $r;
  }
}

/* ====== Répartition par rôle (3 cartes) ======
   1) Centrale : CNDT
   2) Administration sectorielle : ADMIN_SECTORIEL + DIRECTEUR
   3) Médecins : MEDECIN_*
------------------------------------------------- */
$groups = [
  'centrale'    => ['CNDT'],
  'sectorielle' => ['ADMIN_SECTORIEL','DIRECTEUR'],
  'medecins'    => ['MEDECIN_SUIVI','MEDECIN_PRELEVEMENT','MEDECIN_CONSENTEMENT','MEDECIN_RECEVEUR','MEDECIN_TRANSPORT'],
];
$labels = [
  'centrale'    => 'CNDT (centrale)',
  'sectorielle' => 'Admin. sectorielle',
  'medecins'    => 'Médecins',
];
$icons = [
  'centrale'    => 'fa-shield-halved',
  'sectorielle' => 'fa-user-shield',
  'medecins'    => 'fa-stethoscope',
];

$roles = $roles ?? [];
$totalUsers    = (int)($totalUsers ?? 0);
$activeUsers   = (int)($activeUsers ?? 0);
$inactiveUsers = (int)($inactiveUsers ?? 0);

$counts = ['centrale'=>0,'sectorielle'=>0,'medecins'=>0];
foreach ($groups as $key => $enums) {
  foreach ($enums as $e) { $counts[$key] += (int)($roles[$e] ?? 0); }
}
$perc = [];
foreach ($counts as $k=>$v) { $perc[$k] = $totalUsers>0 ? (int)round($v*100/$totalUsers) : 0; }

// Etablissements (pour le sélecteur + clamp UI)
$etabs = is_array($etabs ?? null) ? $etabs : [];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>CNDT – Gestion des utilisateurs</title>

  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: { accent:'#14b8a6','accent-50':'#ecfdf5','accent-100':'#d1fae5' },
          boxShadow: {
            card:'0 10px 35px rgba(2,6,23,.10)',
            glow:'0 0 0 2px rgba(20,184,166,.18), 0 18px 52px rgba(13,148,136,.25)'
          }
        }
      }
    };
  </script>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    body{background:linear-gradient(135deg,rgba(20,184,166,.08),#fff);min-height:100vh;font-family:'Inter',sans-serif;color:#334155}
    .sidebar{position:fixed;inset:0 auto 0 0;width:16rem;padding:2rem 1.5rem;background:rgba(20,184,166,0.85);backdrop-filter:blur(12px);display:flex;flex-direction:column}
    .sidebar a{display:flex;align-items:center;gap:.75rem;padding:.75rem 1rem;border-radius:.75rem;color:#eef2ff;text-decoration:none;transition:.2s}
    .sidebar a:hover{background:rgba(255,255,255,.22)}
    .sidebar .logout{margin-top:auto;background:rgba(255,255,255,.22);justify-content:center}
    .content{margin-left:16rem;padding:2rem}
    .btn-primary,.btn-secondary{display:inline-flex;align-items:center;gap:.5rem;font-weight:600;cursor:pointer;transition:.2s}
    .btn-primary{background:linear-gradient(135deg,#0d9488,#14b8a6);color:#fff;padding:.7rem 1.2rem;border:none;border-radius:.8rem;box-shadow:0 6px 18px rgba(13,148,136,.25)}
    .btn-primary:hover{transform:translateY(-2px);box-shadow:0 12px 26px rgba(13,148,136,.28)}
    .btn-secondary{background:#fff;color:#0d9488;padding:.6rem 1.1rem;border:2px solid #14b8a6;border-radius:.8rem}
    .input{width:100%;padding:.75rem 1rem .75rem 2.5rem;border:1px solid #cbd5e1;border-radius:.8rem;background:rgba(255,255,255,.7)}
    .input:focus{outline:none;box-shadow:0 0 0 3px rgba(20,184,166,.25);border-color:#14b8a6}
    .stat-grid{display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:1rem}
    .card{background:#fff;border-radius:1.2rem;box-shadow:0 8px 22px rgba(2,6,23,.07);padding:1.25rem}
    .card.grad{color:#0b3b36;background:linear-gradient(135deg,#ecfeff,#e6fff7)}
    .indicator{height:.5rem;border-radius:999px;background:#e2e8f0;overflow:hidden}
    .indicator>span{display:block;height:100%;background:linear-gradient(90deg,#0d9488,#14b8a6)}
    .donut{width:110px;height:110px;border-radius:50%;display:grid;place-items:center;position:relative}
    .donut::after{content:'';position:absolute;width:74px;height:74px;border-radius:50%;background:#fff}
    .table-wrap{background:#fff;border-radius:1.25rem;box-shadow:0 8px 24px rgba(0,0,0,.08);overflow:hidden}
    .tbl{width:100%;border-collapse:separate;border-spacing:0}
    .tbl thead th{font-size:.75rem;text-transform:uppercase;letter-spacing:.04em;color:#475569;text-align:left;padding:.9rem 1rem;background:linear-gradient(90deg,rgba(20,184,166,.08),rgba(20,184,166,.02));border-bottom:1px solid #e2e8f0}
    .tbl tbody td{padding:.95rem 1rem;border-bottom:1px solid #eef2f7}
    .tbl tbody tr:hover{background:rgba(20,184,166,.06)}
    .avatar{width:2.25rem;height:2.25rem;border-radius:9999px;display:grid;place-items:center;font-weight:700;background:linear-gradient(135deg,#0d9488,#14b8a6);color:#fff}
    .badge{display:inline-flex;align-items:center;gap:.4rem;padding:.35rem .6rem;border-radius:999px;font-size:.75rem;font-weight:600;border:1px solid}
    .badge-role{background:#f8fafc;color:#334155;border-color:#e2e8f0}
    .badge-active{background:#ecfdf5;color:#065f46;border-color:#a7f3d0}
    .badge-inactive{background:#fef2f2;color:#7f1d1d;border-color:#fecaca}
    .pill{display:inline-flex;align-items:center;gap:.35rem;padding:.2rem .5rem;border-radius:999px;font-size:.7rem;font-weight:700;border:1px solid #e2e8f0;background:#f8fafc}
    .cell-actions button{padding:.5rem .65rem;border-radius:.6rem;border:1px solid #e2e8f0;background:#fff}
    .cell-actions button:hover{background:#f8fafc;box-shadow:0 2px 10px rgba(2,6,23,.08);transform:translateY(-1px)}
    .status-dot{width:.55rem;height:.55rem;border-radius:999px;display:inline-block}
  </style>
</head>
<body>

  <!-- SIDEBAR -->
  <nav class="sidebar">
    <?php
      $roleLabelSidebar = $isCndt ? 'CNDT' : ($isAdminSect ? 'Administrateur sectoriel' : ($isDirecteur ? 'Directeur' : 'Utilisateur'));
    ?>
    <?php if (!empty($prenom_nom)): ?>
    <div class="mb-8 px-4">
      <div class="w-full flex items-center gap-3 bg-gradient-to-r from-[#0d9488] to-[#14b8a6] text-white py-3 px-4 rounded-2xl shadow-lg">
        <i class="fa-solid fa-user-gear text-2xl"></i>
        <div class="text-left">
          <?php [$p,$n] = explode(' ', $prenom_nom, 2) + ['', '']; ?>
          <span class="block text-base font-semibold"><?= h($p) ?> <?= h($n) ?></span>
          <span class="block text-sm opacity-75"><?= h($roleLabelSidebar) ?></span>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <a href="/cndt" class="bg-white/20"><i class="fa-solid fa-users"></i> CNDT – Utilisateurs</a>
    <a href="/etablissement"><i class="fa-solid fa-building"></i> Établissements</a>
    <a href="/logout" class="btn-secondary logout"><i class="fa-solid fa-right-from-bracket"></i> Déconnexion</a>
  </nav>

  <!-- MAIN -->
  <section class="content">

    <!-- Flash -->
    <?php if ($flash): ?>
      <div class="mb-4 p-3 rounded-lg border border-emerald-300 bg-emerald-50 text-emerald-700">
        <i class="fa-solid fa-circle-check mr-2"></i><?= h($flash) ?>
      </div>
    <?php endif; ?>

    <!-- Header & Search -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-8">
      <h1 class="text-4xl text-accent font-extrabold tracking-tight">CNDT – Gestion Utilisateurs</h1>
      <form method="get" class="flex gap-2">
        <div class="relative">
          <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-accent"></i>
          <input type="text" name="q" value="<?= h($q ?? '') ?>" placeholder="Rechercher prénom, nom, email, téléphone…" class="input pl-10 w-72">
        </div>
        <button type="submit" class="btn-primary"><i class="fa-solid fa-filter"></i> OK</button>
        <?php if ($isCndt || $isAdminSect): ?>
        <button type="button" id="openAdd" class="btn-primary"><i class="fa-solid fa-user-plus"></i> Nouvel utilisateur</button>
        <?php endif; ?>
      </form>
    </div>

    <!-- ===== Cartes Statistiques ===== -->
    <div class="stat-grid mb-8">
      <div class="card grad col-span-12 md:col-span-3">
        <div class="flex items-start justify-between">
          <div>
            <p class="text-sm text-slate-600">Total utilisateurs</p>
            <p class="text-4xl md:text-5xl font-black"><?= (int)$totalUsers ?></p>
          </div>
          <span class="p-3 rounded-xl bg-white shadow-glow text-accent"><i class="fa-solid fa-database"></i></span>
        </div>
        <div class="mt-3 indicator"><span style="width:100%"></span></div>
      </div>

      <div class="card col-span-12 md:col-span-3">
        <div class="flex items-start justify-between">
          <div>
            <p class="text-sm text-slate-600">Comptes actifs</p>
            <p class="text-4xl font-black"><?= (int)$activeUsers ?></p>
          </div>
          <span class="p-3 rounded-xl bg-accent-50 border border-accent/20 text-emerald-700"><i class="fa-solid fa-user-check"></i></span>
        </div>
        <?php $rateAct = $totalUsers? (int)round($activeUsers*100/$totalUsers) : 0; ?>
        <div class="mt-3 indicator"><span style="width:<?= $rateAct ?>%"></span></div>
        <p class="text-xs mt-2 text-emerald-700"><?= $rateAct ?>% des comptes</p>
      </div>

      <div class="card col-span-12 md:col-span-3">
        <div class="flex items-start justify-between">
          <div>
            <p class="text-sm text-slate-600">Comptes inactifs</p>
            <p class="text-4xl font-black"><?= (int)$inactiveUsers ?></p>
          </div>
            <span class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600"><i class="fa-solid fa-user-xmark"></i></span>
        </div>
        <?php $rateInact = $totalUsers? (int)round($inactiveUsers*100/$totalUsers) : 0; ?>
        <div class="mt-3 indicator"><span style="width:<?= $rateInact ?>%;background:linear-gradient(90deg,#ef4444,#fb7185)"></span></div>
        <p class="text-xs mt-2 text-rose-600"><?= $rateInact ?>% des comptes</p>
      </div>

      <?php $activeRate = $rateAct; ?>
      <div class="card col-span-12 md:col-span-3 flex items-center gap-4">
        <div class="donut" style="background-image:conic-gradient(#14b8a6 <?= $activeRate ?>%, #e2e8f0 0)">
          <div class="absolute text-xl font-extrabold"><?= $activeRate ?>%</div>
        </div>
        <div>
          <p class="text-sm text-slate-600 mb-1">Taux d’activation</p>
          <p class="font-semibold text-slate-800"><?= (int)$activeUsers ?> actifs / <?= (int)$totalUsers ?> utilisateurs</p>
        </div>
      </div>

      <!-- Répartition par rôle (3 cartes) -->
      <div class="card col-span-12">
        <p class="text-sm text-slate-600 mb-3"><i class="fa-solid fa-chart-simple me-1"></i> Répartition par rôle</p>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
          <?php foreach (['centrale','sectorielle','medecins'] as $g): ?>
            <div class="p-3 rounded-xl border border-slate-200">
              <div class="flex items-center justify-between mb-2">
                <div class="flex items-center gap-2">
                  <span class="inline-grid place-items-center w-8 h-8 rounded-lg bg-accent-50 text-accent"><i class="fa-solid <?= $icons[$g] ?>"></i></span>
                  <span class="font-semibold"><?= $labels[$g] ?></span>
                </div>
                <span class="text-slate-600 font-bold"><?= (int)$counts[$g] ?></span>
              </div>
              <div class="indicator"><span style="width:<?= (int)$perc[$g] ?>%"></span></div>
              <p class="text-xs mt-1 text-slate-500"><?= (int)$perc[$g] ?>%</p>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- ===== Listing Utilisateurs ===== -->
    <div class="table-wrap">
      <div class="overflow-x-auto">
        <table class="tbl">
          <thead>
            <tr>
              <th class="min-w-[240px]"><i class="fa-solid fa-user me-1"></i> Utilisateur</th>
              <th class="min-w-[140px]"><i class="fa-solid fa-phone me-1"></i> Téléphone</th>
              <th class="min-w-[220px]"><i class="fa-solid fa-envelope me-1"></i> Email</th>
              <th class="min-w-[200px]"><i class="fa-solid fa-building me-1"></i> Établissement</th>
              <th class="min-w-[200px]"><i class="fa-solid fa-user-tag me-1"></i> Rôle</th>
              <th class="min-w-[200px]"><i class="fa-solid fa-key me-1"></i> Privilèges</th>
              <th class="min-w-[140px]"><i class="fa-solid fa-power-off me-1"></i> Statut</th>
              <th class="text-right min-w-[240px]"><i class="fa-solid fa-wrench me-1"></i> Actions</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($users as $u):
            $fullName  = trim(($u['prenom'] ?? '').' '.($u['nom'] ?? ''));
            $initialsV = initials((string)($u['prenom'] ?? ''), (string)($u['nom'] ?? ''));
            $phone     = $u['telephone'] ?? ($u['phone'] ?? '');
            $email     = $u['email'] ?? '';
            $roleEnum  = (string)($u['role'] ?? '');
            $isActive  = (int)($u['actif'] ?? 0) === 1;
            $roleNice  = rolePretty($roleEnum);
            $etabName  = (string)($u['etablissement'] ?? '');
            $flags = [
              'd' => (int)($u['u_peu_inscrire_donneur']  ?? 0),
              'r' => (int)($u['u_peu_inscrire_receveur'] ?? 0),
              'p' => (int)($u['u_peu_prelever']          ?? 0),
              't' => (int)($u['u_peu_transporter']       ?? 0),
              's' => (int)($u['u_peu_suivi']             ?? 0),
            ];
          ?>
            <tr>
              <td>
                <div class="flex items-center gap-3">
                  <div class="avatar"><?= h($initialsV) ?></div>
                  <div class="min-w-0">
                    <div class="font-semibold text-slate-800 truncate"><?= h($fullName ?: '—') ?></div>
                    <div class="text-xs text-slate-500 truncate">#<?= (int)($u['id'] ?? 0) ?></div>
                  </div>
                </div>
              </td>
              <td class="text-slate-700"><i class="fa-solid fa-mobile-screen-button me-1 text-slate-400"></i><?= h((string)$phone) ?></td>
              <td class="text-slate-700">
                <?php if ($email): ?>
                  <i class="fa-solid fa-at me-1 text-slate-400"></i>
                  <a href="mailto:<?= h($email) ?>" class="underline decoration-accent/30 hover:text-accent"><?= h($email) ?></a>
                <?php else: ?><span class="text-slate-400 italic">—</span><?php endif; ?>
              </td>
              <td class="text-slate-700"><?= $etabName ? '<i class="fa-solid fa-building me-1 text-slate-400"></i>'.h($etabName) : '<span class="text-slate-400 italic">—</span>' ?></td>
              <td><span class="badge badge-role"><i class="fa-solid fa-user-tag"></i> <?= h($roleNice) ?></span></td>
              <td class="text-slate-700">
                <div class="flex flex-wrap gap-1">
                  <?php if ($flags['d']) : ?><span class="pill"><i class="fa-solid fa-user-plus"></i> donneur</span><?php endif; ?>
                  <?php if ($flags['r']) : ?><span class="pill"><i class="fa-solid fa-user-injured"></i> receveur</span><?php endif; ?>
                  <?php if ($flags['p']) : ?><span class="pill"><i class="fa-solid fa-vial"></i> prélèvement</span><?php endif; ?>
                  <?php if ($flags['t']) : ?><span class="pill"><i class="fa-solid fa-truck-medical"></i> transport</span><?php endif; ?>
                  <?php if ($flags['s']) : ?><span class="pill"><i class="fa-solid fa-heart-pulse"></i> suivi</span><?php endif; ?>
                  <?php if (!$flags['d'] && !$flags['r'] && !$flags['p'] && !$flags['t'] && !$flags['s']) : ?>
                    <span class="text-slate-400 italic">—</span>
                  <?php endif; ?>
                </div>
              </td>
              <td>
                <?php if ($isActive): ?>
                  <span class="badge badge-active"><span class="status-dot" style="background:#10b981"></span> Actif</span>
                <?php else: ?>
                  <span class="badge badge-inactive"><span class="status-dot" style="background:#ef4444"></span> Inactif</span>
                <?php endif; ?>
              </td>
              <td class="text-right cell-actions">
                <div class="inline-flex gap-2">
                  <button data-user='<?= h(json_encode($u)) ?>' class="viewBtn text-blue-600" title="Visualiser"><i class="fa-solid fa-eye"></i></button>

                  <?php if ($isCndt || $isAdminSect): ?>
                    <button data-user='<?= h(json_encode($u)) ?>' class="editBtn text-yellow-600" title="Éditer"><i class="fa-solid fa-pen-to-square"></i></button>

                    <?php
                      // le bouton toggle enverra vers /cndt/... si la cible est ADMIN_SECTORIEL, sinon /admin-secteur/...
                      $toggleTitle = $isActive ? 'Désactiver' : 'Activer';
                    ?>
                    <button
                      data-id="<?= (int)$u['id'] ?>"
                      data-active="<?= $isActive?1:0 ?>"
                      data-role="<?= h($roleEnum) ?>"
                      class="toggleActiveBtn <?= $isActive ? 'text-emerald-600' : 'text-gray-500' ?>"
                      title="<?= $toggleTitle ?> le compte"><i class="fa-solid fa-power-off"></i>
                    </button>
                  <?php endif; ?>

                  <?php if ($isCndt || $isAdminSect): ?>
                    <?php if ($isCndt && $roleEnum === 'ADMIN_SECTORIEL'): ?>
                      <button data-id="<?= (int)$u['id'] ?>" data-role="<?= h($roleEnum) ?>" class="deleteBtn text-red-600" title="Supprimer"><i class="fa-solid fa-trash"></i></button>
                    <?php elseif ($isAdminSect && $roleEnum !== 'ADMIN_SECTORIEL'): ?>
                      <button data-id="<?= (int)$u['id'] ?>" data-role="<?= h($roleEnum) ?>" class="deleteBtn text-red-600" title="Supprimer"><i class="fa-solid fa-trash"></i></button>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Pagination -->
    <?php if (($pages ?? 1) > 1): ?>
      <div class="flex justify-center gap-2 mt-6">
        <?php for ($i=1;$i<=$pages;$i++): ?>
          <a href="?p=<?= $i ?>&q=<?= urlencode($q ?? '') ?>"
             class="px-4 py-2 rounded-lg <?= $i===$page ? 'bg-accent text-white' : 'bg-white/50 text-accent' ?> hover:bg-accent hover:text-white transition">
            <?= $i ?>
          </a>
        <?php endfor; ?>
      </div>
    <?php endif; ?>

  </section>

  <?php if ($isCndt || $isAdminSect): ?>
  <!-- MODAL AJOUT / ÉDITION UTILISATEUR (avec privilèges u_peu_* clampés par l’établissement)
       CNDT crée des ADMIN_SECTORIEL (route /cndt/admin-secteur/create)
       Admin sectoriel crée DIRECTEUR ou MEDECIN_* (routes /admin-secteur/directeur/create ou /admin-secteur/medecin/create) -->
  <div id="modal" class="hidden fixed inset-0 bg-black/50 z-50 grid place-items-center p-4">
    <div class="relative bg-white/90 border-2 border-accent rounded-2xl p-6 w-full max-w-lg shadow-glow">
      <button id="closeModal" class="absolute top-3 right-3 text-gray-700 hover:text-gray-900"><i class="fa-solid fa-circle-xmark fa-lg"></i></button>
      <h2 id="modalTitle" class="text-xl mb-4 flex items-center gap-2 text-accent"><i class="fa-solid fa-user-plus"></i> Ajouter un utilisateur</h2>

      <form id="userForm" method="post" action="#" class="space-y-3">
        <input type="hidden" name="id" id="userId">

        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="relative">
            <i class="fa-solid fa-user absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
            <input type="text" name="prenom" id="userPrenom" placeholder="Prénom" required class="input">
          </div>
          <div class="relative">
            <i class="fa-solid fa-user absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
            <input type="text" name="nom" id="userNom" placeholder="Nom" required class="input">
          </div>
          <div class="relative">
            <i class="fa-solid fa-phone absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
            <input type="tel" name="telephone" id="userPhone" placeholder="Téléphone" class="input">
          </div>
          <div class="relative">
            <i class="fa-solid fa-envelope absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
            <input type="email" name="email" id="userEmail" placeholder="Email" class="input">
          </div>
        </div>

        <div class="relative">
          <i class="fa-solid fa-layer-group absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
          <select name="role" id="userRole" required class="input">
            <option value="">-- Rôle --</option>
            <?php if ($isCndt): ?>
              <option value="ADMIN_SECTORIEL">Administrateur sectoriel</option>
            <?php endif; ?>
            <?php if ($isAdminSect): ?>
              <option value="DIRECTEUR">Directeur</option>
              <option value="MEDECIN_SUIVI">Médecin (Suivi)</option>
              <option value="MEDECIN_PRELEVEMENT">Médecin (Prélèvement)</option>
              <option value="MEDECIN_CONSENTEMENT">Médecin (Consentement)</option>
              <option value="MEDECIN_RECEVEUR">Médecin (Receveur)</option>
              <option value="MEDECIN_TRANSPORT">Médecin (Transport)</option>
            <?php endif; ?>
          </select>
          <p class="text-[12px] text-slate-500 mt-1">Le choix du rôle détermine la route de traitement (CNDT vs Admin sectoriel).</p>
        </div>

        <div class="relative">
          <i class="fa-solid fa-building absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
          <select name="etablissement_id" id="userEtab" class="input" <?= ($isCndt || $isAdminSect) ? '' : 'disabled' ?>>
            <option value="">— Établissement —</option>
            <?php foreach ($etabs as $e): ?>
              <option
                value="<?= (int)$e['id'] ?>"
                data-type="<?= h((string)($e['type'] ?? '')) ?>"
                data-peu_d="<?= (int)($e['peu_inscrire_donneur'] ?? 0) ?>"
                data-peu_r="<?= (int)($e['peu_inscrire_receveur'] ?? 0) ?>"
                data-peu_p="<?= (int)($e['peu_prelever'] ?? 0) ?>"
                data-peu_t="<?= (int)($e['peu_transporter'] ?? 0) ?>"
                data-peu_s="<?= (int)($e['peu_suivi'] ?? 0) ?>"
              ><?= h((string)$e['nom']) ?> (<?= h((string)($e['type'] ?? '')) ?>)</option>
            <?php endforeach; ?>
          </select>
          <p class="text-[12px] text-slate-500 mt-1">Les cases privilèges seront limitées par les droits de l’établissement choisi.</p>
        </div>

        <!-- Privilèges utilisateur u_peu_* (pour Directeur/Médecins créés par Admin sectoriel) -->
        <fieldset id="flagsBox" class="border border-slate-200 rounded-xl p-3 hidden">
          <legend class="px-2 text-sm font-semibold text-slate-700"><i class="fa-solid fa-key me-1"></i> Privilèges utilisateur</legend>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-2 pt-1">
            <label class="flex items-center gap-2 cursor-pointer">
              <input type="checkbox" name="u_peu_inscrire_donneur" value="1" id="flag_d" class="accent-accent">
              <span>Inscrire donneur</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
              <input type="checkbox" name="u_peu_inscrire_receveur" value="1" id="flag_r" class="accent-accent">
              <span>Inscrire receveur</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
              <input type="checkbox" name="u_peu_prelever" value="1" id="flag_p" class="accent-accent">
              <span>Prélèvement</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
              <input type="checkbox" name="u_peu_transporter" value="1" id="flag_t" class="accent-accent">
              <span>Transport</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer md:col-span-2">
              <input type="checkbox" name="u_peu_suivi" value="1" id="flag_s" class="accent-accent">
              <span>Suivi</span>
            </label>
          </div>
          <p class="text-[12px] text-slate-500 mt-1">Règle : privilèges effectifs = établissement ∩ cases cochées.</p>
        </fieldset>

        <div class="flex items-center gap-3 pt-2">
          <label class="flex items-center gap-2 cursor-pointer">
            <input type="checkbox" name="actif" value="1" class="accent-accent" checked>
            <span>Activer le compte</span>
          </label>
        </div>

        <div class="relative">
          <i class="fa-solid fa-key absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
          <input type="text" name="password" id="userPass" placeholder="Mot de passe initial (optionnel)" class="input">
        </div>

        <div class="flex justify-end gap-3 mt-4">
          <button type="button" id="cancelBtn" class="btn-secondary">Annuler</button>
          <button type="submit" class="btn-primary">Enregistrer</button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <!-- MODAL VIEW UTILISATEUR -->
  <div id="viewModal" class="hidden fixed inset-0 bg-black/50 z-50 grid place-items-center p-4">
    <div class="relative bg-white/90 border-2 border-accent rounded-2xl p-6 w-full max-w-md shadow-glow">
      <button id="closeView" class="absolute top-3 right-3 text-gray-700 hover:text-gray-900"><i class="fa-solid fa-circle-xmark fa-lg"></i></button>
      <h2 class="text-2xl mb-4 flex items-center gap-2 text-accent"><i class="fa-solid fa-eye"></i> Détails de l’utilisateur</h2>
      <div class="space-y-2">
        <p><strong>Prénom :</strong> <span id="viewPrenom"></span></p>
        <p><strong>Nom :</strong> <span id="viewNom"></span></p>
        <p><strong>Téléphone :</strong> <span id="viewPhone"></span></p>
        <p><strong>Email :</strong> <span id="viewEmail"></span></p>
        <p><strong>Rôle :</strong> <span id="viewRole"></span></p>
        <p><strong>Statut :</strong> <span id="viewStatus"></span></p>
        <p id="viewEtabWrapper" class="hidden"><strong>Établissement :</strong> <span id="viewEtab"></span></p>
        <div id="viewPrivs" class="hidden">
          <p class="mt-2"><strong>Privilèges :</strong></p>
          <div class="flex flex-wrap gap-1 mt-1" id="viewPrivsList"></div>
        </div>
      </div>
      <button id="viewOk" class="btn-primary mt-4">OK</button>
    </div>
  </div>

  <!-- Form POST helper -->
  <form id="postHelper" method="post" class="hidden"></form>

  <script>
  <?php if ($flash): ?>
    Swal.fire({ icon:'success', title:'Succès', text:<?= json_encode($flash) ?>, confirmButtonColor:'#14b8a6' });
  <?php endif; ?>

  // Helpers
  const $ = (s,root=document)=>root.querySelector(s);
  const $$ = (s,root=document)=>Array.from(root.querySelectorAll(s));

  // View modal
  const viewModal  = $('#viewModal');
  const closeView  = $('#closeView');
  const viewOk     = $('#viewOk');
  const vb = {
    prenom: $('#viewPrenom'),
    nom: $('#viewNom'),
    phone: $('#viewPhone'),
    email: $('#viewEmail'),
    role: $('#viewRole'),
    status: $('#viewStatus'),
    etabWrap: $('#viewEtabWrapper'),
    etab: $('#viewEtab'),
    privs: $('#viewPrivs'),
    privsList: $('#viewPrivsList')
  };

  $$('.viewBtn').forEach(b=>{
    b.addEventListener('click',()=>{
      const u = JSON.parse(b.getAttribute('data-user'));
      vb.prenom.textContent = u.prenom||'–';
      vb.nom.textContent    = u.nom||'–';
      vb.phone.textContent  = u.telephone||u.phone||'–';
      vb.email.textContent  = u.email||'–';
      vb.role.textContent   = (<?= json_encode([
        'CNDT'=>'CNDT','ADMIN_SECTORIEL'=>'Administrateur sectoriel','DIRECTEUR'=>'Directeur',
        'MEDECIN_SUIVI'=>'Médecin (Suivi)','MEDECIN_PRELEVEMENT'=>'Médecin (Prélèvement)',
        'MEDECIN_CONSENTEMENT'=>'Médecin (Consentement)','MEDECIN_RECEVEUR'=>'Médecin (Receveur)','MEDECIN_TRANSPORT'=>'Médecin (Transport)'
      ]) ?>)[u.role||''] || (u.role||'—');
      vb.status.textContent = (Number(u.actif)===1)?'Actif':'Inactif';
      if(u.etablissement){ vb.etab.textContent = u.etablissement; vb.etabWrap.classList.remove('hidden'); } else vb.etabWrap.classList.add('hidden');

      const privTags = [];
      if (Number(u.u_peu_inscrire_donneur||0)===1)  privTags.push('donneur');
      if (Number(u.u_peu_inscrire_receveur||0)===1) privTags.push('receveur');
      if (Number(u.u_peu_prelever||0)===1)          privTags.push('prélèvement');
      if (Number(u.u_peu_transporter||0)===1)       privTags.push('transport');
      if (Number(u.u_peu_suivi||0)===1)             privTags.push('suivi');

      vb.privsList.innerHTML = '';
      if (privTags.length) {
        vb.privs.classList.remove('hidden');
        privTags.forEach(t=>{
          const span = document.createElement('span');
          span.className='pill';
          span.textContent=t;
          vb.privsList.appendChild(span);
        });
      } else {
        vb.privs.classList.add('hidden');
      }

      viewModal.classList.remove('hidden');
    });
  });
  [closeView, viewOk].forEach(el=>el&&el.addEventListener('click',()=>viewModal.classList.add('hidden')));

  // Edit/Add modal
  const modal      = document.getElementById('modal');
  const openAdd    = document.getElementById('openAdd');
  const closeModal = document.getElementById('closeModal');
  const cancelBtn  = document.getElementById('cancelBtn');
  const form       = document.getElementById('userForm');
  const titleEl    = document.getElementById('modalTitle');
  const inputs = {
    id:    document.getElementById('userId'),
    prenom:document.getElementById('userPrenom'),
    nom:   document.getElementById('userNom'),
    phone: document.getElementById('userPhone'),
    email: document.getElementById('userEmail'),
    role:  document.getElementById('userRole'),
    etab:  document.getElementById('userEtab'),
    pass:  document.getElementById('userPass'),
  };
  const flagsBox = document.getElementById('flagsBox');
  const flags = {
    d: document.getElementById('flag_d'),
    r: document.getElementById('flag_r'),
    p: document.getElementById('flag_p'),
    t: document.getElementById('flag_t'),
    s: document.getElementById('flag_s'),
  };

  const isCndt = <?= $isCndt ? 'true':'false' ?>;
  const isAdminSect = <?= $isAdminSect ? 'true':'false' ?>;

  function roleNeedsEtab(role){
    return ['ADMIN_SECTORIEL','DIRECTEUR','MEDECIN_SUIVI','MEDECIN_PRELEVEMENT','MEDECIN_CONSENTEMENT','MEDECIN_RECEVEUR','MEDECIN_TRANSPORT'].includes(role||'');
  }
  function roleIsMedecin(role){
    return (role||'').startsWith('MEDECIN_');
  }
  function applyClampFromSelectedEtab(){
    const opt = inputs.etab?.options?.[inputs.etab.selectedIndex];
    if(!opt){ disableFlags(true); return; }
    const cap = {
      d: Number(opt.dataset.peu_d||0)===1,
      r: Number(opt.dataset.peu_r||0)===1,
      p: Number(opt.dataset.peu_p||0)===1,
      t: Number(opt.dataset.peu_t||0)===1,
      s: Number(opt.dataset.peu_s||0)===1,
    };
    flags.d.disabled = !cap.d; if(!cap.d) flags.d.checked=false;
    flags.r.disabled = !cap.r; if(!cap.r) flags.r.checked=false;
    flags.p.disabled = !cap.p; if(!cap.p) flags.p.checked=false;
    flags.t.disabled = !cap.t; if(!cap.t) flags.t.checked=false;
    flags.s.disabled = !cap.s; if(!cap.s) flags.s.checked=false;
  }
  function disableFlags(val){
    Object.values(flags).forEach(cb=>{ cb.disabled = !!val; if(val) cb.checked=false; });
  }

  // Détermine dynamiquement la route d'action selon le rôle choisi et le profil connecté
  function setFormActionByRole(role){
    // CNDT crée des ADMIN_SECTORIEL
    if (isCndt && role === 'ADMIN_SECTORIEL') {
      form.action = '/cndt/admin-secteur/create';
      return;
    }
    // Admin sect. crée Directeur + Médecins
    if (isAdminSect && role === 'DIRECTEUR') {
      form.action = '/admin-secteur/directeur/create';
      return;
    }
    if (isAdminSect && roleIsMedecin(role)) {
      form.action = '/admin-secteur/medecin/create';
      return;
    }
    // fallback (sécurité UX)
    form.action = '#';
  }

  function syncFlagsVisibility(){
    const r = inputs.role.value;
    const need = roleNeedsEtab(r);
    flagsBox.classList.toggle('hidden', !(isAdminSect && (r==='DIRECTEUR' || roleIsMedecin(r))));
    if (inputs.etab) inputs.etab.required = (isCndt && r==='ADMIN_SECTORIEL') || (isAdminSect && need);
    if(need){ applyClampFromSelectedEtab(); } else { disableFlags(true); }
    setFormActionByRole(r);
  }

  function showModal(mode,data={}){
    if(mode==='add'){
      titleEl.innerHTML='<i class="fa-solid fa-user-plus"></i> Ajouter un utilisateur';
      form.reset(); inputs.id.value='';
      setFormActionByRole(inputs.role.value||'');
    } else {
      titleEl.innerHTML='<i class="fa-solid fa-user-pen"></i> Éditer un utilisateur';
      // Pour l’édition on passe par /admin-secteur/user/update (admin sect) — CNDT n’édite pas les admins sect (tâches distinctes)
      form.action = isAdminSect ? '/admin-secteur/user/update' : '#';
      inputs.id.value     = data.id ?? '';
      inputs.prenom.value = data.prenom ?? '';
      inputs.nom.value    = data.nom ?? '';
      inputs.phone.value  = data.telephone ?? data.phone ?? '';
      inputs.email.value  = data.email ?? '';
      inputs.role.value   = data.role ?? '';
      inputs.etab.value   = data.etablissement_id ?? '';
      inputs.pass.value   = '';
      flags.d.checked = Number(data.u_peu_inscrire_donneur||0)===1;
      flags.r.checked = Number(data.u_peu_inscrire_receveur||0)===1;
      flags.p.checked = Number(data.u_peu_prelever||0)===1;
      flags.t.checked = Number(data.u_peu_transporter||0)===1;
      flags.s.checked = Number(data.u_peu_suivi||0)===1;
    }
    syncFlagsVisibility();
    modal.classList.remove('hidden');
  }
  function hideModal(){ modal.classList.add('hidden'); }

  <?php if ($isCndt || $isAdminSect): ?>
  openAdd?.addEventListener('click',()=>showModal('add'));
  closeModal?.addEventListener('click',hideModal);
  cancelBtn?.addEventListener('click',hideModal);
  inputs.role?.addEventListener('change', syncFlagsVisibility);
  inputs.etab?.addEventListener('change', applyClampFromSelectedEtab);

  // Edit
  $$('.editBtn').forEach(b=>{
    b.addEventListener('click',()=>showModal('edit', JSON.parse(b.getAttribute('data-user'))));
  });

  // Toggle actif — route selon le rôle cible
  $$('.toggleActiveBtn').forEach(btn=>{
    btn.addEventListener('click',()=>{
      const id=btn.getAttribute('data-id');
      const active=btn.getAttribute('data-active')==='1';
      const targetRole=btn.getAttribute('data-role')||'';
      const next=active?0:1;

      let action='#';
      if (targetRole === 'ADMIN_SECTORIEL') {
        action = '/cndt/admin-secteur/toggle';
      } else {
        action = '/admin-secteur/user/toggle';
      }

      Swal.fire({
        title: active?'Désactiver ce compte ?':'Activer ce compte ?',
        icon:'question', iconColor:'#14b8a6', showCancelButton:true,
        confirmButtonText:'Oui', cancelButtonText:'Non', confirmButtonColor:'#14b8a6'
      }).then(r=>{
        if(!r.isConfirmed) return;
        const f=document.getElementById('postHelper');
        f.action=action;
        f.innerHTML='';
        const i1=document.createElement('input'); i1.type='hidden'; i1.name='id'; i1.value=id; f.appendChild(i1);
        const i2=document.createElement('input'); i2.type='hidden'; i2.name='actif'; i2.value=String(next); f.appendChild(i2);
        f.submit();
      });
    });
  });

  // Delete — route selon le rôle cible
  $$('.deleteBtn').forEach(b=>{
    b.addEventListener('click',()=>{
      const id=b.getAttribute('data-id');
      const targetRole=b.getAttribute('data-role')||'';
      let action='#';
      if (targetRole === 'ADMIN_SECTORIEL') {
        action='/cndt/admin-secteur/delete';
      } else {
        action='/admin-secteur/user/delete';
      }
      Swal.fire({
        title:'Supprimer cet utilisateur ?',
        icon:'warning', iconColor:'#14b8a6',
        showCancelButton:true, confirmButtonText:'Oui', cancelButtonText:'Non', confirmButtonColor:'#14b8a6'
      }).then(r=>{
        if(r.isConfirmed){
          const f=document.getElementById('postHelper');
          f.action=action;
          f.innerHTML='';
          const i=document.createElement('input'); i.type='hidden'; i.name='id'; i.value=id; f.appendChild(i);
          f.submit();
        }
      });
    });
  });
  <?php endif; ?>

  </script>
</body>
</html>
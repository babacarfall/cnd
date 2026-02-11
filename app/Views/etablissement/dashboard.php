<?php
/** @var string $role */
/** @var int    $etabId */
/** @var string $prenom_nom */
/** @var array  $kpi */
/** @var array  $queues */
/** @var array  $history */
/** @var string $q */
/** @var int    $page */
/** @var int    $perPage */
/** @var array  $searchResults */
/** @var array  $etabs (optionnel, pour le CRUD établissements) */

if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
$flash = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);

if (!function_exists('h')) {
  function h(?string $s): string { return htmlspecialchars((string)$s ?? '', ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('initials')) {
  function initials(string $full=''): string {
    $parts = preg_split('/\s+/', trim($full));
    $a = ($parts[0] ?? 'U');
    $b = ($parts[1] ?? '');
    return mb_strtoupper(mb_substr($a,0,1).mb_substr($b,0,1));
  }
}

$etabs = $etabs ?? [];
$canManageEtab = in_array(($role ?? ''), ['ADMIN','CNDT'], true);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Établissement – Dashboard</title>

  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: { accent:'#14b8a6','accent-50':'#ecfdf5','accent-100':'#d1fae5' },
          boxShadow: {
            card:'0 10px 35px rgba(2,6,23,.10)',
            glow:'0 0 0 2px rgba(20,184,166,.18), 0 18px 52px rgba(13,148,136,.25)'
          },
          keyframes: {
            rise:{'0%':{opacity:0,transform:'translateY(16px) scale(.98)'},'100%':{opacity:1,transform:'translateY(0) scale(1)'}},
            pulseSoft:{'0%,100%':{opacity:.9},'50%':{opacity:1}}
          },
          animation: { rise:'rise .6s ease-out both', pulseSoft:'pulseSoft 3s ease-in-out infinite' }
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
    .grid-12{display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:1rem}
    .card{background:#fff;border-radius:1.2rem;box-shadow:var(--shadow,0 8px 22px rgba(2,6,23,.07));padding:1.25rem}
    .card.grad{color:#0b3b36;background:linear-gradient(135deg,#ecfeff,#e6fff7)}
    .indicator{height:.5rem;border-radius:999px;background:#e2e8f0;overflow:hidden}
    .indicator>span{display:block;height:100%;background:linear-gradient(90deg,#0d9488,#14b8a6)}
    .donut{width:110px;height:110px;border-radius:50%;display:grid;place-items:center;position:relative}
    .donut::after{content:'';position:absolute;width:74px;height:74px;border-radius:50%;background:#fff}
    .tbl{width:100%;border-collapse:separate;border-spacing:0}
    .tbl thead th{font-size:.75rem;text-transform:uppercase;letter-spacing:.04em;color:#475569;text-align:left;padding:.9rem 1rem;background:linear-gradient(90deg,rgba(20,184,166,.08),rgba(20,184,166,.02));border-bottom:1px solid #e2e8f0}
    .tbl tbody td{padding:.95rem 1rem;border-bottom:1px solid #eef2f7}
    .tbl tbody tr:hover{background:rgba(20,184,166,.06)}
    .pill{display:inline-flex;align-items:center;gap:.4rem;padding:.25rem .55rem;border-radius:999px;font-size:.72rem;font-weight:700}
    .pill-ok{background:#dcfce7;color:#065f46;border:1px solid #a7f3d0}
    .pill-warn{background:#fef3c7;color:#92400e;border:1px solid #fde68a}
    .pill-id{background:#eef2f7;color:#334155;border:1px solid #e2e8f0}
  </style>
</head>
<body>

<!-- SIDEBAR -->
<nav class="sidebar">
  <?php $roleLabel = ['ADMIN'=>'Administrateur','CNDT'=>'CNDT','DIRECTEUR'=>'Directeur','MEDECIN'=>'Médecin'][$role] ?? 'Utilisateur'; ?>
  <?php if (!empty($prenom_nom)): ?>
  <div class="mb-8 px-4">
    <div class="w-full flex items-center gap-3 bg-gradient-to-r from-[#0d9488] to-[#14b8a6] text-white py-3 px-4 rounded-2xl shadow-lg">
      <i class="fa-solid fa-hospital-user text-2xl"></i>
      <div class="text-left">
        <?php [$p,$n] = explode(' ', $prenom_nom, 2) + ['', '']; ?>
        <span class="block text-base font-semibold"><?= h($p) ?> <?= h($n) ?></span>
        <span class="block text-sm opacity-75"><?= h($roleLabel) ?></span>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <a href="/etablissement" class="bg-white/20"><i class="fa-solid fa-gauge-high"></i> Tableau de bord</a>
  <a href="/admin"><i class="fa-solid fa-users"></i> Admin</a>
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

  <!-- Header -->
  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-8">
    <h1 class="text-4xl text-accent font-extrabold tracking-tight flex items-center gap-3">
      Établissement – Dashboard
    </h1>
    <form method="get" class="flex gap-2">
      <div class="relative">
        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-accent"></i>
        <input type="text" name="q" value="<?= h($q) ?>" placeholder="Rechercher donneur/receveur…" class="input pl-10 w-72">
      </div>
      <button type="submit" class="btn-primary"><i class="fa-solid fa-filter"></i> OK</button>
      <a href="/etablissement/consentement/nouveau" class="btn-secondary"><i class="fa-solid fa-file-signature"></i> Consentement</a>
      <a href="/etablissement/receveur/nouveau" class="btn-secondary"><i class="fa-solid fa-user-plus"></i> Receveur</a>
      <a href="/etablissement/prelevement/nouveau" class="btn-secondary"><i class="fa-solid fa-vial"></i> Prélèvement</a>
      <a href="/etablissement/suivi/nouveau" class="btn-secondary"><i class="fa-solid fa-heart-pulse"></i> Suivi</a>
    </form>
  </div>

  <!-- KPIs -->
  <div class="grid-12 mb-8">
    <div class="card grad col-span-12 md:col-span-3">
      <div class="flex items-start justify-between">
        <div>
          <p class="text-sm text-slate-600">Consentements</p>
          <p class="text-4xl md:text-5xl font-black"><?= (int)$kpi['consent_total'] ?></p>
        </div>
        <span class="p-3 rounded-xl bg-white shadow-glow text-accent"><i class="fa-solid fa-file-pen"></i></span>
      </div>
      <div class="mt-3 text-sm text-slate-700">
        <span class="pill pill-ok"><i class="fa-solid fa-signature"></i> Signés: <?= (int)$kpi['consent_signes'] ?></span>
        <span class="pill pill-id ml-1"><i class="fa-solid fa-paper-plane"></i> Envoyés CNDT: <?= (int)$kpi['consent_envoyes'] ?></span>
        <span class="pill pill-id ml-1"><i class="fa-solid fa-database"></i> Intégrés: <?= (int)$kpi['consent_integres'] ?></span>
      </div>
    </div>

    <div class="card col-span-12 md:col-span-3">
      <div class="flex items-start justify-between">
        <div>
          <p class="text-sm text-slate-600">Receveurs</p>
          <p class="text-4xl font-black"><?= (int)$kpi['receveurs_total'] ?></p>
        </div>
        <span class="p-3 rounded-xl bg-accent-50 border border-accent/20 text-emerald-700"><i class="fa-solid fa-user-injured"></i></span>
      </div>
      <div class="mt-3 indicator"><span style="width:<?= ($kpi['receveurs_total']>0)? (int)round($kpi['receveurs_actifs']*100/max(1,$kpi['receveurs_total'])) : 0 ?>%"></span></div>
      <p class="text-xs mt-2 text-emerald-700"><?= $kpi['receveurs_total']? round($kpi['receveurs_actifs']*100/$kpi['receveurs_total']) : 0 ?>% actifs</p>
    </div>

    <div class="card col-span-12 md:col-span-3">
      <div class="flex items-start justify-between">
        <div>
          <p class="text-sm text-slate-600">Prélèvements</p>
          <p class="text-4xl font-black"><?= (int)$kpi['prelevements_total'] ?></p>
        </div>
        <span class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600"><i class="fa-solid fa-vial"></i></span>
      </div>
      <div class="mt-3 text-sm text-slate-700">
        <span class="pill pill-warn"><i class="fa-solid fa-truck-medical"></i> Transports en transit: <?= (int)$kpi['transports_transit'] ?></span>
      </div>
    </div>

    <div class="card col-span-12 md:col-span-3">
      <div class="flex items-start justify-between">
        <div>
          <p class="text-sm text-slate-600">Banque / Attributions</p>
          <p class="text-4xl font-black"><?= (int)$kpi['attributions_total'] ?></p>
        </div>
        <span class="p-3 rounded-xl bg-accent-50 border border-accent/20 text-emerald-700"><i class="fa-solid fa-hand-holding-medical"></i></span>
      </div>
      <div class="mt-3 text-sm text-slate-700">
        <span class="pill pill-ok"><i class="fa-solid fa-shield-heart"></i> Greffons OK en stock: <?= (int)$kpi['greffons_stock_ok'] ?></span>
      </div>
    </div>
  </div>

  <!-- Files d’attente -->
  <div class="grid-12 mb-8">
    <!-- Consentements à signer -->
    <div class="card col-span-12 md:col-span-4">
      <h3 class="text-lg font-bold mb-3 flex items-center gap-2"><i class="fa-solid fa-file-signature"></i> Consentements à signer</h3>
      <?php if (empty($queues['consentements_a_signer'])): ?>
        <p class="text-slate-500 text-sm">Aucun élément en attente.</p>
      <?php else: ?>
        <table class="tbl">
          <thead><tr><th>#</th><th>Donneur</th><th>Créé le</th></tr></thead>
          <tbody>
          <?php foreach ($queues['consentements_a_signer'] as $r): ?>
            <tr>
              <td><span class="pill pill-id"><i class="fa-solid fa-hashtag"></i> <?= (int)$r['id'] ?></span></td>
              <td><?= h((string)($r['donneur_id'] ?? '—')) ?></td>
              <td><?= h((string)($r['created_at'] ?? '')) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>

    <!-- Receveurs à envoyer -->
    <div class="card col-span-12 md:col-span-4">
      <h3 class="text-lg font-bold mb-3 flex items-center gap-2"><i class="fa-solid fa-paper-plane"></i> Receveurs à envoyer CNDT</h3>
      <?php if (empty($queues['receveurs_a_envoyer'])): ?>
        <p class="text-slate-500 text-sm">Aucun brouillon.</p>
      <?php else: ?>
        <table class="tbl">
          <thead><tr><th>#</th><th>Patient</th><th>Créé le</th></tr></thead>
          <tbody>
          <?php foreach ($queues['receveurs_a_envoyer'] as $r): ?>
            <tr>
              <td><span class="pill pill-id"><i class="fa-solid fa-hashtag"></i> <?= (int)$r['id'] ?></span></td>
              <td><?= h((string)($r['patient_id'] ?? '—')) ?></td>
              <td><?= h((string)($r['created_at'] ?? '')) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>

    <!-- Transports en transit -->
    <div class="card col-span-12 md:col-span-4">
      <h3 class="text-lg font-bold mb-3 flex items-center gap-2"><i class="fa-solid fa-truck-medical"></i> Transports en transit</h3>
      <?php if (empty($queues['transports_en_transit'])): ?>
        <p class="text-slate-500 text-sm">Aucune mission en cours.</p>
      <?php else: ?>
        <table class="tbl">
          <thead><tr><th>#</th><th>Prélèvement</th><th>Départ</th><th>ETA</th></tr></thead>
          <tbody>
          <?php foreach ($queues['transports_en_transit'] as $r): ?>
            <tr>
              <td><span class="pill pill-id"><i class="fa-solid fa-hashtag"></i> <?= (int)$r['id'] ?></span></td>
              <td><?= (int)($r['prelevement_id'] ?? 0) ?></td>
              <td><?= h((string)($r['depart_at'] ?? '')) ?></td>
              <td><?= h((string)($r['arrivee_prevue'] ?? '')) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </div>

  <!-- Recherche globale (résumée) -->
  <?php if ($q !== ''): ?>
  <div class="card mb-8">
    <h3 class="text-lg font-bold mb-3 flex items-center gap-2"><i class="fa-solid fa-magnifying-glass"></i> Résultats pour “<?= h($q) ?>”</h3>
    <?php if (empty($searchResults)): ?>
      <p class="text-slate-500 text-sm">Aucun résultat.</p>
    <?php else: ?>
      <table class="tbl">
        <thead><tr><th>Type</th><th>Identité</th><th>Créé le</th></tr></thead>
        <tbody>
        <?php foreach ($searchResults as $r): ?>
          <tr>
            <td><span class="pill pill-id"><?= h((string)$r['kind']) ?></span></td>
            <td><?= h(trim(($r['prenom'] ?? '').' '.($r['nom'] ?? ''))) ?></td>
            <td><?= h((string)($r['created_at'] ?? '')) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <!-- Historique -->
  <div class="grid-12 mb-8">
    <div class="card col-span-12 md:col-span-4">
      <h3 class="text-lg font-bold mb-3 flex items-center gap-2"><i class="fa-solid fa-arrow-up-right-from-square"></i> Envois CNDT (récents)</h3>
      <?php if (empty($history['cn_dt'])): ?>
        <p class="text-slate-500 text-sm">—</p>
      <?php else: ?>
        <ul class="space-y-2 text-sm">
          <?php foreach ($history['cn_dt'] as $h): ?>
            <li><span class="pill pill-id">#<?= (int)$h['id'] ?></span> <?= h((string)$h['objet_type']) ?> <?= (int)$h['objet_id'] ?> – <?= h((string)$h['created_at']) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>

    <div class="card col-span-12 md:col-span-4">
      <h3 class="text-lg font-bold mb-3 flex items-center gap-2"><i class="fa-solid fa-flask-vial"></i> Banque (qualité/conservation)</h3>
      <?php if (empty($history['banque'])): ?>
        <p class="text-slate-500 text-sm">—</p>
      <?php else: ?>
        <ul class="space-y-2 text-sm">
          <?php foreach ($history['banque'] as $h): ?>
            <li><span class="pill pill-id">#<?= (int)$h['id'] ?></span> Greffon <?= (int)$h['greffon_id'] ?> – <?= h((string)$h['etat']) ?> – <?= h((string)$h['created_at']) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>

    <div class="card col-span-12 md:col-span-4">
      <h3 class="text-lg font-bold mb-3 flex items-center gap-2"><i class="fa-solid fa-hand-holding-heart"></i> Attributions (récents)</h3>
      <?php if (empty($history['attribs'])): ?>
        <p class="text-slate-500 text-sm">—</p>
      <?php else: ?>
        <ul class="space-y-2 text-sm">
          <?php foreach ($history['attribs'] as $h): ?>
            <li><span class="pill pill-id">#<?= (int)$h['id'] ?></span> Greffon <?= (int)$h['greffon_id'] ?> → Receveur <?= (int)$h['receveur_id'] ?> – <?= h((string)$h['created_at']) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>

  <!-- ===== ÉTABLISSEMENTS : listing + actions (NOUVEAU) ===== -->
  <div class="card col-span-12 mt-4">
    <div class="flex items-center justify-between mb-3">
      <h3 class="text-lg font-bold flex items-center gap-2">
        <i class="fa-solid fa-building"></i> Établissements
      </h3>
      <?php if ($canManageEtab): ?>
        <button id="openAddEtab" class="btn-primary"><i class="fa-solid fa-plus"></i> Nouvel établissement</button>
      <?php endif; ?>
    </div>

    <?php if (empty($etabs)): ?>
      <p class="text-slate-500 text-sm">Aucun établissement pour l’instant.</p>
    <?php else: ?>
      <table class="tbl">
        <thead>
          <tr>
            <th>#</th><th>Nom</th><th>Type</th>
            <th>Privilèges</th>
            <th>Utilisateurs</th>
            <?php if ($canManageEtab): ?><th class="text-right">Actions</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($etabs as $e): ?>
          <tr>
            <td><span class="pill pill-id">#<?= (int)$e['id'] ?></span></td>
            <td><?= h((string)$e['nom']) ?></td>
            <td><?= h((string)$e['type']) ?></td>
            <td class="text-sm">
              <?php if ((int)$e['peu_inscrire_donneur']===1): ?><span class="pill">donneur</span><?php endif; ?>
              <?php if ((int)$e['peu_inscrire_receveur']===1): ?><span class="pill">receveur</span><?php endif; ?>
              <?php if ((int)$e['peu_prelever']===1): ?><span class="pill">prélèvement</span><?php endif; ?>
              <?php if ((int)$e['peu_transporter']===1): ?><span class="pill">transport</span><?php endif; ?>
              <?php if ((int)$e['peu_suivi']===1): ?><span class="pill">suivi</span><?php endif; ?>
            </td>
            <td><?= (int)($e['nb_users'] ?? 0) ?></td>
            <?php if ($canManageEtab): ?>
            <td class="text-right">
              <button class="editEtab btn-secondary"
                      data-etab='<?= h(json_encode($e, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)) ?>'>
                <i class="fa-solid fa-pen-to-square"></i> Éditer
              </button>
              <button class="delEtab btn-secondary"
                      data-id="<?= (int)$e['id'] ?>">
                <i class="fa-solid fa-trash"></i> Supprimer
              </button>
            </td>
            <?php endif; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

</section>

<?php if ($canManageEtab): ?>
<!-- MODALE add/edit établissement -->
<div id="etabModal" class="hidden fixed inset-0 bg-black/50 z-50 grid place-items-center p-4">
  <div class="relative bg-white/95 border-2 border-accent rounded-2xl p-6 w-full max-w-lg shadow-glow">
    <button id="closeEtab" class="absolute top-3 right-3 text-gray-700 hover:text-gray-900">
      <i class="fa-solid fa-circle-xmark fa-lg"></i>
    </button>
    <h2 id="etabTitle" class="text-xl mb-4 flex items-center gap-2 text-accent">
      <i class="fa-solid fa-building"></i> Nouvel établissement
    </h2>

    <form id="etabForm" method="post" action="/etablissement/add" class="space-y-3">
      <input type="hidden" name="id" id="etabId">
      <div class="relative">
        <i class="fa-solid fa-signature absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
        <input type="text" name="nom" id="etabNom" placeholder="Nom de l’établissement" required class="input">
      </div>
      <div class="relative">
        <i class="fa-solid fa-tags absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
        <select name="type" id="etabType" class="input" required>
          <option value="HOPITAL">Hôpital</option>
          <option value="LABORATOIRE">Laboratoire</option>
        </select>
      </div>

      <fieldset id="flagsEtab" class="border border-slate-200 rounded-xl p-3">
        <legend class="px-2 text-sm font-semibold text-slate-700"><i class="fa-solid fa-key me-1"></i> Privilèges établissement</legend>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-2 pt-1">
          <label class="flex items-center gap-2"><input type="checkbox" name="peu_inscrire_donneur"  id="etab_d" class="accent-accent" checked> <span>Inscrire donneur</span></label>
          <label class="flex items-center gap-2"><input type="checkbox" name="peu_inscrire_receveur" id="etab_r" class="accent-accent" checked> <span>Inscrire receveur</span></label>
          <label class="flex items-center gap-2"><input type="checkbox" name="peu_prelever"          id="etab_p" class="accent-accent" checked> <span>Prélèvement</span></label>
          <label class="flex items-center gap-2"><input type="checkbox" name="peu_transporter"       id="etab_t" class="accent-accent" checked> <span>Transport</span></label>
          <label class="flex items-center gap-2 md:col-span-2"><input type="checkbox" name="peu_suivi" id="etab_s" class="accent-accent" checked> <span>Suivi</span></label>
        </div>
        <p class="text-[12px] text-slate-500 mt-1">Si “Laboratoire”, seul “Transport” sera autorisé (les autres seront désactivés).</p>
      </fieldset>

      <div class="flex justify-end gap-3 mt-4">
        <button type="button" id="cancelEtab" class="btn-secondary">Annuler</button>
        <button type="submit" class="btn-primary">Enregistrer</button>
      </div>
    </form>
  </div>
</div>

<form id="postEtabHelper" method="post" class="hidden"></form>
<?php endif; ?>

<script>
<?php if ($flash): ?>
  Swal.fire({ icon:'success', title:'Info', text:<?= json_encode($flash) ?>, confirmButtonColor:'#14b8a6' });
<?php endif; ?>

<?php if ($canManageEtab): ?>
const etabModal  = document.getElementById('etabModal');
const openAdd    = document.getElementById('openAddEtab');
const closeEtab  = document.getElementById('closeEtab');
const cancelEtab = document.getElementById('cancelEtab');
const etabForm   = document.getElementById('etabForm');
const etabTitle  = document.getElementById('etabTitle');
const inputs = {
  id:  document.getElementById('etabId'),
  nom: document.getElementById('etabNom'),
  type:document.getElementById('etabType')
};
const flags = {
  d: document.getElementById('etab_d'),
  r: document.getElementById('etab_r'),
  p: document.getElementById('etab_p'),
  t: document.getElementById('etab_t'),
  s: document.getElementById('etab_s'),
};

function enforceLabOnlyTransport() {
  const isLab = inputs.type.value === 'LABORATOIRE';
  flags.d.disabled = isLab; if (isLab) flags.d.checked = false;
  flags.r.disabled = isLab; if (isLab) flags.r.checked = false;
  flags.p.disabled = isLab; if (isLab) flags.p.checked = false;
  flags.s.disabled = isLab; if (isLab) flags.s.checked = false;
  flags.t.disabled = false; if (isLab) flags.t.checked = true;
}
inputs.type?.addEventListener('change', enforceLabOnlyTransport);

function showEtabModal(mode, data={}) {
  if (mode === 'add') {
    etabTitle.innerHTML = '<i class="fa-solid fa-building"></i> Nouvel établissement';
    etabForm.action = '/etablissement/add';
    etabForm.reset(); inputs.id.value='';
    inputs.type.value='HOPITAL';
    flags.d.checked = flags.r.checked = flags.p.checked = flags.t.checked = flags.s.checked = true;
  } else {
    etabTitle.innerHTML = '<i class="fa-solid fa-pen-to-square"></i> Éditer l’établissement';
    etabForm.action = '/etablissement/update';
    inputs.id.value   = data.id ?? '';
    inputs.nom.value  = data.nom ?? '';
    inputs.type.value = data.type ?? 'HOPITAL';
    flags.d.checked = Number(data.peu_inscrire_donneur||0)===1;
    flags.r.checked = Number(data.peu_inscrire_receveur||0)===1;
    flags.p.checked = Number(data.peu_prelever||0)===1;
    flags.t.checked = Number(data.peu_transporter||0)===1;
    flags.s.checked = Number(data.peu_suivi||0)===1;
  }
  enforceLabOnlyTransport();
  etabModal.classList.remove('hidden');
}
function hideEtabModal(){ etabModal.classList.add('hidden'); }

openAdd?.addEventListener('click',()=>showEtabModal('add'));
closeEtab?.addEventListener('click',hideEtabModal);
cancelEtab?.addEventListener('click',hideEtabModal);

document.querySelectorAll('.editEtab').forEach(b=>{
  b.addEventListener('click',()=>{
    const e = JSON.parse(b.getAttribute('data-etab'));
    showEtabModal('edit', e);
  });
});

document.querySelectorAll('.delEtab').forEach(b=>{
  b.addEventListener('click',()=>{
    const id = b.getAttribute('data-id');
    Swal.fire({
      title:'Supprimer cet établissement ?',
      icon:'warning', iconColor:'#14b8a6',
      showCancelButton:true, confirmButtonText:'Oui', cancelButtonText:'Non', confirmButtonColor:'#14b8a6'
    }).then(r=>{
      if(!r.isConfirmed) return;
      const f=document.getElementById('postEtabHelper');
      f.action='/etablissement/delete';
      f.innerHTML='';
      const i=document.createElement('input'); i.type='hidden'; i.name='id'; i.value=id; f.appendChild(i);
      f.submit();
    });
  });
});
<?php endif; ?>
</script>
</body>
</html>
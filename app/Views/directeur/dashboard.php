<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$flash     = $_SESSION['flash'] ?? '';
$flashType = $_SESSION['flash_type'] ?? 'success';
unset($_SESSION['flash'], $_SESSION['flash_type']);

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$tab        = $tab ?? 'validation';
$q          = $q ?? '';
$page       = (int)($page ?? 1);
$per_page   = (int)($per_page ?? 15);

$prenom_nom = $prenom_nom ?? '';
$etab       = $etab ?? ['nom'=>'—'];
$kpis       = $kpis ?? [];
$csrf       = $csrf ?? '';
$BP         = $BP ?? '';

$donneurs_validation  = $donneurs_validation ?? [];
$receveurs_validation = $receveurs_validation ?? [];
$medecins             = $medecins ?? [];
$valides              = $valides ?? ['rows'=>[], 'total'=>0];

$total = (int)($valides['total'] ?? 0);
$rows  = $valides['rows'] ?? [];
$pages = max(1, (int)ceil($total / max(1,$per_page)));

function tabUrl(string $BP, string $tab, string $q, int $page, int $per, array $extra=[]): string {
  $params = array_merge(['tab'=>$tab,'q'=>$q,'page'=>$page,'per_page'=>$per], $extra);
  return $BP.'/directeur?'.http_build_query($params);
}
?>
<!DOCTYPE html>
<html lang="fr" class="scroll-smooth">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Directeur — Dashboard</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
  <style>
    :root{ --acc:#14b8a6; --ink:#0f172a; }
    body{background:linear-gradient(135deg,rgba(20,184,166,.08),#fff);min-height:100vh;font-family:Inter,system-ui,Segoe UI,Roboto,Ubuntu,Helvetica,Arial,sans-serif;color:#334155}
    .sidebar{position:fixed;inset:0 auto 0 0;width:18rem;padding:1.6rem 1.2rem;background:linear-gradient(180deg,#0ea5a3,#0f766e);display:flex;flex-direction:column}
    .brand{display:flex;align-items:center;gap:.75rem;background:rgba(255,255,255,.12);padding:.9rem 1rem;border-radius:1rem;color:#fff;box-shadow:0 8px 24px rgba(0,0,0,.15)}
    .nav-title{font-size:.75rem;letter-spacing:.06em;text-transform:uppercase;color:#d1fae5;margin:.9rem .6rem}
    .navlink{display:flex;align-items:center;gap:.75rem;padding:.65rem .85rem;border-radius:.9rem;color:#e6fffb;text-decoration:none;font-weight:800;transition:.18s}
    .navlink:hover{background:rgba(255,255,255,.18);transform:translateX(2px)}
    .navlink.active{background:#ffffff; color:#0d9488; box-shadow:0 8px 22px rgba(255,255,255,.18)}
    .content{margin-left:18rem;padding:2rem}

    .card{background:#fff;border-radius:1.2rem;box-shadow:0 8px 22px rgba(2,6,23,.07);padding:1.15rem}
    .kpi .v{font-size:1.8rem;font-weight:900}

    .tbl{width:100%;border-collapse:separate;border-spacing:0}
    .tbl thead th{font-size:.75rem;text-transform:uppercase;letter-spacing:.04em;color:#475569;text-align:left;padding:.8rem 1rem;background:linear-gradient(90deg,rgba(20,184,166,.08),rgba(20,184,166,.02));border-bottom:1px solid #e2e8f0}
    .tbl tbody td{padding:.85rem 1rem;border-bottom:1px solid #eef2f7;background:#fff;vertical-align:top}

    .badge{display:inline-flex;align-items:center;gap:.4rem;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;padding:.15rem .55rem;border-radius:.7rem;font-size:.72rem;font-weight:900}
    .state-no{background:#fff1f2;border-color:#fecdd3;color:#9f1239}
    .state-wait{background:#fefce8;border-color:#fde68a;color:#92400e}

    .pill{display:inline-flex;align-items:center;gap:.35rem;padding:.22rem .55rem;border-radius:999px;font-size:.72rem;font-weight:900;border:1px solid #e2e8f0;background:#f8fafc}
    .btn{display:inline-flex;align-items:center;gap:.55rem;font-weight:900;cursor:pointer;transition:.18s;border-radius:1rem}
    .btn-primary{background:linear-gradient(135deg,#0d9488,#14b8a6);color:#fff;padding:.6rem 1rem;box-shadow:0 10px 24px rgba(13,148,136,.25)}
    .btn-primary[disabled]{opacity:.6;cursor:not-allowed}
    .btn-ghost{background:#fff;border:1px solid #e2e8f0;color:#0f766e;padding:.55rem .9rem}
    .input{border:1px solid #e2e8f0;border-radius:1rem;padding:.6rem .9rem;width:100%}

    .tabbar{display:flex;gap:.4rem;flex-wrap:wrap;background:linear-gradient(90deg,rgba(20,184,166,.12),rgba(20,184,166,.03));border:1px solid #e2e8f0;border-radius:1.1rem;padding:.35rem}
    .tabpill{display:inline-flex;align-items:center;gap:.55rem;padding:.55rem .9rem;border-radius:.95rem;font-weight:950;color:#0f766e;border:1px solid transparent;cursor:pointer;transition:.18s;background:transparent}
    .tabpill:hover{background:rgba(255,255,255,.75)}
    .tabpill.active{background:#fff;border-color:#cbd5e1;box-shadow:0 10px 24px rgba(2,6,23,.08);color:#0d9488}
    .countdot{display:inline-flex;align-items:center;justify-content:center;min-width:1.45rem;height:1.45rem;border-radius:999px;background:#ecfeff;border:1px solid #a5f3fc;color:#155e75;font-size:.72rem;font-weight:950;padding:0 .4rem}
    .pane{display:none}
    .pane.active{display:block}
    .empty{border:1px dashed #cbd5e1;border-radius:1.1rem;padding:1rem;background:linear-gradient(180deg,#fff,rgba(20,184,166,.05))}
    .rowhover tbody tr:hover td{background:rgba(20,184,166,.03)}
    .muted{color:#64748b}

    .modal-backdrop{position:fixed;inset:0;background:rgba(15,23,42,.55);display:none;place-items:center;z-index:50;padding:1rem}
    .modal-backdrop.open{display:grid}
    .modal-card{background:#fff;border:2px solid rgba(20,184,166,.4);border-radius:1.2rem;padding:1rem 1rem 1.2rem;box-shadow:0 18px 52px rgba(2,6,23,.25);max-width:36rem;width:100%}
    .close-x{position:absolute;top:.75rem;right:.75rem;color:#334155}
  </style>
</head>
<body>

<nav class="sidebar">
  <div class="brand mb-4">
    <i class="fa-solid fa-user-tie text-xl"></i>
    <div>
      <div class="font-extrabold leading-tight"><?= h($prenom_nom) ?></div>
      <div class="text-xs opacity-90">Directeur • <?= h((string)($etab['nom'] ?? '—')) ?></div>
    </div>
    <a class="ml-auto" href="<?= $BP ?>/logout" title="Déconnexion"><i class="fa-solid fa-right-from-bracket text-white"></i></a>
  </div>

  <div class="nav-title">Menus</div>

  <a class="navlink <?= $tab==='validation'?'active':'' ?>" href="<?= h(tabUrl($BP,'validation','',1,15)) ?>">
    <i class="fa-solid fa-shield-halved"></i> Validation
  </a>

  <a class="navlink <?= $tab==='medecins'?'active':'' ?>" href="<?= h(tabUrl($BP,'medecins','',1,15)) ?>">
    <i class="fa-solid fa-user-doctor"></i> Médecins habilités
  </a>

  <div class="nav-title">Validés CNDT</div>
  <a class="navlink <?= $tab==='valides_donneurs'?'active':'' ?>" href="<?= h(tabUrl($BP,'valides_donneurs','',1,15)) ?>">
    <i class="fa-solid fa-hand-holding-heart"></i> Donneurs validés
  </a>
  <a class="navlink <?= $tab==='valides_receveurs'?'active':'' ?>" href="<?= h(tabUrl($BP,'valides_receveurs','',1,15)) ?>">
    <i class="fa-solid fa-user-injured"></i> Receveurs validés
  </a>

  <a href="<?= $BP ?>/logout" class="navlink mt-auto" style="background:rgba(255,255,255,.18);justify-content:center">
    <i class="fa-solid fa-right-from-bracket"></i> Déconnexion
  </a>
</nav>

<section class="content">

  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
    <div class="space-y-1">
      <h1 class="text-3xl font-black text-emerald-700"><?= h((string)($etab['nom'] ?? 'Établissement')) ?> — Espace Directeur</h1>
      <div class="text-sm text-slate-500 flex items-center gap-2">
        <i class="fa-solid fa-shield-heart"></i>
        <span>Validation (OTP) • Listing médecins • Validés CNDT</span>
      </div>
    </div>
  </div>

  <div class="grid grid-cols-12 gap-4 mb-6">
    <div class="card col-span-12 md:col-span-3 kpi"><div><div class="text-slate-600 text-sm">Donneurs</div><div class="v"><?= (int)($kpis['donneurs_total'] ?? 0) ?></div></div></div>
    <div class="card col-span-12 md:col-span-3 kpi"><div><div class="text-slate-600 text-sm">Donneurs à valider</div><div class="v"><?= (int)($kpis['donneurs_a_valider'] ?? 0) ?></div></div></div>
    <div class="card col-span-12 md:col-span-3 kpi"><div><div class="text-slate-600 text-sm">Receveurs</div><div class="v"><?= (int)($kpis['receveurs_total'] ?? 0) ?></div></div></div>
    <div class="card col-span-12 md:col-span-3 kpi"><div><div class="text-slate-600 text-sm">Receveurs à valider</div><div class="v"><?= (int)($kpis['receveurs_a_valider'] ?? 0) ?></div></div></div>
  </div>

  <?php if ($tab==='validation'): ?>
    <?php
      $dCount = count($donneurs_validation);
      $rCount = count($receveurs_validation);
      $initialSub = ($_GET['sub'] ?? '') ?: (($rCount > $dCount) ? 'receveur' : 'donneur');
      $initialSub = in_array($initialSub, ['donneur','receveur'], true) ? $initialSub : 'donneur';
    ?>
    <div class="card">
      <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 mb-4">
        <div>
          <h2 class="text-xl font-black text-emerald-700">
            <i class="fa-solid fa-shield-halved mr-2"></i> Validation
          </h2>
          <div class="text-sm muted mt-1">
            Choisissez un onglet, puis cliquez sur <strong>Valider</strong> pour signer via OTP.
          </div>
        </div>

        <div class="flex flex-col md:flex-row gap-2 md:items-center" style="min-width: min(520px,100%);">
          <div class="relative w-full">
            <i class="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
            <input id="localSearchValidation" class="input pl-11" placeholder="Rechercher dans l’onglet (nom / prénom / identité / #)">
          </div>
          <button class="btn btn-ghost" id="resetLocalSearch" type="button" style="white-space:nowrap">
            <i class="fa-solid fa-rotate-left"></i> Reset
          </button>
        </div>
      </div>

      <div class="tabbar mb-4" role="tablist" aria-label="Validation tabs">
        <button class="tabpill <?= $initialSub==='donneur'?'active':'' ?>" type="button" data-tab="pane-donneur" role="tab" aria-selected="<?= $initialSub==='donneur'?'true':'false' ?>">
          <i class="fa-solid fa-hand-holding-heart"></i>
          Donneurs
          <span class="countdot" title="À valider"><?= (int)$dCount ?></span>
        </button>
        <button class="tabpill <?= $initialSub==='receveur'?'active':'' ?>" type="button" data-tab="pane-receveur" role="tab" aria-selected="<?= $initialSub==='receveur'?'true':'false' ?>">
          <i class="fa-solid fa-user-injured"></i>
          Receveurs
          <span class="countdot" title="À valider"><?= (int)$rCount ?></span>
        </button>
        <span class="ml-auto pill" style="align-self:center">
          <i class="fa-solid fa-circle-info text-emerald-600"></i>
          OTP requis • Code 10 min
        </span>
      </div>

      <div id="pane-donneur" class="pane <?= $initialSub==='donneur'?'active':'' ?>" role="tabpanel">
        <?php if (!$dCount): ?>
          <div class="empty">
            <div class="font-black text-emerald-700"><i class="fa-solid fa-circle-check mr-2"></i> Rien à valider côté donneurs</div>
            <div class="text-sm muted mt-1">Aucun consentement “Don” en attente de signature Directeur.</div>
          </div>
        <?php else: ?>
          <div class="overflow-x-auto">
            <table class="tbl rowhover" data-pane-table="donneur">
              <thead>
                <tr>
                  <th style="width:110px">#</th>
                  <th>Identité</th>
                  <th style="width:160px">Décision</th>
                  <th style="width:220px" class="text-right">Action</th>
                </tr>
              </thead>
              <tbody>
              <?php foreach ($donneurs_validation as $d): ?>
                <tr data-search="<?= h(strtolower(trim('#'.(int)$d['id'].' '.(string)$d['identite'].' don'))) ?>">
                  <td><span class="pill">#<?= (int)$d['id'] ?></span></td>
                  <td>
                    <div class="font-extrabold text-slate-800"><?= h((string)$d['identite']) ?></div>
                    <div class="text-xs muted mt-1">
                      <i class="fa-solid fa-file-signature mr-1"></i>
                      En attente de signature Directeur
                    </div>
                  </td>
                  <td><span class="badge"><i class="fa-solid fa-thumbs-up"></i> Don</span></td>
                  <td class="text-right">
                    <button class="btn btn-primary open-validate"
                      data-type="donneur"
                      data-identite="<?= h((string)$d['identite']) ?>"
                      data-fiche='<?= h(json_encode([
                        'titre'=>'Fiche Donneur',
                        'Identité'=>(string)$d['identite'],
                        'Décision'=>'Don',
                        'Date décision'=>(string)($d['date_inscription'] ?? ''),
                      ], JSON_UNESCAPED_UNICODE)) ?>'>
                      <i class="fa-solid fa-badge-check"></i> Valider
                    </button>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="text-xs muted mt-3">
            <i class="fa-solid fa-lightbulb mr-1"></i>
            Astuce : utilisez la recherche pour filtrer rapidement par identité.
          </div>
        <?php endif; ?>
      </div>

      <div id="pane-receveur" class="pane <?= $initialSub==='receveur'?'active':'' ?>" role="tabpanel">
        <?php if (!$rCount): ?>
          <div class="empty">
            <div class="font-black text-emerald-700"><i class="fa-solid fa-circle-check mr-2"></i> Rien à valider côté receveurs</div>
            <div class="text-sm muted mt-1">Aucun dossier receveur en attente de validation Directeur.</div>
          </div>
        <?php else: ?>
          <div class="overflow-x-auto">
            <table class="tbl rowhover" data-pane-table="receveur">
              <thead>
                <tr>
                  <th style="width:140px">Inscription</th>
                  <th>Patient</th>
                  <th style="width:220px">Pathologie</th>
                  <th style="width:240px">Statut</th>
                  <th style="width:220px" class="text-right">Action</th>
                </tr>
              </thead>
              <tbody>
              <?php foreach ($receveurs_validation as $r):
                $signed  = ((int)($r['pj_sign_count'] ?? 0)) > 0;
                $statut  = (string)($r['statut'] ?? 'EN_ATTENTE');
                $patient = trim((string)($r['prenom'] ?? '').' '.($r['nom'] ?? ''));
                $ident   = (string)($r['identite'] ?? '');

                // ✅ états
                $isWaitingCndt   = ($signed && $statut !== 'EN_ATTENTE'); // signé mais pas encore validé CNDT
                $isCndtValidated = ($signed && $statut === 'EN_ATTENTE'); // validé CNDT
              ?>
                <tr data-search="<?= h(strtolower(trim('#'.(int)$r['inscription_id'].' '.$patient.' '.$ident.' '.(string)$r['type_pathologie'].' '.$statut))) ?>">
                  <td><span class="pill">#<?= (int)$r['inscription_id'] ?></span></td>
                  <td>
                    <div class="font-extrabold text-slate-800"><?= h($patient !== '' ? $patient : '—') ?></div>
                    <div class="text-xs muted mt-1">
                      <i class="fa-solid fa-id-card mr-1"></i><?= h($ident) ?>
                    </div>
                  </td>
                  <td><?= h((string)$r['type_pathologie']) ?></td>

                  <!-- ✅ Statut : + "En attente validation CNDT" -->
                  <td>
                    <?= $statut==='INACTIF'
                        ? '<span class="badge state-wait"><i class="fa-regular fa-clock"></i> INACTIF</span>'
                        : '<span class="badge"><i class="fa-solid fa-circle-play"></i> EN_ATTENTE</span>' ?>

                    <?= $signed
                        ? '<span class="badge ml-2"><i class="fa-solid fa-signature"></i> Signé</span>'
                        : '<span class="badge state-wait ml-2"><i class="fa-solid fa-pen"></i> Non signé</span>' ?>

                    <?php if ($isWaitingCndt): ?>
                      <span class="badge state-wait ml-2"><i class="fa-solid fa-hourglass-half"></i> En attente validation CNDT</span>
                    <?php elseif ($isCndtValidated): ?>
                      <span class="badge ml-2"><i class="fa-solid fa-shield-heart"></i> Validé CNDT</span>
                    <?php endif; ?>
                  </td>

                  <!-- ✅ Action : si signé => PAS de bouton -->
                  <td class="text-right">
                    <?php if ($signed): ?>
                      <span class="pill"><i class="fa-solid fa-circle-check"></i> Déjà signé</span>
                      <?php if ($isWaitingCndt): ?>
                        <span class="pill ml-2"><i class="fa-solid fa-hourglass-half"></i> Attente CNDT</span>
                      <?php endif; ?>
                    <?php else: ?>
                      <button class="btn btn-primary open-validate"
                        data-type="receveur"
                        data-inscription_id="<?= (int)$r['inscription_id'] ?>"
                        data-fiche='<?= h(json_encode([
                          'titre'=>'Fiche Receveur',
                          'Inscription'=>(int)$r['inscription_id'],
                          'Patient'=>($patient !== '' ? $patient : '—').' • '.$ident,
                          'Âge'=>(int)$r['age'],
                          'Pathologie'=>(string)$r['type_pathologie'],
                          'Acuite visuelle'=>(string)$r['acuite_visuelle'],
                        ], JSON_UNESCAPED_UNICODE)) ?>'>
                        <i class="fa-solid fa-badge-check"></i> Valider
                      </button>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="text-xs muted mt-3">
            <i class="fa-solid fa-shield-keyhole mr-1"></i>
            La validation crée la preuve de signature Directeur (OTP) et place le dossier en file CNDT.
          </div>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($tab==='medecins'): ?>
    <div class="card">
      <div class="flex items-center justify-between mb-4">
        <h2 class="text-xl font-black text-emerald-700"><i class="fa-solid fa-user-doctor mr-2"></i> Médecins habilités (hôpital)</h2>
        <span class="pill">Total: <?= count($medecins) ?></span>
      </div>
      <div class="overflow-x-auto">
        <table class="tbl rowhover">
          <thead><tr>
            <th>#</th><th>Nom</th><th>Email</th><th>Tél</th><th>Actif</th><th>Habilitations</th>
          </tr></thead>
          <tbody>
          <?php foreach ($medecins as $m): ?>
            <tr>
              <td><span class="pill">#<?= (int)$m['id'] ?></span></td>
              <td><?= h((string)$m['nom'].' '.$m['prenom']) ?></td>
              <td><?= h((string)$m['email']) ?></td>
              <td><?= h((string)($m['telephone'] ?? '')) ?></td>
              <td><?= ((int)$m['actif']===1) ? '<span class="badge">Actif</span>' : '<span class="badge state-no">Inactif</span>' ?></td>
              <td>
                <div class="flex flex-wrap gap-2">
                  <span class="pill">Donneur: <?= (int)$m['u_peu_inscrire_donneur'] ?></span>
                  <span class="pill">Receveur: <?= (int)$m['u_peu_inscrire_receveur'] ?></span>
                  <span class="pill">Prélèv.: <?= (int)$m['u_peu_prelever'] ?></span>
                  <span class="pill">Suivi: <?= (int)$m['u_peu_suivi'] ?></span>
                  <span class="pill">Transport: <?= (int)$m['u_peu_transporter'] ?></span>
                </div>
              </td>
            </tr>
          <?php endforeach; if (!count($medecins)): ?>
            <tr><td colspan="6" class="text-slate-500">Aucun médecin trouvé pour cet établissement.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($tab==='valides_donneurs' || $tab==='valides_receveurs'): ?>
    <div class="card">
      <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-4">
        <h2 class="text-xl font-black text-emerald-700">
          <i class="fa-solid fa-shield-heart mr-2"></i>
          <?= $tab==='valides_donneurs' ? 'Donneurs validés CNDT' : 'Receveurs validés CNDT' ?>
        </h2>
        <form class="flex gap-2 items-center" method="get" action="<?= $BP ?>/directeur">
          <input type="hidden" name="tab" value="<?= h($tab) ?>">
          <input class="input" name="q" value="<?= h($q) ?>" placeholder="Rechercher (nom/prénom/identité)">
          <select class="input" name="per_page" style="max-width:120px">
            <?php foreach ([10,15,20,30,50] as $pp): ?>
              <option value="<?= $pp ?>" <?= $pp===$per_page?'selected':'' ?>><?= $pp ?>/page</option>
            <?php endforeach; ?>
          </select>
          <button class="btn btn-primary"><i class="fa-solid fa-magnifying-glass"></i> Filtrer</button>
          <a class="btn btn-ghost" href="<?= h(tabUrl($BP,$tab,'',1,$per_page)) ?>">Reset</a>
        </form>
      </div>

      <div class="text-sm text-slate-500 mb-3">
        Total: <strong><?= (int)$total ?></strong> • Page <strong><?= (int)$page ?></strong> / <strong><?= (int)$pages ?></strong> • Tri: <strong>alphabétique</strong>
      </div>

      <div class="overflow-x-auto">
        <table class="tbl rowhover">
          <thead>
          <?php if ($tab==='valides_donneurs'): ?>
            <tr><th>#</th><th>Nom</th><th>Prénom</th><th>Identité</th><th>Date</th><th>État</th></tr>
          <?php else: ?>
            <tr><th>Inscription</th><th>Nom</th><th>Prénom</th><th>Identité</th><th>Pathologie</th><th>Date</th></tr>
          <?php endif; ?>
          </thead>
          <tbody>
          <?php foreach ($rows as $r): ?>
            <?php if ($tab==='valides_donneurs'): ?>
              <tr>
                <td><span class="pill">#<?= (int)$r['id'] ?></span></td>
                <td><?= h((string)$r['nom']) ?></td>
                <td><?= h((string)$r['prenom']) ?></td>
                <td><?= h((string)$r['identite']) ?></td>
                <td><?= h((string)($r['date_inscription'] ?? '')) ?></td>
                <td>
                  <span class="badge"><i class="fa-solid fa-shield-heart"></i> CNDT</span>
                  <?= ((int)($r['signature_directeur'] ?? 0)===1) ? '<span class="badge ml-2"><i class="fa-solid fa-signature"></i> Directeur</span>' : '' ?>
                </td>
              </tr>
            <?php else: ?>
              <tr>
                <td><span class="pill">#<?= (int)$r['inscription_id'] ?></span></td>
                <td><?= h((string)$r['nom']) ?></td>
                <td><?= h((string)$r['prenom']) ?></td>
                <td><?= h((string)$r['identite']) ?></td>
                <td><?= h((string)$r['type_pathologie']) ?></td>
                <td><?= h((string)($r['date_inscription'] ?? '')) ?></td>
              </tr>
            <?php endif; ?>
          <?php endforeach; if (!count($rows)): ?>
            <tr><td colspan="10" class="text-slate-500">Aucun résultat.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>

      <div class="flex items-center justify-between mt-4">
        <div class="text-sm text-slate-500">Page <?= (int)$page ?> / <?= (int)$pages ?></div>
        <div class="flex gap-2">
          <?php $prev = max(1, $page-1); $next = min($pages, $page+1); ?>
          <a class="btn btn-ghost" href="<?= h(tabUrl($BP,$tab,$q,$prev,$per_page)) ?>"><i class="fa-solid fa-arrow-left"></i> Précédent</a>
          <a class="btn btn-ghost" href="<?= h(tabUrl($BP,$tab,$q,$next,$per_page)) ?>">Suivant <i class="fa-solid fa-arrow-right"></i></a>
        </div>
      </div>
    </div>
  <?php endif; ?>

</section>

<div id="validateModal" class="modal-backdrop">
  <div class="modal-card relative">
    <button class="close-x" id="closeValidate"><i class="fa-solid fa-circle-xmark fa-lg"></i></button>
    <h2 class="text-xl mb-3 flex items-center gap-2 text-emerald-700">
      <i class="fa-solid fa-shield-halved"></i> Validation Directeur
    </h2>

    <div id="ficheWrap" class="mb-4 text-sm bg-emerald-50 border border-emerald-200 rounded-xl p-3"></div>

    <div class="space-y-2">
      <button id="sendCodeBtn" class="btn btn-primary"><i class="fa-solid fa-envelope"></i> Envoyer le code par email</button>
      <div>
        <label class="text-xs text-slate-600">Saisir le code reçu</label>
        <input id="otpInput" class="w-full border rounded-lg px-3 py-2" placeholder="6 chiffres" inputmode="numeric" autocomplete="one-time-code" maxlength="6">
        <p class="text-xs text-slate-500 mt-1">Le code expire au bout de 10 minutes.</p>
      </div>
    </div>

    <div class="flex justify-end gap-3 mt-4">
      <button class="btn btn-ghost" id="cancelValidate">Annuler</button>
      <form id="confirmForm" method="post" action="<?= $BP ?>/directeur/valider/confirmer">
        <?php if ($csrf): ?><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><?php endif; ?>
        <input type="hidden" name="type" id="vType">
        <input type="hidden" name="identite" id="vIdentite">
        <input type="hidden" name="inscription_id" id="vInscription">
        <input type="hidden" name="code" id="vCode">
        <button class="btn btn-primary"><i class="fa-solid fa-pen-fancy"></i> Signer</button>
      </form>
    </div>
  </div>
</div>

<div id="noticeModal" class="modal-backdrop">
  <div class="modal-card relative">
    <button class="close-x" id="closeNotice"><i class="fa-solid fa-circle-xmark fa-lg"></i></button>
    <div class="flex items-center gap-2 mb-2">
      <i id="noticeIcon" class="fa-solid fa-circle-info text-emerald-600"></i>
      <h3 id="noticeTitle" class="text-lg font-bold">Information</h3>
    </div>
    <div id="noticeBody" class="text-slate-700"></div>
    <div class="text-right mt-4">
      <button class="btn btn-primary" id="okNotice">OK</button>
    </div>
  </div>
</div>

<script>
const $  = (s,root=document)=>root.querySelector(s);
const $$ = (s,root=document)=>Array.from(root.querySelectorAll(s));
function open(el){el?.classList.add('open')}
function close(el){el?.classList.remove('open')}
function escapeHtml(s){return String(s).replace(/[&<>"']/g,m=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[m]));}

(function(){
  const pills = $$('.tabpill');
  const panes = $$('.pane');
  if(!pills.length) return;

  function activate(id){
    panes.forEach(p=>p.classList.toggle('active', p.id===id));
    pills.forEach(b=>{
      const on = b.dataset.tab===id;
      b.classList.toggle('active', on);
      b.setAttribute('aria-selected', on ? 'true':'false');
    });
  }
  pills.forEach(b=>b.addEventListener('click', ()=>activate(b.dataset.tab)));

  const inp = $('#localSearchValidation');
  const reset = $('#resetLocalSearch');
  function applyFilter(){
    const q = (inp?.value||'').trim().toLowerCase();
    const activePane = panes.find(p=>p.classList.contains('active'));
    if(!activePane) return;
    const rows = $$('tbody tr[data-search]', activePane);
    rows.forEach(tr=>{
      const hay = (tr.getAttribute('data-search')||'');
      tr.style.display = (q==='' || hay.includes(q)) ? '' : 'none';
    });
  }
  inp?.addEventListener('input', applyFilter);
  reset?.addEventListener('click', ()=>{
    if(inp){ inp.value=''; }
    applyFilter();
    inp?.focus();
  });
  applyFilter();
})();

function openNotice({title='Information', body='', type='info'}){
  $('#noticeTitle').textContent = title;
  $('#noticeBody').innerHTML = body;
  const ic = $('#noticeIcon');
  ic.className = 'fa-solid ' + (type==='error'?'fa-circle-exclamation text-rose-600':'fa-circle-check text-emerald-600');
  open($('#noticeModal'));
}
$('#closeNotice')?.addEventListener('click', ()=>close($('#noticeModal')));
$('#okNotice')?.addEventListener('click', ()=>close($('#noticeModal')));

<?php if ($flash): ?>
openNotice({
  title: '<?= $flashType==='error' ? 'Erreur' : 'Succès' ?>',
  body: '<?= h($flash) ?>',
  type: '<?= $flashType==='error' ? 'error' : 'info' ?>'
});
<?php endif; ?>

const modal = $('#validateModal');
const ficheWrap = $('#ficheWrap');

function safeJsonParse(txt){
  try{ return JSON.parse(txt||'{}'); }catch(e){ return {}; }
}
function renderFiche(f){
  let html = `<div class="font-bold mb-1">${escapeHtml(f.titre||'Fiche')}</div><div class="grid grid-cols-1 gap-1">`;
  Object.keys(f).forEach(k=>{ if(k==='titre') return;
    html += `<div class="flex items-center justify-between"><span class="text-slate-600">${escapeHtml(k)}</span><strong>${escapeHtml(String(f[k]??'—'))}</strong></div>`;
  });
  html += `</div>`;
  return html;
}

$$('.open-validate').forEach(btn=>{
  btn.addEventListener('click', ()=>{
    const fiche = safeJsonParse(btn.getAttribute('data-fiche'));
    ficheWrap.innerHTML = renderFiche(fiche);
    $('#vType').value = btn.dataset.type || '';
    $('#vIdentite').value = btn.dataset.identite || '';
    $('#vInscription').value = btn.dataset.inscription_id || '';
    $('#otpInput').value = '';
    open(modal);
  });
});
$('#closeValidate')?.addEventListener('click', ()=>close(modal));
$('#cancelValidate')?.addEventListener('click', (e)=>{ e.preventDefault(); close(modal); });

$('#sendCodeBtn')?.addEventListener('click', async (e)=>{
  const btn = e.currentTarget;
  const t = ($('#vType')?.value || '').trim();
  if(!t){
    openNotice({title:'Erreur', body:'Type de validation manquant.', type:'error'});
    return;
  }
  btn.setAttribute('disabled','disabled');
  try{
    const fd = new FormData();
    fd.append('csrf','<?= h($csrf) ?>');
    fd.append('type', t);
    const res = await fetch('<?= $BP ?>/directeur/valider/init', {method:'POST', body:fd});
    const j = await res.json().catch(()=>({ok:false,error:'Réponse invalide'}));
    if(!j.ok){
      openNotice({title:'Erreur', body: escapeHtml(j.error||'Echec de l’envoi du code.'), type:'error'});
    } else {
      openNotice({title:'Code envoyé', body:'Le code a été envoyé à votre adresse email.', type:'info'});
    }
  }catch(err){
    openNotice({title:'Erreur', body:'Une erreur réseau est survenue.', type:'error'});
  }finally{
    btn.removeAttribute('disabled');
  }
});

$('#confirmForm')?.addEventListener('submit', (e)=>{
  const code = ($('#otpInput')?.value||'').trim();
  if(!/^\d{6}$/.test(code)){
    e.preventDefault();
    openNotice({title:'Code invalide', body:'Veuillez saisir un code à 6 chiffres.', type:'error'});
    return;
  }
  $('#vCode').value = code;
});
</script>
</body>
</html>
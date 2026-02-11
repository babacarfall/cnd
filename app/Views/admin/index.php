<?php
/** @var string $title */
/** @var array $users */
/** @var array $stats */
/** @var int $page */
/** @var int $pages */
/** @var string $q */
/** @var array $etabs */
/** @var string $role */

$roleLabels = [
  'CNDT'        => 'CNDT',
  'DIRECTEUR'   => 'Directeur',
  'ETABLISSEMENT'=> 'Établissement',
  'MEDECIN'     => 'Médecin',
  'LABORATOIRE' => 'Laboratoire',
  'TRANSPORT'   => 'Transport',
];

$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError   = $_SESSION['flash_error']   ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);
?>
<?php
// Layout de base
ob_start();
?>
<div class="min-h-screen bg-gradient-to-br from-white via-slate-50 to-emerald-50">
  <header class="bg-gradient-to-r from-emerald-700 to-emerald-500 text-white">
    <div class="max-w-7xl mx-auto px-6 py-6 flex items-center justify-between">
      <h1 class="text-2xl md:text-3xl font-extrabold">Administration — Utilisateurs</h1>
      <a href="/logout" class="inline-flex items-center gap-2 bg-white text-emerald-700 px-4 py-2 rounded-xl shadow">
        <i class="fa-solid fa-right-from-bracket"></i> Déconnexion
      </a>
    </div>
  </header>

  <main class="max-w-7xl mx-auto px-4 md:px-6 py-8">

    <!-- Flash -->
    <?php if ($flashSuccess): ?>
      <div class="mb-4 p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700">
        <i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($flashSuccess) ?>
      </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
      <div class="mb-4 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700">
        <i class="fa-solid fa-triangle-exclamation"></i> <?= htmlspecialchars($flashError) ?>
      </div>
    <?php endif; ?>

    <!-- Stats -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
      <div class="bg-white border rounded-2xl p-4 shadow">
        <div class="text-slate-600 text-sm">Total utilisateurs</div>
        <div class="text-4xl font-black"><?= (int)$stats['total'] ?></div>
      </div>
      <div class="bg-white border rounded-2xl p-4 shadow">
        <div class="text-slate-600 text-sm">Actifs</div>
        <div class="text-4xl font-black text-emerald-700"><?= (int)$stats['actifs'] ?></div>
      </div>
      <div class="bg-white border rounded-2xl p-4 shadow">
        <div class="text-slate-600 text-sm">Inactifs</div>
        <div class="text-4xl font-black text-rose-600"><?= (int)$stats['inactifs'] ?></div>
      </div>
      <div class="bg-white border rounded-2xl p-4 shadow flex items-center gap-4">
        <div class="w-20 h-20 rounded-full"
             style="background: conic-gradient(#10b981 <?= (int)$stats['taux'] ?>%, #e2e8f0 0)">
          <div class="w-12 h-12 bg-white rounded-full mx-auto mt-4"></div>
        </div>
        <div>
          <div class="text-slate-600 text-sm">Taux d’activation</div>
          <div class="text-2xl font-extrabold"><?= (int)$stats['taux'] ?>%</div>
        </div>
      </div>
    </div>

    <!-- Répartition par rôle -->
    <div class="bg-white border rounded-2xl p-4 shadow mb-6">
      <div class="text-slate-700 font-semibold mb-3"><i class="fa-solid fa-diagram-project"></i> Répartition par rôle</div>
      <div class="grid grid-cols-2 md:grid-cols-6 gap-3">
        <?php foreach ($roleLabels as $rKey => $label): $cnt = (int)($stats['byRole'][$rKey] ?? 0); ?>
          <div class="border rounded-xl p-3">
            <div class="text-slate-500 text-xs uppercase"><?= htmlspecialchars($label) ?></div>
            <div class="text-xl font-bold"><?= $cnt ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Actions & recherche -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-4">
      <form method="get" class="flex gap-2">
        <div class="relative">
          <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-emerald-700"></i>
          <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Rechercher (nom, prénom, email)…"
                 class="pl-10 pr-3 py-2 rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-emerald-300">
        </div>
        <button class="px-4 py-2 rounded-xl bg-emerald-600 text-white"><i class="fa-solid fa-filter"></i> OK</button>
      </form>

      <button id="openAdd" class="px-4 py-2 rounded-xl bg-emerald-700 text-white font-semibold">
        <i class="fa-solid fa-user-plus"></i> Nouvel utilisateur
      </button>
    </div>

    <!-- Tableau utilisateurs -->
    <div class="bg-white border rounded-2xl shadow overflow-x-auto">
      <table class="min-w-full">
        <thead>
          <tr class="border-b bg-slate-50">
            <th class="text-left text-xs uppercase tracking-wide text-slate-500 p-3">Utilisateur</th>
            <th class="text-left text-xs uppercase tracking-wide text-slate-500 p-3">Email</th>
            <th class="text-left text-xs uppercase tracking-wide text-slate-500 p-3">Rôle</th>
            <th class="text-left text-xs uppercase tracking-wide text-slate-500 p-3">Établissement</th>
            <th class="text-left text-xs uppercase tracking-wide text-slate-500 p-3">Statut</th>
            <th class="text-right text-xs uppercase tracking-wide text-slate-500 p-3">Actions</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($users as $u):
          $initials = strtoupper(mb_substr($u['prenom'] ?? '',0,1).mb_substr($u['nom'] ?? '',0,1));
          $fullName = trim(($u['prenom'] ?? '').' '.($u['nom'] ?? ''));
          $isActive = (int)($u['actif'] ?? 0) === 1;
          $rLabel   = $roleLabels[$u['role']] ?? $u['role'];
        ?>
          <tr class="border-b hover:bg-slate-50">
            <td class="p-3">
              <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-full bg-emerald-600 text-white grid place-items-center font-bold"><?= htmlspecialchars($initials ?: 'U') ?></div>
                <div class="min-w-0">
                  <div class="font-semibold text-slate-800 truncate"><?= htmlspecialchars($fullName ?: '—') ?></div>
                  <div class="text-xs text-slate-500">ID #<?= (int)$u['id'] ?></div>
                </div>
              </div>
            </td>
            <td class="p-3"><?= $u['email'] ? '<a class="underline decoration-emerald-300" href="mailto:'.htmlspecialchars($u['email']).'">'.htmlspecialchars($u['email']).'</a>' : '<span class="text-slate-400">—</span>' ?></td>
            <td class="p-3"><span class="inline-block px-2 py-1 rounded-full border text-xs"><?= htmlspecialchars($rLabel) ?></span></td>
            <td class="p-3"><?= htmlspecialchars($u['etablissement_nom'] ?? '—') ?></td>
            <td class="p-3">
              <?php if ($isActive): ?>
                <span class="inline-flex items-center gap-2 px-2 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs">
                  <span class="w-2 h-2 bg-emerald-600 rounded-full inline-block"></span> Actif
                </span>
              <?php else: ?>
                <span class="inline-flex items-center gap-2 px-2 py-1 rounded-full bg-rose-50 border border-rose-200 text-rose-700 text-xs">
                  <span class="w-2 h-2 bg-rose-600 rounded-full inline-block"></span> Inactif
                </span>
              <?php endif; ?>
            </td>
            <td class="p-3 text-right">
              <div class="inline-flex gap-2">
                <button class="btnEdit px-3 py-1.5 rounded-lg border" data-user='<?= htmlspecialchars(json_encode($u), ENT_QUOTES) ?>'>
                  <i class="fa-solid fa-pen-to-square"></i>
                </button>
                <form method="post" action="/admin/utilisateur/toggle" class="inline">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <input type="hidden" name="actif" value="<?= $isActive ? 0 : 1 ?>">
                  <button class="px-3 py-1.5 rounded-lg border <?= $isActive ? 'text-emerald-700' : 'text-slate-600' ?>" title="<?= $isActive ? 'Désactiver' : 'Activer' ?>">
                    <i class="fa-solid fa-power-off"></i>
                  </button>
                </form>
                <?php if ($role === 'CNDT'): ?>
                <form method="post" action="/admin/utilisateur/delete" class="inline" onsubmit="return confirm('Supprimer cet utilisateur ?');">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <button class="px-3 py-1.5 rounded-lg border text-rose-600"><i class="fa-solid fa-trash"></i></button>
                </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Pagination -->
    <div class="flex justify-center gap-2 mt-6">
      <?php for ($i=1;$i<=$pages;$i++): ?>
        <a href="/admin?p=<?= $i ?>&q=<?= urlencode($q) ?>"
           class="px-4 py-2 rounded-lg <?= $i===$page ? 'bg-emerald-600 text-white' : 'bg-white border text-emerald-700' ?>">
          <?= $i ?>
        </a>
      <?php endfor; ?>
    </div>
  </main>
</div>

<!-- MODAL: Ajouter / Éditer -->
<div id="modal" class="hidden fixed inset-0 bg-black/50 z-50 grid place-items-center p-4">
  <div class="relative bg-white rounded-2xl border p-6 w-full max-w-lg">
    <button id="closeModal" class="absolute top-3 right-3 text-slate-600 hover:text-slate-900">
      <i class="fa-solid fa-circle-xmark fa-lg"></i>
    </button>
    <h2 id="modalTitle" class="text-xl font-bold mb-4"><i class="fa-solid fa-user-gear"></i> <span>Nouvel utilisateur</span></h2>

    <form id="userForm" method="post" action="/admin/utilisateur/add" class="grid gap-3">
      <input type="hidden" name="id" id="u_id">

      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="text-sm">Prénom</label>
          <input class="w-full border rounded-lg px-3 py-2" name="prenom" id="u_prenom" required>
        </div>
        <div>
          <label class="text-sm">Nom</label>
          <input class="w-full border rounded-lg px-3 py-2" name="nom" id="u_nom" required>
        </div>
      </div>

      <div>
        <label class="text-sm">Email</label>
        <input type="email" class="w-full border rounded-lg px-3 py-2" name="email" id="u_email" placeholder="ex: user@domaine.tld">
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="text-sm">Rôle</label>
          <select class="w-full border rounded-lg px-3 py-2" name="role" id="u_role" required>
            <?php foreach ($roleLabels as $k=>$lbl): ?>
              <option value="<?= htmlspecialchars($k) ?>"><?= htmlspecialchars($lbl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="text-sm">Établissement</label>
          <select class="w-full border rounded-lg px-3 py-2" name="etablissement_id" id="u_etab">
            <option value="">—</option>
            <?php foreach ($etabs as $e): ?>
              <option value="<?= (int)$e['id'] ?>"><?= htmlspecialchars($e['nom']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="text-sm">Mot de passe (optionnel)</label>
          <input type="text" class="w-full border rounded-lg px-3 py-2" name="password" id="u_password" placeholder="Auto si vide">
        </div>
        <div>
          <label class="text-sm">Statut</label>
          <select class="w-full border rounded-lg px-3 py-2" name="actif" id="u_actif">
            <option value="1">Actif</option>
            <option value="0">Inactif</option>
          </select>
        </div>
      </div>

      <div class="flex justify-end gap-3 pt-2">
        <button type="button" id="cancelBtn" class="px-4 py-2 rounded-lg border">Annuler</button>
        <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-700 text-white">Enregistrer</button>
      </div>
    </form>
  </div>
</div>

<script>
(function(){
  const modal = document.getElementById('modal');
  const openAdd = document.getElementById('openAdd');
  const closeModal = document.getElementById('closeModal');
  const cancelBtn = document.getElementById('cancelBtn');
  const form = document.getElementById('userForm');
  const title = document.getElementById('modalTitle').querySelector('span');

  const f = {
    id: document.getElementById('u_id'),
    prenom: document.getElementById('u_prenom'),
    nom: document.getElementById('u_nom'),
    email: document.getElementById('u_email'),
    role: document.getElementById('u_role'),
    etab: document.getElementById('u_etab'),
    actif: document.getElementById('u_actif'),
    pwd: document.getElementById('u_password'),
  };

  function openModalAdd(){
    form.action = '/admin/utilisateur/add';
    title.textContent = 'Nouvel utilisateur';
    f.id.value=''; f.prenom.value=''; f.nom.value='';
    f.email.value=''; f.role.value='ETABLISSEMENT';
    f.etab.value=''; f.actif.value='1'; f.pwd.value='';
    modal.classList.remove('hidden');
  }
  function openModalEdit(u){
    form.action = '/admin/utilisateur/update';
    title.textContent = 'Éditer l’utilisateur';
    f.id.value = u.id || '';
    f.prenom.value = u.prenom || '';
    f.nom.value = u.nom || '';
    f.email.value = u.email || '';
    f.role.value = u.role || 'ETABLISSEMENT';
    f.etab.value = u.etablissement_id || '';
    f.actif.value = Number(u.actif || 0) ? '1' : '0';
    f.pwd.value = '';
    modal.classList.remove('hidden');
  }
  function close(){ modal.classList.add('hidden'); }

  openAdd?.addEventListener('click', openModalAdd);
  closeModal?.addEventListener('click', close);
  cancelBtn?.addEventListener('click', close);

  document.querySelectorAll('.btnEdit').forEach(b=>{
    b.addEventListener('click',()=>{
      const u = JSON.parse(b.getAttribute('data-user'));
      openModalEdit(u);
    });
  });
})();
</script>
<?php
$content = ob_get_clean();
include __DIR__ . '/../layouts/base.php';

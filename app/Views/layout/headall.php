<?php
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

/**
 * layout/head.php (compatible dashboard)
 * - Ouvre: <!doctype html><html><head>...</head><body ...>
 * - Affiche un header optionnel (désactivable via $SHOW_HEADER=false)
 * - N’ouvre PAS <main>
 * - Évite les conflits (h(), tailwind, etc.)
 */

$PAGE_TITLE   = $PAGE_TITLE   ?? 'CORNEE_SI';
$EXTRA_HEAD   = $EXTRA_HEAD   ?? '';
$BODY_CLASS   = $BODY_CLASS   ?? 'min-h-screen bg-gradient-to-br from-white via-slate-50 to-slate-100';
$BODY_ATTRS   = $BODY_ATTRS   ?? ''; // string: data-xxx="..."
$SHOW_HEADER  = $SHOW_HEADER  ?? true;

$HEADER_TITLE = $HEADER_TITLE ?? 'CORNEE_SI — CNDT Sénégal';
$HEADER_ICON  = $HEADER_ICON  ?? 'fa-eye';
$LOGOS        = $LOGOS        ?? ['/assets/img/cndt.png','/assets/img/ucad.jpg','/assets/img/ummisco.png'];

/**
 * ✅ Pas de redeclare: on crée h() seulement si absente.
 * (Ton dashboard a déjà h() => aucun fatal error.)
 */
if (!function_exists('h')) {
  function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
}

/**
 * ✅ Une seule config Tailwind dans l’app:
 * - Le dashboard peut injecter $EXTRA_HEAD avec son tailwind.config
 * - Ici, on ne ré-injecte pas tailwind.config "en dur" (sinon ça écrase)
 * - On propose plutôt un "twExtend" safe qui merge.
 */
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($PAGE_TITLE) ?></title>

  <!-- Tailwind (charger une seule fois) -->
  <?php if (empty($GLOBALS['__TAILWIND_LOADED__'])): $GLOBALS['__TAILWIND_LOADED__']=true; ?>
    <script src="https://cdn.tailwindcss.com"></script>
  <?php endif; ?>

  <!-- Alpine (optionnel, charger une seule fois) -->
  <?php if (empty($GLOBALS['__ALPINE_LOADED__'])): $GLOBALS['__ALPINE_LOADED__']=true; ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/alpinejs/3.13.1/cdn.min.js" defer></script>
  <?php endif; ?>

  <!-- FontAwesome (charger une seule fois) -->
  <?php if (empty($GLOBALS['__FA_LOADED__'])): $GLOBALS['__FA_LOADED__']=true; ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
  <?php endif; ?>

  <!-- SweetAlert2 (charger une seule fois) -->
  <?php if (empty($GLOBALS['__SWAL_LOADED__'])): $GLOBALS['__SWAL_LOADED__']=true; ?>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css"/>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <?php endif; ?>

  <script>
    // ✅ twExtend: merge safe dans tailwind.config.theme.extend (sans écraser)
    (function(){
      window.tailwind = window.tailwind || {};
      tailwind.config = tailwind.config || {};
      tailwind.config.theme = tailwind.config.theme || {};
      tailwind.config.theme.extend = tailwind.config.theme.extend || {};

      function isObj(v){ return v && typeof v === 'object' && !Array.isArray(v); }
      function merge(a,b){
        for (const k in b){
          if (isObj(b[k])) { a[k] = isObj(a[k]) ? a[k] : {}; merge(a[k], b[k]); }
          else { a[k] = b[k]; }
        }
        return a;
      }
      window.twExtend = function(payload){ merge(tailwind.config.theme.extend, payload || {}); };
    })();

    // ✅ Palette header (ne casse pas celle du dashboard)
    twExtend({
      fontFamily: { sans: ['Inter','ui-sans-serif','system-ui','-apple-system'] },
      colors: {
        brand: { 50:'#eef2ff',100:'#e0e7ff',200:'#c7d2fe',300:'#a5b4fc',400:'#818cf8',500:'#6366f1',600:'#4f46e5',700:'#4338ca',800:'#3730a3',900:'#312e81' },
        mint:  { 50:'#ecfdf5',100:'#d1fae5',200:'#a7f3d0',300:'#6ee7b7',400:'#34d399',500:'#10b981',600:'#059669',700:'#047857',800:'#065f46',900:'#064e3b' }
      }
    });
  </script>

  <style>
    :root{ color-scheme: light; }
    body { font-family: Inter, system-ui, -apple-system, Segoe UI, Roboto, Arial; }

    /* Header logos */
    .logo-ring{ box-shadow: 0 12px 28px rgba(15,23,42,.16), 0 0 0 7px rgba(255,255,255,.28); }
    .logo-halo{ background: linear-gradient(135deg, rgba(99,102,241,.38), rgba(16,185,129,.38)); filter: blur(14px); opacity:.60; }

    /* ✅ Important: ne pas casser les layouts dashboard */
    header.site-header{ position: relative; z-index: 10; }
  </style>

  <?= $EXTRA_HEAD ?>
</head>

<body class="<?= h($BODY_CLASS) ?>" <?= $BODY_ATTRS ?>>

<?php if ($SHOW_HEADER): ?>
<header class="site-header bg-gradient-to-r from-brand-700 to-mint-600 text-white">
  <div class="max-w-6xl mx-auto px-6 py-5 flex justify-between items-center gap-4">
    <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight flex items-center gap-3">
      <i class="fa-solid <?= h($HEADER_ICON) ?> text-3xl"></i> <?= h($HEADER_TITLE) ?>
    </h1>

    <div class="flex items-center gap-3 sm:gap-4">
      <?php foreach ($LOGOS as $i => $src): ?>
        <div class="relative">
          <div class="pointer-events-none absolute -inset-1 rounded-full logo-halo"></div>
          <div class="relative w-14 h-14 sm:w-16 sm:h-16 md:w-[72px] md:h-[72px]
                      rounded-full bg-white border border-white/85 overflow-hidden grid place-items-center logo-ring">
            <img src="<?= h($src) ?>" alt="Logo <?= (int)($i+1) ?>" class="w-full h-full object-cover" loading="lazy">
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</header>
<?php endif; ?>

<?php if (!empty($_SESSION['error'])): ?>
  <script>Swal.fire({ icon:'error', title:'Erreur', text: <?= json_encode($_SESSION['error']) ?> });</script>
<?php endif; ?>
<?php if (!empty($_SESSION['info'])): ?>
  <script>Swal.fire({ icon:'info', title:'Information', text: <?= json_encode($_SESSION['info']) ?> });</script>
<?php endif; ?>

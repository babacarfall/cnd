<?php
use App\Services\Csrf;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>CORNEE_SI • Connexion</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/alpinejs/3.13.1/cdn.min.js" defer></script>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

  <script>
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: { sans: ['Inter','ui-sans-serif','system-ui','-apple-system'] },
          colors: {
            brand: { 50:'#eef2ff',100:'#e0e7ff',200:'#c7d2fe',300:'#a5b4fc',400:'#818cf8',500:'#6366f1',600:'#4f46e5',700:'#4338ca',800:'#3730a3',900:'#312e81' },
            mint:  { 50:'#ecfdf5',100:'#d1fae5',200:'#a7f3d0',300:'#6ee7b7',400:'#34d399',500:'#10b981',600:'#059669',700:'#047857',800:'#065f46',900:'#064e3b' }
          },
          boxShadow: {
            card: '0 10px 35px rgba(2,6,23,.10)',
            glow: '0 0 0 2px rgba(99,102,241,.16), 0 15px 45px rgba(99,102,241,.35)'
          }
        }
      }
    }
  </script>

  <style>
    :root{ color-scheme: light; }
    body { font-family: Inter, system-ui, -apple-system, Segoe UI, Roboto, Arial; }
    .glass{ background: linear-gradient(180deg, rgba(255,255,255,.9), rgba(255,255,255,.85)); backdrop-filter: blur(14px); }
    .input-icon { pointer-events:none; }

    /* ✅ Logos cercle blanc premium (plus grands) */
    .logo-ring {
      box-shadow:
        0 12px 28px rgba(15, 23, 42, .16),
        0 0 0 7px rgba(255,255,255,.28);
    }
    .logo-halo {
      background: linear-gradient(135deg, rgba(99,102,241,.38), rgba(16,185,129,.38));
      filter: blur(14px);
      opacity: .60;
    }
  </style>
</head>

<body class="min-h-screen flex flex-col bg-gradient-to-br from-white via-slate-50 to-brand-50">

<header class="bg-gradient-to-r from-brand-700 to-mint-600 text-white">
  <div class="max-w-6xl mx-auto px-6 py-5 flex justify-between items-center gap-4">
    <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight flex items-center gap-3">
      <i class="fa-solid fa-eye text-3xl"></i> CORNEE_SI — CNDT Sénégal
    </h1>

    <!-- ✅ 3 logos plus grands, image pleine taille -->
    <div class="flex items-center gap-3 sm:gap-4">
      <?php
        $logos = [
          '/assets/img/cndt.png',
        ];
      ?>
      <?php foreach ($logos as $i => $src): ?>
        <div class="relative">
          <div class="pointer-events-none absolute -inset-1 rounded-full logo-halo"></div>

          <!-- ✅ Taille augmentée -->
          <div class="relative w-14 h-14 sm:w-16 sm:h-16 md:w-[72px] md:h-[72px]
                      rounded-full bg-white border border-white/85 overflow-hidden grid place-items-center logo-ring">
            <img
              src="<?= htmlspecialchars($src) ?>"
              alt="Logo <?= $i+1 ?>"
              class="w-full h-full object-cover"
              loading="lazy">
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</header>

<main class="flex-1 flex items-center justify-center py-10 px-4">
  <?php if (!empty($_SESSION['error'])): ?>
    <script>Swal.fire({ icon:'error', title:'Erreur', text: <?= json_encode($_SESSION['error']) ?> });</script>
  <?php endif; ?>
  <?php if (!empty($_SESSION['info'])): ?>
    <script>Swal.fire({ icon:'info', title:'Information', text: <?= json_encode($_SESSION['info']) ?> });</script>
  <?php endif; ?>
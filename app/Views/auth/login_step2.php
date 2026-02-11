<?php
use App\Services\Csrf;

$twofa = $_SESSION['2fa_user']['twofa'] ?? 'EMAIL';

$error = trim((string)($_SESSION['flash_error'] ?? ''));
$info  = trim((string)($_SESSION['flash_info'] ?? ''));

$expiresAt = (int)($_SESSION['2fa_expires_at'] ?? 0);
$now       = time();
$remain    = max(0, $expiresAt - $now);
?>
<div class="w-full max-w-xl relative">
  <div class="absolute -inset-4 bg-gradient-to-tr from-brand-200 via-mint-200 to-brand-100 rounded-3xl blur-2xl opacity-70"></div>

  <div class="relative glass border border-white/70 rounded-3xl p-8 shadow-card">
    <div class="flex items-center gap-4 mb-3">
      <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-brand-600 to-mint-600 text-white grid place-items-center text-lg font-extrabold shadow-glow">CNDT</div>
      <div>
        <h2 class="text-2xl font-black leading-tight tracking-tight">Vérification du code</h2>
        <p class="text-sm text-slate-600">Saisissez le code reçu par <strong><?= htmlspecialchars($twofa) ?></strong>.</p>
      </div>
    </div>

    <?php if ($error !== ''): ?>
      <p class="mb-5 text-sm font-semibold text-rose-700">
        <i class="fa-solid fa-triangle-exclamation me-2"></i><?= htmlspecialchars($error) ?>
      </p>
    <?php elseif ($info !== ''): ?>
      <p class="mb-5 text-sm font-semibold text-emerald-700">
        <i class="fa-solid fa-circle-check me-2"></i><?= htmlspecialchars($info) ?>
      </p>
    <?php else: ?>
      <div class="mb-5 text-xs text-slate-500">
        <i class="fa-solid fa-clock me-2 text-slate-400"></i>
        Le code est valable 3 minutes.
      </div>
    <?php endif; ?>

    <!-- Countdown premium -->
    <div class="mb-6">
      <div id="cdWrap"
           class="rounded-2xl border border-slate-200 bg-white/70 backdrop-blur px-4 py-4 shadow-sm transition">
        <div class="flex items-center gap-3">
          <div id="cdDot"
               class="w-12 h-12 rounded-2xl grid place-items-center text-white shadow-glow transition"
               style="background: linear-gradient(135deg, #059669, #047857);">
            <i id="cdIcon" class="fa-solid fa-hourglass-half"></i>
          </div>

          <div class="flex-1 min-w-0">
            <div class="flex items-center justify-between gap-3">
              <div class="min-w-0">
                <div id="cdTitle" class="text-sm font-extrabold text-slate-900 leading-tight">
                  Validité du code
                </div>
                <div id="cdSub" class="text-xs text-slate-500 mt-0.5">
                  Expire automatiquement — renvoi disponible après expiration.
                </div>
              </div>

              <div id="cdBadge"
                   class="shrink-0 px-3 py-1.5 rounded-xl text-xs font-black tabular-nums border transition"
                   style="border-color: rgba(5,150,105,.25); color:#047857; background: rgba(5,150,105,.08);">
                <span id="cdText" class="me-1">reste</span>
                <span id="cdTime">--:--</span>
              </div>
            </div>

            <div class="mt-3">
              <div class="h-2.5 rounded-full bg-slate-200 overflow-hidden">
                <div id="cdBar"
                     class="h-full rounded-full transition-all"
                     style="width:0%; background: linear-gradient(90deg, #059669, #047857); box-shadow: 0 8px 18px rgba(5,150,105,.25);">
                </div>
              </div>

              <div class="mt-2 flex items-center justify-between text-[11px]">
                <span class="text-slate-500">03:00</span>
                <span id="cdState" class="font-semibold" style="color:#047857;">OK</span>
                <span class="text-slate-500">00:00</span>
              </div>
            </div>
          </div>
        </div>

        <div id="cdAlert"
             class="mt-3 hidden text-xs font-semibold"
             style="color:#9f1239;">
          <i class="fa-solid fa-triangle-exclamation me-2"></i>
          Attention : il reste moins d’une minute.
        </div>
      </div>
    </div>

    <!-- FORM 1 -->
    <form method="POST" action="/login/code" class="space-y-5" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(Csrf::token()) ?>">

      <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1">
          Code <span class="text-rose-600">*</span>
        </label>
        <div class="relative">
          <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400 input-icon">
            <i class="fa-solid fa-shield-halved"></i>
          </span>
          <input type="text" name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6" required
                 class="w-full rounded-xl border border-slate-200 focus:border-brand-500 focus:ring-4 focus:ring-brand-500/15 pl-10 pr-12 py-3 outline-none bg-white"
                 placeholder="123456" autocomplete="one-time-code">
        </div>
      </div>

      <button type="submit"
              class="w-full rounded-xl py-3 font-semibold text-white bg-gradient-to-r from-brand-600 to-mint-600 hover:from-brand-500 hover:to-mint-500 shadow-glow transition">
        Vérifier le code
      </button>
    </form>

    <!-- FORM 2 -->
    <form method="POST" action="/login/resend" class="mt-3">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(Csrf::token()) ?>">
      <button id="resendBtn"
              type="submit"
              class="w-full rounded-xl py-3 font-semibold border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 transition disabled:opacity-50 disabled:cursor-not-allowed">
        <span id="resendText">Renvoyer le code</span>
      </button>
    </form>

    <!-- ✅ Petit hint : email d’alerte connexion -->
    <div class="mt-4 text-xs text-slate-500">
      <i class="fa-solid fa-envelope me-2 text-slate-400"></i>
      Après validation, un email de confirmation de connexion peut être envoyé avec les détails (IP / navigateur).
    </div>
  </div>
</div>

<script>
(function(){
  const total = 180;
  let remain  = <?= (int)$remain ?>;

  const cdTime  = document.getElementById('cdTime');
  const cdText  = document.getElementById('cdText');
  const cdBar   = document.getElementById('cdBar');
  const cdDot   = document.getElementById('cdDot');
  const cdIcon  = document.getElementById('cdIcon');
  const cdBadge = document.getElementById('cdBadge');
  const cdState = document.getElementById('cdState');
  const cdAlert = document.getElementById('cdAlert');

  const resendBtn  = document.getElementById('resendBtn');
  const resendText = document.getElementById('resendText');

  function pad(n){ return (n<10?'0':'') + n; }

  const themes = {
    ok: {
      bar:   'linear-gradient(90deg, #059669, #047857)',
      dot:   'linear-gradient(135deg, #059669, #047857)',
      badgeBorder: 'rgba(5,150,105,.25)',
      badgeBg:     'rgba(5,150,105,.08)',
      badgeText:   '#047857',
      stateColor:  '#047857',
      stateLabel:  'OK',
      icon:        'fa-hourglass-half',
      alert:       false
    },
    danger: {
      bar:   'linear-gradient(90deg, #ef4444, #fb7185)',
      dot:   'linear-gradient(135deg, #ef4444, #fb7185)',
      badgeBorder: 'rgba(239,68,68,.28)',
      badgeBg:     'rgba(239,68,68,.10)',
      badgeText:   '#9f1239',
      stateColor:  '#9f1239',
      stateLabel:  'Urgent',
      icon:        'fa-triangle-exclamation',
      alert:       true
    },
    expired: {
      bar:   'linear-gradient(90deg, #94a3b8, #cbd5e1)',
      dot:   'linear-gradient(135deg, #64748b, #94a3b8)',
      badgeBorder: 'rgba(100,116,139,.25)',
      badgeBg:     'rgba(100,116,139,.10)',
      badgeText:   '#334155',
      stateColor:  '#334155',
      stateLabel:  'Expiré',
      icon:        'fa-rotate-right',
      alert:       false
    }
  };

  function applyTheme(t){
    cdBar.style.background = t.bar;
    cdDot.style.background = t.dot;
    cdBadge.style.borderColor = t.badgeBorder;
    cdBadge.style.background = t.badgeBg;
    cdBadge.style.color = t.badgeText;
    cdState.style.color = t.stateColor;
    cdState.textContent = t.stateLabel;
    cdIcon.className = 'fa-solid ' + t.icon;
    if (t.alert) cdAlert.classList.remove('hidden');
    else cdAlert.classList.add('hidden');
  }

  function setResendEnabled(enabled){
    resendBtn.disabled = !enabled;
    resendText.textContent = enabled ? 'Renvoyer le code' : 'Renvoyer (après expiration)';
  }

  function render(){
    const mm = Math.floor(remain / 60);
    const ss = remain % 60;

    cdTime.textContent = pad(mm) + ':' + pad(ss);

    const pct = Math.max(0, Math.min(100, ((total - remain) / total) * 100));
    cdBar.style.width = pct + '%';

    if (remain <= 0){
      cdText.textContent = 'expiré';
      applyTheme(themes.expired);
      setResendEnabled(true);
      return;
    }

    setResendEnabled(false);

    if (remain <= 60) applyTheme(themes.danger);
    else applyTheme(themes.ok);
  }

  render();

  if (remain > 0) {
    const timer = setInterval(() => {
      remain--;
      render();
      if (remain <= 0) clearInterval(timer);
    }, 1000);
  }
})();
</script>

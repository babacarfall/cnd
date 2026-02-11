<?php
use App\Services\Csrf;

function champ(string $name, string $label, string $icon, bool $required = true, string $type = 'text', string $extra = ''): void {
  echo '<div class="mb-5">';
  echo '  <label class="block text-sm font-semibold text-slate-700 mb-1">' . htmlspecialchars($label)
       . ($required ? ' <span class="text-rose-600">*</span>' : '')
       . '</label>';
  echo '  <div class="relative">';
  echo '    <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400 input-icon">';
  echo '      <i class="fa-solid ' . $icon . '"></i>';
  echo '    </span>';
  echo '    <input ' . ($required ? 'required ' : '') . 'type="' . $type . '" name="' . $name . '" ' . $extra
       . ' class="w-full rounded-xl border border-slate-200 focus:border-brand-500 focus:ring-4 focus:ring-brand-500/15 pl-10 pr-12 py-3 outline-none bg-white">';
  echo '  </div>';
  echo '</div>';
}

$error = trim((string)($_SESSION['flash_error'] ?? ''));
$info  = trim((string)($_SESSION['flash_info'] ?? ''));
?>
<div class="w-full max-w-xl relative">
  <div class="absolute -inset-4 bg-gradient-to-tr from-brand-200 via-mint-200 to-brand-100 rounded-3xl blur-2xl opacity-70"></div>

  <div class="relative glass border border-white/70 rounded-3xl p-8 shadow-card">
    <div class="flex items-center gap-4 mb-3">
      <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-brand-600 to-mint-600 text-white grid place-items-center text-lg font-extrabold shadow-glow">CNDT</div>
      <div>
        <h2 class="text-2xl font-black leading-tight tracking-tight">Espace sécurisé de connexion</h2>
        <p class="text-sm text-slate-600">Identifiez-vous avec votre email ou téléphone, puis validez par 2FA.</p>
      </div>
    </div>

    <?php if ($error !== ''): ?>
      <p class="mb-6 text-sm font-semibold text-rose-700">
        <i class="fa-solid fa-triangle-exclamation me-2"></i><?= htmlspecialchars($error) ?>
      </p>
    <?php elseif ($info !== ''): ?>
      <p class="mb-6 text-sm font-semibold text-emerald-700">
        <i class="fa-solid fa-circle-check me-2"></i><?= htmlspecialchars($info) ?>
      </p>
    <?php else: ?>
      <div class="mb-6 text-xs text-slate-500">
        <i class="fa-solid fa-shield-heart me-2 text-slate-400"></i>
        Conseil : utilisez une adresse email fiable et un mot de passe fort.
      </div>
    <?php endif; ?>

    <form method="POST" class="space-y-5" autocomplete="off" x-data="pwdMeter()">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(Csrf::token()) ?>">
      <?php champ('identifiant', 'Email ou Téléphone (+221…)', 'fa-user'); ?>

      <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1">
          Mot de passe <span class="text-rose-600">*</span>
        </label>
        <div class="relative">
          <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400 input-icon">
            <i class="fa-solid fa-lock"></i>
          </span>
          <input :type="show ? 'text' : 'password'"
                 x-model="pwd"
                 @keyup="caps=$event.getModifierState && $event.getModifierState('CapsLock')"
                 @input="strength()"
                 name="password"
                 minlength="6"
                 required
                 class="w-full rounded-xl border border-slate-200 focus:border-brand-500 focus:ring-4 focus:ring-brand-500/15 pl-10 pr-12 py-3 outline-none bg-white"
                 placeholder="••••••••">
          <button type="button" @click="show=!show" class="absolute inset-y-0 right-0 px-3 text-slate-500 hover:text-slate-700">
            <span x-text="show ? '🙈' : '👁️'"></span>
          </button>
        </div>
        <div class="mt-2 h-1.5 rounded-full bg-slate-200 overflow-hidden">
          <div :style="`width:${score}%`" :class="bar" class="h-full transition-all"></div>
        </div>
        <div class="flex justify-between text-[11px] mt-1">
          <span :class="score>=40?'text-emerald-600':'text-slate-500'">Sécurité: <strong x-text="label"></strong></span>
          <span x-show="caps" class="text-amber-600">Verr. Maj activé</span>
        </div>
      </div>

      <div>
        <label class="text-sm font-semibold text-slate-700">Recevoir le code (2FA)</label>
        <div class="mt-2 grid grid-cols-2 gap-3">
          <!-- ✅ EMAIL par défaut -->
          <label class="group cursor-pointer">
            <input type="radio" name="twofa_method" value="EMAIL" class="peer sr-only" checked>
            <div class="rounded-xl border border-slate-200 peer-checked:border-mint-600 peer-checked:shadow-glow bg-white hover:bg-slate-50 p-3 flex items-center gap-3 transition">
              <span class="rounded-lg bg-mint-50 text-mint-700 p-2"><i class="fa-solid fa-envelope"></i></span>
              <div class="flex-1">
                <div class="text-sm font-semibold text-slate-800">Email</div>
                <div class="text-xs text-slate-500">Gmail, Outlook, Yahoo…</div>
              </div>
              <div class="opacity-0 peer-checked:opacity-100 transition"><i class="fa-solid fa-check text-mint-700"></i></div>
            </div>
          </label>

          <label class="group cursor-pointer">
            <input type="radio" name="twofa_method" value="SMS" class="peer sr-only">
            <div class="rounded-xl border border-slate-200 peer-checked:border-brand-500 peer-checked:shadow-glow bg-white hover:bg-slate-50 p-3 flex items-center gap-3 transition">
              <span class="rounded-lg bg-brand-50 text-brand-600 p-2"><i class="fa-solid fa-comment-sms"></i></span>
              <div class="flex-1">
                <div class="text-sm font-semibold text-slate-800">SMS</div>
                <div class="text-xs text-slate-500">Via Orange</div>
              </div>
              <div class="opacity-0 peer-checked:opacity-100 transition"><i class="fa-solid fa-check text-brand-600"></i></div>
            </div>
          </label>
        </div>
      </div>

      <button formaction="/login" formmethod="POST" type="submit"
              class="w-full rounded-xl py-3 font-semibold text-white bg-gradient-to-r from-brand-600 to-mint-600 hover:from-brand-500 hover:to-mint-500 shadow-glow transition">
        Se connecter
      </button>
    </form>
  </div>
</div>

<script>
  function pwdMeter(){
    return {
      show:false, pwd:'', score:0, label:'faible', caps:false,
      get bar(){ return this.score>=70 ? 'bg-emerald-500' : (this.score>=40 ? 'bg-amber-500' : 'bg-rose-500'); },
      strength(){
        const p=this.pwd; let s=0;
        if (p.length>=6) s+=20;
        if (p.length>=10) s+=20;
        if (/[A-Z]/.test(p)) s+=20;
        if (/[a-z]/.test(p)) s+=15;
        if (/[0-9]/.test(p)) s+=15;
        if (/[^A-Za-z0-9]/.test(p)) s+=10;
        this.score = Math.min(100,s);
        this.label = this.score>=70 ? 'fort' : (this.score>=40 ? 'moyen' : 'faible');
      }
    }
  }
</script>
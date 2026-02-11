<?php
declare(strict_types=1);

namespace App\Controllers;

use PDO;
use App\Services\SecurityHeaders;
use App\Services\Csrf;

final class PasswordSetupController
{
    public function __construct(private PDO $pdo) {}

    /** GET /password/setup?uid=..&code=..  → étape 1 (téléphone) */
    public function show(): void
    {
        SecurityHeaders::apply();
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $uid  = (int)($_GET['uid'] ?? 0);
        $code = trim((string)($_GET['code'] ?? ''));

        if ($uid <= 0 || $code === '') {
            http_response_code(400);
            exit('Lien invalide.');
        }

        if (!$this->isValidInvite($uid, $code)) {
            http_response_code(400);
            exit('Lien de création de mot de passe invalide ou expiré.');
        }

        Csrf::ensure();

        require __DIR__ . '/../Views/layout/head.php';
        echo $this->renderMain($uid, $code, '', 'phone', null);
        require __DIR__ . '/../Views/layout/foot.php';
    }

    /** POST /password/setup → étape 1 (verify_phone) ou étape 2 (save_password) */
    public function save(): void
    {
        SecurityHeaders::apply();
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        Csrf::validateOrFail($_POST['csrf'] ?? '');

        // IMPORTANT: on garde l'étape réellement postée pour éviter le bug "pwd validé trop tôt"
        $postedStage = (string)($_POST['stage'] ?? 'phone');

        $stage = $postedStage; // étape courante
        $uid   = (int)($_POST['uid'] ?? 0);
        $code  = trim((string)($_POST['code'] ?? ''));

        $error   = '';
        $phoneOk = null;

        if ($uid <= 0 || $code === '') {
            $error = 'Lien invalide.';
            $stage = 'phone';
        } elseif (!$this->isValidInvite($uid, $code)) {
            $error = 'Lien invalide ou expiré.';
            $stage = 'phone';
        }

        $u = null;
        if ($error === '') {
            $u = $this->findUser($uid);
            if (!$u) {
                $error = 'Utilisateur introuvable.';
                $stage = 'phone';
            }
        }

        /**
         * =========================
         * Étape 1 : Téléphone
         * =========================
         * BUT: si OK, on passe à l'étape pwd (Rendu) SANS valider le mot de passe dans la même requête.
         */
        if ($error === '' && $postedStage === 'phone') {
            $phone = $this->normalizePhone((string)($_POST['telephone'] ?? ''));
            if ($phone === '') {
                $error = 'Veuillez saisir un numéro valide (9 chiffres SN).';
                $stage = 'phone';
            } else {
                $stored = $this->normalizePhone((string)($u['telephone'] ?? ''));
                if ($stored === '' || $stored !== $phone) {
                    $error = 'Le numéro ne correspond pas à celui enregistré.';
                    $stage = 'phone';
                } else {
                    // Succès: on bascule à l'étape mot de passe (RENDER seulement)
                    $stage   = 'pwd';
                    $phoneOk = $phone;
                }
            }
        }

        /**
         * =========================
         * Étape 2 : Mot de passe
         * =========================
         * On ne valide le mot de passe QUE si l'utilisateur a soumis réellement stage=pwd.
         */
        if ($error === '' && $postedStage === 'pwd') {
            // Vérification que la 1ère étape est ok
            $phoneOk = $this->normalizePhone((string)($_POST['telephone_ok'] ?? ''));
            $stored  = $this->normalizePhone((string)($u['telephone'] ?? ''));

            if ($phoneOk === '' || $stored === '' || $phoneOk !== $stored) {
                $error = 'Vérifiez d’abord votre numéro de téléphone.';
                $stage = 'phone';
            } else {
                $pass  = (string)($_POST['password'] ?? '');
                $pass2 = (string)($_POST['password_confirm'] ?? '');
                $err   = $this->validatePassword($pass, $pass2);

                if ($err !== '') {
                    $error = $err;
                    $stage = 'pwd';
                } else {
                    $hash = password_hash($pass, PASSWORD_DEFAULT);

                    $this->pdo->beginTransaction();
                    try {
                        $up = $this->pdo->prepare(
                            "UPDATE utilisateurs SET mot_de_passe_hash=:h WHERE id=:id LIMIT 1"
                        );
                        $up->execute([':h' => $hash, ':id' => $uid]);

                        $cons = $this->pdo->prepare("
                            UPDATE twofa_codes
                               SET `consommé`=1
                             WHERE utilisateur_id=:id
                               AND canal='EMAIL'
                               AND code=:c
                               AND `consommé`=0
                        ");
                        $cons->execute([':id' => $uid, ':c' => $code]);

                        $this->pdo->commit();
                    } catch (\Throwable $e) {
                        $this->pdo->rollBack();
                        $error = 'Erreur lors de la mise à jour du mot de passe.';
                        $stage = 'pwd';
                    }

                    if ($error === '') {
                        $_SESSION['info'] = 'Votre mot de passe a été défini avec succès. Vous pouvez vous connecter.';
                        header('Location: /login');
                        exit;
                    }
                }
            }
        }

        require __DIR__ . '/../Views/layout/head.php';
        echo $this->renderMain($uid, $code, $error, $stage, $phoneOk);
        require __DIR__ . '/../Views/layout/foot.php';
    }

    /* ==================== Helpers ==================== */

    private function validatePassword(string $pass, string $pass2): string
    {
        if ($pass === '' || mb_strlen($pass) < 8) {
            return 'Mot de passe trop court (min. 8 caractères).';
        }
        $hasUpper = (bool)preg_match('/[A-Z]/', $pass);
        $hasLower = (bool)preg_match('/[a-z]/', $pass);
        $hasDigit = (bool)preg_match('/[0-9]/', $pass);
        if (!($hasUpper && $hasLower && $hasDigit)) {
            return "Le mot de passe doit contenir au moins une majuscule, une minuscule et un chiffre.";
        }
        if ($pass !== $pass2) {
            return 'Les mots de passe ne correspondent pas.';
        }
        return '';
    }

    private function isValidInvite(int $uid, string $code): bool
    {
        $st = $this->pdo->prepare("
            SELECT 1
              FROM twofa_codes
             WHERE utilisateur_id=:id
               AND canal='EMAIL'
               AND code=:c
               AND `consommé`=0
               AND expire_le > NOW()
             LIMIT 1
        ");
        $st->execute([':id' => $uid, ':c' => $code]);
        return (bool)$st->fetchColumn();
    }

    private function findUser(int $uid): ?array
    {
        $st = $this->pdo->prepare("SELECT * FROM utilisateurs WHERE id=:id LIMIT 1");
        $st->execute([':id' => $uid]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Normalise le téléphone pour SN:
     * - garde les chiffres
     * - si '221' en préfixe (12 chiffres), le retire
     * - résultat: 9 chiffres
     */
    private function normalizePhone(string $tel): string
    {
        $digits = preg_replace('/\D+/', '', $tel ?? '');
        if (strlen($digits) === 12 && str_starts_with($digits, '221')) {
            $digits = substr($digits, 3);
        }
        return (strlen($digits) === 9) ? $digits : '';
    }

    /**
     * Rendu du contenu principal UNIQUEMENT
     * $stage: 'phone' | 'pwd'
     * $phoneOk: null à l’étape 1, sinon le numéro validé (9 chiffres)
     */
    private function renderMain(int $uid, string $code, string $error, string $stage, ?string $phoneOk): string
    {
        $csrf = $_SESSION['csrf'] ?? '';

        $errHtml = $error
            ? '<div class="mb-4 p-3 rounded-xl border border-red-200 bg-red-50 text-red-700 flex gap-2 items-start">
                 <i class="fa-solid fa-circle-exclamation mt-0.5"></i>
                 <div>' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8') . '</div>
               </div>'
            : '';

        $isPhoneStep = ($stage === 'phone');
        $isPwdStep   = ($stage === 'pwd');

        $ctaIcon  = $isPhoneStep ? 'fa-shield-halved' : 'fa-check-circle';
        $ctaLabel = $isPhoneStep ? 'Vérifier le numéro' : 'Valider le mot de passe';

        $telDisplay = $phoneOk ? preg_replace('/(\d{2})(\d{3})(\d{2})(\d{2})/', '$1 $2 $3 $4', $phoneOk) : '';

        $csrfField = $csrf ? '<input type="hidden" name="csrf" value="' . htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') . '">' : '';

        $hiddenPhoneOk = ($isPwdStep && $phoneOk)
            ? '<input type="hidden" name="telephone_ok" value="' . htmlspecialchars($phoneOk, ENT_QUOTES, 'UTF-8') . '">'
            : '';

        $phoneSectionStyle = $isPhoneStep ? '' : 'style="display:none"';
        $pwdSectionStyle   = $isPwdStep   ? '' : 'style="display:none"';

        // Styles UI plus premium + couleurs du projet (vert/emerald/teal)
        $localStyle = <<<CSS
<style>
  .card{
    background:linear-gradient(180deg,#ffffff, #ffffff);
    border-radius:1.35rem;
    box-shadow:0 16px 45px rgba(2,6,23,.08);
    padding:1.25rem;
    position:relative;
    overflow:hidden;
  }
  .card:before{
    content:"";
    position:absolute; inset:-120px -120px auto auto;
    width:280px; height:280px;
    background:radial-gradient(circle at 30% 30%, rgba(20,184,166,.20), transparent 60%);
    filter:blur(0px);
    pointer-events:none;
  }
  .field{display:grid;gap:.45rem}
  .label{font-size:.86rem;font-weight:800;color:#334155}
  .input-wrap{position:relative}
  .input-wrap i{
    position:absolute;left:.95rem;top:50%;
    transform:translateY(-50%);
    color:#94a3b8;pointer-events:none
  }

  /* Inputs plus élégants */
  .input, select, textarea{
    width:100%;
    border:1px solid rgba(148,163,184,.45);
    border-radius:1.05rem;
    padding:.82rem 1rem .82rem 2.7rem;
    background:linear-gradient(180deg,#fff,#fbfdff);
    box-shadow:0 6px 18px rgba(2,6,23,.04);
    transition:.18s ease;
  }
  .input:hover, select:hover, textarea:hover{
    border-color:rgba(20,184,166,.55);
  }
  .input:focus, select:focus, textarea:focus{
    outline:none;
    border-color:#14b8a6;
    box-shadow:0 0 0 4px rgba(20,184,166,.18), 0 10px 24px rgba(13,148,136,.10);
  }

  .btn{
    display:inline-flex;align-items:center;gap:.55rem;
    font-weight:900;cursor:pointer;transition:.18s;
    border-radius:1.05rem;
  }
  .btn-primary{
    background:linear-gradient(135deg,#0f766e,#14b8a6);
    color:#fff;padding:.78rem 1.18rem;
    box-shadow:0 14px 30px rgba(13,148,136,.22);
  }
  .btn-primary:hover{
    transform:translateY(-1px);
    box-shadow:0 18px 36px rgba(13,148,136,.28);
  }
  .btn-primary:disabled{
    opacity:.75; cursor:not-allowed; transform:none;
  }

  .pill{
    display:inline-flex;align-items:center;gap:.35rem;
    padding:.28rem .62rem;border-radius:999px;
    font-size:.72rem;font-weight:900;
    border:1px solid rgba(20,184,166,.28);
    background:rgba(20,184,166,.10);
    color:#0f766e;
  }
  .step{display:flex;align-items:center;gap:.55rem;font-weight:950}
  .step .dot{
    width:30px;height:30px;border-radius:999px;display:grid;place-items:center
  }
  .dot-active{background:#14b8a6;color:#fff;box-shadow:0 14px 28px rgba(13,148,136,.25)}
  .dot-idle{border:2px solid #e2e8f0;color:#94a3b8;background:#fff}
</style>
CSS;

        $html = <<<HTML
{$localStyle}

<div class="w-full max-w-xl mx-auto card border border-emerald-200/50">
  <div class="flex items-center gap-3 mb-3">
    <div class="pill"><i class="fa-solid fa-key"></i> Activation</div>
    <div>
      <h1 class="text-2xl font-black text-emerald-600">Activer votre compte</h1>
      <p class="text-sm text-slate-600">1) Vérifiez votre téléphone • 2) Créez votre mot de passe</p>
    </div>
  </div>

  <div class="flex items-center gap-4 mb-4">
    <div class="step"><span class="dot {$this->dotClass($isPhoneStep)}">1</span><span>Téléphone</span></div>
    <i class="fa-solid fa-angles-right text-slate-400"></i>
    <div class="step"><span class="dot {$this->dotClass($isPwdStep)}">2</span><span>Mot de passe</span></div>
  </div>

  {$errHtml}

  <form method="post" action="/password/setup" class="space-y-4" id="setupForm" novalidate>
    {$csrfField}
    <input type="hidden" name="uid" value="{$uid}">
    <input type="hidden" name="code" value="{$this->e($code)}">
    <!-- IMPORTANT: stage reflète l'étape affichée -->
    <input type="hidden" name="stage" value="{$this->e($isPhoneStep ? 'phone' : 'pwd')}">
    {$hiddenPhoneOk}

    <!-- Étape 1 : Téléphone -->
    <div {$phoneSectionStyle}>
      <div class="field">
        <label class="label">Numéro de téléphone (9 chiffres Sénégal)</label>
        <div class="input-wrap">
          <i class="fa-solid fa-phone"></i>
          <input class="input" name="telephone" id="tel"
                 placeholder="77 000 00 00"
                 inputmode="numeric"
                 autocomplete="tel"
                 {$this->required($isPhoneStep)}>
        </div>
        <p class="text-xs text-slate-500">Le numéro doit correspondre à celui enregistré sur votre compte.</p>
      </div>
    </div>

    <!-- Étape 2 : Mot de passe -->
    <div {$pwdSectionStyle}>
      <div class="field mb-2">
        <label class="label">Téléphone vérifié</label>
        <div class="input-wrap">
          <i class="fa-solid fa-circle-check"></i>
          <input class="input bg-slate-50" value="{$this->e($telDisplay)}" readonly>
        </div>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="field">
          <label class="label">Nouveau mot de passe</label>
          <div class="input-wrap">
            <i class="fa-solid fa-lock"></i>
            <input class="input pr-10" type="password" name="password" id="pwd"
                   placeholder="Au moins 8 caractères" {$this->required($isPwdStep)}>
            <button type="button"
                    class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500"
                    id="togglePwd" aria-label="Afficher / masquer">
              <i class="fa-solid fa-eye"></i>
            </button>
          </div>
          <div class="mt-1 h-2 w-full rounded bg-slate-100 overflow-hidden">
            <div id="strengthBar" class="h-2" style="width:0%;background:#e2e8f0"></div>
          </div>
          <div id="strengthText" class="text-xs text-slate-500 mt-1"></div>
        </div>

        <div class="field">
          <label class="label">Confirmer le mot de passe</label>
          <div class="input-wrap">
            <i class="fa-solid fa-lock"></i>
            <input class="input pr-10" type="password" name="password_confirm" id="pwd2"
                   placeholder="Retapez le mot de passe" {$this->required($isPwdStep)}>
            <button type="button"
                    class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500"
                    id="togglePwd2" aria-label="Afficher / masquer">
              <i class="fa-solid fa-eye"></i>
            </button>
          </div>
        </div>
      </div>

      <p class="text-xs text-slate-500">• Au moins une majuscule, une minuscule et un chiffre</p>
    </div>

    <div class="flex items-center justify-between">
      <span class="text-xs text-slate-500">{$this->e($isPhoneStep ? '' : 'Étape finale : enregistrez votre mot de passe')}</span>
      <button class="btn btn-primary" id="submitBtn">
        <i class="fa-solid {$ctaIcon}"></i> {$this->e($ctaLabel)}
      </button>
    </div>
  </form>
</div>

<script>
  function toggle(h, inputId){
    const i = document.getElementById(inputId);
    const icon = h.querySelector("i");
    if(!i) return;
    if(i.type === "password"){ i.type="text"; icon.classList.replace("fa-eye","fa-eye-slash"); }
    else { i.type="password"; icon.classList.replace("fa-eye-slash","fa-eye"); }
  }
  document.getElementById("togglePwd")?.addEventListener("click", function(){ toggle(this, "pwd"); });
  document.getElementById("togglePwd2")?.addEventListener("click", function(){ toggle(this, "pwd2"); });

  // Force du mot de passe (affichage) — NE DOIT PAS BLOQUER l'étape téléphone
  const pwd = document.getElementById("pwd");
  const bar = document.getElementById("strengthBar");
  const txt = document.getElementById("strengthText");

  function strength(v){
    let s = 0;
    if(v.length >= 8) s++;
    if(/[A-Z]/.test(v)) s++;
    if(/[a-z]/.test(v)) s++;
    if(/[0-9]/.test(v)) s++;
    if(/[^A-Za-z0-9]/.test(v)) s++; // bonus
    return s; // 0..5
  }

  function paint(score){
    const pct = Math.min(100, score*20);
    if(bar){ bar.style.width = pct + "%"; }

    if(bar){
      // couleurs alignées projet (teal/emerald) + transitions douces
      let bg = "#e2e8f0";
      if(score >= 1) bg = "rgba(20,184,166,.25)";
      if(score >= 2) bg = "rgba(20,184,166,.35)";
      if(score >= 3) bg = "rgba(20,184,166,.55)";
      if(score >= 4) bg = "rgba(20,184,166,.75)";
      if(score >= 5) bg = "#14b8a6";
      bar.style.background = bg;
    }

    if(txt){
      const labels = ["","Faible","Moyenne","Bonne","Forte","Excellente"];
      txt.textContent = labels[score] || "";
    }
  }

  pwd?.addEventListener("input", (e)=>{ paint(strength(e.target.value||"")); });

  // Validation client (douce) — basée sur stage POSTÉ (hidden input)
  document.getElementById("setupForm")?.addEventListener("submit", function(e){
    const stage = (new FormData(this)).get("stage");

    if(stage === "phone"){
      const tel = (document.getElementById("tel")?.value||"").replace(/\\D+/g,"");
      if(tel.length !== 9){
        e.preventDefault();
        alert("Veuillez saisir un numéro de téléphone valide (9 chiffres).");
        return;
      }
    } else {
      const p1 = document.getElementById("pwd")?.value||"";
      const p2 = document.getElementById("pwd2")?.value||"";
      if(p1.length < 8){ e.preventDefault(); alert("Mot de passe trop court (min. 8)."); return; }
      if(!(/[A-Z]/.test(p1) && /[a-z]/.test(p1) && /[0-9]/.test(p1))){
        e.preventDefault(); alert("Le mot de passe doit contenir majuscule, minuscule et chiffre."); return;
      }
      if(p1 !== p2){ e.preventDefault(); alert("Les mots de passe ne correspondent pas."); return; }
    }

    document.getElementById("submitBtn")?.setAttribute("disabled","disabled");
  });
</script>
HTML;

        return $html;
    }

    private function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    private function required(bool $cond): string
    {
        return $cond ? 'required' : '';
    }

    private function dotClass(bool $active): string
    {
        return $active ? 'dot-active' : 'dot-idle';
    }
}
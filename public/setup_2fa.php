<?php
/**
 * AI Creative Studio — 2FA Setup (post-registration)
 */
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';

// Must have a pending session (just registered)
$pendingId = $_SESSION['pending_user_id'] ?? null;
if (!$pendingId) redirect('/login.php');

$error = '';
$step  = 'qr'; // qr → verify → done

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'setup') {
        $auth->generateTotpSecret((int)$pendingId);
        $step = 'qr';
    } elseif ($action === 'verify') {
        $code = trim($_POST['totp_code'] ?? '');
        if ($auth->verifyTotp((int)$pendingId, $code, isEnrollment: true)) {
            $auth->createSession((int)$pendingId);
            redirect('/index.php');
        } else {
            $error = 'Incorrect code. Please try again.';
        }
    } elseif ($action === 'skip') {
        // Allow skipping 2FA (not recommended; user prompted again on next login)
        $auth->createSession((int)$pendingId);
        redirect('/index.php');
    }
}

// Generate secret if not yet set
$user = $db->fetchOne('SELECT totp_secret FROM users WHERE id = :id', [':id' => $pendingId]);
if (!$user['totp_secret']) {
    $auth->generateTotpSecret((int)$pendingId);
    $user = $db->fetchOne('SELECT totp_secret FROM users WHERE id = :id', [':id' => $pendingId]);
}

$totpUri = $auth->getTotpUri((int)$pendingId);
$secret  = $user['totp_secret'];
?>
<!DOCTYPE html>
<html lang="en" data-theme="auto">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Set Up 2FA — <?= htmlspecialchars(APP_NAME) ?></title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
  <!-- QR code library (pure JS, no external network required) -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
  <style>
    :root{--c-bg:#0d0d10;--c-surface:#15151a;--c-border:#2a2a35;--c-accent:#e8ff47;--c-text:#e8e8f0;--c-muted:#6a6a80;--c-error:#f87171;--font-display:'Inter',system-ui,sans-serif;--font-mono:'JetBrains Mono',monospace;}
    @media(prefers-color-scheme:light){:root{--c-bg:#f2f2f5;--c-surface:#fff;--c-border:#d0d0dc;--c-text:#12121a;--c-muted:#7070a0;}}
    *{box-sizing:border-box;margin:0;padding:0;}
    body{font-family:var(--font-display);background:var(--c-bg);color:var(--c-text);min-height:100vh;display:grid;place-items:center;padding:24px;}
    .card{background:var(--c-surface);border:1px solid var(--c-border);border-radius:20px;padding:36px;width:100%;max-width:400px;}
    h1{font-size:1.4rem;font-weight:800;letter-spacing:-.03em;margin-bottom:6px;}
    .sub{font-size:.78rem;color:var(--c-muted);margin-bottom:24px;line-height:1.5;}
    .steps{display:flex;gap:8px;margin-bottom:24px;}
    .step-dot{width:8px;height:8px;border-radius:50%;background:var(--c-border);}
    .step-dot.active{background:var(--c-accent);}
    .qr-box{background:#fff;border-radius:12px;padding:16px;display:flex;justify-content:center;margin-bottom:16px;}
    #qrcode img{display:block;}
    .secret-box{background:#1e1e26;border:1px solid var(--c-border);border-radius:10px;padding:10px 14px;font-family:var(--font-mono);font-size:.82rem;letter-spacing:.1em;text-align:center;color:var(--c-muted);margin-bottom:20px;word-break:break-all;}
    .digit-row{display:flex;gap:6px;justify-content:center;margin-bottom:16px;}
    .digit-row input{width:44px;height:52px;text-align:center;font-family:var(--font-mono);font-size:1.3rem;background:#1e1e26;border:1px solid var(--c-border);border-radius:10px;color:var(--c-text);outline:none;}
    .digit-row input:focus{border-color:var(--c-accent);}
    .btn-primary{width:100%;background:var(--c-accent);color:#000;border:none;border-radius:12px;padding:12px;font-family:var(--font-display);font-size:.88rem;font-weight:700;cursor:pointer;}
    .btn-ghost{width:100%;background:none;border:1px solid var(--c-border);border-radius:12px;padding:10px;font-family:var(--font-display);font-size:.8rem;color:var(--c-muted);cursor:pointer;margin-top:8px;}
    .btn-ghost:hover{border-color:var(--c-muted);}
    .error{background:rgba(248,113,113,.1);border:1px solid rgba(248,113,113,.3);border-radius:10px;padding:10px 14px;font-size:.76rem;color:var(--c-error);margin-bottom:14px;}
    .instructions{font-size:.76rem;color:var(--c-muted);line-height:1.6;margin-bottom:16px;}
    .instructions ol{padding-left:16px;}
    .instructions li{margin-bottom:4px;}
  </style>
</head>
<body>
<div class="card">
  <h1>Secure your account</h1>
  <div class="sub">Set up two-factor authentication with Google or Microsoft Authenticator.</div>

  <div class="steps">
    <div class="step-dot active"></div>
    <div class="step-dot active"></div>
    <div class="step-dot"></div>
  </div>

  <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

  <div class="instructions">
    <ol>
      <li>Install <strong>Google Authenticator</strong> or <strong>Microsoft Authenticator</strong></li>
      <li>Tap <strong>+</strong> and scan the QR code below</li>
      <li>Enter the 6-digit code to confirm</li>
    </ol>
  </div>

  <div class="qr-box"><div id="qrcode"></div></div>
  <div class="secret-box" title="Manual entry key"><?= htmlspecialchars($secret) ?></div>

  <form method="POST" id="verify-form">
    <input type="hidden" name="action" value="verify">
    <input type="hidden" name="totp_code" id="totp-hidden">
    <div class="digit-row" id="digits">
      <?php for ($i=0;$i<6;$i++): ?>
      <input type="text" maxlength="1" inputmode="numeric" pattern="[0-9]" class="d">
      <?php endfor; ?>
    </div>
    <button class="btn-primary" type="submit">Verify & Activate →</button>
  </form>

  <form method="POST">
    <input type="hidden" name="action" value="skip">
    <button class="btn-ghost" type="submit">Skip for now (not recommended)</button>
  </form>
</div>

<script>
// Render QR code
new QRCode(document.getElementById('qrcode'), {
  text: <?= json_encode($totpUri) ?>,
  width: 180, height: 180,
  colorDark: '#000000', colorLight: '#ffffff',
  correctLevel: QRCode.CorrectLevel.M
});

// Digit input handling
const inputs = document.querySelectorAll('.d');
inputs.forEach((inp, i) => {
  inp.addEventListener('input', e => {
    const v = e.target.value.replace(/\D/,'');
    e.target.value = v;
    if (v && i < 5) inputs[i+1].focus();
    if ([...inputs].every(d => d.value)) {
      document.getElementById('totp-hidden').value = [...inputs].map(d => d.value).join('');
      document.getElementById('verify-form').submit();
    }
  });
  inp.addEventListener('keydown', e => {
    if (e.key === 'Backspace' && !e.target.value && i > 0) inputs[i-1].focus();
  });
  inp.addEventListener('paste', e => {
    e.preventDefault();
    const p = e.clipboardData.getData('text').replace(/\D/g,'').slice(0,6);
    p.split('').forEach((c,j) => { if(inputs[j]) inputs[j].value=c; });
    if (p.length === 6) {
      document.getElementById('totp-hidden').value = p;
      document.getElementById('verify-form').submit();
    }
  });
});
inputs[0].focus();
</script>
</body>
</html>

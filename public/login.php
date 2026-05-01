<?php
/**
 * AI Creative Studio — Login Page
 */
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';

if ($auth->isAuthenticated()) {
    redirect('/index.php');
}

$step    = $_SESSION['pending_user_id'] ?? null ? 'totp' : 'login';
$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'login') {
        // Step 1: credentials
        $captchaOk = $captcha->verify($_POST['captcha_token'] ?? '', $_POST['captcha_answer'] ?? '');
        if (!$captchaOk) {
            $error = 'Incorrect CAPTCHA. Please try again.';
        } else {
            try {
                $user = $auth->verifyCredentials(
                    $_POST['email'] ?? '',
                    $_POST['password'] ?? '',
                    $_SERVER['REMOTE_ADDR']
                );
                if (!$user) {
                    $error = 'Invalid email or password.';
                } elseif ($user['totp_enabled']) {
                    $auth->createPendingSession($user['id']);
                    $step = 'totp';
                } else {
                    $auth->createSession($user['id']);
                    redirect('/index.php');
                }
            } catch (\RuntimeException $e) {
                $error = $e->getMessage();
            }
        }
    } elseif ($action === 'totp') {
        $pendingId = $_SESSION['pending_user_id'] ?? null;
        if (!$pendingId) {
            $error = 'Session expired. Please log in again.';
            $step  = 'login';
        } else {
            $code = trim($_POST['totp_code'] ?? '');
            if ($auth->verifyTotp((int)$pendingId, $code)) {
                $auth->createSession((int)$pendingId);
                redirect('/index.php');
            } else {
                $error = 'Incorrect authenticator code. Please try again.';
                $step  = 'totp';
            }
        }
    }
}

// Generate fresh CAPTCHA for login step
$captchaData = ($step === 'login') ? $captcha->generate() : null;
?>
<!DOCTYPE html>
<html lang="en" data-theme="auto">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign In — <?= htmlspecialchars(APP_NAME) ?></title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
  <style>
    :root {
      --c-bg: #0d0d10; --c-surface: #15151a; --c-border: #2a2a35;
      --c-accent: #e8ff47; --c-text: #e8e8f0; --c-muted: #6a6a80;
      --c-error: #f87171; --r: 14px;
      --font-display: 'Inter', system-ui, sans-serif;
      --font-mono: 'JetBrains Mono', monospace;
    }
    @media (prefers-color-scheme: light) {
      :root { --c-bg: #f2f2f5; --c-surface: #ffffff; --c-border: #d0d0dc; --c-text: #12121a; --c-muted: #7070a0; }
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: var(--font-display);
      background: var(--c-bg); color: var(--c-text);
      min-height: 100vh;
      display: grid; place-items: center;
      padding: 24px;
    }
    .card {
      background: var(--c-surface);
      border: 1px solid var(--c-border);
      border-radius: 20px;
      padding: 36px;
      width: 100%; max-width: 380px;
    }
    .brand {
      display: flex; align-items: center; gap: 8px;
      font-size: 1.1rem; font-weight: 800;
      margin-bottom: 28px;
    }
    .dot { width: 10px; height: 10px; border-radius: 50%; background: var(--c-accent); box-shadow: 0 0 8px var(--c-accent); }
    h1 { font-size: 1.5rem; font-weight: 800; letter-spacing: -.03em; margin-bottom: 4px; }
    .sub { font-size: .8rem; color: var(--c-muted); margin-bottom: 24px; }
    .field { margin-bottom: 14px; }
    .field label { display: block; font-size: .7rem; font-weight: 600; color: var(--c-muted); margin-bottom: 5px; letter-spacing: .06em; text-transform: uppercase; }
    .field input {
      width: 100%;
      background: #1e1e26;
      border: 1px solid var(--c-border);
      border-radius: var(--r);
      padding: 10px 14px;
      color: var(--c-text);
      font-family: var(--font-display);
      font-size: .85rem;
      outline: none;
      transition: border-color .2s;
    }
    .field input:focus { border-color: var(--c-accent); }
    .captcha-row {
      display: flex; align-items: center; gap: 12px;
      background: #1e1e26;
      border: 1px solid var(--c-border);
      border-radius: var(--r);
      padding: 10px 14px;
    }
    .captcha-q { font-family: var(--font-mono); font-size: .85rem; flex: 1; }
    .captcha-ans {
      width: 80px; background: transparent; border: none;
      border-left: 1px solid var(--c-border);
      padding: 0 0 0 12px;
      color: var(--c-text);
      font-family: var(--font-mono);
      font-size: .85rem;
      outline: none;
    }
    .submit-btn {
      width: 100%;
      background: var(--c-accent); color: #000;
      border: none; border-radius: var(--r);
      padding: 12px;
      font-family: var(--font-display);
      font-size: .9rem; font-weight: 700;
      cursor: pointer;
      margin-top: 8px;
      transition: opacity .2s;
    }
    .submit-btn:hover { opacity: .85; }
    .error {
      background: rgba(248,113,113,.1);
      border: 1px solid rgba(248,113,113,.3);
      border-radius: var(--r);
      padding: 10px 14px;
      font-size: .78rem;
      color: var(--c-error);
      margin-bottom: 14px;
    }
    .alt-link { text-align: center; margin-top: 16px; font-size: .78rem; color: var(--c-muted); }
    .alt-link a { color: var(--c-accent); text-decoration: none; }
    .totp-digits {
      display: flex; gap: 6px; justify-content: center; margin: 12px 0;
    }
    .totp-digits input {
      width: 44px; height: 56px;
      text-align: center;
      font-family: var(--font-mono);
      font-size: 1.4rem;
      background: #1e1e26;
      border: 1px solid var(--c-border);
      border-radius: var(--r);
      color: var(--c-text);
      outline: none;
    }
    .totp-digits input:focus { border-color: var(--c-accent); }
  </style>
</head>
<body>
<div class="card">
  <div class="brand"><div class="dot"></div><?= htmlspecialchars(APP_NAME) ?></div>

  <?php if ($step === 'login'): ?>
    <h1>Welcome back</h1>
    <div class="sub">Sign in to your studio.</div>

    <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="POST">
      <input type="hidden" name="action" value="login">
      <input type="hidden" name="captcha_token" value="<?= htmlspecialchars($captchaData['token']) ?>">

      <div class="field">
        <label>Email</label>
        <input type="email" name="email" autocomplete="username" required autofocus>
      </div>
      <div class="field">
        <label>Password</label>
        <input type="password" name="password" autocomplete="current-password" required>
      </div>
      <div class="field">
        <label>Security Check</label>
        <div class="captcha-row">
          <span class="captcha-q"><?= htmlspecialchars($captchaData['question']) ?></span>
          <input class="captcha-ans" type="number" name="captcha_answer" placeholder="?" required>
        </div>
      </div>

      <button class="submit-btn" type="submit">Continue →</button>
    </form>

    <div class="alt-link">
      No account? <a href="register.php">Create one</a>
    </div>

  <?php elseif ($step === 'totp'): ?>
    <h1>Two-Factor Auth</h1>
    <div class="sub">Enter the 6-digit code from your authenticator app.</div>

    <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="POST" id="totp-form">
      <input type="hidden" name="action" value="totp">
      <input type="hidden" name="totp_code" id="totp-hidden">

      <div class="totp-digits" id="totp-digits">
        <?php for ($i = 0; $i < 6; $i++): ?>
        <input type="text" maxlength="1" inputmode="numeric" pattern="[0-9]"
               class="digit-input" data-idx="<?= $i ?>">
        <?php endfor; ?>
      </div>

      <button class="submit-btn" type="submit">Verify →</button>
    </form>

    <div class="alt-link"><a href="login.php">← Back to login</a></div>

    <script>
    const inputs = document.querySelectorAll('.digit-input');
    inputs.forEach((inp, i) => {
      inp.addEventListener('input', e => {
        const v = e.target.value.replace(/\D/g, '');
        e.target.value = v;
        if (v && i < 5) inputs[i+1].focus();
        checkComplete();
      });
      inp.addEventListener('keydown', e => {
        if (e.key === 'Backspace' && !e.target.value && i > 0) inputs[i-1].focus();
      });
      inp.addEventListener('paste', e => {
        e.preventDefault();
        const pasted = e.clipboardData.getData('text').replace(/\D/g, '').slice(0, 6);
        pasted.split('').forEach((ch, j) => { if (inputs[j]) inputs[j].value = ch; });
        checkComplete();
      });
    });
    function checkComplete() {
      const code = [...inputs].map(i => i.value).join('');
      if (code.length === 6) {
        document.getElementById('totp-hidden').value = code;
        document.getElementById('totp-form').submit();
      }
    }
    inputs[0].focus();
    </script>
  <?php endif; ?>
</div>
</body>
</html>

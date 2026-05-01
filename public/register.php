<?php
/**
 * AI Creative Studio — Registration Page
 */
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';

if ($auth->isAuthenticated()) redirect('/index.php');

$error = '';
$captchaData = $captcha->generate();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $captchaOk = $captcha->verify($_POST['captcha_token'] ?? '', $_POST['captcha_answer'] ?? '');
    if (!$captchaOk) {
        $error = 'Incorrect CAPTCHA answer.';
        $captchaData = $captcha->generate();
    } else {
        try {
            $userId = $auth->register(
                $_POST['name']     ?? '',
                $_POST['email']    ?? '',
                $_POST['password'] ?? ''
            );

            // Auto-login and redirect to 2FA setup
            $auth->createPendingSession($userId);
            redirect('/setup_2fa.php');
        } catch (\Exception $e) {
            $error = $e->getMessage();
            $captchaData = $captcha->generate();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="auto">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Create Account — <?= htmlspecialchars(APP_NAME) ?></title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
  <style>
    :root { --c-bg:#0d0d10;--c-surface:#15151a;--c-border:#2a2a35;--c-accent:#e8ff47;--c-text:#e8e8f0;--c-muted:#6a6a80;--c-error:#f87171;--font-display:'Inter',system-ui,sans-serif;--font-mono:'JetBrains Mono',monospace; }
    @media(prefers-color-scheme:light){:root{--c-bg:#f2f2f5;--c-surface:#fff;--c-border:#d0d0dc;--c-text:#12121a;--c-muted:#7070a0;}}
    *{box-sizing:border-box;margin:0;padding:0;}
    body{font-family:var(--font-display);background:var(--c-bg);color:var(--c-text);min-height:100vh;display:grid;place-items:center;padding:24px;}
    .card{background:var(--c-surface);border:1px solid var(--c-border);border-radius:20px;padding:36px;width:100%;max-width:380px;}
    .brand{display:flex;align-items:center;gap:8px;font-size:1.1rem;font-weight:800;margin-bottom:28px;}
    .dot{width:10px;height:10px;border-radius:50%;background:var(--c-accent);box-shadow:0 0 8px var(--c-accent);}
    h1{font-size:1.4rem;font-weight:800;letter-spacing:-.03em;margin-bottom:4px;}
    .sub{font-size:.78rem;color:var(--c-muted);margin-bottom:22px;}
    .field{margin-bottom:12px;}
    .field label{display:block;font-size:.65rem;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:var(--c-muted);margin-bottom:4px;}
    .field input{width:100%;background:#1e1e26;border:1px solid var(--c-border);border-radius:12px;padding:10px 14px;color:var(--c-text);font-family:var(--font-display);font-size:.82rem;outline:none;transition:border-color .2s;}
    .field input:focus{border-color:var(--c-accent);}
    .captcha-row{display:flex;align-items:center;gap:12px;background:#1e1e26;border:1px solid var(--c-border);border-radius:12px;padding:10px 14px;}
    .captcha-q{font-family:var(--font-mono);font-size:.82rem;flex:1;}
    .captcha-ans{width:72px;background:transparent;border:none;border-left:1px solid var(--c-border);padding:0 0 0 12px;color:var(--c-text);font-family:var(--font-mono);font-size:.82rem;outline:none;}
    .submit-btn{width:100%;background:var(--c-accent);color:#000;border:none;border-radius:12px;padding:12px;font-family:var(--font-display);font-size:.88rem;font-weight:700;cursor:pointer;margin-top:8px;}
    .error{background:rgba(248,113,113,.1);border:1px solid rgba(248,113,113,.3);border-radius:12px;padding:10px 14px;font-size:.76rem;color:var(--c-error);margin-bottom:14px;}
    .alt-link{text-align:center;margin-top:14px;font-size:.76rem;color:var(--c-muted);}
    .alt-link a{color:var(--c-accent);text-decoration:none;}
    .pw-hint{font-size:.65rem;color:var(--c-muted);margin-top:3px;}
  </style>
</head>
<body>
<div class="card">
  <div class="brand"><div class="dot"></div><?= htmlspecialchars(APP_NAME) ?></div>
  <h1>Create account</h1>
  <div class="sub">Start your creative studio.</div>
  <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <form method="POST">
    <input type="hidden" name="captcha_token" value="<?= htmlspecialchars($captchaData['token']) ?>">
    <div class="field"><label>Full Name</label><input type="text" name="name" required autofocus></div>
    <div class="field"><label>Email</label><input type="email" name="email" autocomplete="username" required></div>
    <div class="field">
      <label>Password</label>
      <input type="password" name="password" autocomplete="new-password" required>
      <div class="pw-hint">12+ chars, uppercase, lowercase, number, symbol.</div>
    </div>
    <div class="field">
      <label>Security Check</label>
      <div class="captcha-row">
        <span class="captcha-q"><?= htmlspecialchars($captchaData['question']) ?></span>
        <input class="captcha-ans" type="number" name="captcha_answer" placeholder="?" required>
      </div>
    </div>
    <button class="submit-btn" type="submit">Create Account →</button>
  </form>
  <div class="alt-link">Already have an account? <a href="login.php">Sign in</a></div>
</div>
</body>
</html>

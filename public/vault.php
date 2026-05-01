<?php
/**
 * AI Creative Studio — API Key Vault
 */
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';

$userId = requireAuth($auth);
$error  = '';
$ok     = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$auth->validateCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid CSRF token.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'store') {
            try {
                $vault->storeKey(
                    $userId,
                    $_POST['provider'] ?? '',
                    trim($_POST['label'] ?? 'My Key'),
                    $_POST['api_key'] ?? ''
                );
                $ok = 'API key saved and encrypted.';
            } catch (\Exception $e) {
                $error = $e->getMessage();
            }
        } elseif ($action === 'delete') {
            $vault->deleteKey($userId, (int)($_POST['vault_id'] ?? 0));
            $ok = 'Key removed.';
        } elseif ($action === 'toggle') {
            $vault->toggleActive($userId, (int)($_POST['vault_id'] ?? 0), (bool)$_POST['active']);
            $ok = 'Key updated.';
        }
    }
}

$keys    = $vault->listKeys($userId);
$provMap = AI_PROVIDERS;
?>
<!DOCTYPE html>
<html lang="en" data-theme="auto">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>API Key Vault — <?= htmlspecialchars(APP_NAME) ?></title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
  <style>
    :root {
      --c-bg: #0d0d10; --c-surface: #15151a; --c-surface2: #1e1e26;
      --c-border: #2a2a35; --c-accent: #e8ff47;
      --c-text: #e8e8f0; --c-muted: #6a6a80;
      --c-success: #4ade80; --c-error: #f87171;
      --font-display: 'Inter', system-ui, sans-serif; --font-mono: 'JetBrains Mono', monospace;
    }
    @media (prefers-color-scheme: light) {
      :root { --c-bg:#f2f2f5; --c-surface:#fff; --c-surface2:#eaeaf0; --c-border:#d0d0dc; --c-text:#12121a; --c-muted:#7070a0; }
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: var(--font-display); background: var(--c-bg); color: var(--c-text); min-height: 100vh; padding: 32px; }
    .page-wrap { max-width: 680px; margin: 0 auto; }
    .back-link { display: inline-flex; align-items: center; gap: 6px; color: var(--c-muted); text-decoration: none; font-size: .8rem; margin-bottom: 24px; }
    .back-link:hover { color: var(--c-text); }
    h1 { font-size: 1.8rem; font-weight: 800; letter-spacing: -.03em; margin-bottom: 4px; }
    .subtitle { color: var(--c-muted); font-size: .82rem; margin-bottom: 28px; }
    .security-note {
      background: rgba(232,255,71,.07);
      border: 1px solid rgba(232,255,71,.2);
      border-radius: 12px;
      padding: 14px 16px;
      font-size: .78rem; color: var(--c-muted);
      margin-bottom: 24px;
    }
    .security-note strong { color: var(--c-accent); }
    .card {
      background: var(--c-surface);
      border: 1px solid var(--c-border);
      border-radius: 16px;
      padding: 24px;
      margin-bottom: 16px;
    }
    .card-title { font-size: .9rem; font-weight: 700; margin-bottom: 16px; }
    .field { margin-bottom: 12px; }
    .field label { display: block; font-size: .65rem; font-weight: 700; text-transform: uppercase; letter-spacing: .1em; color: var(--c-muted); margin-bottom: 4px; }
    .field select, .field input {
      width: 100%; background: var(--c-surface2);
      border: 1px solid var(--c-border); border-radius: 10px;
      padding: 9px 12px; color: var(--c-text);
      font-family: var(--font-display); font-size: .82rem;
      outline: none; transition: border-color .2s;
    }
    .field select:focus, .field input:focus { border-color: var(--c-accent); }
    .key-input-wrap { position: relative; }
    .key-input-wrap input { padding-right: 36px; font-family: var(--font-mono); }
    .toggle-vis {
      position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
      background: none; border: none; color: var(--c-muted); cursor: pointer; font-size: .9rem;
    }
    .submit-btn {
      background: var(--c-accent); color: #000;
      border: none; border-radius: 10px; padding: 10px 20px;
      font-family: var(--font-display); font-size: .82rem; font-weight: 700;
      cursor: pointer;
    }
    .msg { border-radius: 10px; padding: 10px 14px; font-size: .78rem; margin-bottom: 16px; }
    .msg-ok  { background: rgba(74,222,128,.1); border: 1px solid rgba(74,222,128,.3); color: var(--c-success); }
    .msg-err { background: rgba(248,113,113,.1); border: 1px solid rgba(248,113,113,.3); color: var(--c-error); }
    .key-list { display: flex; flex-direction: column; gap: 8px; }
    .key-row {
      display: flex; align-items: center; gap: 12px;
      background: var(--c-surface2);
      border: 1px solid var(--c-border);
      border-radius: 12px;
      padding: 12px 14px;
    }
    .key-icon { font-size: 1rem; flex-shrink: 0; }
    .key-info { flex: 1; }
    .key-label { font-size: .82rem; font-weight: 600; }
    .key-provider { font-size: .68rem; color: var(--c-muted); margin-top: 1px; font-family: var(--font-mono); }
    .key-date { font-size: .65rem; color: var(--c-muted); }
    .key-actions { display: flex; gap: 6px; }
    .action-btn {
      background: none; border: 1px solid var(--c-border);
      border-radius: 8px; padding: 5px 10px;
      font-family: var(--font-display); font-size: .7rem;
      color: var(--c-muted); cursor: pointer;
      transition: all .2s;
    }
    .action-btn:hover { border-color: var(--c-accent); color: var(--c-text); }
    .action-btn.del:hover { border-color: var(--c-error); color: var(--c-error); }
    .badge-active   { color: var(--c-success); font-size: .65rem; }
    .badge-inactive { color: var(--c-muted);   font-size: .65rem; }
    .empty-state { text-align: center; padding: 24px; color: var(--c-muted); font-size: .82rem; }
  </style>
</head>
<body>
<div class="page-wrap">
  <a href="index.php" class="back-link">← Back to Studio</a>

  <h1>🔐 API Key Vault</h1>
  <div class="subtitle">Keys are encrypted with AES-256-CBC and never stored in plaintext.</div>

  <div class="security-note">
    <strong>Security:</strong> Your keys are encrypted using a server-side master key before being stored.
    They are decrypted only in memory, only at generation time. Never stored or logged in plaintext.
  </div>

  <?php if ($ok): ?>
    <div class="msg msg-ok">✓ <?= htmlspecialchars($ok) ?></div>
  <?php endif; ?>
  <?php if ($error): ?>
    <div class="msg msg-err">⚠ <?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <!-- Add key form -->
  <div class="card">
    <div class="card-title" style="display: flex; justify-content: space-between; align-items: center;">
      <span>Add / Update API Key</span>
      <a href="api_keys_guide.php" style="font-size: 0.75rem; color: var(--c-accent); text-decoration: none; font-weight: normal; border-bottom: 1px dashed var(--c-accent);">Where to get keys?</a>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="store">
      <?= csrfField($auth) ?>

      <div class="field">
        <label>Provider</label>
        <select name="provider">
          <?php foreach ($provMap as $label => $slug): ?>
            <option value="<?= htmlspecialchars($slug) ?>"><?= htmlspecialchars($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Label</label>
        <input type="text" name="label" placeholder="e.g. Production Key" value="My Key">
      </div>
      <div class="field">
        <label>API Key</label>
        <div class="key-input-wrap">
          <input type="password" name="api_key" id="api-key-input" placeholder="sk-…" required autocomplete="off">
          <button type="button" class="toggle-vis" onclick="toggleVis()">👁</button>
        </div>
      </div>
      <button class="submit-btn" type="submit">Encrypt & Save →</button>
    </form>
  </div>

  <!-- Stored keys -->
  <div class="card">
    <div class="card-title">Stored Keys (<?= count($keys) ?>)</div>
    <?php if (empty($keys)): ?>
      <div class="empty-state">No keys stored yet. Add your first key above.</div>
    <?php else: ?>
    <div class="key-list">
      <?php foreach ($keys as $k): ?>
      <div class="key-row">
        <div class="key-icon">🔑</div>
        <div class="key-info">
          <div class="key-label"><?= htmlspecialchars($k['label']) ?></div>
          <div class="key-provider"><?= htmlspecialchars($k['provider']) ?></div>
          <div class="key-date">Updated <?= htmlspecialchars(date('d M Y', strtotime($k['updated_at']))) ?>
            &nbsp;
            <?php if ($k['is_active']): ?>
              <span class="badge-active">● Active</span>
            <?php else: ?>
              <span class="badge-inactive">○ Inactive</span>
            <?php endif; ?>
          </div>
        </div>
        <div class="key-actions">
          <form method="POST" style="display:inline">
            <input type="hidden" name="action"   value="toggle">
            <input type="hidden" name="vault_id" value="<?= $k['id'] ?>">
            <input type="hidden" name="active"   value="<?= $k['is_active'] ? '0' : '1' ?>">
            <?= csrfField($auth) ?>
            <button class="action-btn" type="submit">
              <?= $k['is_active'] ? 'Disable' : 'Enable' ?>
            </button>
          </form>
          <form method="POST" style="display:inline"
                onsubmit="return confirm('Delete this key permanently?')">
            <input type="hidden" name="action"   value="delete">
            <input type="hidden" name="vault_id" value="<?= $k['id'] ?>">
            <?= csrfField($auth) ?>
            <button class="action-btn del" type="submit">Delete</button>
          </form>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<script>
function toggleVis() {
  const inp = document.getElementById('api-key-input');
  inp.type = inp.type === 'password' ? 'text' : 'password';
}
</script>
</body>
</html>

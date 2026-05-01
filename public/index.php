<?php
/**
 * AI Creative Studio — Main Dashboard
 */
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';

$userId  = requireAuth($auth);
$user    = $db->fetchOne('SELECT name, email FROM users WHERE id = :id', [':id' => $userId]);
$projects = $db->fetchAll('SELECT * FROM projects WHERE user_id = :u ORDER BY updated_at DESC', [':u' => $userId]);
$brandKits = $db->fetchAll('SELECT * FROM brand_kits WHERE user_id = :u ORDER BY name ASC', [':u' => $userId]);

$selectedProjectId = (int) ($_GET['project'] ?? $projects[0]['id'] ?? 0);
$selectedProject   = null;
if ($selectedProjectId) {
    $selectedProject = $db->fetchOne('SELECT * FROM projects WHERE id = :id AND user_id = :u', [
        ':id' => $selectedProjectId, ':u' => $userId
    ]);
}

$imageProjects = array_filter($projects, fn($p) => $p['type'] === 'image');
$videoProjects = array_filter($projects, fn($p) => $p['type'] === 'video');

$activeProviders = $vault->activeProviders($userId);
$providerMap     = AI_PROVIDERS;
$availableModels = array_filter($providerMap, fn($slug) => in_array($slug, $activeProviders) || in_array($slug, FREE_PROVIDERS), ARRAY_FILTER_USE_BOTH);

// Recent generations
$recentGens = $db->fetchAll(
    'SELECT g.*, p.name as project_name, ms.overall_score 
     FROM generations g
     JOIN projects p ON g.project_id = p.id
     LEFT JOIN marketing_scores ms ON g.id = ms.gen_id
     WHERE g.user_id = :u AND g.expires_at > datetime("now") AND g.status = "done"
     ORDER BY g.created_at DESC LIMIT 12',
    [':u' => $userId]
);
?>
<!DOCTYPE html>
<html lang="en" data-theme="auto">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars(APP_NAME) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
  <style>
    /* ── Design tokens ─────────────────────────────────────────── */
    :root {
      --c-bg:        #0d0d10;
      --c-surface:   #15151a;
      --c-surface2:  #1e1e26;
      --c-border:    #2a2a35;
      --c-accent:    #e8ff47;
      --c-accent2:   #ff6b35;
      --c-text:      #e8e8f0;
      --c-muted:     #6a6a80;
      --c-success:   #4ade80;
      --c-error:     #f87171;
      --r-sm: 8px; --r-md: 14px; --r-lg: 20px;
      --sidebar-w: 260px;
      --t: 200ms cubic-bezier(.4,0,.2,1);
      --font-display: 'Inter', system-ui, sans-serif;
      --font-mono:    'JetBrains Mono', monospace;
    }
    [data-theme="light"] {
      --c-bg:       #f2f2f5;
      --c-surface:  #ffffff;
      --c-surface2: #eaeaf0;
      --c-border:   #d0d0dc;
      --c-text:     #12121a;
      --c-muted:    #7070a0;
    }
    @media (prefers-color-scheme: light) {
      [data-theme="auto"] {
        --c-bg:       #f2f2f5;
        --c-surface:  #ffffff;
        --c-surface2: #eaeaf0;
        --c-border:   #d0d0dc;
        --c-text:     #12121a;
        --c-muted:    #7070a0;
      }
    }

    /* ── Reset / base ──────────────────────────────────────────── */
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    html { font-size: 14px; }
    body {
      font-family: var(--font-display);
      background: var(--c-bg);
      color: var(--c-text);
      display: grid;
      grid-template-columns: var(--sidebar-w) 1fr;
      grid-template-rows: 56px 1fr;
      height: 100vh;
      overflow: hidden;
      transition: background var(--t), color var(--t);
    }

    /* ── Top bar ───────────────────────────────────────────────── */
    .topbar {
      grid-column: 1 / -1;
      background: var(--c-surface);
      border-bottom: 1px solid var(--c-border);
      display: flex;
      align-items: center;
      padding: 0 20px;
      gap: 16px;
    }
    .logo {
      font-size: 1.1rem;
      font-weight: 800;
      letter-spacing: -.02em;
      color: var(--c-text);
      display: flex; align-items: center; gap: 8px;
    }
    .logo-dot {
      width: 10px; height: 10px;
      background: var(--c-accent);
      border-radius: 50%;
      box-shadow: 0 0 8px var(--c-accent);
    }
    .topbar-actions {
      margin-left: auto;
      display: flex; align-items: center; gap: 12px;
    }
    .theme-toggle {
      background: var(--c-surface2);
      border: 1px solid var(--c-border);
      border-radius: 99px;
      padding: 5px 12px;
      font-family: var(--font-display);
      font-size: .75rem;
      color: var(--c-text);
      cursor: pointer;
      display: flex; align-items: center; gap: 6px;
      transition: all var(--t);
    }
    .theme-toggle:hover { border-color: var(--c-accent); }
    .user-chip {
      background: var(--c-surface2);
      border: 1px solid var(--c-border);
      border-radius: 99px;
      padding: 5px 14px 5px 8px;
      display: flex; align-items: center; gap: 8px;
      font-size: .75rem;
      color: var(--c-muted);
    }
    .avatar {
      width: 24px; height: 24px;
      border-radius: 50%;
      background: var(--c-accent);
      color: #000;
      font-size: .65rem;
      font-weight: 700;
      display: grid; place-items: center;
    }
    .btn-icon {
      background: none; border: none;
      color: var(--c-muted);
      cursor: pointer; padding: 4px;
      border-radius: 6px;
      transition: color var(--t);
      font-size: 1rem;
    }
    .btn-icon:hover { color: var(--c-text); }

    /* ── Sidebar ───────────────────────────────────────────────── */
    .sidebar {
      background: var(--c-surface);
      border-right: 1px solid var(--c-border);
      display: flex; flex-direction: column;
      overflow-y: auto; overflow-x: hidden;
    }
    .sidebar-section { padding: 16px 12px 4px; }
    .sidebar-label {
      font-size: .625rem;
      font-weight: 700;
      letter-spacing: .12em;
      text-transform: uppercase;
      color: var(--c-muted);
      padding: 0 4px 8px;
      display: flex; align-items: center; justify-content: space-between;
    }
    .project-item {
      display: flex; align-items: center; gap: 10px;
      padding: 8px 10px;
      border-radius: var(--r-sm);
      cursor: pointer;
      text-decoration: none;
      color: var(--c-text);
      font-size: .8rem;
      font-weight: 500;
      transition: background var(--t);
    }
    .project-item:hover { background: var(--c-surface2); }
    .project-item.active { background: var(--c-accent); color: #000; }
    .project-item.active .project-icon { opacity: 1; }
    .project-icon {
      font-size: .9rem; opacity: .6;
      flex-shrink: 0; width: 20px; text-align: center;
    }
    .project-name { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .new-project-btn {
      margin: 4px 12px;
      background: var(--c-surface2);
      border: 1px dashed var(--c-border);
      border-radius: var(--r-sm);
      padding: 8px 12px;
      display: flex; align-items: center; gap: 8px;
      font-family: var(--font-display);
      font-size: .75rem;
      color: var(--c-muted);
      cursor: pointer;
      transition: all var(--t);
      width: calc(100% - 24px);
    }
    .new-project-btn:hover { color: var(--c-accent); border-color: var(--c-accent); }
    .sidebar-divider { height: 1px; background: var(--c-border); margin: 8px 12px; }
    .vault-link {
      display: flex; align-items: center; gap: 10px;
      padding: 8px 22px;
      font-size: .78rem;
      color: var(--c-muted);
      text-decoration: none;
      transition: color var(--t);
    }
    .vault-link:hover { color: var(--c-accent); }
    .sidebar-bottom { margin-top: auto; padding: 12px; }
    .storage-bar-wrap { padding: 8px 10px; }
    .storage-label { font-size: .65rem; color: var(--c-muted); margin-bottom: 4px; display: flex; justify-content: space-between; }
    .storage-bar { height: 3px; background: var(--c-surface2); border-radius: 99px; overflow: hidden; }
    .storage-fill { height: 100%; background: var(--c-accent); border-radius: 99px; transition: width .5s ease; }

    /* ── Main canvas area ──────────────────────────────────────── */
    .main {
      display: grid;
      grid-template-columns: 1fr 340px;
      overflow: hidden;
    }

    /* ── Canvas / preview ──────────────────────────────────────── */
    .canvas-wrap {
      display: flex; flex-direction: column;
      overflow: hidden;
    }
    .canvas-header {
      padding: 16px 24px 0;
      display: flex; align-items: baseline; gap: 12px;
      flex-shrink: 0;
    }
    .project-title {
      font-size: 1.4rem;
      font-weight: 800;
      letter-spacing: -.03em;
    }
    .project-badge {
      font-size: .65rem;
      font-weight: 600;
      padding: 3px 8px;
      border-radius: 99px;
      letter-spacing: .06em;
      text-transform: uppercase;
    }
    .badge-image { background: rgba(232,255,71,.15); color: var(--c-accent); }
    .badge-video { background: rgba(255,107,53,.15); color: var(--c-accent2); }

    .preview-area {
      flex: 1;
      margin: 16px 24px;
      background: var(--c-surface);
      border: 1px solid var(--c-border);
      border-radius: var(--r-lg);
      position: relative;
      overflow: hidden;
      display: flex; align-items: center; justify-content: center;
    }
    .preview-empty {
      text-align: center;
      color: var(--c-muted);
    }
    .preview-empty-icon { font-size: 3rem; margin-bottom: 12px; opacity: .4; }
    .preview-empty-text { font-size: .85rem; font-weight: 500; }
    .preview-empty-sub  { font-size: .75rem; margin-top: 4px; opacity: .6; }
    #preview-img {
      max-width: 100%; max-height: 100%;
      object-fit: contain;
      border-radius: var(--r-md);
      display: none;
    }
    .preview-actions {
      position: absolute; bottom: 12px; right: 12px;
      display: flex; gap: 8px;
    }
    .preview-btn {
      background: rgba(0,0,0,.6);
      backdrop-filter: blur(8px);
      border: 1px solid rgba(255,255,255,.1);
      color: #fff;
      border-radius: var(--r-sm);
      padding: 6px 12px;
      font-size: .72rem;
      font-family: var(--font-display);
      cursor: pointer;
      transition: all var(--t);
    }
    .preview-btn:hover { background: rgba(232,255,71,.15); border-color: var(--c-accent); }
    .generating-overlay {
      position: absolute; inset: 0;
      background: rgba(13,13,16,.7);
      backdrop-filter: blur(4px);
      display: none;
      align-items: center; justify-content: center;
      flex-direction: column; gap: 12px;
      border-radius: var(--r-lg);
    }
    .generating-overlay.active { display: flex; }
    .spinner {
      width: 40px; height: 40px;
      border: 3px solid var(--c-border);
      border-top-color: var(--c-accent);
      border-radius: 50%;
      animation: spin 1s linear infinite;
    }
    @keyframes spin { to { transform: rotate(360deg); } }
    .generating-text { font-size: .8rem; color: var(--c-muted); font-family: var(--font-mono); }

    /* ── Gallery strip ─────────────────────────────────────────── */
    .gallery-strip {
      flex-shrink: 0;
      padding: 0 24px 16px;
      display: flex; gap: 8px;
      overflow-x: auto;
    }
    .gallery-strip::-webkit-scrollbar { height: 4px; }
    .gallery-strip::-webkit-scrollbar-thumb { background: var(--c-border); border-radius: 99px; }
    .gallery-thumb {
      flex-shrink: 0;
      width: 72px; height: 72px;
      border-radius: var(--r-sm);
      background: var(--c-surface2);
      border: 2px solid transparent;
      overflow: hidden;
      cursor: pointer;
      transition: border-color var(--t);
      position: relative;
    }
    .gallery-thumb:hover  { border-color: var(--c-accent); }
    .gallery-thumb.active { border-color: var(--c-accent); }
    .gallery-thumb img { width: 100%; height: 100%; object-fit: cover; }
    .gallery-thumb-empty {
      width: 100%; height: 100%;
      display: flex; align-items: center; justify-content: center;
      font-size: 1.4rem; opacity: .2;
    }

    /* ── Controls panel ────────────────────────────────────────── */
    .controls {
      background: var(--c-surface);
      border-left: 1px solid var(--c-border);
      display: flex; flex-direction: column;
      overflow-y: auto;
    }
    .controls::-webkit-scrollbar { width: 4px; }
    .controls::-webkit-scrollbar-thumb { background: var(--c-border); border-radius: 99px; }
    .controls-section {
      padding: 16px 16px 0;
      border-bottom: 1px solid var(--c-border);
      padding-bottom: 16px;
    }
    .controls-section:last-child { border-bottom: none; }
    .ctrl-label {
      font-size: .625rem;
      font-weight: 700;
      letter-spacing: .1em;
      text-transform: uppercase;
      color: var(--c-muted);
      margin-bottom: 10px;
    }
    .ctrl-select {
      width: 100%;
      background: var(--c-surface2);
      border: 1px solid var(--c-border);
      border-radius: var(--r-sm);
      padding: 8px 12px;
      color: var(--c-text);
      font-family: var(--font-display);
      font-size: .8rem;
      outline: none;
      transition: border-color var(--t);
      appearance: none;
      background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%236a6a80' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");
      background-repeat: no-repeat;
      background-position: right 10px center;
      padding-right: 30px;
    }
    .ctrl-select:focus { border-color: var(--c-accent); }
    .ctrl-textarea {
      width: 100%;
      background: var(--c-surface2);
      border: 1px solid var(--c-border);
      border-radius: var(--r-sm);
      padding: 10px 12px;
      color: var(--c-text);
      font-family: var(--font-mono);
      font-size: .78rem;
      line-height: 1.5;
      outline: none;
      resize: vertical;
      min-height: 80px;
      transition: border-color var(--t);
    }
    .ctrl-textarea:focus { border-color: var(--c-accent); }
    .ratio-grid {
      display: grid;
      grid-template-columns: repeat(5, 1fr);
      gap: 6px;
      margin-bottom: 10px;
    }
    .ratio-btn {
      background: var(--c-surface2);
      border: 1px solid var(--c-border);
      border-radius: var(--r-sm);
      padding: 6px 0;
      font-family: var(--font-display);
      font-size: .65rem;
      font-weight: 600;
      color: var(--c-muted);
      cursor: pointer;
      text-align: center;
      transition: all var(--t);
    }
    .ratio-btn:hover  { border-color: var(--c-accent); color: var(--c-text); }
    .ratio-btn.active { background: var(--c-accent); border-color: var(--c-accent); color: #000; }
    .size-row {
      display: grid; grid-template-columns: 1fr auto 1fr;
      gap: 6px; align-items: center;
    }
    .ctrl-input {
      background: var(--c-surface2);
      border: 1px solid var(--c-border);
      border-radius: var(--r-sm);
      padding: 7px 10px;
      color: var(--c-text);
      font-family: var(--font-mono);
      font-size: .78rem;
      width: 100%;
      outline: none;
      transition: border-color var(--t);
    }
    .ctrl-input:focus { border-color: var(--c-accent); }
    .size-x { color: var(--c-muted); font-size: .75rem; text-align: center; }
    .ref-drop {
      border: 1.5px dashed var(--c-border);
      border-radius: var(--r-md);
      padding: 16px;
      text-align: center;
      cursor: pointer;
      transition: all var(--t);
      position: relative;
    }
    .ref-drop:hover, .ref-drop.drag-over {
      border-color: var(--c-accent);
      background: rgba(232,255,71,.04);
    }
    .ref-drop-icon { font-size: 1.5rem; margin-bottom: 6px; }
    .ref-drop-text { font-size: .75rem; color: var(--c-muted); }
    .ref-drop input[type=file] {
      position: absolute; inset: 0; opacity: 0; cursor: pointer;
    }
    #ref-preview {
      width: 100%; border-radius: var(--r-sm);
      max-height: 80px; object-fit: cover;
      margin-top: 8px; display: none;
      border: 1px solid var(--c-border);
    }
    .generate-btn {
      width: 100%;
      background: var(--c-accent);
      color: #000;
      border: none;
      border-radius: var(--r-md);
      padding: 14px;
      font-family: var(--font-display);
      font-size: .9rem;
      font-weight: 700;
      cursor: pointer;
      transition: all var(--t);
      letter-spacing: -.01em;
      margin-top: 4px;
    }
    .generate-btn:hover { transform: translateY(-1px); box-shadow: 0 6px 20px rgba(232,255,71,.25); }
    .generate-btn:active { transform: translateY(0); }
    .generate-btn:disabled { opacity: .4; cursor: not-allowed; transform: none; }
    .error-msg {
      background: rgba(248,113,113,.1);
      border: 1px solid rgba(248,113,113,.3);
      border-radius: var(--r-sm);
      padding: 8px 12px;
      font-size: .75rem;
      color: var(--c-error);
      margin-top: 8px;
      display: none;
    }
    .model-empty-hint {
      font-size: .75rem;
      color: var(--c-muted);
      text-align: center;
      padding: 12px;
      background: var(--c-surface2);
      border-radius: var(--r-sm);
    }
    .model-empty-hint a { color: var(--c-accent); text-decoration: none; }

    /* ── Modal ─────────────────────────────────────────────────── */
    .modal-overlay {
      position: fixed; inset: 0;
      background: rgba(0,0,0,.6);
      backdrop-filter: blur(4px);
      z-index: 100;
      display: none;
      align-items: center; justify-content: center;
    }
    .modal-overlay.open { display: flex; }
    .modal {
      background: var(--c-surface);
      border: 1px solid var(--c-border);
      border-radius: var(--r-lg);
      padding: 24px;
      width: 360px;
      max-width: 90vw;
    }
    .modal-title {
      font-size: 1rem;
      font-weight: 700;
      margin-bottom: 16px;
    }
    .modal-actions { display: flex; gap: 8px; margin-top: 16px; justify-content: flex-end; }
    .btn-primary {
      background: var(--c-accent); color: #000;
      border: none; border-radius: var(--r-sm);
      padding: 8px 18px;
      font-family: var(--font-display);
      font-size: .8rem; font-weight: 700;
      cursor: pointer;
    }
    .btn-ghost {
      background: none;
      border: 1px solid var(--c-border);
      border-radius: var(--r-sm);
      padding: 8px 18px;
      font-family: var(--font-display);
      font-size: .8rem;
      color: var(--c-text);
      cursor: pointer;
    }
    .type-toggle {
      display: grid; grid-template-columns: 1fr 1fr;
      border: 1px solid var(--c-border);
      border-radius: var(--r-sm);
      overflow: hidden;
      margin-bottom: 12px;
    }
    .type-option input { display: none; }
    .type-option label {
      display: block; text-align: center;
      padding: 8px;
      cursor: pointer;
      font-size: .8rem; font-weight: 600;
      color: var(--c-muted);
      background: var(--c-surface2);
      transition: all var(--t);
    }
    .type-option input:checked + label { background: var(--c-accent); color: #000; }
    .field-group { margin-bottom: 10px; }
    .field-label { font-size: .7rem; color: var(--c-muted); margin-bottom: 4px; }
    .field-input {
      width: 100%;
      background: var(--c-surface2);
      border: 1px solid var(--c-border);
      border-radius: var(--r-sm);
      padding: 8px 12px;
      color: var(--c-text);
      font-family: var(--font-display);
      font-size: .8rem;
      outline: none;
    }
    .field-input:focus { border-color: var(--c-accent); }

    .menu-toggle { display: none; font-size: 1.4rem; margin-right: 8px; }

    /* ── Responsive / Mobile Layout ────────────────────────────── */
    @media (max-width: 1024px) {
      body {
        grid-template-columns: 1fr;
      }
      .menu-toggle { display: block; }
      
      .sidebar {
        position: fixed;
        top: 56px;
        left: -100%;
        width: 260px;
        height: calc(100vh - 56px);
        z-index: 100;
        transition: left var(--t);
        box-shadow: 4px 0 15px rgba(0,0,0,0.5);
      }
      body.sidebar-open .sidebar { left: 0; }
      
      .main {
        grid-template-columns: 1fr;
        grid-template-rows: auto 1fr;
      }
      .controls {
        height: 100%;
        border-left: none;
        border-top: 1px solid var(--c-border);
      }
    }
    
    @media (max-width: 768px) {
      body {
        height: auto;
        overflow-y: auto;
      }
      .sidebar {
        position: fixed;
        height: 100vh;
      }
      .main {
        overflow: visible;
        display: flex;
        flex-direction: column;
      }
      .canvas-wrap {
        height: 60vh;
        border-bottom: 1px solid var(--c-border);
      }
      .controls {
        height: auto;
        overflow: visible;
      }
      .gallery-strip {
        padding: 10px;
      }
      .canvas-header {
        padding: 12px 16px 0;
      }
      .preview-box {
        margin: 12px 16px;
      }
    }
  </style>
</head>
<body>

<!-- ── Top bar ──────────────────────────────────────────────── -->
<header class="topbar">
  <button class="menu-toggle btn-icon" onclick="document.body.classList.toggle('sidebar-open')" title="Menu">
    ☰
  </button>
  <div class="logo">
    <div class="logo-dot"></div>
    <?= htmlspecialchars(APP_NAME) ?>
  </div>
  <div class="topbar-actions">
    <button class="theme-toggle" onclick="cycleTheme()" title="Toggle theme">
      <span id="theme-icon">◑</span>
      <span id="theme-label">Auto</span>
    </button>
    <div class="user-chip">
      <div class="avatar"><?= strtoupper(substr($user['name'], 0, 1)) ?></div>
      <?= htmlspecialchars($user['name']) ?>
    </div>
    <a href="logout.php" class="btn-icon" title="Sign out">⎋</a>
  </div>
</header>

<!-- ── Sidebar ──────────────────────────────────────────────── -->
<nav class="sidebar">
  <!-- Image Projects -->
  <div class="sidebar-section">
    <div class="sidebar-label">
      🖼 Image Projects
    </div>
    <?php foreach ($imageProjects as $p): ?>
    <a href="?project=<?= $p['id'] ?>"
       class="project-item <?= $p['id'] == $selectedProjectId ? 'active' : '' ?>">
      <span class="project-icon">◈</span>
      <span class="project-name"><?= htmlspecialchars($p['name']) ?></span>
    </a>
    <?php endforeach; ?>
    <?php if (empty($imageProjects)): ?>
      <div style="font-size:.72rem;color:var(--c-muted);padding:4px 10px;">No image projects yet.</div>
    <?php endif; ?>
  </div>

  <button class="new-project-btn" onclick="openNewProject('image')">＋ New Image Project</button>
  <div class="sidebar-divider"></div>

  <!-- Video Projects -->
  <div class="sidebar-section">
    <div class="sidebar-label">🎬 Video Projects</div>
    <?php foreach ($videoProjects as $p): ?>
    <a href="?project=<?= $p['id'] ?>"
       class="project-item <?= $p['id'] == $selectedProjectId ? 'active' : '' ?>">
      <span class="project-icon">▶</span>
      <span class="project-name"><?= htmlspecialchars($p['name']) ?></span>
    </a>
    <?php endforeach; ?>
    <?php if (empty($videoProjects)): ?>
      <div style="font-size:.72rem;color:var(--c-muted);padding:4px 10px;">No video projects yet.</div>
    <?php endif; ?>
  </div>

  <button class="new-project-btn" onclick="openNewProject('video')">＋ New Video Project</button>

  <!-- Bottom -->
  <div class="sidebar-bottom">
    <div class="sidebar-divider" style="margin:0 0 8px;"></div>
    <a href="brand_kits.php" class="vault-link">🎨 Brand Kits</a>
    <a href="vault.php" class="vault-link">🔐 API Key Vault</a>
    <a href="api_keys_guide.php" class="vault-link" style="opacity: 0.8; font-size: 0.72rem; margin-top: -4px;">📚 How to get keys?</a>
    <a href="settings.php" class="vault-link">⚙ Settings</a>
    <div class="storage-bar-wrap" id="storage-bar-wrap" style="display:none;">
      <div class="storage-label">
        <span>Storage</span>
        <span id="storage-used">—</span>
      </div>
      <div class="storage-bar">
        <div class="storage-fill" id="storage-fill" style="width:0%"></div>
      </div>
    </div>
  </div>
</nav>

<!-- ── Main ─────────────────────────────────────────────────── -->
<main class="main">

  <!-- Canvas -->
  <div class="canvas-wrap">
    <div class="canvas-header">
      <?php if ($selectedProject): ?>
        <span class="project-title"><?= htmlspecialchars($selectedProject['name']) ?></span>
        <span class="project-badge badge-<?= $selectedProject['type'] ?>"><?= $selectedProject['type'] ?></span>
      <?php else: ?>
        <span class="project-title" style="opacity:.3">Select a project</span>
      <?php endif; ?>
    </div>

    <div class="preview-area">
      <div class="preview-empty" id="preview-empty">
        <div class="preview-empty-icon">✦</div>
        <div class="preview-empty-text">Canvas is empty</div>
        <div class="preview-empty-sub">Configure and generate to see results here.</div>
      </div>
      <img id="preview-img" src="" alt="Generated output">
      <div class="preview-actions" id="preview-actions" style="display:none;">
        <button class="preview-btn" onclick="downloadCurrent()">↓ Download</button>
        <button class="preview-btn" onclick="copyPrompt()">⌘ Copy Prompt</button>
      </div>
      <div class="generating-overlay" id="gen-overlay">
        <div class="spinner"></div>
        <div class="generating-text" id="gen-status">Sending to API…</div>
      </div>
    </div>

    <!-- Gallery strip -->
    <div class="gallery-strip" id="gallery-strip">
      <?php foreach ($recentGens as $g): ?>
      <div class="gallery-thumb" onclick="loadThumb('<?= htmlspecialchars(json_encode($g)) ?>', this)">
        <?php if ($g['output_path']): ?>
          <img src="assets.php?f=<?= urlencode($g['output_path']) ?>" loading="lazy" alt="">
          <?php if (isset($g['overall_score'])): ?>
            <div style="position:absolute; bottom:4px; right:4px; background:var(--c-accent); color:black; font-size:0.6rem; padding:2px 6px; border-radius:99px; font-weight:800; border:1px solid rgba(0,0,0,0.2);">
                <?= $g['overall_score'] ?>/10
            </div>
          <?php endif; ?>
        <?php else: ?>
          <div class="gallery-thumb-empty">▶</div>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
      <?php if (empty($recentGens)): ?>
        <div style="font-size:.72rem;color:var(--c-muted);padding:8px;align-self:center;">Your last 6 months of work appears here.</div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Controls panel -->
  <aside class="controls">

    <!-- Model selection -->
    <div class="controls-section">
      <div class="ctrl-label">AI Engine</div>
      <?php if (empty($availableModels)): ?>
        <div class="model-empty-hint">
          No API keys configured.<br>
          <a href="vault.php">Add keys in the Vault →</a>
        </div>
      <?php else: ?>
        <select class="ctrl-select" id="model-select">
          <?php foreach ($availableModels as $label => $slug): ?>
            <option value="<?= htmlspecialchars($slug) ?>"><?= htmlspecialchars($label) ?></option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
    </div>

    <!-- Prompt -->
    <div class="controls-section">
      <div class="ctrl-label">Prompt</div>
      <textarea class="ctrl-textarea" id="prompt" rows="4"
        placeholder="A bold packaging design for a luxury coffee brand, minimalist typography, dark rich tones…"></textarea>
      <div style="margin-top:8px;"></div>
      <div class="ctrl-label">Negative Prompt</div>
      <textarea class="ctrl-textarea" id="neg-prompt" rows="2"
        placeholder="blurry, watermark, low quality…"></textarea>
    </div>

    <!-- Aspect ratio + size -->
    <div class="controls-section">
      <div class="ctrl-label">Aspect Ratio</div>
      <div class="ratio-grid">
        <?php foreach (ASPECT_RATIOS as $label => [$w, $h]): ?>
        <button class="ratio-btn <?= $label === '1:1' ? 'active' : '' ?>"
                onclick="setRatio('<?= $label ?>', <?= $w ?>, <?= $h ?>)">
          <?= $label ?>
        </button>
        <?php endforeach; ?>
      </div>
      <div class="ctrl-label" style="margin-top:8px;">Custom Size (px)</div>
      <div class="size-row">
        <input class="ctrl-input" type="number" id="width-input"  value="1024" min="64" max="4096" step="8">
        <div class="size-x">×</div>
        <input class="ctrl-input" type="number" id="height-input" value="1024" min="64" max="4096" step="8">
      </div>
    </div>

    <!-- Reference image -->
    <div class="controls-section">
      <div class="ctrl-label">Reference Image</div>
      <div class="ref-drop" id="ref-drop"
           ondragover="this.classList.add('drag-over')"
           ondragleave="this.classList.remove('drag-over')"
           ondrop="handleRefDrop(event)">
        <div class="ref-drop-icon">⊕</div>
        <div class="ref-drop-text">Drop image or click to upload<br><small>Structure / Style reference</small></div>
        <input type="file" id="ref-input" accept="image/jpeg,image/png,image/webp"
               onchange="previewRef(this)">
      </div>
      <img id="ref-preview" src="" alt="Reference preview">
    </div>

    <!-- Generate -->
    <div class="controls-section">
      <?php if ($selectedProject): ?>
        <button class="generate-btn" id="gen-btn"
                onclick="generate()"
                <?= empty($availableModels) ? 'disabled' : '' ?>>
          Generate ✦
        </button>
      <?php else: ?>
        <button class="generate-btn" disabled>Select a project first</button>
      <?php endif; ?>
      <div class="error-msg" id="error-msg"></div>
    </div>

  </aside>
</main>

<!-- ── New Project Modal ────────────────────────────────────── -->
<div class="modal-overlay" id="project-modal">
  <div class="modal">
    <div class="modal-title">New Project</div>
    <div class="type-toggle">
      <div class="type-option">
        <input type="radio" name="proj-type" id="type-image" value="image" checked>
        <label for="type-image">🖼 Image</label>
      </div>
      <div class="type-option">
        <input type="radio" name="proj-type" id="type-video" value="video">
        <label for="type-video">🎬 Video</label>
      </div>
    </div>
    <div class="field-group">
      <div class="field-label">Project Name</div>
      <input class="field-input" type="text" id="new-proj-name" placeholder="e.g. Nescafé Packaging v3">
    </div>
    <div class="field-group">
      <div class="field-label">Description (optional)</div>
      <input class="field-input" type="text" id="new-proj-desc" placeholder="Brief context…">
    </div>
    <div class="field-group">
      <div class="field-label">Brand Kit (optional)</div>
      <select class="field-input" id="new-proj-brand-kit">
        <option value="0">None</option>
        <?php foreach ($brandKits as $kit): ?>
          <option value="<?= $kit['id'] ?>"><?= htmlspecialchars($kit['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="modal-actions">
      <button class="btn-ghost" onclick="closeModal()">Cancel</button>
      <button class="btn-primary" onclick="createProject()">Create →</button>
    </div>
  </div>
</div>

<script>
// ── Theme ─────────────────────────────────────────────────────
const themes = ['auto','dark','light'];
let themeIdx = themes.indexOf(localStorage.getItem('theme') || 'auto');

function applyTheme() {
  const t = themes[themeIdx];
  document.documentElement.setAttribute('data-theme', t);
  document.getElementById('theme-icon').textContent  = t === 'dark' ? '☾' : t === 'light' ? '☀' : '◑';
  document.getElementById('theme-label').textContent = t.charAt(0).toUpperCase() + t.slice(1);
  localStorage.setItem('theme', t);
}
function cycleTheme() { themeIdx = (themeIdx + 1) % themes.length; applyTheme(); }
applyTheme();

// ── Aspect ratio ──────────────────────────────────────────────
function setRatio(label, w, h) {
  document.querySelectorAll('.ratio-btn').forEach(b => b.classList.remove('active'));
  event.currentTarget.classList.add('active');
  document.getElementById('width-input').value  = w;
  document.getElementById('height-input').value = h;
}

// ── Reference image ───────────────────────────────────────────
function previewRef(input) {
  const file = input.files[0];
  if (!file) return;
  const reader = new FileReader();
  reader.onload = e => {
    const img = document.getElementById('ref-preview');
    img.src = e.target.result;
    img.style.display = 'block';
  };
  reader.readAsDataURL(file);
}
function handleRefDrop(e) {
  e.preventDefault();
  document.getElementById('ref-drop').classList.remove('drag-over');
  const file = e.dataTransfer.files[0];
  if (!file || !file.type.startsWith('image/')) return;
  const dt = new DataTransfer();
  dt.items.add(file);
  document.getElementById('ref-input').files = dt.files;
  previewRef(document.getElementById('ref-input'));
}

// ── Generate ──────────────────────────────────────────────────
let currentGenData = null;

async function generate() {
  const btn     = document.getElementById('gen-btn');
  const overlay = document.getElementById('gen-overlay');
  const errMsg  = document.getElementById('error-msg');

  const prompt = document.getElementById('prompt').value.trim();
  if (!prompt) { showError('Please enter a prompt.'); return; }

  btn.disabled = true;
  overlay.classList.add('active');
  errMsg.style.display = 'none';
  document.getElementById('gen-status').textContent = 'Sending to API…';

  const fd = new FormData();
  fd.append('csrf_token', '<?= $auth->getCsrfToken() ?>');
  fd.append('project_id', '<?= $selectedProjectId ?>');
  fd.append('provider',   document.getElementById('model-select')?.value || '');
  fd.append('prompt',     prompt);
  fd.append('neg_prompt', document.getElementById('neg-prompt').value);
  fd.append('width',      document.getElementById('width-input').value);
  fd.append('height',     document.getElementById('height-input').value);

  const refFile = document.getElementById('ref-input').files[0];
  if (refFile) fd.append('ref_image', refFile);

  try {
    document.getElementById('gen-status').textContent = 'Waiting for AI response…';
    const res  = await fetch('generate.php', { method: 'POST', body: fd });
    const data = await res.json();

    if (data.error) {
      showError(data.error);
    } else if (data.output_url) {
      showPreview(data.output_url, data, true);
    } else {
      showError('No output returned. Check your API key configuration.');
    }
  } catch (err) {
    showError('Network error: ' + err.message);
  } finally {
    btn.disabled = false;
    overlay.classList.remove('active');
  }
}

function showPreview(url, data, isNew = false) {
  currentGenData = data;
  const img = document.getElementById('preview-img');
  img.src = url;
  img.style.display = 'block';
  document.getElementById('preview-empty').style.display = 'none';
  document.getElementById('preview-actions').style.display = 'flex';

  const strip = document.getElementById('gallery-strip');

  if (isNew) {
    // Add new thumb to gallery
    const thumb = document.createElement('div');
    thumb.className = 'gallery-thumb active';
    thumb.innerHTML = `<img src="${url}" loading="lazy" alt="">`;
    thumb.onclick = function() {
      loadThumb(JSON.stringify(data), this);
    };
    strip.querySelectorAll('.gallery-thumb').forEach(t => t.classList.remove('active'));
    strip.prepend(thumb);
  }
}

function showError(msg) {
  const el = document.getElementById('error-msg');
  el.textContent = msg;
  el.style.display = 'block';
}

function downloadCurrent() {
  if (!currentGenData?.output_url) return;
  const a = document.createElement('a');
  a.href = currentGenData.output_url;
  a.download = 'generated_' + Date.now() + '.png';
  a.click();
}

function copyPrompt() {
  navigator.clipboard.writeText(document.getElementById('prompt').value);
}

function loadThumb(json, element) {
  const strip = document.getElementById('gallery-strip');
  strip.querySelectorAll('.gallery-thumb').forEach(t => t.classList.remove('active'));
  if (element) {
    element.classList.add('active');
  }

  const g = JSON.parse(json);
  if (g.output_path) {
    // Pass isNew = false so it doesn't create a duplicate thumbnail
    showPreview(`assets.php?f=${encodeURIComponent(g.output_path)}`, g, false);
  } else if (g.output_url) {
    showPreview(g.output_url, g, false);
  }
}

// ── Project modal ─────────────────────────────────────────────
function openNewProject(type) {
  document.getElementById('project-modal').classList.add('open');
  document.querySelector(`input[value="${type}"]`).checked = true;
  setTimeout(() => document.getElementById('new-proj-name').focus(), 50);
}
function closeModal() {
  document.getElementById('project-modal').classList.remove('open');
}

async function createProject() {
  const name = document.getElementById('new-proj-name').value.trim();
  const type = document.querySelector('input[name="proj-type"]:checked').value;
  const desc = document.getElementById('new-proj-desc').value.trim();
  const brandKitId = document.getElementById('new-proj-brand-kit').value;
  if (!name) { alert('Project name is required.'); return; }

  const fd = new FormData();
  fd.append('csrf_token', '<?= $auth->getCsrfToken() ?>');
  fd.append('action', 'create_project');
  fd.append('name', name);
  fd.append('type', type);
  fd.append('description', desc);
  fd.append('brand_kit_id', brandKitId);

  const res  = await fetch('project_api.php', { method: 'POST', body: fd });
  const data = await res.json();
  if (data.id) {
    window.location.href = `?project=${data.id}`;
  } else {
    alert(data.error || 'Failed to create project.');
  }
}

// Close modal on backdrop click
document.getElementById('project-modal').addEventListener('click', function(e) {
  if (e.target === this) closeModal();
});
</script>
</body>
</html>

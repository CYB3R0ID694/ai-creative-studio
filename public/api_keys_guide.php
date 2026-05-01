<?php
/**
 * AI Creative Studio — API Keys Guide
 */
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';

$userId = requireAuth($auth);
?>
<!DOCTYPE html>
<html lang="en" data-theme="auto">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>API Keys Guide — <?= htmlspecialchars(APP_NAME) ?></title>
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
    .page-wrap { max-width: 780px; margin: 0 auto; }
    .back-link { display: inline-flex; align-items: center; gap: 6px; color: var(--c-muted); text-decoration: none; font-size: .8rem; margin-bottom: 24px; }
    .back-link:hover { color: var(--c-text); }
    h1 { font-size: 1.8rem; font-weight: 800; letter-spacing: -.03em; margin-bottom: 8px; }
    .subtitle { color: var(--c-muted); font-size: .9rem; margin-bottom: 32px; line-height: 1.5; }
    
    .card {
      background: var(--c-surface);
      border: 1px solid var(--c-border);
      border-radius: 16px;
      padding: 24px;
      margin-bottom: 20px;
      display: flex;
      flex-direction: column;
      gap: 12px;
    }
    .card-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      border-bottom: 1px solid var(--c-border);
      padding-bottom: 12px;
      margin-bottom: 8px;
    }
    .provider-title {
      font-size: 1.1rem;
      font-weight: 800;
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .provider-models {
      font-family: var(--font-mono);
      font-size: 0.75rem;
      color: var(--c-muted);
      background: var(--c-surface2);
      padding: 4px 8px;
      border-radius: 6px;
    }
    .step-list {
      list-style: none;
      counter-reset: steps;
    }
    .step-list li {
      position: relative;
      padding-left: 32px;
      margin-bottom: 12px;
      font-size: 0.9rem;
      line-height: 1.5;
      color: var(--c-text);
    }
    .step-list li::before {
      counter-increment: steps;
      content: counter(steps);
      position: absolute;
      left: 0;
      top: 0;
      width: 22px;
      height: 22px;
      background: var(--c-surface2);
      border: 1px solid var(--c-border);
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 0.75rem;
      font-weight: 700;
      color: var(--c-accent);
    }
    .card a {
      color: var(--c-accent);
      text-decoration: none;
      font-weight: 600;
      transition: opacity 0.2s;
    }
    .card a:hover {
      opacity: 0.8;
      text-decoration: underline;
    }
    .cta-button {
      display: inline-block;
      background: var(--c-surface2);
      border: 1px solid var(--c-border);
      color: var(--c-text);
      padding: 8px 16px;
      border-radius: 8px;
      font-size: 0.8rem;
      font-weight: 600;
      text-decoration: none;
      margin-top: 8px;
      transition: all 0.2s;
    }
    .cta-button:hover {
      border-color: var(--c-accent);
      color: var(--c-accent);
      text-decoration: none;
    }
    
    .pricing-note {
      font-size: 0.75rem;
      color: var(--c-muted);
      margin-top: 8px;
      padding: 8px;
      background: rgba(255, 255, 255, 0.03);
      border-radius: 6px;
    }
  </style>
</head>
<body>
<div class="page-wrap">
  <a href="vault.php" class="back-link">← Back to API Key Vault</a>

  <h1>📚 How to get API Keys</h1>
  <div class="subtitle">Find instructions below on how to generate API keys for the different AI providers supported by AI Creative Studio. You only need to add the keys for the models you intend to use.</div>

  <!-- Google AI Studio -->
  <div class="card">
    <div class="card-header">
      <div class="provider-title">🔷 Google AI Studio</div>
      <div class="provider-models">Gemini Flash • Gemini Pro • Gemini Nano • DeepMind Imagen</div>
    </div>
    <ul class="step-list">
      <li>Go to the <a href="https://aistudio.google.com/app/apikey" target="_blank" rel="noopener noreferrer">Google AI Studio API Key page</a>.</li>
      <li>Sign in with your Google account.</li>
      <li>Click the <strong>"Create API Key"</strong> button.</li>
      <li>Select an existing Google Cloud project or create a new one.</li>
      <li>Copy the generated API key and save it in your Studio Vault.</li>
    </ul>
    <div class="pricing-note">
      <strong>Note:</strong> Google AI Studio currently offers a generous free tier for Gemini models, subject to rate limits.
    </div>
    <div>
      <a href="https://aistudio.google.com/app/apikey" target="_blank" rel="noopener noreferrer" class="cta-button">Get Google API Key ↗</a>
    </div>
  </div>

  <!-- OpenAI -->
  <div class="card">
    <div class="card-header">
      <div class="provider-title">🟩 OpenAI</div>
      <div class="provider-models">GPT-4o • DALL-E 3</div>
    </div>
    <ul class="step-list">
      <li>Go to the <a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener noreferrer">OpenAI Developer Platform</a>.</li>
      <li>Sign in or create an account.</li>
      <li>In the left sidebar, navigate to <strong>API Keys</strong>.</li>
      <li>Click <strong>"Create new secret key"</strong>.</li>
      <li>Name your key (e.g., "AI Creative Studio") and copy it immediately, as you won't be able to view it again.</li>
    </ul>
    <div class="pricing-note">
      <strong>Note:</strong> OpenAI requires a funded billing account. You must add a payment method in Settings &gt; Billing to use their API.
    </div>
    <div>
      <a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener noreferrer" class="cta-button">Get OpenAI API Key ↗</a>
    </div>
  </div>

  <!-- Hugging Face -->
  <div class="card">
    <div class="card-header">
      <div class="provider-title">🟨 Hugging Face</div>
      <div class="provider-models">SDXL</div>
    </div>
    <ul class="step-list">
      <li>Log in to <a href="https://huggingface.co/" target="_blank" rel="noopener noreferrer">Hugging Face</a>.</li>
      <li>Go to your profile settings and click on <strong>Access Tokens</strong> (or visit <a href="https://huggingface.co/settings/tokens" target="_blank" rel="noopener noreferrer">this link</a>).</li>
      <li>Click <strong>"Create new token"</strong>.</li>
      <li>Select the token type as <strong>Read</strong> or <strong>Write</strong> (Write is generally recommended for Inference API), name it, and generate.</li>
    </ul>
    <div>
      <a href="https://huggingface.co/settings/tokens" target="_blank" rel="noopener noreferrer" class="cta-button">Get Hugging Face Token ↗</a>
    </div>
  </div>

  <!-- Adobe Firefly -->
  <div class="card">
    <div class="card-header">
      <div class="provider-title">🟥 Adobe Firefly</div>
      <div class="provider-models">Adobe Firefly</div>
    </div>
    <ul class="step-list">
      <li>Go to the <a href="https://developer.adobe.com/console/projects" target="_blank" rel="noopener noreferrer">Adobe Developer Console</a>.</li>
      <li>Create a new project.</li>
      <li>Click <strong>"Add API"</strong> and select the <strong>Firefly Services API</strong>.</li>
      <li>Generate your OAuth Server-to-Server credentials.</li>
      <li>Copy your Client ID and Client Secret (some setups may require combining these or using a specific access token).</li>
    </ul>
    <div class="pricing-note">
      <strong>Note:</strong> Adobe Firefly API access is typically geared towards Enterprise accounts and may require specific Developer permissions.
    </div>
  </div>

  <!-- Canva AI -->
  <div class="card">
    <div class="card-header">
      <div class="provider-title">🟪 Canva AI</div>
      <div class="provider-models">Canva AI</div>
    </div>
    <ul class="step-list">
      <li>Visit the <a href="https://www.canva.com/developers/" target="_blank" rel="noopener noreferrer">Canva Developers portal</a>.</li>
      <li>Log in with your Canva account.</li>
      <li>Navigate to the Developer Dashboard and create a new App.</li>
      <li>Generate the necessary API credentials in your App's configuration section.</li>
    </ul>
  </div>

</div>
</body>
</html>

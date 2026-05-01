import re

with open('public/index.php', 'r') as f:
    content = f.read()

# Extract CSS
css_match = re.search(r'<style>(.*?)</style>', content, re.DOTALL)
css = css_match.group(1) if css_match else ''

# Clean up PHP tags
# We will just write a new clean HTML file.
html = f"""<!DOCTYPE html>
<html lang="en" data-theme="auto">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>AI Creative Studio</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
  <style>
    {css}
    .gallery-item.loading {{ opacity: 0.5; cursor: wait; }}
  </style>
</head>
<body>

<header class="topbar">
  <button class="menu-toggle btn-icon" onclick="document.body.classList.toggle('sidebar-open')" title="Menu">☰</button>
  <div class="logo">
    <div class="logo-dot"></div>
    AI Creative Studio
  </div>
  <div class="topbar-actions">
    <button class="theme-toggle" onclick="cycleTheme()" title="Toggle theme">
      <span id="theme-icon">◐</span>
    </button>
  </div>
</header>

<div class="main" style="grid-column: 1 / -1; height: calc(100vh - 56px);">
  <div class="canvas-wrap">
    <div class="canvas-header">
      <div class="canvas-title">Static Workspace</div>
    </div>
    
    <div class="preview-box" id="preview-box">
      <div id="loading-spinner" class="spinner" style="display: none;"></div>
      <img id="main-preview" src="" alt="Generated artwork will appear here" style="display: none;">
      <div class="empty-state" id="empty-state">
        <div class="empty-icon">✨</div>
        <div>Describe your vision in the prompt panel</div>
      </div>
    </div>
    
    <div class="gallery-strip" id="gallery-strip">
      <!-- Gallery items will be injected here -->
    </div>
  </div>
  
  <aside class="controls">
    <div class="controls-section">
      <div class="ctrl-label">AI Engine</div>
      <select class="ctrl-select" id="model-select">
        <option value="pollinations_flux">Pollinations (FLUX)</option>
        <option value="pollinations_turbo">Pollinations (Turbo)</option>
        <option value="pollinations_realism">Pollinations (Realism)</option>
        <option value="pollinations_anime">Pollinations (Anime)</option>
        <option value="pollinations_3d">Pollinations (3D)</option>
        <option value="custom_hf">Custom HuggingFace Model</option>
      </select>
    </div>
    
    <div class="controls-section" id="hf-key-section" style="display: none;">
      <div class="ctrl-label">HuggingFace Bearer Token</div>
      <input type="password" class="field-input" id="hf-token" placeholder="hf_..." style="margin-bottom: 8px;">
      <div class="ctrl-label">Model Name</div>
      <input type="text" class="field-input" id="hf-model" placeholder="black-forest-labs/FLUX.1-schnell" value="black-forest-labs/FLUX.1-schnell">
    </div>

    <div class="controls-section">
      <div class="ctrl-label">Prompt</div>
      <textarea class="ctrl-textarea" id="prompt" rows="4" placeholder="A bold packaging design for a luxury coffee brand, minimalist typography, dark rich tones…"></textarea>
    </div>
    
    <div class="controls-section">
      <div class="ctrl-label">Aspect Ratio</div>
      <div class="type-toggle" id="ar-toggle">
        <div class="type-option">
          <input type="radio" name="ar" id="ar-1-1" value="1024x1024" checked>
          <label for="ar-1-1">1:1</label>
        </div>
        <div class="type-option">
          <input type="radio" name="ar" id="ar-16-9" value="1024x576">
          <label for="ar-16-9">16:9</label>
        </div>
        <div class="type-option">
          <input type="radio" name="ar" id="ar-9-16" value="576x1024">
          <label for="ar-9-16">9:16</label>
        </div>
        <div class="type-option">
          <input type="radio" name="ar" id="ar-4-3" value="1024x768">
          <label for="ar-4-3">4:3</label>
        </div>
      </div>
    </div>
    
    <div class="controls-section">
      <button class="btn-generate" id="generate-btn">
        <span class="btn-icon-gen">✨</span> Generate Image
      </button>
    </div>
  </aside>
</div>

<script>
// Theme logic
const themes = ['auto', 'dark', 'light'];
let currentThemeIdx = 0;
function cycleTheme() {{
  currentThemeIdx = (currentThemeIdx + 1) % themes.length;
  document.documentElement.setAttribute('data-theme', themes[currentThemeIdx]);
}}

// UI Elements
const modelSelect = document.getElementById('model-select');
const hfSection = document.getElementById('hf-key-section');
const promptEl = document.getElementById('prompt');
const generateBtn = document.getElementById('generate-btn');
const spinner = document.getElementById('loading-spinner');
const emptyState = document.getElementById('empty-state');
const mainPreview = document.getElementById('main-preview');
const galleryStrip = document.getElementById('gallery-strip');

modelSelect.addEventListener('change', () => {{
  if (modelSelect.value === 'custom_hf') {{
    hfSection.style.display = 'block';
  }} else {{
    hfSection.style.display = 'none';
  }}
}});

// Load gallery from localStorage
let history = JSON.parse(localStorage.getItem('ai_gallery') || '[]');

function renderGallery() {{
  galleryStrip.innerHTML = '';
  history.forEach((item, index) => {{
    const img = document.createElement('div');
    img.className = 'gallery-item';
    img.style.backgroundImage = `url(${{item.url}})`;
    img.onclick = () => showImage(item.url);
    galleryStrip.appendChild(img);
  }});
}}

function showImage(url) {{
  emptyState.style.display = 'none';
  mainPreview.style.display = 'block';
  mainPreview.src = url;
}}

renderGallery();
if (history.length > 0) showImage(history[0].url);

// Generate
generateBtn.addEventListener('click', async () => {{
  const prompt = promptEl.value.trim();
  if (!prompt) return alert("Please enter a prompt!");
  
  const ar = document.querySelector('input[name="ar"]:checked').value;
  const [w, h] = ar.split('x').map(Number);
  const model = modelSelect.value;
  
  generateBtn.disabled = true;
  spinner.style.display = 'block';
  
  let imageUrl = '';
  
  try {{
    if (model.startsWith('pollinations_')) {{
      const pModel = model.replace('pollinations_', '');
      const seed = Math.floor(Math.random() * 1000000);
      imageUrl = `https://image.pollinations.ai/prompt/${{encodeURIComponent(prompt)}}?width=${{w}}&height=${{h}}&model=${{pModel}}&nologo=true&seed=${{seed}}`;
      
      // Wait for image to load to verify it works
      await new Promise((resolve, reject) => {{
        const img = new Image();
        img.onload = resolve;
        img.onerror = reject;
        img.src = imageUrl;
      }});
      
    }} else if (model === 'custom_hf') {{
      const token = document.getElementById('hf-token').value;
      const hfModel = document.getElementById('hf-model').value;
      
      if (!token) throw new Error("Please enter a HuggingFace token.");
      
      const res = await fetch(`https://router.huggingface.co/hf-inference/models/${{hfModel}}`, {{
        method: 'POST',
        headers: {{
          'Authorization': `Bearer ${{token}}`,
          'Content-Type': 'application/json'
        }},
        body: JSON.stringify({{ inputs: prompt, parameters: {{ width: w, height: h }} }})
      }});
      
      if (!res.ok) throw new Error(`HF Error: ${{res.status}}`);
      const blob = await res.blob();
      imageUrl = URL.createObjectURL(blob);
    }}
    
    // Success
    showImage(imageUrl);
    history.unshift({{ url: imageUrl, prompt, model }});
    if (history.length > 50) history.pop();
    localStorage.setItem('ai_gallery', JSON.stringify(history));
    renderGallery();
    
  }} catch (err) {{
    alert(err.message);
  }} finally {{
    generateBtn.disabled = false;
    spinner.style.display = 'none';
  }}
}});
</script>
</body>
</html>
"""

with open('docs/index.html', 'w') as f:
    f.write(html)

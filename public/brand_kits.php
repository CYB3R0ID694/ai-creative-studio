<?php
/**
 * AI Creative Studio — Brand Kits Manager
 */
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';

$userId = requireAuth($auth);
$user   = $db->fetchOne('SELECT name, email, role FROM users WHERE id = :id', [':id' => $userId]);

// Handle POST actions
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $auth->validateCsrf($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';
    if ($action === 'create_kit') {
        $name        = trim($_POST['name'] ?? '');
        $colors      = trim($_POST['hex_colors'] ?? '');
        $font        = trim($_POST['primary_font'] ?? '');
        $voice       = trim($_POST['brand_voice'] ?? '');

        if ($name) {
            $db->execute('INSERT INTO brand_kits (user_id, name, hex_colors, primary_font, brand_voice) VALUES (:u, :n, :c, :f, :v)', [
                ':u' => $userId,
                ':n' => $name,
                ':c' => $colors,
                ':f' => $font,
                ':v' => $voice
            ]);
            $message = "Brand Kit '$name' created!";
        }
    } elseif ($action === 'delete_kit') {
        $kitId = (int)($_POST['kit_id'] ?? 0);
        $db->execute('DELETE FROM brand_kits WHERE id = :id AND user_id = :u', [':id' => $kitId, ':u' => $userId]);
        $message = "Brand Kit deleted.";
    }
}

// Fetch user's brand kits
$kits = $db->fetchAll('SELECT * FROM brand_kits WHERE user_id = :u ORDER BY created_at DESC', [':u' => $userId]);
$csrf = $auth->getCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Brand Kits - AI Creative Studio</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --bg: #0f172a; --text: #f8fafc; --primary: #e8ff47; --surface: #1e293b; --danger: #ef4444; }
        body { font-family: 'Inter', system-ui, sans-serif; background: var(--bg); color: var(--text); padding: 2rem; max-width: 900px; margin: 0 auto; }
        a { color: var(--primary); text-decoration: none; }
        .card { background: var(--surface); padding: 1.5rem; border-radius: 12px; margin-bottom: 2rem; border: 1px solid #334155; }
        h1, h2 { margin-top: 0; }
        .alert { background: #10b981; color: white; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; }
        .form-group { margin-bottom: 1rem; }
        label { display: block; margin-bottom: 0.5rem; font-size: 0.9rem; color: #cbd5e1; }
        input[type="text"], textarea { width: 100%; background: #0f172a; border: 1px solid #334155; color: white; padding: 0.75rem; border-radius: 6px; box-sizing: border-box; }
        textarea { resize: vertical; min-height: 80px; }
        button { background: var(--primary); color: black; font-weight: bold; border: none; padding: 0.75rem 1.5rem; border-radius: 6px; cursor: pointer; transition: opacity 0.2s; }
        button:hover { opacity: 0.9; }
        button.danger { background: var(--danger); color: white; padding: 0.5rem 1rem; font-size: 0.8rem; }
        
        .kits-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 1rem; }
        .kit-card { background: var(--surface); padding: 1rem; border-radius: 8px; border: 1px solid #334155; position: relative; }
        .kit-title { font-size: 1.2rem; font-weight: bold; color: var(--primary); margin-bottom: 0.5rem; }
        .kit-meta { font-size: 0.85rem; color: #94a3b8; margin-bottom: 0.25rem; }
    </style>
</head>
<body>
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
        <h1>🎨 Brand Kits Manager</h1>
        <a href="index.php">← Back to Studio</a>
    </div>

    <?php if ($message): ?>
        <div class="alert"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <div class="card">
        <h2>Create New Brand Kit</h2>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="create_kit">
            
            <div class="form-group">
                <label>Brand Name</label>
                <input type="text" name="name" required placeholder="e.g., Luxury Coffee Co.">
            </div>
            
            <div class="form-group">
                <label>Mandatory Hex Colors (comma separated)</label>
                <input type="text" name="hex_colors" placeholder="e.g., #1A1A1A, #D4AF37">
            </div>
            
            <div class="form-group">
                <label>Primary Typography</label>
                <input type="text" name="primary_font" placeholder="e.g., Playfair Display for headers, modern minimalist">
            </div>
            
            <div class="form-group">
                <label>Brand Voice / Style Prompt</label>
                <textarea name="brand_voice" placeholder="High-end, sophisticated, moody lighting. Avoid cartoons."></textarea>
            </div>
            
            <button type="submit">+ Create Brand Kit</button>
        </form>
    </div>

    <h2>Your Saved Brand Kits</h2>
    <?php if (empty($kits)): ?>
        <p style="color: #94a3b8;">No brand kits created yet. Create one above to easily inject brand styles into your generations!</p>
    <?php else: ?>
        <div class="kits-grid">
            <?php foreach ($kits as $kit): ?>
                <div class="kit-card">
                    <div class="kit-title"><?= htmlspecialchars($kit['name']) ?></div>
                    <?php if ($kit['hex_colors']): ?>
                        <div class="kit-meta"><strong>Colors:</strong> <?= htmlspecialchars($kit['hex_colors']) ?></div>
                    <?php endif; ?>
                    <?php if ($kit['primary_font']): ?>
                        <div class="kit-meta"><strong>Font:</strong> <?= htmlspecialchars($kit['primary_font']) ?></div>
                    <?php endif; ?>
                    
                    <form method="POST" style="margin-top: 1rem;">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <input type="hidden" name="action" value="delete_kit">
                        <input type="hidden" name="kit_id" value="<?= $kit['id'] ?>">
                        <button type="submit" class="danger">Delete</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

</body>
</html>

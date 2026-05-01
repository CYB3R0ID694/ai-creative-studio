<?php
/**
 * AI Creative Studio — Admin Panel
 * Manage users, view activity, and update token balances.
 */
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';

$userId = requireAuth($auth);

// 1. Verify Admin Role
$currentUser = $db->fetchOne('SELECT role FROM users WHERE id = :id', [':id' => $userId]);
if (!$currentUser || $currentUser['role'] !== 'admin') {
    http_response_code(403);
    die('<h1>403 Forbidden</h1><p>You must be an administrator to access this panel.</p>');
}

// 2. Handle POST Actions (Update Tokens / Status)
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $auth->validateCsrf($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';
    $targetId = (int)($_POST['target_user_id'] ?? 0);

    if ($targetId > 0) {
        if ($action === 'update_tokens') {
            $newTokens = (int)($_POST['tokens'] ?? 0);
            $db->execute('UPDATE users SET tokens = :t WHERE id = :id', [':t' => $newTokens, ':id' => $targetId]);
            $message = "Tokens updated successfully for user ID $targetId.";
        } elseif ($action === 'toggle_status') {
            $db->execute('UPDATE users SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = :id', [':id' => $targetId]);
            $message = "User status toggled successfully.";
        }
    }
}

// 3. Fetch Analytics & Users
$totalGenerations = $db->fetchScalar('SELECT COUNT(*) FROM generations');
$totalUsers = $db->fetchScalar('SELECT COUNT(*) FROM users');

$users = $db->fetchAll('
    SELECT u.id, u.name, u.email, u.role, u.is_active, u.tokens, u.created_at, u.last_login_at,
           (SELECT COUNT(*) FROM generations g WHERE g.user_id = u.id) as gen_count
    FROM users u
    ORDER BY u.created_at DESC
');

$csrf = $auth->getCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - AI Creative Studio</title>
    <style>
        :root { --bg: #0f172a; --text: #f8fafc; --primary: #3b82f6; --danger: #ef4444; --success: #10b981; }
        body { font-family: system-ui, sans-serif; background: var(--bg); color: var(--text); padding: 2rem; }
        .card { background: #1e293b; padding: 1.5rem; border-radius: 8px; margin-bottom: 2rem; }
        table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
        th, td { padding: 0.75rem; text-align: left; border-bottom: 1px solid #334155; }
        th { color: #94a3b8; font-size: 0.875rem; text-transform: uppercase; }
        input[type="number"] { background: #0f172a; color: white; border: 1px solid #334155; padding: 0.25rem 0.5rem; border-radius: 4px; width: 80px; }
        button { background: var(--primary); color: white; border: none; padding: 0.25rem 0.75rem; border-radius: 4px; cursor: pointer; }
        button.danger { background: var(--danger); }
        .alert { background: var(--success); color: white; padding: 1rem; border-radius: 4px; margin-bottom: 1rem; }
        .stats { display: flex; gap: 2rem; }
        .stat-box { background: #1e293b; padding: 1.5rem; border-radius: 8px; flex: 1; text-align: center; }
        .stat-box h2 { font-size: 2.5rem; margin: 0; color: var(--primary); }
    </style>
</head>
<body>
    <div style="display: flex; justify-content: space-between; align-items: center;">
        <h1>🛡️ Admin Dashboard</h1>
        <a href="index.php" style="color: var(--primary);">← Back to Studio</a>
    </div>

    <?php if ($message): ?>
        <div class="alert"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <div class="stats">
        <div class="stat-box">
            <h2><?= number_format((float)$totalUsers) ?></h2>
            <p>Total Registered Users</p>
        </div>
        <div class="stat-box">
            <h2><?= number_format((float)$totalGenerations) ?></h2>
            <p>Total AI Generations</p>
        </div>
    </div>

    <div class="card" style="margin-top: 2rem;">
        <h3>User Management</h3>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Generations</th>
                    <th>Tokens</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                <tr>
                    <td><?= $u['id'] ?></td>
                    <td><?= htmlspecialchars($u['name']) ?></td>
                    <td><?= htmlspecialchars($u['email']) ?></td>
                    <td><?= $u['role'] === 'admin' ? '👑 Admin' : 'User' ?></td>
                    <td>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="toggle_status">
                            <input type="hidden" name="target_user_id" value="<?= $u['id'] ?>">
                            <button type="submit" class="<?= $u['is_active'] ? '' : 'danger' ?>">
                                <?= $u['is_active'] ? 'Active' : 'Suspended' ?>
                            </button>
                        </form>
                    </td>
                    <td><?= $u['gen_count'] ?></td>
                    <td>
                        <form method="POST" style="display: flex; gap: 0.5rem; align-items: center;">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="update_tokens">
                            <input type="hidden" name="target_user_id" value="<?= $u['id'] ?>">
                            <input type="number" name="tokens" value="<?= $u['tokens'] ?>" min="0">
                            <button type="submit">Save</button>
                        </form>
                    </td>
                    <td>
                        <!-- Add subscription logic or deeper logs here -->
                        <a href="#" style="color: #94a3b8; font-size: 0.875rem;">View Logs</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</body>
</html>

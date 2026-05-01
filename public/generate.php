<?php
/**
 * AI Creative Studio — Generation Endpoint
 * POST: project_id, provider, prompt, neg_prompt, width, height, [ref_image file]
 */
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['error' => 'Method not allowed.'], 405);
}

$userId = requireAuth($auth);

if (!$auth->validateCsrf($_POST['csrf_token'] ?? '')) {
    jsonResponse(['error' => 'Invalid CSRF token.'], 403);
}

// Check User Tokens
$userTokens = (int) $db->fetchScalar('SELECT tokens FROM users WHERE id = :id', [':id' => $userId]);
if ($userTokens <= 0) {
    jsonResponse(['error' => 'Insufficient tokens. Please contact the administrator.'], 402); // 402 Payment Required
}

$projectId = (int) ($_POST['project_id'] ?? 0);
$provider  = trim($_POST['provider'] ?? '');
$prompt    = trim($_POST['prompt'] ?? '');
$negPrompt = trim($_POST['neg_prompt'] ?? '');
$width     = max(64, min(4096, (int) ($_POST['width']  ?? 1024)));
$height    = max(64, min(4096, (int) ($_POST['height'] ?? 1024)));

if (!$projectId || !$provider || !$prompt) {
    jsonResponse(['error' => 'project_id, provider, and prompt are required.'], 400);
}

// Validate project ownership
$project = $db->fetchOne(
    'SELECT id, type, brand_kit_id FROM projects WHERE id = :id AND user_id = :u',
    [':id' => $projectId, ':u' => $userId]
);
if (!$project) {
    jsonResponse(['error' => 'Project not found.'], 404);
}

// Inject Brand Kit context if attached
if ($project['brand_kit_id']) {
    $brandKit = $db->fetchOne('SELECT * FROM brand_kits WHERE id = :id', [':id' => $project['brand_kit_id']]);
    if ($brandKit) {
        $brandContext = "\n\n[CRITICAL BRAND GUIDELINES]\n";
        if (!empty($brandKit['brand_voice'])) {
            $brandContext .= "Tone & Style: " . $brandKit['brand_voice'] . "\n";
        }
        if (!empty($brandKit['hex_colors'])) {
            $brandContext .= "Mandatory Color Palette: " . $brandKit['hex_colors'] . "\n";
        }
        if (!empty($brandKit['primary_font'])) {
            $brandContext .= "Typography Context: " . $brandKit['primary_font'] . "\n";
        }
        $brandContext .= "Ensure the output strictly adheres to these brand guidelines.";
        
        $prompt .= $brandContext;
    }
}

// Handle reference image upload
$refPath = null;
if (!empty($_FILES['ref_image']['tmp_name'])) {
    try {
        $refPath = $storage->saveUploadedRef($_FILES['ref_image']);
    } catch (\Exception $e) {
        jsonResponse(['error' => 'Reference image upload failed: ' . $e->getMessage()], 400);
    }
}

// Insert pending generation record
$expiry = date('Y-m-d H:i:s', strtotime('+' . STORAGE_MAX_AGE_DAYS . ' days'));
$db->execute(
    'INSERT INTO generations
       (user_id, project_id, provider, model, prompt, neg_prompt, width, height, ref_image, output_type, status, expires_at)
     VALUES (:u, :p, :prov, :model, :pr, :np, :w, :h, :ri, :ot, "pending", :ex)',
    [
        ':u'    => $userId,
        ':p'    => $projectId,
        ':prov' => $provider,
        ':model'=> $provider,
        ':pr'   => $prompt,
        ':np'   => $negPrompt ?: null,
        ':w'    => $width,
        ':h'    => $height,
        ':ri'   => $refPath,
        ':ot'   => $project['type'],
        ':ex'   => $expiry,
    ]
);
$genId = $db->lastInsertId();

// Call the API
$router = new \App\Api\ApiRouter($vault, $userId);

try {
    $result = $router->generate([
        'provider'        => $provider,
        'prompt'          => $prompt,
        'neg_prompt'      => $negPrompt,
        'width'           => $width,
        'height'          => $height,
        'ref_image_path'  => $refPath ? $storage->fullPath($refPath) : null,
    ]);
} catch (\Exception $e) {
    $db->execute('UPDATE generations SET status = "failed", error_msg = :e WHERE id = :id',
        [':e' => $e->getMessage(), ':id' => $genId]);
    jsonResponse(['error' => 'API call failed: ' . $e->getMessage()], 500);
}

if (isset($result['error'])) {
    $db->execute('UPDATE generations SET status = "failed", error_msg = :e WHERE id = :id',
        [':e' => $result['error'], ':id' => $genId]);
    jsonResponse(['error' => $result['error']], 502);
}

// Save the output asset
$outputPath = null;
try {
    if (!empty($result['b64'])) {
        $mime       = $result['mime'] ?? 'image/png';
        $outputPath = $storage->saveBase64Image($result['b64'], $mime);
    } elseif (!empty($result['url']) && !isset($result['note'])) {
        $outputPath = $storage->saveFromUrl($result['url']);
    }
} catch (\Exception $e) {
    // Non-fatal: we still have the URL
    error_log("Storage error for gen $genId: " . $e->getMessage());
}

$db->execute(
    'UPDATE generations SET status = "done", output_path = :op WHERE id = :id',
    [':op' => $outputPath, ':id' => $genId]
);

// Deduct 1 token for a successful generation
$db->execute('UPDATE users SET tokens = tokens - 1 WHERE id = :id', [':id' => $userId]);

// Optional: AI Marketing Critic Scoring
// In a real app this should be queued as a background job to avoid delaying the UI response
if ($outputPath && $project['type'] === 'image') {
    try {
        $critic = new \App\Api\MarketingCritic($vault, $db, $userId);
        $critic->evaluateGeneration($genId, $storage->fullPath($outputPath), $prompt);
    } catch (\Exception $e) {
        error_log("Marketing Critic failed for gen $genId: " . $e->getMessage());
    }
}

// Build the response URL
$outputUrl = null;
if ($outputPath) {
    $outputUrl = $storage->assetUrl($outputPath);
} elseif (!empty($result['url'])) {
    $outputUrl = $result['url'];
}

jsonResponse([
    'gen_id'     => $genId,
    'output_url' => $outputUrl,
    'note'       => $result['note'] ?? null,
]);

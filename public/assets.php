<?php
/**
 * assets.php — Securely serve generated images/videos
 * Assets are stored outside public web root; this script gates access to authenticated users only.
 */
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';

$userId = requireAuth($auth);

$rel = $_GET['f'] ?? '';
if (!$rel) { http_response_code(400); exit('Missing file parameter.'); }

// Sanitize: strip traversal sequences
$rel = preg_replace('/\.\.+/', '', $rel);
$rel = ltrim($rel, '/');

$fullPath = $storage->fullPath($rel);

if (!file_exists($fullPath) || !is_file($fullPath)) {
    http_response_code(404);
    exit('File not found.');
}

// Verify the file is within STORAGE_BASE (belt-and-suspenders)
$realFull = realpath($fullPath);
$realBase = realpath(STORAGE_BASE);
if (!$realFull || !$realBase || !str_starts_with($realFull, $realBase . DIRECTORY_SEPARATOR)) {
    http_response_code(403);
    exit('Access denied.');
}

// Verify user owns a generation that references this file
$owned = $db->fetchOne(
    'SELECT id FROM generations WHERE user_id=:u AND (output_path=:f OR ref_image=:f)',
    [':u' => $userId, ':f' => $rel]
);
if (!$owned) {
    http_response_code(403);
    exit('Access denied.');
}

// Serve the file
$mime = mime_content_type($fullPath) ?: 'application/octet-stream';
$size = filesize($fullPath);

header('Content-Type: ' . $mime);
header('Content-Length: ' . $size);
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');

readfile($fullPath);

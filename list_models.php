<?php
require_once __DIR__ . '/bootstrap.php';

$vault = new \App\Api\ApiVault(\App\Database\Database::getInstance());
// We know user 1 has 'google_imagen' or 'gemini_flash'
$key = $vault->getKey(1, 'gemini_flash');

$ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models?key=" . urlencode($key));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $resp = curl_exec($ch);
    
    $data = json_decode($resp, true);
if (isset($data['models'])) {
    foreach ($data['models'] as $m) {
        if (str_contains($m['name'], 'imagen')) {
            echo $m['name'] . " -> " . implode(", ", $m['supportedGenerationMethods']) . "\n";
        }
    }
} else {
    print_r($data);
}

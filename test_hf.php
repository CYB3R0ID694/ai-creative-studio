<?php
require_once __DIR__ . '/bootstrap.php';

$vault = new \App\Api\ApiVault(\App\Database\Database::getInstance());
$key = $vault->getKey(1, 'huggingface_sdxl');

if (!$key) {
    echo "No HuggingFace key found.\n";
    exit;
}

$model = 'stabilityai/stable-diffusion-xl-base-1.0';
$body  = json_encode([
    'inputs'     => 'A futuristic cityscape',
    'parameters' => [
        'width'  => 512,
        'height' => 512,
    ],
]);

$url  = "https://api-inference.huggingface.co/models/$model";
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $body,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . $key],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 120,
    CURLOPT_SSL_VERIFYPEER => true,
]);
$raw = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

echo "HTTP CODE: $httpCode\n";
if (str_starts_with($raw, "\x89PNG") || str_starts_with($raw, "\xFF\xD8")) {
    echo "SUCCESS! Got image bytes.\n";
} else {
    echo "RAW RESPONSE:\n";
    echo substr($raw, 0, 500) . "\n";
}

<?php
require_once __DIR__ . '/bootstrap.php';

$db = \App\Database\Database::getInstance();
$vault = new \App\Api\ApiVault($db);
$key = $vault->getKey(1, 'huggingface_sdxl');

$model = 'black-forest-labs/FLUX.1-schnell';
$body  = json_encode([
    'inputs'     => 'a beautiful cat',
    'parameters' => [
        'width'  => 1024,
        'height' => 576,
    ],
]);

$url  = "https://router.huggingface.co/hf-inference/models/$model";

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $key,
    'Content-Type: application/json'
]);
$raw = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

echo "Code: $code\n";
if (str_starts_with($raw, "\x89PNG") || str_starts_with($raw, "\xFF\xD8")) {
    echo "SUCCESS: Got image bytes.\n";
} else {
    echo "FAILED ($code): $raw\n";
}

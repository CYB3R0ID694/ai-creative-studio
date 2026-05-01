<?php
$prompt = urlencode("A futuristic cityscape, cyberpunk, neon lights");
$w = 512;
$h = 512;
$url = "https://image.pollinations.ai/prompt/{$prompt}?width={$w}&height={$h}&nologo=true";

echo "Testing Pollinations URL: $url\n";
$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
$raw = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

if ($code == 200 && (str_starts_with($raw, "\xFF\xD8") || str_starts_with($raw, "\x89PNG"))) {
    echo "POLLINATIONS WORKED! Got image bytes.\n";
} else {
    echo "POLLINATIONS FAILED. Code: $code\n";
}

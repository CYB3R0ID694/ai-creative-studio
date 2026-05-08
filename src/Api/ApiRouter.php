<?php
/**
 * AI Creative Studio — API Router
 * Dispatches generation jobs to the correct AI provider using decrypted keys.
 */
declare(strict_types=1);

namespace App\Api;

class ApiRouter
{
    private ApiVault $vault;
    private int      $userId;

    public function __construct(ApiVault $vault, int $userId)
    {
        $this->vault  = $vault;
        $this->userId = $userId;
    }

    /**
     * Generate an image (or initiate a video job).
     *
     * @param array{
     *   provider: string,
     *   prompt: string,
     *   neg_prompt?: string,
     *   width: int,
     *   height: int,
     *   ref_image_path?: string,
     * } $params
     * @return array{url?: string, b64?: string, job_id?: string, error?: string}
     */
    public function generate(array $params): array
    {
        $provider = $params['provider'] ?? '';

        // Free providers that require no key
        if (in_array($provider, FREE_PROVIDERS)) {
            if (str_starts_with($provider, 'pollinations_')) {
                return $this->callPollinations($params);
            }
            if ($provider === 'robohash') {
                return $this->callRobohash($params);
            }
            if ($provider === 'lorem_picsum') {
                return $this->callLoremPicsum($params);
            }
            if ($provider === 'lorem_flickr') {
                return $this->callLoremFlickr($params);
            }
            if ($provider === 'placebear') {
                return $this->callPlacebear($params);
            }
            if ($provider === 'placebeard') {
                return $this->callPlacebeard($params);
            }
            if ($provider === 'dummyimage') {
                return $this->callDummyImage($params);
            }
            if ($provider === 'placedog') {
                return $this->callPlaceDog($params);
            }
        }

        $key = $this->vault->getKey($this->userId, $provider);

        if (!$key) {
            return ['error' => "No active API key found for provider '$provider'."];
        }

        return match($provider) {
            'gemini_flash', 'gemini_pro', 'gemini_nano', 'nano_banana_pro' => $this->callGemini($key, $params),
            'google_imagen'               => $this->callImagen($key, $params),
            'openai_gpt4o'                => $this->callOpenAiChat($key, $params),
            'openai_dalle3'               => $this->callOpenAiDalle($key, $params),
            'adobe_firefly'               => $this->callFirefly($key, $params),
            'huggingface_sdxl'            => $this->callHuggingFace($key, $params),
            'together_ai'                 => $this->callTogetherAi($key, $params),
            'prodia_ai'                   => $this->callProdia($key, $params),
            'canva_ai'                    => ['error' => 'Canva OAuth not configured'],
            default                       => ['error' => "Unknown provider: $provider"],
        };
    }

    // ── Provider Implementations ──────────────────────────────────────────────

    private function callGemini(string $key, array $p): array
    {
        $model = match($p['provider']) {
            'gemini_pro'      => 'gemini-1.5-pro',
            'gemini_nano'     => 'gemini-1.5-flash-8b',
            'nano_banana_pro' => 'nano-banana-pro-preview',
            default           => 'gemini-1.5-flash',
        };
        $parts   = [['text' => $p['prompt']]];

        if (!empty($p['ref_image_path']) && file_exists($p['ref_image_path'])) {
            $b64  = base64_encode(file_get_contents($p['ref_image_path']));
            $mime = mime_content_type($p['ref_image_path']) ?: 'image/jpeg';
            $parts[] = ['inline_data' => ['mime_type' => $mime, 'data' => $b64]];
        }

        $reqBody = [
            'contents' => [['parts' => $parts]],
        ];
        
        if ($p['provider'] === 'nano_banana_pro') {
            $reqBody['generationConfig'] = ['responseModalities' => ['IMAGE', 'TEXT']];
        }

        $body = json_encode($reqBody);

        $url  = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($key);
        $resp = $this->post($url, $body);

        if (isset($resp['error'])) {
            return ['error' => $resp['error']['message'] ?? 'Gemini error'];
        }

        // Extract inline image from response
        $parts = $resp['candidates'][0]['content']['parts'] ?? [];
        foreach ($parts as $part) {
            if (isset($part['inlineData']['data'])) {
                return ['b64' => $part['inlineData']['data'], 'mime' => $part['inlineData']['mimeType']];
            }
        }

        // Text-only response (not an image generation model path)
        $text = $parts[0]['text'] ?? 'No image returned.';
        return ['error' => "Gemini returned text only: $text"];
    }

    private function callImagen(string $key, array $p): array
    {
        $body = json_encode([
            'instances' => [
                ['prompt' => $p['prompt']]
            ],
            'parameters' => [
                'sampleCount' => 1,
            ]
        ]);

        $url  = "https://generativelanguage.googleapis.com/v1beta/models/imagen-4.0-generate-001:predict?key=" . urlencode($key);
        $resp = $this->post($url, $body);

        if (isset($resp['error'])) {
            return ['error' => $resp['error']['message'] ?? 'Imagen error'];
        }

        $b64 = $resp['predictions'][0]['bytesBase64Encoded'] ?? null;
        if ($b64) {
            $mime = $resp['predictions'][0]['mimeType'] ?? 'image/jpeg';
            return ['b64' => $b64, 'mime' => $mime];
        }

        return ['error' => 'Imagen returned no image data.'];
    }

    private function callOpenAiChat(string $key, array $p): array
    {
        $body = json_encode([
            'model'    => 'gpt-4o',
            'messages' => [['role' => 'user', 'content' => $p['prompt']]],
        ]);

        $resp = $this->post('https://api.openai.com/v1/chat/completions', $body, [
            'Authorization: Bearer ' . $key,
        ]);

        if (isset($resp['error'])) {
            return ['error' => $resp['error']['message']];
        }

        return ['text' => $resp['choices'][0]['message']['content'] ?? ''];
    }

    private function callOpenAiDalle(string $key, array $p): array
    {
        $size = $this->nearestDalleSize((int)$p['width'], (int)$p['height']);

        $body = json_encode([
            'model'   => 'dall-e-3',
            'prompt'  => $p['prompt'],
            'n'       => 1,
            'size'    => $size,
            'quality' => 'hd',
        ]);

        $resp = $this->post('https://api.openai.com/v1/images/generations', $body, [
            'Authorization: Bearer ' . $key,
        ]);

        if (isset($resp['error'])) {
            return ['error' => $resp['error']['message']];
        }

        return ['url' => $resp['data'][0]['url'] ?? ''];
    }

    private function callFirefly(string $key, array $p): array
    {
        // Adobe Firefly Services uses OAuth; key is expected to be a pre-obtained Bearer token
        $body = json_encode([
            'prompt'      => $p['prompt'],
            'negativePrompt' => $p['neg_prompt'] ?? '',
            'size'        => ['width' => (int)$p['width'], 'height' => (int)$p['height']],
            'numVariations' => 1,
        ]);

        $resp = $this->post('https://firefly-api.adobe.io/v3/images/generate', $body, [
            'Authorization: Bearer ' . $key,
            'x-api-key: ' . $key,
        ]);

        if (isset($resp['error_code'])) {
            return ['error' => $resp['message'] ?? 'Firefly error'];
        }

        $url = $resp['outputs'][0]['image']['url'] ?? null;
        return $url ? ['url' => $url] : ['error' => 'Firefly returned no image.'];
    }

    private function callHuggingFace(string $key, array $p): array
    {
        $w = (int)$p['width'];
        $h = (int)$p['height'];
        
        // Scale down to max 1024 while preserving aspect ratio, multiple of 8
        if (max($w, $h) > 1024) {
            if ($w > $h) {
                $h = (int)round(($h / $w) * 1024);
                $w = 1024;
            } else {
                $w = (int)round(($w / $h) * 1024);
                $h = 1024;
            }
        }
        $w = $w - ($w % 8);
        $h = $h - ($h % 8);

        $model = 'black-forest-labs/FLUX.1-schnell';
        $body  = json_encode([
            'inputs'     => $p['prompt'],
            'parameters' => [
                'negative_prompt' => $p['neg_prompt'] ?? '',
                'width'           => max(64, $w),
                'height'          => max(64, $h),
            ],
        ]);

        $url  = "https://router.huggingface.co/hf-inference/models/$model";
        $raw  = $this->postRaw($url, $body, ['Authorization: Bearer ' . $key]);

        if (!$raw) {
            return ['error' => 'HuggingFace returned an empty response.'];
        }

        // HuggingFace returns raw image bytes
        if (str_starts_with($raw, "\x89PNG") || str_starts_with($raw, "\xFF\xD8")) {
            return ['b64' => base64_encode($raw), 'mime' => 'image/png'];
        }

        // JSON error
        $decoded = json_decode($raw, true);
        return ['error' => $decoded['error'] ?? 'HuggingFace error: Unknown response.'];
    }

    private function callPollinations(array $p): array
    {
        $prompt = urlencode($p['prompt']);
        $w = (int)$p['width'];
        $h = (int)$p['height'];
        
        $model = str_replace('pollinations_', '', $p['provider'] ?? 'flux');
        $url = "https://image.pollinations.ai/prompt/{$prompt}?width={$w}&height={$h}&model={$model}&nologo=true";
        
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        
        if ($code == 200 && (str_starts_with($raw, "\xFF\xD8") || str_starts_with($raw, "\x89PNG"))) {
            return ['b64' => base64_encode($raw), 'mime' => 'image/jpeg'];
        }
        
        return ['error' => "Pollinations returned an error or invalid image. Code: $code"];
    }

    private function callRobohash(array $p): array
    {
        $prompt = urlencode($p['prompt'] ?? 'random');
        $set = 'set1'; // default robot
        $promptLower = strtolower($p['prompt'] ?? '');
        if (str_contains($promptLower, 'cat')) {
            $set = 'set4';
        } elseif (str_contains($promptLower, 'monster')) {
            $set = 'set2';
        } elseif (str_contains($promptLower, 'human') || str_contains($promptLower, 'face')) {
            $set = 'set5';
        }

        $url = "https://robohash.org/{$prompt}?set={$set}";

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($code == 200 && str_starts_with($raw, "\x89PNG")) {
            return ['b64' => base64_encode($raw), 'mime' => 'image/png'];
        }

        return ['error' => "Robohash returned an error or invalid image. Code: $code"];
    }

    private function callLoremPicsum(array $p): array
    {
        $prompt = urlencode($p['prompt'] ?? 'random');
        $w = (int)$p['width'];
        $h = (int)$p['height'];

        $url = "https://picsum.photos/seed/{$prompt}/{$w}/{$h}";

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($code == 200 && (str_starts_with($raw, "\xFF\xD8") || str_starts_with($raw, "\x89PNG"))) {
            return ['b64' => base64_encode($raw), 'mime' => 'image/jpeg'];
        }

        return ['error' => "Lorem Picsum returned an error or invalid image. Code: $code"];
    }

    private function callLoremFlickr(array $p): array
    {
        $w = (int)$p['width'];
        $h = (int)$p['height'];

        // LoremFlickr takes comma separated keywords
        $keywords = urlencode(implode(',', explode(' ', trim($p['prompt'] ?? 'random'))));
        $url = "https://loremflickr.com/{$w}/{$h}/{$keywords}";

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($code == 200 && (str_starts_with($raw, "\xFF\xD8") || str_starts_with($raw, "\x89PNG"))) {
            return ['b64' => base64_encode($raw), 'mime' => 'image/jpeg'];
        }

        return ['error' => "Lorem Flickr returned an error or invalid image. Code: $code"];
    }

    private function callPlacebear(array $p): array
    {
        $w = (int)$p['width'];
        $h = (int)$p['height'];

        $url = "https://placebear.com/{$w}/{$h}";

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($code == 200 && (str_starts_with($raw, "\xFF\xD8") || str_starts_with($raw, "\x89PNG"))) {
            return ['b64' => base64_encode($raw), 'mime' => 'image/jpeg'];
        }

        return ['error' => "Placebear returned an error or invalid image. Code: $code"];
    }

    private function callPlacebeard(array $p): array
    {
        $w = (int)$p['width'];
        $h = (int)$p['height'];

        $url = "https://placebeard.it/{$w}/{$h}";

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($code == 200 && (str_starts_with($raw, "\xFF\xD8") || str_starts_with($raw, "\x89PNG"))) {
            return ['b64' => base64_encode($raw), 'mime' => 'image/jpeg'];
        }

        return ['error' => "Placebeard returned an error or invalid image. Code: $code"];
    }

    private function callDummyImage(array $p): array
    {
        $w = (int)$p['width'];
        $h = (int)$p['height'];
        $prompt = urlencode($p['prompt'] ?? 'Placeholder');

        $url = "https://dummyimage.com/{$w}x{$h}/000/fff.png?text={$prompt}";

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($code == 200 && str_starts_with($raw, "\x89PNG")) {
            return ['b64' => base64_encode($raw), 'mime' => 'image/png'];
        }

        return ['error' => "DummyImage returned an error or invalid image. Code: $code"];
    }

    private function callPlaceDog(array $p): array
    {
        $w = (int)$p['width'];
        $h = (int)$p['height'];

        $url = "https://placedog.net/{$w}/{$h}?random";

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($code == 200 && (str_starts_with($raw, "\xFF\xD8") || str_starts_with($raw, "\x89PNG"))) {
            return ['b64' => base64_encode($raw), 'mime' => 'image/jpeg'];
        }

        return ['error' => "PlaceDog returned an error or invalid image. Code: $code"];
    }

    private function callTogetherAi(string $key, array $p): array
    {
        $w = (int)$p['width'];
        $h = (int)$p['height'];
        if (max($w, $h) > 1024) {
            if ($w > $h) {
                $h = (int)round(($h / $w) * 1024);
                $w = 1024;
            } else {
                $w = (int)round(($w / $h) * 1024);
                $h = 1024;
            }
        }
        $w = $w - ($w % 8);
        $h = $h - ($h % 8);

        $body = json_encode([
            'model'  => 'black-forest-labs/FLUX.1-schnell-Free',
            'prompt' => $p['prompt'],
            'width'  => max(64, $w),
            'height' => max(64, $h),
            'steps'  => 4,
            'n'      => 1
        ]);

        $url = "https://api.together.xyz/v1/images/generations";
        $resp = $this->post($url, $body, ['Authorization: Bearer ' . $key]);

        if (isset($resp['error'])) {
            $msg = is_array($resp['error']) ? ($resp['error']['message'] ?? 'Error') : $resp['error'];
            return ['error' => "Together AI Error: $msg"];
        }

        $b64 = $resp['data'][0]['b64_json'] ?? null;
        if ($b64) {
            return ['b64' => $b64, 'mime' => 'image/png'];
        }

        return ['error' => 'Together AI returned no image.'];
    }

    private function callProdia(string $key, array $p): array
    {
        $w = (int)$p['width'];
        $h = (int)$p['height'];
        if (max($w, $h) > 1024) {
            if ($w > $h) {
                $h = (int)round(($h / $w) * 1024);
                $w = 1024;
            } else {
                $w = (int)round(($w / $h) * 1024);
                $h = 1024;
            }
        }
        $w = $w - ($w % 8);
        $h = $h - ($h % 8);

        $body = json_encode([
            'prompt'          => $p['prompt'],
            'negative_prompt' => $p['neg_prompt'] ?? '',
            'width'           => max(64, $w),
            'height'          => max(64, $h),
        ]);

        $url = "https://api.prodia.com/v1/sdxl/generate";
        $resp = $this->post($url, $body, ["X-Prodia-Key: $key"]);

        if (isset($resp['error'])) {
            return ['error' => "Prodia Error: " . ($resp['error'] ?? 'Unknown')];
        }

        $jobId = $resp['job'] ?? null;
        if (!$jobId) {
            return ['error' => 'Prodia did not return a job ID.'];
        }

        // Wait up to 15 seconds for the job
        $statusUrl = "https://api.prodia.com/v1/job/$jobId";
        for ($i = 0; $i < 15; $i++) {
            sleep(1);
            $ch = curl_init($statusUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ["X-Prodia-Key: $key", "Accept: application/json"]);
            $statusResp = curl_exec($ch);
            
            $data = json_decode($statusResp, true);
            if (isset($data['status']) && $data['status'] === 'succeeded' && isset($data['imageUrl'])) {
                return ['url' => $data['imageUrl']];
            }
            if (isset($data['status']) && $data['status'] === 'failed') {
                return ['error' => 'Prodia job failed.'];
            }
        }

        return ['error' => 'Prodia job timed out after 15 seconds.'];
    }

    private function callCanva(string $key, array $p): array
    {
        // Canva Connect API — design generation endpoint
        $body = json_encode([
            'title'  => 'AI Creative Studio — ' . date('Ymd-His'),
            'design' => [
                'type' => ['name' => 'custom', 'width_unit' => 'px', 'height_unit' => 'px',
                           'width' => (int)$p['width'], 'height' => (int)$p['height']],
            ],
        ]);

        $resp = $this->post('https://api.canva.com/rest/v1/designs', $body, [
            'Authorization: Bearer ' . $key,
        ]);

        if (isset($resp['error'])) {
            return ['error' => $resp['error']['message'] ?? 'Canva error'];
        }

        // Return design URL for user to open in Canva
        $url = $resp['design']['urls']['edit_url'] ?? null;
        return $url ? ['url' => $url, 'note' => 'Open in Canva to continue editing.'] : ['error' => 'No design URL from Canva.'];
    }

    // ── cURL Helpers ──────────────────────────────────────────────────────────

    /**
     * POST JSON, return decoded array.
     */
    private function post(string $url, string $body, array $extraHeaders = []): array
    {
        $headers = array_merge([
            'Content-Type: application/json',
            'Accept: application/json',
        ], $extraHeaders);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $raw  = curl_exec($ch);
        $err  = curl_error($ch);

        if ($raw === false) {
            return ['error' => "cURL error: $err"];
        }

        return json_decode($raw, true) ?? ['error' => 'Invalid JSON response'];
    }

    /**
     * POST, return raw bytes (for HuggingFace image responses).
     */
    private function postRaw(string $url, string $body, array $headers = []): string|false
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => array_merge(['Content-Type: application/json'], $headers),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 120,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw = curl_exec($ch);
        return $raw;
    }

    // ── Utilities ─────────────────────────────────────────────────────────────

    private function nearestDalleSize(int $w, int $h): string
    {
        $sizes   = ['1024x1024', '1792x1024', '1024x1792'];
        $targets = [[1024,1024],[1792,1024],[1024,1792]];
        $best    = 0;
        $bestDist = PHP_INT_MAX;
        foreach ($targets as $i => [$tw, $th]) {
            $dist = abs($w - $tw) + abs($h - $th);
            if ($dist < $bestDist) {
                $bestDist = $dist;
                $best     = $i;
            }
        }
        return $sizes[$best];
    }
}

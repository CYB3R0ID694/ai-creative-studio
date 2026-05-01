<?php
/**
 * AI Creative Studio — Marketing Critic
 * Evaluates generated ad creatives using Google Gemini Vision capabilities.
 */
declare(strict_types=1);

namespace App\Api;

use App\Database\Database;

class MarketingCritic
{
    private ApiVault $vault;
    private Database $db;
    private int $userId;

    public function __construct(ApiVault $vault, Database $db, int $userId)
    {
        $this->vault = $vault;
        $this->db = $db;
        $this->userId = $userId;
    }

    /**
     * Pass an image and prompt to Gemini to evaluate marketing performance.
     */
    public function evaluateGeneration(int $genId, string $imagePath, string $prompt): void
    {
        // Require Gemini Flash (or Pro) for vision capabilities
        $apiKey = $this->vault->getKey($this->userId, 'gemini_flash');
        if (!$apiKey) {
            // Cannot evaluate without Gemini API Key
            return;
        }

        if (!file_exists($imagePath)) {
            return;
        }

        $imageData = base64_encode(file_get_contents($imagePath));
        $mimeType = mime_content_type($imagePath) ?: 'image/jpeg';

        $systemPrompt = "You are a world-class performance marketing creative strategist. 
Evaluate this ad creative against the original prompt. 
Provide a JSON response with the following integer scores (1-10) and a string of suggestions:
{
    \"overall_score\": 8,
    \"hook_strength\": 7,
    \"cta_visibility\": 5,
    \"brand_consistency\": 9,
    \"emotional_appeal\": 8,
    \"suggestions\": \"Make the CTA button pop more with a contrasting color.\"
}";

        $payload = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $systemPrompt . "\n\nOriginal Prompt: " . $prompt],
                        [
                            'inline_data' => [
                                'mime_type' => $mimeType,
                                'data' => $imageData
                            ]
                        ]
                    ]
                ]
            ],
            'generationConfig' => [
                'response_mime_type' => 'application/json'
            ]
        ];

        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent?key={$apiKey}");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        
        $response = curl_exec($ch);

        if (!$response) return;

        $data = json_decode($response, true);
        $content = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;

        if ($content) {
            $parsed = json_decode($content, true);
            if (is_array($parsed)) {
                $this->db->execute(
                    'INSERT INTO marketing_scores (
                        gen_id, overall_score, hook_strength, cta_visibility, brand_consistency, emotional_appeal, suggestions
                    ) VALUES (
                        :g, :o, :h, :c, :b, :e, :s
                    )',
                    [
                        ':g' => $genId,
                        ':o' => $parsed['overall_score'] ?? 0,
                        ':h' => $parsed['hook_strength'] ?? 0,
                        ':c' => $parsed['cta_visibility'] ?? 0,
                        ':b' => $parsed['brand_consistency'] ?? 0,
                        ':e' => $parsed['emotional_appeal'] ?? 0,
                        ':s' => $parsed['suggestions'] ?? ''
                    ]
                );
            }
        }
    }
}

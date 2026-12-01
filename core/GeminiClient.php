<?php
declare(strict_types=1);

require_once CONFIG_PATH . '/config.php';

class GeminiClient
{
    /**
     * Call Gemini REST API with structured JSON output.
     * Returns decoded JSON array from the model response, or null on failure.
     */
    public static function generateJson(
        string $prompt,
        string $model = 'gemini-3.5-flash-lite',
        float $temperature = 0.2,
        int $timeout = 12
    ): ?array {
        $apiKey = defined('GEMINI_API_KEY') ? trim((string)GEMINI_API_KEY) : '';
        if ($apiKey === '') {
            return null;
        }

        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

        $postData = [
            'contents' => [
                [
                    'role'  => 'user',
                    'parts' => [
                        ['text' => $prompt]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature'      => $temperature,
                'responseMimeType' => 'application/json'
            ]
        ];

        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($postData),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_SSL_VERIFYPEER => false
        ]);

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error || !$response || $httpCode >= 400) {
            error_log("GeminiClient Error ({$model}, HTTP {$httpCode}): " . $error);
            return null;
        }

        $decoded = json_decode($response, true);
        $rawText = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!is_string($rawText) || trim($rawText) === '') {
            return null;
        }

        $cleanJson = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($rawText));
        $parsed = json_decode((string)$cleanJson, true);

        return is_array($parsed) ? $parsed : null;
    }
}

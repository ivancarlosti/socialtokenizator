<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

class AiTranslator
{
    public const NOT_CONFIGURED_MESSAGE = 'AI translation is not configured. Set AI_API_KEY, AI_API_URL, and AI_MODEL in .env.';

    public static function configured(): bool
    {
        return trim((string) config('services.ai.api_key')) !== ''
            && trim((string) config('services.ai.api_url')) !== ''
            && trim((string) config('services.ai.model')) !== '';
    }

    /**
     * Translate a single text block to the target locale.
     *
     * @throws \RuntimeException
     */
    public function translate(string $text, string $targetLocale, ?string $sourceLocale = null): string
    {
        $this->assertConfigured();

        $targetName = Locales::englishName($targetLocale);
        $sourceHint = '';
        if ($sourceLocale !== null && trim($sourceLocale) !== '') {
            $sourceHint = ' The source text is in ' . Locales::englishName($sourceLocale) . '.';
        }

        $systemPrompt = "You are a professional translator. Translate the following text to {$targetName}.{$sourceHint} "
            . 'Preserve formatting, line breaks, and any HTML tags. '
            . 'Return ONLY the translated text, no explanations, no quotes, no markdown.';

        $translated = $this->chat([
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user',   'content' => $text],
        ]);

        $translated = trim($translated);
        if ($translated === '') {
            throw new \RuntimeException('AI returned an empty response.');
        }

        return $translated;
    }

    /**
     * Translate several named fields in one API call (JSON in, JSON out).
     *
     * @param array<string, string|null> $fields
     * @return array<string, string>
     *
     * @throws \RuntimeException
     */
    public function translateFields(array $fields, string $targetLocale, ?string $sourceLocale = null): array
    {
        $this->assertConfigured();

        $clean = [];
        foreach ($fields as $key => $value) {
            if (is_string($value) && trim($value) !== '') {
                $clean[$key] = $value;
            }
        }

        if ($clean === []) {
            return [];
        }

        if (count($clean) === 1) {
            $key = array_key_first($clean);
            return [$key => $this->translate($clean[$key], $targetLocale, $sourceLocale)];
        }

        $targetName = Locales::englishName($targetLocale);
        $sourceHint = '';
        if ($sourceLocale !== null && trim($sourceLocale) !== '') {
            $sourceHint = ' The source text is in ' . Locales::englishName($sourceLocale) . '.';
        }

        $systemPrompt = "You are a professional translator. Translate every string value in the JSON object to {$targetName}.{$sourceHint} "
            . 'Preserve formatting, line breaks, and any HTML tags in each value. '
            . 'Return ONLY a valid JSON object with exactly the same keys as the input. '
            . 'No explanations, no markdown, no code fences.';

        $raw = $this->chat([
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user',   'content' => json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
        ]);

        $parsed = self::extractJson($raw);
        if ($parsed === null) {
            throw new \RuntimeException('Could not parse AI translation response as JSON.');
        }

        $result = [];
        foreach (array_keys($clean) as $key) {
            if (! isset($parsed[$key]) || ! is_string($parsed[$key]) || trim($parsed[$key]) === '') {
                throw new \RuntimeException("AI translation response is missing field \"{$key}\".");
            }
            $result[$key] = trim($parsed[$key]);
        }

        return $result;
    }

    private function assertConfigured(): void
    {
        if (! self::configured()) {
            throw new \RuntimeException(self::NOT_CONFIGURED_MESSAGE);
        }
    }

    /**
     * @param array<int, array{role:string, content:string}> $messages
     */
    private function chat(array $messages): string
    {
        $apiKey = (string) config('services.ai.api_key');
        $apiUrl = (string) config('services.ai.api_url');
        $model  = (string) config('services.ai.model');

        $response = Http::withHeaders([
            'Authorization' => "Bearer {$apiKey}",
            'Content-Type'  => 'application/json',
        ])
            ->timeout(45)
            ->post(rtrim($apiUrl, '/') . '/chat/completions', [
                'model'       => $model,
                'messages'    => $messages,
                'temperature' => 0.3,
                'max_tokens'  => 4096,
            ]);

        if (! $response->successful()) {
            $error = $response->json('error.message') ?? $response->status();
            throw new \RuntimeException('AI API error: ' . $error);
        }

        $content = $response->json('choices.0.message.content');
        if (! is_string($content) || trim($content) === '') {
            throw new \RuntimeException('AI returned an empty response.');
        }

        return $content;
    }

    public static function extractJson(string $content): ?array
    {
        $content = trim($content);

        if (preg_match('/```(?:json)?\s*\n?(.*?)\n?```/is', $content, $m)) {
            $content = trim($m[1]);
        }

        $data = json_decode($content, true);
        if (is_array($data)) {
            return $data;
        }

        $start = strpos($content, '{');
        $end = strrpos($content, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $candidate = substr($content, $start, $end - $start + 1);
            $data = json_decode($candidate, true);
            if (is_array($data)) {
                return $data;
            }
        }

        return null;
    }
}

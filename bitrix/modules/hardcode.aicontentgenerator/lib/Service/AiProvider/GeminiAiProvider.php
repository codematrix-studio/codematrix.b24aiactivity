<?php

namespace Hardcode\AiContentGenerator\Service\AiProvider;

class GeminiAiProvider extends AbstractAiProvider
{
    public function getId(): string
    {
        return 'gemini';
    }

    protected function providerLabel(): string
    {
        return 'Gemini';
    }

    protected function getDefaultBaseUrl(): string
    {
        return 'https://generativelanguage.googleapis.com/v1beta';
    }

    public function validateKey(?string $apiKey = null): bool
    {
        $key = $this->getApiKey($apiKey);
        $this->httpJson(
            'GET',
            $this->getBaseUrl() . '/models',
            null,
            ['x-goog-api-key' => $key],
            false
        );

        return true;
    }

    public function getModels(): array
    {
        $key = $this->getApiKey();
        $response = $this->httpJson(
            'GET',
            $this->getBaseUrl() . '/models',
            null,
            ['x-goog-api-key' => $key],
            false
        );
        $models = [];
        foreach ($response['models'] ?? [] as $model) {
            $name = (string)($model['name'] ?? '');
            if ($name === '' || !str_contains($name, 'gemini')) {
                continue;
            }
            $id = str_starts_with($name, 'models/') ? substr($name, 7) : $name;
            if (!str_contains($id, 'generateContent') && str_contains(strtolower($id), 'embed')) {
                continue;
            }
            $models[] = [
                'id' => $id,
                'label' => (string)($model['displayName'] ?? $id),
            ];
        }
        usort($models, static fn($a, $b) => strcmp($a['label'], $b['label']));

        return $models;
    }

    public function getBalance(?string $apiKey = null): ?array
    {
        return [
            'source' => 'quota',
            'formatted' => '—',
            'message' => 'Gemini не предоставляет API для денежного баланса — только квоты (RPM/TPM).',
            'link' => 'https://aistudio.google.com/',
            'linkLabel' => 'Google AI Studio',
        ];
    }

    public function generateText(string $model, string $prompt, array $context, array $options = []): array
    {
        $messages = $this->buildMessages($prompt, $context, $options);
        $parts = [];
        foreach ($messages as $message) {
            $parts[] = ['text' => (string)($message['content'] ?? '')];
        }
        $payload = [
            'contents' => [['role' => 'user', 'parts' => $parts]],
        ];
        if (isset($options['temperature'])) {
            $payload['generationConfig']['temperature'] = (float)$options['temperature'];
        }
        if (isset($options['maxTokens']) && (int)$options['maxTokens'] > 0) {
            $payload['generationConfig']['maxOutputTokens'] = (int)$options['maxTokens'];
        }

        $key = $this->getApiKey();
        $response = $this->httpJson(
            'POST',
            $this->getBaseUrl() . '/models/' . rawurlencode($model) . ':generateContent',
            $payload,
            ['x-goog-api-key' => $key],
            false
        );

        $content = '';
        foreach ($response['candidates'][0]['content']['parts'] ?? [] as $part) {
            if (!is_array($part)) {
                continue;
            }
            // Пропускаем thought-части reasoning-моделей Gemini — в товар нужен итоговый текст.
            if (!empty($part['thought'])) {
                continue;
            }
            $content .= (string)($part['text'] ?? '');
        }
        $tokens = (int)($response['usageMetadata']['totalTokenCount'] ?? 0);
        $this->trackTokenUsage($tokens);

        return ['content' => trim($content), 'tokens' => $tokens, 'raw' => $response];
    }

    public function estimateGenerationCost(
        string $model,
        string $prompt,
        array $context,
        string $generationType,
        bool $htmlFormat,
        int $productCount
    ): array {
        return $this->estimateUnavailable($productCount);
    }
}

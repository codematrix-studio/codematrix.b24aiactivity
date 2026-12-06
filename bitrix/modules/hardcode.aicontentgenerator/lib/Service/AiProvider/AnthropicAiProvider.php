<?php

namespace Hardcode\AiContentGenerator\Service\AiProvider;

class AnthropicAiProvider extends AbstractAiProvider
{
    public function getId(): string
    {
        return 'anthropic';
    }

    protected function providerLabel(): string
    {
        return 'Anthropic';
    }

    protected function getDefaultBaseUrl(): string
    {
        return 'https://api.anthropic.com/v1';
    }

    public function validateKey(?string $apiKey = null): bool
    {
        $this->httpJson(
            'GET',
            $this->getBaseUrl() . '/models',
            null,
            [
                'x-api-key' => $this->getApiKey($apiKey),
                'anthropic-version' => '2023-06-01',
            ]
        );

        return true;
    }

    public function getModels(): array
    {
        $response = $this->httpJson(
            'GET',
            $this->getBaseUrl() . '/models',
            null,
            [
                'x-api-key' => $this->getApiKey(),
                'anthropic-version' => '2023-06-01',
            ]
        );
        $models = [];
        foreach ($response['data'] ?? [] as $model) {
            $id = (string)($model['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $models[] = [
                'id' => $id,
                'label' => (string)($model['display_name'] ?? $id),
            ];
        }
        usort($models, static fn($a, $b) => strcmp($a['label'], $b['label']));

        return $models;
    }

    public function getBalance(?string $apiKey = null): ?array
    {
        return [
            'source' => 'usage',
            'formatted' => '—',
            'message' => 'Anthropic не предоставляет API для проверки баланса по ключу.',
            'link' => 'https://console.anthropic.com/settings/billing',
            'linkLabel' => 'Биллинг Anthropic',
        ];
    }

    public function generateText(string $model, string $prompt, array $context, array $options = []): array
    {
        $messages = $this->buildMessages($prompt, $context, $options);
        $system = '';
        $userMessages = [];
        foreach ($messages as $message) {
            if (($message['role'] ?? '') === 'system') {
                $system = (string)($message['content'] ?? '');
                continue;
            }
            $userMessages[] = [
                'role' => (string)($message['role'] ?? 'user'),
                'content' => (string)($message['content'] ?? ''),
            ];
        }

        $payload = [
            'model' => $model,
            'max_tokens' => max(256, (int)($options['maxTokens'] ?? 2048)),
            'messages' => $userMessages,
        ];
        if ($system !== '') {
            $payload['system'] = $system;
        }
        if (isset($options['temperature'])) {
            $payload['temperature'] = (float)$options['temperature'];
        }

        $response = $this->httpJson(
            'POST',
            $this->getBaseUrl() . '/messages',
            $payload,
            [
                'x-api-key' => $this->getApiKey(),
                'anthropic-version' => '2023-06-01',
            ]
        );

        $content = '';
        foreach ($response['content'] ?? [] as $block) {
            if (($block['type'] ?? '') === 'text') {
                $content .= (string)($block['text'] ?? '');
            }
        }
        $tokens = (int)($response['usage']['input_tokens'] ?? 0) + (int)($response['usage']['output_tokens'] ?? 0);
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

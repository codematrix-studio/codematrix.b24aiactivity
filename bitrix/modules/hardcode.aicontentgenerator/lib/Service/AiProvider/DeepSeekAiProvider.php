<?php

namespace Hardcode\AiContentGenerator\Service\AiProvider;

class DeepSeekAiProvider extends AbstractAiProvider
{
    public function getId(): string
    {
        return 'deepseek';
    }

    protected function providerLabel(): string
    {
        return 'DeepSeek';
    }

    protected function getDefaultBaseUrl(): string
    {
        return 'https://api.deepseek.com';
    }

    public function validateKey(?string $apiKey = null): bool
    {
        $this->httpJson('GET', $this->getBaseUrl() . '/models', null, [], true, $apiKey);

        return true;
    }

    public function getModels(): array
    {
        $response = $this->httpJson('GET', $this->getBaseUrl() . '/models');
        $models = [];
        foreach ($response['data'] ?? [] as $model) {
            $id = (string)($model['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $models[] = ['id' => $id, 'label' => $id];
        }
        usort($models, static fn($a, $b) => strcmp($a['label'], $b['label']));

        return $models;
    }

    public function getBalance(?string $apiKey = null): ?array
    {
        try {
            $response = $this->httpJson('GET', $this->getBaseUrl() . '/user/balance', null, [], true, $apiKey);
            $infos = (array)($response['balance_infos'] ?? []);
            $info = $infos[0] ?? [];
            $total = (float)($info['total_balance'] ?? 0);
            $currency = strtoupper((string)($info['currency'] ?? 'USD'));

            return [
                'source' => 'balance',
                'remaining' => $total,
                'currency' => $currency,
                'formatted' => $this->formatMoney($total, $currency),
            ];
        } catch (\Throwable) {
            return [
                'source' => 'balance',
                'formatted' => '—',
            ];
        }
    }

    public function generateText(string $model, string $prompt, array $context, array $options = []): array
    {
        $messages = $this->buildMessages($prompt, $context, $options);
        $payload = [
            'model' => $model,
            'messages' => $messages,
            // V4 thinking по умолчанию: токены уходят в reasoning_content, content может быть пустым.
            'thinking' => ['type' => 'disabled'],
        ];
        if (isset($options['temperature'])) {
            $payload['temperature'] = (float)$options['temperature'];
        }
        if (isset($options['maxTokens']) && (int)$options['maxTokens'] > 0) {
            $payload['max_tokens'] = (int)$options['maxTokens'];
        }

        $response = $this->httpJson('POST', $this->getBaseUrl() . '/chat/completions', $payload);
        $message = is_array($response['choices'][0]['message'] ?? null)
            ? $response['choices'][0]['message']
            : [];
        $content = $this->extractOpenAiStyleMessageContent($message);
        $tokens = (int)($response['usage']['total_tokens'] ?? 0);
        $this->trackTokenUsage($tokens);

        return ['content' => $content, 'tokens' => $tokens, 'raw' => $response];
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

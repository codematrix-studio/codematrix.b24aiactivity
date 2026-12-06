<?php

namespace Hardcode\AiContentGenerator\Service\AiProvider;

use Hardcode\AiContentGenerator\Config\Options;

class GigaChatAiProvider extends AbstractAiProvider
{
    private const OAUTH_URL = 'https://ngw.devices.sberbank.ru:9443/api/v2/oauth';
    private const DEFAULT_SCOPE = 'GIGACHAT_API_PERS';

    public function getId(): string
    {
        return 'gigachat';
    }

    protected function providerLabel(): string
    {
        return 'GigaChat';
    }

    protected function getDefaultBaseUrl(): string
    {
        return 'https://gigachat.devices.sberbank.ru/api/v1';
    }

    protected function shouldDisableSslVerification(): bool
    {
        return Options::getBool('gigachat_disable_ssl_verify', false);
    }

    /**
     * @return array<string, string|bool>
     */
    protected function getExtraSettingsValues(): array
    {
        return [
            'scope' => $this->getScope(),
            'disable_ssl_verify' => Options::getBool('gigachat_disable_ssl_verify', false),
        ];
    }

    public function getScope(): string
    {
        $scope = trim(Options::get('gigachat_scope'));
        if ($scope === '') {
            return self::DEFAULT_SCOPE;
        }

        return $scope;
    }

    public function validateKey(?string $apiKey = null): bool
    {
        $this->apiRequest('GET', '/models', null, $apiKey);

        return true;
    }

    public function getModels(): array
    {
        $response = $this->apiRequest('GET', '/models');
        $models = [];
        foreach ($this->extractModelsList($response) as $model) {
            if (!is_array($model)) {
                continue;
            }
            $id = trim((string)($model['id'] ?? ''));
            if ($id === '' || !$this->isChatModelId($id)) {
                continue;
            }
            $models[] = [
                'id' => $id,
                'label' => trim((string)($model['id'] ?? $id)),
            ];
        }
        usort($models, static fn($a, $b) => strcmp($a['label'], $b['label']));

        return $models;
    }

    public function normalizeChatModel(string $model): string
    {
        return $this->resolveChatModel($model);
    }

    /**
     * @param array<string, mixed> $response
     * @return list<array<string, mixed>>
     */
    private function extractModelsList(array $response): array
    {
        if (isset($response['data']) && is_array($response['data'])) {
            return $response['data'];
        }
        if (isset($response['models']) && is_array($response['models'])) {
            return $response['models'];
        }

        return [];
    }

    private function isChatModelId(string $id): bool
    {
        $lower = strtolower($id);
        if (str_contains($lower, 'embed')) {
            return false;
        }

        return !in_array($id, ['Embeddings', 'EmbeddingsGigaR'], true);
    }

    private function resolveChatModel(string $model): string
    {
        $model = trim($model);
        $available = $this->getModels();
        $ids = array_column($available, 'id');

        if ($model !== '') {
            if (in_array($model, $ids, true)) {
                return $model;
            }

            foreach ($ids as $id) {
                if (strcasecmp($id, $model) === 0) {
                    return $id;
                }
            }

            $aliases = [
                'giga-chat' => 'GigaChat',
                'giga-chat-lite' => 'GigaChat',
                'giga-chat-pro' => 'GigaChat-Pro',
                'giga-chat-max' => 'GigaChat-Max',
                'gigachat' => 'GigaChat',
                'gigachat-pro' => 'GigaChat-Pro',
                'gigachat-max' => 'GigaChat-Max',
                'gigachat-2' => 'GigaChat-2',
                'gigachat-2-pro' => 'GigaChat-2-Pro',
                'gigachat-2-max' => 'GigaChat-2-Max',
            ];
            $mapped = $aliases[strtolower($model)] ?? null;
            if ($mapped !== null && in_array($mapped, $ids, true)) {
                return $mapped;
            }
        }

        $default = $this->getDefaultChatModelId($available);
        if ($default !== '') {
            return $default;
        }

        if ($model !== '') {
            throw new \RuntimeException(
                'GigaChat: модель «' . $model . '» недоступна. Выберите модель из списка GigaChat в форме генерации.'
            );
        }

        throw new \RuntimeException('GigaChat: не удалось получить список моделей. Проверьте ключ и scope OAuth.');
    }

    /**
     * @param list<array{id: string, label: string}> $models
     */
    private function getDefaultChatModelId(array $models): string
    {
        if ($models === []) {
            return '';
        }

        $preferred = [
            'GigaChat-2-Pro',
            'GigaChat-2-Max',
            'GigaChat-2',
            'GigaChat-Pro',
            'GigaChat-Max',
            'GigaChat',
        ];
        $ids = array_column($models, 'id');
        foreach ($preferred as $id) {
            if (in_array($id, $ids, true)) {
                return $id;
            }
        }

        return (string)$models[0]['id'];
    }

    public function getBalance(?string $apiKey = null): ?array
    {
        try {
            $response = $this->apiRequest('GET', '/balance', null, $apiKey);
            $balance = (float)($response['balance'] ?? 0);

            return [
                'source' => 'balance',
                'remaining' => $balance,
                'currency' => 'RUB',
                'formatted' => $this->formatMoney($balance, 'RUB'),
            ];
        } catch (\Throwable) {
            return [
                'source' => 'balance',
                'formatted' => '—',
                'message' => 'Не удалось получить баланс через API.',
                'link' => 'https://developers.sber.ru/studio/',
                'linkLabel' => 'developers.sber.ru',
            ];
        }
    }

    public function generateText(string $model, string $prompt, array $context, array $options = []): array
    {
        $model = $this->resolveChatModel($model);
        $messages = $this->buildMessages($prompt, $context, $options);
        $payload = [
            'model' => $model,
            'messages' => $messages,
        ];
        if (isset($options['temperature'])) {
            $payload['temperature'] = (float)$options['temperature'];
        }
        if (isset($options['maxTokens']) && (int)$options['maxTokens'] > 0) {
            $payload['max_tokens'] = (int)$options['maxTokens'];
        }

        $response = $this->apiRequest('POST', '/chat/completions', $payload);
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

    /**
     * @param array<string, mixed>|null $payload
     * @return array<string, mixed>
     */
    private function apiRequest(
        string $method,
        string $path,
        ?array $payload = null,
        ?string $authKey = null,
        bool $allowRetry = true
    ): array {
        try {
            return $this->httpJson(
                $method,
                $this->getBaseUrl() . $path,
                $payload,
                ['Authorization' => 'Bearer ' . $this->getAccessToken($authKey)],
                false
            );
        } catch (\RuntimeException $e) {
            if ($allowRetry && $this->isExpiredTokenError($e->getMessage())) {
                $this->clearAccessTokenCache();

                return $this->apiRequest($method, $path, $payload, $authKey, false);
            }

            throw $e;
        }
    }

    private function isExpiredTokenError(string $message): bool
    {
        $message = mb_strtolower($message);

        return str_contains($message, 'token has expired')
            || str_contains($message, 'token expired')
            || str_contains($message, 'истек')
            || str_contains($message, 'истёк');
    }

    private function clearAccessTokenCache(): void
    {
        Options::set('gigachat_access_token', '');
        Options::set('gigachat_access_token_expires', '0');
    }

    private function isCachedAccessTokenValid(int $expiresAt): bool
    {
        $now = time();
        if ($expiresAt <= $now + 30) {
            return false;
        }

        // GigaChat access token живёт 30 минут; старый баг мог сохранить некорректный срок.
        return $expiresAt <= $now + 7200;
    }

    /**
     * @param array<string, mixed> $decoded
     */
    private function parseTokenExpiresAt(array $decoded): int
    {
        $now = time();

        if (isset($decoded['expires_in'])) {
            $expiresIn = (int)$decoded['expires_in'];
            if ($expiresIn > 0) {
                return $now + min($expiresIn, 7200);
            }
        }

        $raw = (int)($decoded['expires_at'] ?? 0);
        if ($raw <= 0) {
            return $now + 1800;
        }

        if ($raw > 9999999999) {
            return (int)floor($raw / 1000);
        }

        if ($raw >= $now - 300 && $raw <= $now + 7200) {
            return $raw;
        }

        if ($raw > 0 && $raw <= 7200) {
            return $now + $raw;
        }

        return $now + 1800;
    }

    private function getAccessToken(?string $authKey = null): string
    {
        $authKey = $this->getApiKey($authKey);
        $cached = Options::get('gigachat_access_token');
        $expires = (int)Options::get('gigachat_access_token_expires');
        if ($cached !== '' && $this->isCachedAccessTokenValid($expires)) {
            return $cached;
        }

        if ($cached !== '') {
            $this->clearAccessTokenCache();
        }

        $body = http_build_query(['scope' => $this->getScope()]);
        $response = $this->requestRaw('POST', self::OAUTH_URL, $body, [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Accept' => 'application/json',
            'Authorization' => 'Basic ' . $authKey,
            'RqUID' => $this->generateRqUid(),
        ]);
        $result = $response['body'];
        if ($result === '') {
            throw new \RuntimeException('GigaChat: ошибка получения access token');
        }

        $decoded = json_decode($result, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('GigaChat: некорректный ответ OAuth');
        }
        if ($response['status'] >= 400) {
            throw new \RuntimeException('GigaChat: ' . $this->extractErrorMessage($decoded));
        }

        $token = trim((string)($decoded['access_token'] ?? ''));
        if ($token === '') {
            throw new \RuntimeException('GigaChat: access token не получен');
        }

        $expiresAt = $this->parseTokenExpiresAt($decoded);
        Options::set('gigachat_access_token', $token);
        Options::set('gigachat_access_token_expires', (string)$expiresAt);

        return $token;
    }

    private function generateRqUid(): string
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            random_int(0, 0xffff),
            random_int(0, 0xffff),
            random_int(0, 0xffff),
            random_int(0, 0x0fff) | 0x4000,
            random_int(0, 0x3fff) | 0x8000,
            random_int(0, 0xffff),
            random_int(0, 0xffff),
            random_int(0, 0xffff)
        );
    }
}

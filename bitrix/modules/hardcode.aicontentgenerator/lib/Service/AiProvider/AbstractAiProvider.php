<?php

namespace Hardcode\AiContentGenerator\Service\AiProvider;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Web\HttpClient;
use Hardcode\AiContentGenerator\Config\Options;
use Hardcode\AiContentGenerator\Helper\OutboundUrlGuard;
use Hardcode\AiContentGenerator\Helper\ProxyHttpTransport;
use Hardcode\AiContentGenerator\License\ModuleLicense;
use Hardcode\AiContentGenerator\Service\OpenRouterService;

abstract class AbstractAiProvider implements AiProviderInterface
{
    protected const SYSTEM_PROMPT = 'You generate product catalog content. Return only the requested content without explanations. Never output template placeholders like {NAME} or {COLOR} in the result.';

    abstract protected function getDefaultBaseUrl(): string;

    abstract protected function providerLabel(): string;

    public function getLabel(): string
    {
        return $this->providerLabel();
    }

    public function isConfigured(): bool
    {
        return $this->getApiKey() !== '';
    }

    public function supportsTemperature(): bool
    {
        return true;
    }

    public function supportsMaxTokens(): bool
    {
        return true;
    }

    public function getSettingsState(): array
    {
        $configured = $this->isConfigured();
        $key = $configured ? $this->getApiKey() : '';

        return [
            'id' => $this->getId(),
            'label' => $this->getLabel(),
            'configured' => $configured,
            'api_key_masked' => $configured ? AiProviderService::maskSecret($key) : '',
            'base_url' => $this->getBaseUrl(),
            'timeout' => $this->getTimeout(),
            'allowed_groups' => Options::getGroupIds($this->getAllowedGroupsOption()),
            'proxy' => AiProviderService::getProxySettingsState($this->getId()),
            'extra' => $this->getExtraSettingsValues(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function getExtraSettingsValues(): array
    {
        return [];
    }

    protected function getApiKeyOption(): string
    {
        return $this->getId() . '_api_key';
    }

    protected function getBaseUrlOption(): string
    {
        return $this->getId() . '_base_url';
    }

    protected function getAllowedGroupsOption(): string
    {
        return $this->getId() . '_allowed_groups';
    }

    protected function getTimeoutOption(): string
    {
        return $this->getId() . '_timeout';
    }

    protected function getApiKey(?string $override = null): string
    {
        if ($override !== null && trim($override) !== '') {
            return trim($override);
        }

        return Options::get($this->getApiKeyOption());
    }

    protected function getBaseUrl(): string
    {
        $custom = trim(Options::get($this->getBaseUrlOption()));
        if ($custom !== '') {
            return rtrim($custom, '/');
        }

        return rtrim($this->getDefaultBaseUrl(), '/');
    }

    protected function getTimeout(): int
    {
        $timeout = Options::getInt($this->getTimeoutOption(), 0);
        if ($timeout > 0) {
            return $timeout;
        }

        return max(10, Options::getInt('ai_timeout', Options::getInt('openrouter_timeout', 45)));
    }

    /**
     * @param array<string, mixed> $extraOptions
     */
    protected function createHttpClient(array $extraOptions = []): HttpClient
    {
        $options = array_merge(
            [
                'socketTimeout' => $this->getTimeout(),
                'streamTimeout' => $this->getTimeout(),
                'disableSslVerification' => $this->shouldDisableSslVerification(),
            ],
            $extraOptions
        );

        return new HttpClient($options);
    }

    /**
     * @param array<string, string> $headers
     * @return array<string, mixed>
     */
    protected function httpJson(
        string $method,
        string $url,
        ?array $payload = null,
        array $headers = [],
        bool $requireKey = true,
        ?string $apiKey = null
    ): array {
        $apiKey = $apiKey ?? $this->getApiKey();
        if ($requireKey && $apiKey === '') {
            throw new \RuntimeException($this->getLabel() . ': API key не задан');
        }

        OutboundUrlGuard::assertUrlAllowed($url, false);

        $headers = array_merge(['Content-Type' => 'application/json'], $headers);
        if ($requireKey && $apiKey !== '' && !isset($headers['Authorization']) && !isset($headers['x-api-key']) && !isset($headers['x-goog-api-key'])) {
            $headers['Authorization'] = 'Bearer ' . $apiKey;
        }

        $body = $payload !== null ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null;

        if (ProxyHttpTransport::isEnabled($this->getId())) {
            $response = ProxyHttpTransport::request(
                $method,
                $url,
                $body,
                $headers,
                $this->getTimeout(),
                $this->getId(),
                $this->shouldDisableSslVerification()
            );
            $status = $response['status'];
            $result = $response['body'];
        } else {
            $client = $this->createHttpClient();
            foreach ($headers as $name => $value) {
                $client->setHeader($name, $value, true);
            }

            $result = $method === 'POST' ? $client->post($url, (string)$body) : $client->get($url);
            if ($result === false) {
                throw new \RuntimeException($this->getLabel() . ': ошибка HTTP-запроса');
            }

            $status = (int)$client->getStatus();
        }

        $decoded = json_decode((string)$result, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException($this->getLabel() . ': некорректный ответ API (HTTP ' . $status . ')');
        }

        if ($status >= 400) {
            $message = $this->extractErrorMessage($decoded);
            throw new \RuntimeException($this->getLabel() . ': ' . $message);
        }

        return $decoded;
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string}
     */
    protected function requestRaw(
        string $method,
        string $url,
        ?string $body,
        array $headers = []
    ): array {
        OutboundUrlGuard::assertUrlAllowed($url, false);

        if (ProxyHttpTransport::isEnabled($this->getId())) {
            return ProxyHttpTransport::request(
                $method,
                $url,
                $body,
                $headers,
                $this->getTimeout(),
                $this->getId(),
                $this->shouldDisableSslVerification()
            );
        }

        $client = $this->createHttpClient();
        foreach ($headers as $name => $value) {
            $client->setHeader($name, $value, true);
        }

        $result = $method === 'POST' ? $client->post($url, (string)$body) : $client->get($url);
        if ($result === false) {
            throw new \RuntimeException($this->getLabel() . ': ошибка HTTP-запроса');
        }

        return [
            'status' => (int)$client->getStatus(),
            'body' => (string)$result,
        ];
    }

    protected function shouldDisableSslVerification(): bool
    {
        return false;
    }

    /**
     * @param array<string, mixed> $decoded
     */
    protected function extractErrorMessage(array $decoded): string
    {
        if (!empty($decoded['error']['message'])) {
            return (string)$decoded['error']['message'];
        }
        if (!empty($decoded['error']['msg'])) {
            return (string)$decoded['error']['msg'];
        }
        if (!empty($decoded['message'])) {
            return (string)$decoded['message'];
        }

        return 'Unknown API error';
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, mixed> $options
     * @return array<int, array{role: string, content: string}>
     */
    protected function buildMessages(string $prompt, array $context, array $options = []): array
    {
        if (!empty($options['htmlFormat'])) {
            $prompt = OpenRouterService::appendHtmlPromptSuffix($prompt);
        }

        return OpenRouterService::buildMessages($prompt, $context);
    }

    protected function trackTokenUsage(int $tokens): void
    {
        AiProviderService::incrementGlobalTokenUsage($tokens);
    }

    /**
     * @return array<string, mixed>
     */
    protected function estimateUnavailable(int $productCount): array
    {
        return [
            'provider' => $this->getId(),
            'estimated' => false,
            'productCount' => max(0, $productCount),
            'message' => 'Предварительная стоимость доступна только для OpenRouter (тарифы моделей из API). Для остальных провайдеров предварительная стоимость в модуле не рассчитывается.',
        ];
    }

    protected function formatMoney(float $amount, string $currency): string
    {
        if ($currency === 'RUB') {
            return number_format($amount, 2, '.', ' ') . ' ₽';
        }

        return '$' . number_format($amount, 2, '.', ' ');
    }

    protected function refererHeader(): string
    {
        return (string)Option::get('main', 'server_name', 'bitrix');
    }

    /**
     * Извлекает итоговый текст из OpenAI-совместимого message (string или multipart).
     * reasoning_content / thinking не подставляются как контент для товара.
     *
     * @param array<string, mixed> $message
     */
    protected function extractOpenAiStyleMessageContent(array $message): string
    {
        $content = $message['content'] ?? '';
        if (is_string($content)) {
            return trim($content);
        }
        if (!is_array($content)) {
            return '';
        }

        $parts = [];
        foreach ($content as $part) {
            if (is_string($part)) {
                $parts[] = $part;
                continue;
            }
            if (!is_array($part)) {
                continue;
            }
            $type = (string)($part['type'] ?? '');
            if ($type !== '' && $type !== 'text' && $type !== 'output_text') {
                continue;
            }
            if (isset($part['text']) && is_string($part['text'])) {
                $parts[] = $part['text'];
            }
        }

        return trim(implode('', $parts));
    }
}

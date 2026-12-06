<?php

namespace Hardcode\AiContentGenerator\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Web\HttpClient;
use Hardcode\AiContentGenerator\Config\Options;
use Hardcode\AiContentGenerator\Helper\ProxyHttpTransport;
use Hardcode\AiContentGenerator\License\ModuleLicense;
use Hardcode\AiContentGenerator\Service\AiProvider\AiProviderService;

class OpenRouterService
{
    private const API_BASE = 'https://openrouter.ai/api/v1';
    private const SYSTEM_PROMPT = 'You generate product catalog content. Return only the requested content without explanations. Never output template placeholders like {NAME} or {COLOR} in the result.';
    private const HTML_PROMPT_SUFFIX = 'Верни текст в формате HTML.';
    private const USD_TO_RUB = 90.0;
    private const MESSAGE_OVERHEAD_TOKENS = 4;

    /** @var array<string, array{prompt: float, completion: float, request: float}>|null */
    private static ?array $modelsPricingCache = null;

    public static function getModels(): array
    {
        $response = self::request('GET', '/models', null, false);
        $models = [];

        foreach ($response['data'] ?? [] as $model) {
            $id = (string)($model['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $name = (string)($model['name'] ?? $id);
            if (!self::isTextModel($model)) {
                continue;
            }
            $models[] = [
                'id' => $id,
                'label' => $name,
            ];
        }

        usort($models, static fn($a, $b) => strcmp($a['label'], $b['label']));

        return $models;
    }

    public static function validateKey(?string $apiKey = null): bool
    {
        self::request('GET', '/models', null, true, $apiKey);

        return true;
    }

    public static function generateText(string $model, string $prompt, array $context = [], array $options = []): array
    {
        if (!empty($options['htmlFormat'])) {
            $prompt = self::appendHtmlPromptSuffix($prompt);
        }

        $messages = self::buildMessages($prompt, $context);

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
        // DeepSeek V4 via OpenRouter: thinking по умолчанию съедает max_tokens в reasoning.
        if (stripos($model, 'deepseek-v4') !== false || stripos($model, 'deepseek/deepseek-v4') !== false) {
            $payload['thinking'] = ['type' => 'disabled'];
        }

        $response = self::request('POST', '/chat/completions', $payload, true);
        $message = is_array($response['choices'][0]['message'] ?? null)
            ? $response['choices'][0]['message']
            : [];
        $content = self::extractOpenAiStyleMessageContent($message);
        $usage = GenerationCostService::extractUsage('openrouter', $response);
        $tokens = (int)($usage['totalTokens'] ?? 0);
        $costUsd = $usage['costUsd'] ?? null;
        if (($costUsd === null || $costUsd <= 0) && $tokens > 0) {
            $costUsd = GenerationCostService::calculateUsdCost(
                'openrouter',
                $model,
                (int)($usage['promptTokens'] ?? 0),
                (int)($usage['completionTokens'] ?? 0)
            );
        }

        self::incrementTokenUsage($tokens);

        return [
            'content' => $content,
            'tokens' => $tokens,
            'costUsd' => $costUsd,
            'raw' => $response,
        ];
    }

    public static function getAccountBalance(?string $apiKey = null): ?array
    {
        $apiKey = $apiKey ?? Options::get('openrouter_api_key');
        if ($apiKey === '') {
            return null;
        }

        try {
            $response = self::request('GET', '/credits', null, true, $apiKey);
            $data = (array)($response['data'] ?? $response);
            if (isset($data['total_credits']) || isset($data['total_usage'])) {
                $totalCredits = (float)($data['total_credits'] ?? 0);
                $totalUsage = (float)($data['total_usage'] ?? 0);
                $remaining = max(0, $totalCredits - $totalUsage);

                return [
                    'source' => 'credits',
                    'remaining' => $remaining,
                    'total_credits' => $totalCredits,
                    'total_usage' => $totalUsage,
                    'formatted' => self::formatUsd($remaining),
                ];
            }
        } catch (\Throwable) {
            // fallback to /key for provisioning keys
        }

        try {
            $response = self::request('GET', '/key', null, true, $apiKey);
        } catch (\Throwable) {
            return null;
        }
        $data = (array)($response['data'] ?? $response);
        if ($data === []) {
            return null;
        }

        $usage = (float)($data['usage'] ?? 0);
        if (array_key_exists('limit_remaining', $data) && $data['limit_remaining'] !== null) {
            $remaining = (float)$data['limit_remaining'];

            return [
                'source' => 'key',
                'remaining' => $remaining,
                'usage' => $usage,
                'formatted' => self::formatUsd($remaining),
            ];
        }

        return [
            'source' => 'key',
            'remaining' => null,
            'usage' => $usage,
            'formatted' => 'Без лимита',
        ];
    }

    public static function getTokenBalance(): array
    {
        $account = self::getAccountBalance();
        if ($account !== null) {
            return $account;
        }

        return [
            'remaining' => null,
            'formatted' => '—',
            'module_tokens_used' => Options::getInt('openrouter_tokens_used', 0),
        ];
    }

    private static function formatUsd(float $amount): string
    {
        return '$' . number_format($amount, 2, '.', ' ');
    }

    /**
     * @return array<int, array{role: string, content: string}>
     */
    public static function buildMessages(string $prompt, array $context = []): array
    {
        return [
            ['role' => 'system', 'content' => self::SYSTEM_PROMPT],
            ['role' => 'user', 'content' => self::buildUserPrompt($prompt, $context)],
        ];
    }

    public static function appendHtmlPromptSuffix(string $prompt): string
    {
        $prompt = trim($prompt);
        if ($prompt === '' || str_ends_with($prompt, self::HTML_PROMPT_SUFFIX)) {
            return $prompt;
        }

        return $prompt . ' ' . self::HTML_PROMPT_SUFFIX;
    }

    /**
     * @param array<string, mixed> $message
     */
    public static function extractOpenAiStyleMessageContent(array $message): string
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

    /**
     * @return array<string, mixed>
     */
    public static function estimateGenerationCost(
        string $model,
        string $prompt,
        array $context,
        string $generationType,
        bool $htmlFormat,
        bool $seoMode,
        int $productCount
    ): array {
        if ($model === '') {
            throw new \RuntimeException('Не выбрана модель');
        }

        if ($htmlFormat) {
            $prompt = self::appendHtmlPromptSuffix($prompt);
        }

        $messages = self::buildMessages($prompt, $context);
        $promptTokens = self::estimateMessagesTokens($messages);
        $completionTokens = self::estimateCompletionTokens($generationType, $htmlFormat, $seoMode);
        $tokensPerProduct = $promptTokens + $completionTokens;

        $pricing = self::getModelPricing($model);
        $costPerProduct = ($promptTokens * $pricing['prompt'])
            + ($completionTokens * $pricing['completion'])
            + $pricing['request'];
        $costUsdTotal = $costPerProduct * max(0, $productCount);

        return [
            'model' => $model,
            'productCount' => max(0, $productCount),
            'promptTokens' => $promptTokens,
            'completionTokens' => $completionTokens,
            'tokensPerProduct' => $tokensPerProduct,
            'totalTokens' => $tokensPerProduct * max(0, $productCount),
            'costUsdPerProduct' => round($costPerProduct, 6),
            'costUsdTotal' => round($costUsdTotal, 6),
            'estimated' => true,
        ];
    }

    /**
     * @return array{prompt: float, completion: float, request: float}
     */
    public static function getModelPricing(string $modelId): array
    {
        self::loadModelsPricingCache();

        if (isset(self::$modelsPricingCache[$modelId])) {
            return self::$modelsPricingCache[$modelId];
        }

        return [
            'prompt' => 0.000001,
            'completion' => 0.000003,
            'request' => 0.0,
        ];
    }

    /**
     * @param array<int, array{role: string, content: string}> $messages
     */
    public static function estimateMessagesTokens(array $messages): int
    {
        $tokens = 0;
        foreach ($messages as $message) {
            $tokens += self::MESSAGE_OVERHEAD_TOKENS;
            $tokens += self::estimateTextTokens((string)($message['content'] ?? ''));
        }

        return max(1, $tokens);
    }

    public static function estimateTextTokens(string $text): int
    {
        $text = trim($text);
        if ($text === '') {
            return 0;
        }

        $length = mb_strlen($text, 'UTF-8');

        return max(1, (int)ceil($length / 2.2));
    }

    private static function estimateCompletionTokens(string $generationType, bool $htmlFormat, bool $seoMode): int
    {
        $map = [
            'seo_title' => 55,
            'seo_description' => 140,
            'keywords' => 100,
            'description' => $htmlFormat ? 750 : 500,
            'short_description' => $htmlFormat ? 220 : 150,
        ];
        $tokens = $map[$generationType] ?? 200;
        if ($seoMode) {
            $tokens = (int)round($tokens * 1.35);
        }

        return max(1, $tokens);
    }

    private static function loadModelsPricingCache(): void
    {
        if (self::$modelsPricingCache !== null) {
            return;
        }

        self::$modelsPricingCache = [];
        try {
            $response = self::request('GET', '/models', null, false);
        } catch (\Throwable) {
            return;
        }

        foreach ($response['data'] ?? [] as $model) {
            $id = (string)($model['id'] ?? '');
            if ($id === '') {
                continue;
            }
            self::$modelsPricingCache[$id] = [
                'prompt' => (float)($model['pricing']['prompt'] ?? 0),
                'completion' => (float)($model['pricing']['completion'] ?? 0),
                'request' => (float)($model['pricing']['request'] ?? 0),
            ];
        }
    }

    private static function buildUserPrompt(string $prompt, array $context): string
    {
        $prompt = self::cleanupPromptAfterSubstitution(
            self::substitutePromptVariables($prompt, $context)
        );
        $parts = [$prompt];

        foreach ($context as $key => $value) {
            if ($value === null || trim((string)$value) === '') {
                continue;
            }
            if (self::looksLikePromptPlaceholder((string)$value)) {
                continue;
            }
            $parts[] = strtoupper((string)$key) . ': ' . trim((string)$value);
        }

        return implode("\n", $parts);
    }

    private static function resolveContextValue(string $key, array $context): string
    {
        $aliases = [
            'PROPERTIES' => 'CHARACTERISTICS',
        ];
        $lookupKey = $aliases[$key] ?? $key;
        $value = '';

        if (isset($context[$lookupKey]) && trim((string)$context[$lookupKey]) !== '') {
            $value = trim((string)$context[$lookupKey]);
        } elseif ($lookupKey !== $key && isset($context[$key]) && trim((string)$context[$key]) !== '') {
            $value = trim((string)$context[$key]);
        }

        if ($value !== '' && self::looksLikePromptPlaceholder($value)) {
            return '';
        }

        return $value;
    }

    private static function looksLikePromptPlaceholder(string $value): bool
    {
        return (bool)preg_match('/^\{[A-Za-z0-9_]+\}$/', trim($value));
    }

    private static function substitutePromptVariables(string $prompt, array $context): string
    {
        $prompt = (string)preg_replace_callback(
            '/(\*\*[^*]+\*\*|[^:{}\n]{1,120}?):\s*\{([A-Za-z0-9_]+)\}|\{([A-Za-z0-9_]+)\}/u',
            static function (array $matches) use ($context): string {
                $key = strtoupper($matches[2] ?? $matches[3]);
                $label = isset($matches[2]) ? trim((string)$matches[1]) : '';
                $value = self::resolveContextValue($key, $context);

                if ($value === '') {
                    return '';
                }

                if ($label !== '') {
                    return $label . ': ' . $value;
                }

                return $value;
            },
            $prompt
        );

        return (string)preg_replace('/\{[A-Za-z0-9_]+\}/', '', $prompt);
    }

    private static function cleanupPromptAfterSubstitution(string $prompt): string
    {
        $prompt = (string)preg_replace('/\{[A-Za-z0-9_]+\}/', '', $prompt);
        $prompt = (string)preg_replace(
            '/^\s*(?:\*\*[^*]+\*\*|\S[^:\n]{0,100}):\s*(?:\|\s*)?\s*$/mu',
            '',
            $prompt
        );
        $prompt = (string)preg_replace(
            '/\s+(?:\*\*[^*]+\*\*|\S{1,40}):\s*(?:\|\s*)?(?=\s|$|\.|,)/u',
            ' ',
            $prompt
        );
        $prompt = (string)preg_replace('/[ \t]+/u', ' ', $prompt);
        $prompt = (string)preg_replace("/\n{3,}/", "\n\n", $prompt);

        return trim($prompt);
    }

    private static function incrementTokenUsage(int $tokens): void
    {
        AiProviderService::incrementGlobalTokenUsage($tokens);
    }

    private static function isTextModel(array $model): bool
    {
        $id = strtolower((string)($model['id'] ?? ''));
        $modalities = $model['architecture']['modality'] ?? '';
        if (is_string($modalities) && str_contains($modalities, 'text')) {
            return true;
        }

        return !str_contains($id, 'image')
            && !str_contains($id, 'vision')
            && !str_contains($id, 'embed');
    }

    private static function request(
        string $method,
        string $path,
        ?array $payload = null,
        bool $requireKey = true,
        ?string $apiKey = null
    ): array {
        $apiKey = $apiKey ?? Options::get('openrouter_api_key');
        if ($requireKey && $apiKey === '') {
            throw new \RuntimeException('OpenRouter API key не задан');
        }

        $timeout = Options::getInt('openrouter_timeout', 45);
        $headers = [
            'Content-Type' => 'application/json',
            'HTTP-Referer' => Option::get('main', 'server_name', 'bitrix'),
            'X-Title' => ModuleLicense::MODULE_DISPLAY_NAME,
        ];
        if ($apiKey !== '') {
            $headers['Authorization'] = 'Bearer ' . $apiKey;
        }

        $url = self::API_BASE . $path;
        $body = $payload !== null ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null;

        if (ProxyHttpTransport::isEnabled('openrouter')) {
            $response = ProxyHttpTransport::request($method, $url, $body, $headers, $timeout, 'openrouter');
            $status = $response['status'];
            $result = $response['body'];
        } else {
            $client = new HttpClient([
                'socketTimeout' => $timeout,
                'streamTimeout' => $timeout,
            ]);
            foreach ($headers as $name => $value) {
                $client->setHeader($name, $value, true);
            }

            $result = $method === 'POST' ? $client->post($url, (string)$body) : $client->get($url);
            if ($result === false) {
                throw new \RuntimeException('OpenRouter: ошибка HTTP-запроса');
            }

            $status = (int)$client->getStatus();
        }

        $data = json_decode($result, true);
        if (!is_array($data)) {
            throw new \RuntimeException('OpenRouter: некорректный ответ API');
        }

        if ($status >= 400) {
            $message = (string)($data['error']['message'] ?? 'Unknown API error');
            throw new \RuntimeException('OpenRouter: ' . $message);
        }

        return $data;
    }
}

<?php

namespace Hardcode\AiContentGenerator\Service\AiProvider;

use Hardcode\AiContentGenerator\Access\Permission;
use Hardcode\AiContentGenerator\Config\Options;
use Hardcode\AiContentGenerator\Helper\OutboundUrlGuard;

class AiProviderRegistry
{
    /** @var array<string, class-string<AiProviderInterface>> */
    private const MAP = [
        'openrouter' => OpenRouterAiProvider::class,
        'openai' => OpenAiProvider::class,
        'gemini' => GeminiAiProvider::class,
        'anthropic' => AnthropicAiProvider::class,
        'deepseek' => DeepSeekAiProvider::class,
        'gigachat' => GigaChatAiProvider::class,
    ];

    /**
     * @return array<int, string>
     */
    public static function ids(): array
    {
        return array_keys(self::MAP);
    }

    public static function get(string $providerId): AiProviderInterface
    {
        $providerId = trim($providerId);
        if ($providerId === '' || !isset(self::MAP[$providerId])) {
            throw new \RuntimeException('Неизвестный AI-провайдер');
        }

        $class = self::MAP[$providerId];

        return new $class();
    }

    public static function has(string $providerId): bool
    {
        return isset(self::MAP[$providerId]);
    }

    /**
     * @return array<int, AiProviderInterface>
     */
    public static function all(): array
    {
        $providers = [];
        foreach (self::ids() as $id) {
            $providers[] = self::get($id);
        }

        return $providers;
    }
}

class AiProviderService
{
    /** @var array<string, array<string, mixed>> */
    private static array $proxyOverrides = [];

    /**
     * @param array<string, mixed> $request
     */
    public static function setProxyOverride(string $providerId, array $request): void
    {
        self::$proxyOverrides[$providerId] = [
            'proxy_host' => trim((string)($request['proxy_host'] ?? '')),
            'proxy_port' => trim((string)($request['proxy_port'] ?? '')),
            'proxy_login' => trim((string)($request['proxy_login'] ?? '')),
            'proxy_password' => (string)($request['proxy_password'] ?? ''),
            'proxy_type' => self::normalizeProxyType((string)($request['proxy_type'] ?? '')),
        ];
    }

    public static function clearProxyOverride(string $providerId): void
    {
        unset(self::$proxyOverrides[$providerId]);
    }

    /**
     * @return array{enabled: bool, type: string, host: string, port: int, login: string, password: string}
     */
    public static function getProxyConfig(string $providerId): array
    {
        $override = self::$proxyOverrides[$providerId] ?? null;
        if ($override !== null) {
            $host = trim((string)($override['proxy_host'] ?? ''));
            $port = (int)($override['proxy_port'] ?? 0);
            $login = trim((string)($override['proxy_login'] ?? ''));
            $password = (string)($override['proxy_password'] ?? '');
            if ($password === '***' || $password === '') {
                $password = Options::get($providerId . '_proxy_password');
            }
            $type = trim((string)($override['proxy_type'] ?? ''));
            if ($type === '') {
                $type = Options::get($providerId . '_proxy_type');
            }

            return [
                'enabled' => $host !== '' && $port > 0,
                'type' => self::normalizeProxyType($type),
                'host' => $host,
                'port' => $port,
                'login' => $login,
                'password' => $password,
            ];
        }

        $host = trim(Options::get($providerId . '_proxy_host'));
        $port = (int)Options::get($providerId . '_proxy_port');
        $login = trim(Options::get($providerId . '_proxy_login'));

        return [
            'enabled' => $host !== '' && $port > 0,
            'type' => self::normalizeProxyType(Options::get($providerId . '_proxy_type')),
            'host' => $host,
            'port' => $port,
            'login' => $login,
            'password' => Options::get($providerId . '_proxy_password'),
        ];
    }

    /**
     * @return array{host: string, port: int|string, login: string, type: string, password_configured: bool, enabled: bool}
     */
    public static function getProxySettingsState(string $providerId): array
    {
        $config = self::getProxyConfig($providerId);

        return [
            'host' => $config['host'],
            'port' => $config['port'] > 0 ? $config['port'] : '',
            'login' => $config['login'],
            'type' => $config['type'],
            'password_configured' => $config['password'] !== '',
            'enabled' => $config['enabled'],
        ];
    }

    /**
     * @param array<string, mixed> $request
     */
    public static function saveProxySettings(string $providerId, array $request): void
    {
        if (isset($request['proxy_host'])) {
            Options::set($providerId . '_proxy_host', trim((string)$request['proxy_host']));
        }
        if (isset($request['proxy_port'])) {
            Options::set($providerId . '_proxy_port', (string)max(0, (int)$request['proxy_port']));
        }
        if (isset($request['proxy_login'])) {
            Options::set($providerId . '_proxy_login', trim((string)$request['proxy_login']));
        }
        if (isset($request['proxy_type'])) {
            Options::set($providerId . '_proxy_type', self::normalizeProxyType((string)$request['proxy_type']));
        }
        if (isset($request['proxy_password'])) {
            $password = trim((string)$request['proxy_password']);
            if ($password !== '' && $password !== '***') {
                Options::set($providerId . '_proxy_password', $password);
            }
        }
    }

    public static function get(string $providerId): AiProviderInterface
    {
        return AiProviderRegistry::get($providerId);
    }

    public static function maskSecret(string $secret): string
    {
        $secret = trim($secret);
        if ($secret === '') {
            return '';
        }

        $length = strlen($secret);
        if ($length <= 8) {
            return str_repeat('•', $length);
        }

        return substr($secret, 0, 4) . '...' . substr($secret, -4);
    }

    /**
     * @return array{type: string, value: string}
     */
    public static function revealSecret(string $providerId): array
    {
        if (!AiProviderRegistry::has($providerId)) {
            throw new \RuntimeException('Неизвестный AI-провайдер');
        }

        $option = $providerId . '_api_key';
        $secret = Options::get($option);
        if ($secret === '') {
            throw new \RuntimeException('API key не настроен');
        }

        return ['type' => $providerId, 'value' => $secret];
    }

    public static function incrementGlobalTokenUsage(int $tokens): void
    {
        if ($tokens <= 0) {
            return;
        }

        $used = Options::getInt('ai_tokens_used', 0);
        if ($used === 0) {
            $used = Options::getInt('openrouter_tokens_used', 0);
        }
        Options::set('ai_tokens_used', (string)($used + $tokens));
        Options::set('openrouter_tokens_used', (string)($used + $tokens));
    }

    public static function assertGlobalTokenLimit(int $additionalTokens = 0): void
    {
        $limit = Options::getInt('ai_token_limit', Options::getInt('openrouter_token_limit', 0));
        if ($limit <= 0) {
            return;
        }

        $used = Options::getInt('ai_tokens_used', Options::getInt('openrouter_tokens_used', 0));
        if ($used + $additionalTokens > $limit) {
            throw new \RuntimeException('Превышен общий лимит токенов модуля');
        }
    }

    public static function canUseProvider(string $providerId, ?int $userId = null): bool
    {
        if (!AiProviderRegistry::has($providerId)) {
            return false;
        }

        if (!self::get($providerId)->isConfigured()) {
            return false;
        }

        return Permission::canUseAiProvider($providerId, $userId);
    }

    public static function requireAccess(string $providerId): void
    {
        Permission::requireModuleAccess();
        if (!self::canUseProvider($providerId)) {
            throw new \RuntimeException('Нет прав на использование ' . self::get($providerId)->getLabel());
        }
    }

    public static function requireConfigured(string $providerId): void
    {
        $provider = self::get($providerId);
        if (!$provider->isConfigured()) {
            throw new \RuntimeException('API key ' . $provider->getLabel() . ' не настроен. Укажите ключ в настройках модуля.');
        }
    }

    /**
     * @return array<int, array{id: string, label: string}>
     */
    public static function getAvailableForUser(?int $userId = null): array
    {
        $result = [];
        foreach (AiProviderRegistry::all() as $provider) {
            if (!self::canUseProvider($provider->getId(), $userId)) {
                continue;
            }
            $result[] = [
                'id' => $provider->getId(),
                'label' => $provider->getLabel(),
            ];
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function resolveProviderId(array $payload): string
    {
        $provider = trim((string)($payload['provider'] ?? ''));
        if ($provider !== '' && AiProviderRegistry::has($provider)) {
            return $provider;
        }

        return 'openrouter';
    }

    /**
     * @return array<string, mixed>
     */
    public static function getAllSettingsState(): array
    {
        $providers = [];
        foreach (AiProviderRegistry::all() as $provider) {
            $providers[$provider->getId()] = $provider->getSettingsState();
        }

        return [
            'providers' => $providers,
            'ai_token_limit' => Options::getInt('ai_token_limit', Options::getInt('openrouter_token_limit', 1000000)),
            'ai_tokens_used' => Options::getInt('ai_tokens_used', Options::getInt('openrouter_tokens_used', 0)),
            'ai_timeout' => Options::getInt('ai_timeout', Options::getInt('openrouter_timeout', 45)),
            'openrouter_history_days' => Options::getInt('openrouter_history_days', 90),
        ];
    }

    /**
     * @param array<string, mixed> $request
     */
    public static function saveProviderSettings(string $providerId, array $request): void
    {
        if (!AiProviderRegistry::has($providerId)) {
            throw new \RuntimeException('Неизвестный AI-провайдер');
        }

        if (isset($request['base_url'])) {
            $url = rtrim(trim((string)$request['base_url']), '/');
            if ($url !== '') {
                OutboundUrlGuard::assertUrlAllowed($url, true);
            }
            Options::set($providerId . '_base_url', $url);
        }

        if (isset($request['timeout'])) {
            Options::set($providerId . '_timeout', (string)max(10, (int)$request['timeout']));
        }

        if (isset($request['api_key'])) {
            $key = trim((string)$request['api_key']);
            if ($key !== '' && $key !== '***') {
                Options::set($providerId . '_api_key', $key);
            }
        }

        if (isset($request['allowed_groups'])) {
            Options::setGroupIds($providerId . '_allowed_groups', (array)$request['allowed_groups']);
        }

        if ($providerId === 'gigachat' && isset($request['scope'])) {
            Options::set('gigachat_scope', trim((string)$request['scope']));
        }
        if ($providerId === 'gigachat' && array_key_exists('disable_ssl_verify', $request)) {
            Permission::requireBitrixAdmin();
            $disable = filter_var($request['disable_ssl_verify'], FILTER_VALIDATE_BOOLEAN)
                || $request['disable_ssl_verify'] === '1'
                || $request['disable_ssl_verify'] === 'Y';
            Options::set('gigachat_disable_ssl_verify', $disable ? 'Y' : 'N');
        }

        OutboundUrlGuard::assertProxySettingsAllowed($request, true);
        self::saveProxySettings($providerId, $request);
    }

    private static function normalizeProxyType(string $type): string
    {
        $type = strtolower(trim($type));

        return $type === 'socks5' ? 'socks5' : 'http';
    }
}

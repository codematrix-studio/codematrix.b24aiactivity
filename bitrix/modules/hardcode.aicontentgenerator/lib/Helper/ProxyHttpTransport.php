<?php

namespace Hardcode\AiContentGenerator\Helper;

use Hardcode\AiContentGenerator\Service\AiProvider\AiProviderService;

/**
 * HTTP-запросы через прокси (HTTP или SOCKS5) через нативный cURL.
 * Bitrix HttpClient поддерживает только HTTP CONNECT-прокси.
 */
final class ProxyHttpTransport
{
    public static function isEnabled(string $providerId): bool
    {
        return AiProviderService::getProxyConfig($providerId)['enabled'];
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string}
     */
    public static function request(
        string $method,
        string $url,
        ?string $body,
        array $headers,
        int $timeout,
        string $providerId,
        bool $disableSslVerification = false
    ): array {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('Для работы через прокси требуется расширение PHP cURL');
        }

        $config = AiProviderService::getProxyConfig($providerId);
        if ($config['enabled'] === false) {
            throw new \LogicException('ProxyHttpTransport called without proxy');
        }

        $attempts = self::buildAttempts($config);
        $lastError = 'ошибка соединения через прокси';

        foreach ($attempts as $attempt) {
            try {
                return self::executeRequest(
                    $method,
                    $url,
                    $body,
                    $headers,
                    $timeout,
                    $config,
                    $disableSslVerification,
                    $attempt
                );
            } catch (\RuntimeException $e) {
                $lastError = $e->getMessage();
            }
        }

        throw new \RuntimeException($lastError);
    }

    /**
     * @param array<string, mixed> $config
     * @return list<array{scheme: string, remoteDns: bool, label: string}>
     */
    private static function buildAttempts(array $config): array
    {
        if (($config['type'] ?? 'http') !== 'socks5') {
            return [
                ['scheme' => 'http', 'remoteDns' => false, 'label' => 'HTTP'],
            ];
        }

        return [
            ['scheme' => 'socks5h', 'remoteDns' => true, 'label' => 'SOCKS5'],
            ['scheme' => 'socks5', 'remoteDns' => false, 'label' => 'SOCKS5'],
        ];
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $config
     * @param array{scheme: string, remoteDns: bool, label: string} $attempt
     * @return array{status: int, body: string}
     */
    private static function executeRequest(
        string $method,
        string $url,
        ?string $body,
        array $headers,
        int $timeout,
        array $config,
        bool $disableSslVerification,
        array $attempt
    ): array {
        $method = strtoupper($method);
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new \RuntimeException('Не удалось инициализировать cURL');
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => max(10, $timeout),
            CURLOPT_TIMEOUT => max(10, $timeout),
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headerLines,
        ];

        self::applyProxyOptions($options, $config, $attempt);

        if ($disableSslVerification) {
            $options[CURLOPT_SSL_VERIFYPEER] = false;
            $options[CURLOPT_SSL_VERIFYHOST] = 0;
        }

        if ($body !== null && $method !== 'GET') {
            $options[CURLOPT_POSTFIELDS] = $body;
        }

        curl_setopt_array($ch, $options);
        $result = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = trim((string)curl_error($ch));
        curl_close($ch);

        if ($result === false) {
            $message = $error !== '' ? $error : 'ошибка соединения через прокси';
            $message = self::enrichProxyError($message, $attempt['label']);

            throw new \RuntimeException($attempt['label'] . '-прокси: ' . $message);
        }

        return [
            'status' => $status,
            'body' => (string)$result,
        ];
    }

    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $config
     * @param array{scheme: string, remoteDns: bool, label: string} $attempt
     */
    private static function applyProxyOptions(array &$options, array $config, array $attempt): void
    {
        $login = trim((string)($config['login'] ?? ''));
        $password = (string)($config['password'] ?? '');
        $host = trim((string)($config['host'] ?? ''));
        $port = (int)($config['port'] ?? 0);

        if ($attempt['scheme'] === 'http') {
            $options[CURLOPT_PROXY] = $host . ':' . $port;
            $options[CURLOPT_PROXYTYPE] = CURLPROXY_HTTP;
            $options[CURLOPT_HTTPPROXYTUNNEL] = true;
            if ($login !== '') {
                $options[CURLOPT_PROXYUSERNAME] = $login;
                $options[CURLOPT_PROXYPASSWORD] = $password;
            }

            return;
        }

        $options[CURLOPT_PROXY] = self::buildProxyUrl($attempt['scheme'], $host, $port, $login, $password);
    }

    private static function buildProxyUrl(
        string $scheme,
        string $host,
        int $port,
        string $login,
        string $password
    ): string {
        $authority = $host . ':' . $port;
        if ($login === '') {
            return $scheme . '://' . $authority;
        }

        return $scheme . '://'
            . rawurlencode($login) . ':' . rawurlencode($password)
            . '@' . $authority;
    }

    private static function enrichProxyError(string $error, string $label): string
    {
        if ($label !== 'SOCKS5') {
            return $error;
        }

        if (preg_match('/\(2\)/', $error)) {
            return $error
                . ' (код 2: прокси отклонил соединение — проверьте логин/пароль, whitelist IP сервера Bitrix и доступ к openrouter.ai у провайдера прокси)';
        }

        if (preg_match('/\(5\)/', $error)) {
            return $error . ' (код 5: целевой хост отклонил соединение)';
        }

        if (preg_match('/\(8\)/', $error)) {
            return $error . ' (код 8: прокси не поддерживает DNS-имена — модуль повторит через локальный DNS)';
        }

        return $error;
    }
}

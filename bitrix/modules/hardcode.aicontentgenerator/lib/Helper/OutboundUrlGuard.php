<?php

namespace Hardcode\AiContentGenerator\Helper;

use Hardcode\AiContentGenerator\Access\Permission;
use Hardcode\AiContentGenerator\Config\Options;

/**
 * Проверка исходящих URL (SSRF hardening) для AI/SEO провайдеров.
 */
final class OutboundUrlGuard
{
    public static function assertUrlAllowed(string $url, bool $atSaveTime = false): void
    {
        $url = trim($url);
        if ($url === '') {
            return;
        }

        $parsed = parse_url($url);
        if ($parsed === false || empty($parsed['host'])) {
            throw new \RuntimeException('Некорректный URL');
        }

        $scheme = strtolower((string)($parsed['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new \RuntimeException('Разрешены только схемы http и https');
        }

        if (!self::isPublicHost((string)$parsed['host'])) {
            if (!Options::getBool('allow_internal_outbound_urls', false)) {
                throw new \RuntimeException(
                    'Внутренние и локальные адреса запрещены. Включите «Разрешить внутренние URL» в настройках доступа (только администратор Bitrix).'
                );
            }
            if ($atSaveTime && !Permission::isBitrixAdmin()) {
                throw new \RuntimeException('Разрешение внутренних URL доступно только администратору Bitrix');
            }
        }
    }

    /**
     * @param array<string, mixed> $request
     */
    public static function assertProxySettingsAllowed(array $request, bool $atSaveTime = false): void
    {
        $host = trim((string)($request['proxy_host'] ?? ''));
        $port = (int)($request['proxy_port'] ?? 0);
        if ($host === '' && $port <= 0) {
            return;
        }

        if ($atSaveTime && !Permission::isBitrixAdmin()) {
            throw new \RuntimeException('Настройка HTTP-прокси доступна только администратору Bitrix');
        }

        if ($host === '' || $port <= 0) {
            throw new \RuntimeException('Укажите хост и порт HTTP-прокси');
        }

        self::assertUrlAllowed('http://' . $host . ':' . $port, $atSaveTime);
    }

    private static function isPublicHost(string $host): bool
    {
        $host = strtolower(trim($host));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local')) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return self::isPublicIp($host);
        }

        $resolved = @gethostbyname($host);
        if ($resolved !== $host && filter_var($resolved, FILTER_VALIDATE_IP)) {
            return self::isPublicIp($resolved);
        }

        return true;
    }

    private static function isPublicIp(string $ip): bool
    {
        return (bool)filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );
    }
}

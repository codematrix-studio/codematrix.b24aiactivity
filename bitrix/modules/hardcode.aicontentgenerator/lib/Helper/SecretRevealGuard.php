<?php

namespace Hardcode\AiContentGenerator\Helper;

use Hardcode\AiContentGenerator\Access\Permission;
use Hardcode\AiContentGenerator\Config\Options;

/**
 * Ограничение раскрытия API-секретов: только админ, rate limit, audit log.
 */
final class SecretRevealGuard
{
    private const MAX_PER_HOUR = 20;

    public static function requireAdminAndRateLimit(string $action): void
    {
        if (!Permission::isBitrixAdmin()) {
            throw new \RuntimeException('Просмотр секретов доступен только администратору Bitrix');
        }

        global $USER;
        $userId = ($USER instanceof \CUser) ? (int)$USER->GetID() : 0;
        if ($userId <= 0) {
            throw new \RuntimeException('Требуется авторизация');
        }

        $optionKey = 'secret_reveal_rate_' . $userId;
        $now = time();
        $raw = Options::get($optionKey, '');
        $data = $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($data) || ($now - (int)($data['since'] ?? 0)) > 3600) {
            $data = ['count' => 0, 'since' => $now];
        }

        if ((int)($data['count'] ?? 0) >= self::MAX_PER_HOUR) {
            throw new \RuntimeException('Превышен лимит запросов на просмотр секретов. Повторите позже.');
        }

        $data['count'] = (int)($data['count'] ?? 0) + 1;
        Options::set($optionKey, json_encode($data, JSON_UNESCAPED_UNICODE));

        self::audit($action, $userId);
    }

    private static function audit(string $action, int $userId): void
    {
        $entry = [
            'at' => date('c'),
            'userId' => $userId,
            'action' => $action,
            'ip' => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
        ];

        if (function_exists('AddMessage2Log')) {
            AddMessage2Log(
                '[hcaig] secret reveal: ' . json_encode($entry, JSON_UNESCAPED_UNICODE),
                'hardcode.aicontentgenerator'
            );
        }
    }
}

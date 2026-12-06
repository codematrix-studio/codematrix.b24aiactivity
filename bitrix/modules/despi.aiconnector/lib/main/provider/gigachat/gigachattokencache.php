<?php


namespace Despi\Aiconnector\Main\Provider\Gigachat;

use Bitrix\Main\Data\Cache;

class GigachatTokenCache
{
    private const CACHE_DIR = '/despi.aiconnector/gigachat_token';

    
    private const CACHE_TTL = 1800;

    
    private const EXPIRY_MARGIN = 60;

    
    private static array $memory = [];

    


    public static function buildKey(string $authKey, string $scope): string
    {
        return hash('sha256', $authKey . "\n" . $scope);
    }

    


    public function get(string $key): ?string
    {
        $entry = self::$memory[$key] ?? $this->readPersistent($key);
        if ($entry === null || $entry['expiresAt'] - self::EXPIRY_MARGIN <= time()) {
            unset(self::$memory[$key]);
            return null;
        }

        self::$memory[$key] = $entry;

        return $entry['token'];
    }

    


    public function set(string $key, string $token, int $expiresAt): void
    {
        $entry = ['token' => $token, 'expiresAt' => $expiresAt];
        self::$memory[$key] = $entry;

        $ttl = min(self::CACHE_TTL, $expiresAt - time() - self::EXPIRY_MARGIN);
        if ($ttl <= 0) {
            return;
        }

        $cache = Cache::createInstance();
        $cache->noOutput();
        $cache->clean($key, self::CACHE_DIR);
        if ($cache->startDataCache($ttl, $key, self::CACHE_DIR)) {
            $cache->endDataCache($entry);
        }
    }

    public function forget(string $key): void
    {
        unset(self::$memory[$key]);
        Cache::createInstance()->clean($key, self::CACHE_DIR);
    }

    


    private function readPersistent(string $key): ?array
    {
        $cache = Cache::createInstance();
        if (!$cache->initCache(self::CACHE_TTL, $key, self::CACHE_DIR)) {
            return null;
        }

        $vars = $cache->getVars();
        if (!is_array($vars) || !is_string($vars['token'] ?? null) || !is_int($vars['expiresAt'] ?? null)) {
            return null;
        }

        return ['token' => $vars['token'], 'expiresAt' => $vars['expiresAt']];
    }
}

<?php

namespace Bestrank\BusinessAiHelper\Service;

use Bestrank\BusinessAiHelper\Helpers\Options;
use Bitrix\Main\Data\Cache;
use Bitrix\Main\Web\HttpClient;
use Bitrix\Main\Web\Json;

class CloudConfig
{
    private const DEFAULT_BASE_URL = 'https://bestrank1-bestrankconvertor-f35c.twc1.net';
    private const CACHE_TTL = 86400;
    private const FAILURE_CACHE_TTL = 120;
    private const REMOTE_TIMEOUT = 3;
    private const REMOTE_ATTEMPTS = 2;
    private const REMOTE_RETRY_DELAY = 1;
    private const CACHE_DIR_ID = 'bestrank_businessaihelper_cloud_config';

    /**
     * Верхняя граница числа отложенных повторов задания. Используется и при снятии
     * заданий, чтобы гарантированно удалить агенты всех возможных попыток.
     */
    public const MAX_AGENT_RETRY_ATTEMPTS = 10;
    private const CACHE_KEY = 'config_all';
    private const CACHE_KEY_FALLBACK = 'config_all_fallback';

    private static ?array $memoryCache = null;

    public static function getBaseUrl(): string
    {
        $url = trim(Options::getOption('CLOUD_CONVERTER_BASE_URL', self::DEFAULT_BASE_URL));

        if ($url === '') {
            $url = self::DEFAULT_BASE_URL;
        }

        return rtrim($url, '/');
    }

    public static function getAll(bool $forceRefresh = false): array
    {
        if (!$forceRefresh && self::$memoryCache !== null) {
            return self::$memoryCache;
        }

        if (!$forceRefresh) {
            $cache = Cache::createInstance();
            if ($cache->initCache(self::CACHE_TTL, self::CACHE_KEY, self::CACHE_DIR_ID)) {
                $cached = $cache->getVars();
                if (is_array($cached) && $cached !== []) {
                    self::$memoryCache = $cached;

                    return self::$memoryCache;
                }
            }

            if ($cache->initCache(self::FAILURE_CACHE_TTL, self::CACHE_KEY_FALLBACK, self::CACHE_DIR_ID)) {
                $cached = $cache->getVars();
                if (is_array($cached) && $cached !== []) {
                    self::$memoryCache = $cached;

                    return self::$memoryCache;
                }
            }
        }

        $config = self::fetchFromRemote();
        if ($config === []) {
            $config = self::getDefaults();
            self::storeFallbackCache($config);
        } else {
            self::storeCache($config);
            self::cleanFallbackCache();
        }

        self::$memoryCache = $config;

        return $config;
    }

    public static function getAttemptAmountLimit(): int
    {
        return max(1, (int)(self::getAll()['attempt_amount_limit'] ?? 3));
    }

    /**
     * Число попыток запроса в рамках одного прохода (быстрые ретраи с паузами).
     */
    public static function getRetryAttempts(): int
    {
        return min(5, max(1, (int)(self::getAll()['retry_attempts'] ?? 3)));
    }

    /**
     * Базовая пауза между быстрыми попытками, секунды. Дальше растёт экспоненциально.
     */
    public static function getRetryDelay(): int
    {
        return min(30, max(1, (int)(self::getAll()['retry_delay'] ?? 2)));
    }

    /**
     * Число перепланирований задания на агента, когда быстрые попытки исчерпаны.
     * 0 — не перепланировать.
     */
    public static function getAgentRetryAttempts(): int
    {
        return min(self::MAX_AGENT_RETRY_ATTEMPTS, max(0, (int)(self::getAll()['retry_agent_attempts'] ?? 3)));
    }

    /**
     * Пауза перед следующим запуском задания агентом, секунды.
     */
    public static function getAgentRetryDelay(): int
    {
        return min(3600, max(30, (int)(self::getAll()['retry_agent_delay'] ?? 120)));
    }

    public static function getMaxSize(): int
    {
        return max(1, (int)(self::getAll()['max_size'] ?? 7340032));
    }

    public static function getMaxSizeMb(): float
    {
        $config = self::getAll();

        if (isset($config['max_size_mb'])) {
            return (float)$config['max_size_mb'];
        }

        return round(self::getMaxSize() / 1024 / 1024, 2);
    }


    /**
     * @return string[]
     */
    public static function getAllFormats(): array
    {
        $formats = (array)(self::getAll()['all_formats'] ?? []);
        if ($formats === []) {
            $formats = self::getDefaults()['all_formats'];
        }

        return self::normalizeFormats($formats);
    }

    /**
     * @return string[]
     */
    public static function getOcrAllFormats(): array
    {
        $formats = (array)(self::getAll()['ocr_all_formats'] ?? []);
        if ($formats === []) {
            $formats = self::getDefaults()['ocr_all_formats'];
        }

        return self::normalizeFormats($formats);
    }

    public static function isConverterExtensionSupported(string $extension): bool
    {
        $extension = mb_strtolower(trim($extension));

        return $extension !== '' && in_array($extension, self::getAllFormats(), true);
    }

    public static function formatListForMessage(array $formats): string
    {
        return implode(', ', self::normalizeFormats($formats));
    }

    public static function resetCache(): void
    {
        self::$memoryCache = null;
        $cache = Cache::createInstance();
        $cache->clean(self::CACHE_KEY, self::CACHE_DIR_ID);
        self::cleanFallbackCache();
    }

    protected static function fetchFromRemote(): array
    {
        // Параметры ретраев задаются явно: настройки берутся из этого же ответа,
        // обращаться за ними к getAll() отсюда нельзя.
        $result = CloudRequest::send(
            self::getBaseUrl() . '/config/all',
            [],
            HttpClient::HTTP_GET,
            null,
            [
                'attempts' => self::REMOTE_ATTEMPTS,
                'delay' => self::REMOTE_RETRY_DELAY,
                'socketTimeout' => self::REMOTE_TIMEOUT,
                'streamTimeout' => self::REMOTE_TIMEOUT,
            ],
        );

        $response = $result['response'];
        if ($result['status'] !== 200 || !is_string($response) || $response === '') {
            return [];
        }

        try {
            $config = Json::decode($response);
        } catch (\Throwable) {
            return [];
        }

        return is_array($config) ? $config : [];
    }

    protected static function storeCache(array $config): void
    {
        $cache = Cache::createInstance();
        $cache->startDataCache(self::CACHE_TTL, self::CACHE_KEY, self::CACHE_DIR_ID);
        $cache->endDataCache($config);
    }

    protected static function storeFallbackCache(array $config): void
    {
        $cache = Cache::createInstance();
        $cache->startDataCache(self::FAILURE_CACHE_TTL, self::CACHE_KEY_FALLBACK, self::CACHE_DIR_ID);
        $cache->endDataCache($config);
    }

    protected static function cleanFallbackCache(): void
    {
        $cache = Cache::createInstance();
        $cache->clean(self::CACHE_KEY_FALLBACK, self::CACHE_DIR_ID);
    }

    protected static function getDefaults(): array
    {
        return [
            'max_size' => 7340032,
            'max_size_mb' => 7.0,
            'max_audio_video_file_size' => 524288000,
            'attempt_amount_limit' => 3,
            'retry_attempts' => 3,
            'retry_delay' => 2,
            'retry_agent_attempts' => 3,
            'retry_agent_delay' => 120,
            'main_formats' => [
                'PDF',
                'DOCX',
                'HTML',
                'PPTX',
                'ASCIIDOC',
                'CSV',
                'MD',
                'XLSX',
            ],
            'ocr_formats' => [
                'PDF',
                'IMAGE',
            ],
            'ocr_all_formats' => [
                'png',
                'tif',
                'tiff',
                'bmp',
                'webp',
                'pdf',
                'jpg',
                'jpeg',
            ],
            'transcription' => [
                'audio' => ['mp3', 'wav', 'm4a', 'flac', 'ogg', 'aac'],
                'video' => ['mp4', 'avi', 'mov', 'mkv', 'webm'],
                'output' => ['txt', 'srt', 'json', 'vtt'],
            ],
            'all_formats' => [
                'ogg', 'xhtml', 'potx', 'html', 'htm', 'md', 'potm', 'xlsx', 'mov', 'ppsm', 'ppsx',
                'doc', 'webm', 'avi', 'aac', 'docx', 'csv', 'xlsm', 'asciidoc', 'mp3', 'pdf', 'mp4',
                'flac', 'adoc', 'm4a', 'dotm', 'mkv', 'pptx', 'asc', 'wav', 'dotx', 'docm', 'pptm', 'dot',
            ],
        ];
    }

    /**
     * @param string[] $formats
     * @return string[]
     */
    protected static function normalizeFormats(array $formats): array
    {
        $normalized = [];
        foreach ($formats as $format) {
            if (!is_string($format)) {
                continue;
            }

            $format = mb_strtolower(trim($format));
            if ($format === '') {
                continue;
            }

            $normalized[$format] = $format;
        }

        return array_values($normalized);
    }
}

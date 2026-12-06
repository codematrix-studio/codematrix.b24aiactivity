<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Data\Cache;
use Bitrix\Main\Type\DateTime;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\Model\SeoTable;
use Regiomedia\AgentGate\ToolError;
use Regiomedia\AgentGate\Shared\Cache\PageCache;

/**
 * Поля поиска страниц по адресу: title, description, H1, canonical.
 *
 * Для страниц, у которых нет своего элемента или раздела: главная, списки,
 * отдельные страницы сайта. Значения подставляются при выводе страницы.
 * Пустое поле значит «не трогать, оставить как у сайта».
 */
final class UrlSeo
{
    public const FIELDS = ['TITLE', 'DESCRIPTION', 'H1', 'CANONICAL'];

    private const CACHE_DIR = '/regiomedia.agentgate/seo';

    /** Приводит адрес к пути страницы: без домена, параметров и index.php. */
    public static function normalize(string $url): string
    {
        $url = trim($url);
        $path = (string) parse_url($url, PHP_URL_PATH);
        $host = (string) parse_url($url, PHP_URL_HOST);
        if ($path === '' || $path[0] !== '/' || ($host !== '' && strcasecmp($host, (string) preg_replace('/:\d+$/', '', Config::host())) !== 0)) {
            throw new ToolError('Нужен адрес страницы этого сайта, например /catalog/ или https://' . Config::host() . '/about/.');
        }
        $path = (string) preg_replace('~/+~', '/', $path);
        $path = (string) preg_replace('~/index\.php$~i', '/', $path);
        if (mb_strlen($path) > 255 || preg_match('~^/(bitrix|local|upload)/~i', $path)) {
            throw new ToolError('Для этого адреса поля поиска не задаются.');
        }
        return $path;
    }

    public static function get(string $siteId, string $path): ?array
    {
        $row = SeoTable::getList(['filter' => ['=SITE_ID' => $siteId, '=PATH_HASH' => md5($path)], 'limit' => 1])->fetch();
        return $row ?: null;
    }

    /** Значения полей и версия; для адреса без записи — пустые. */
    public static function state(string $siteId, string $path): array
    {
        $row = self::get($siteId, $path);
        $values = [];
        foreach (self::FIELDS as $code) {
            $values[$code] = (string) ($row[$code] ?? '');
        }
        return ['ID' => (int) ($row['ID'] ?? 0), 'SITE_ID' => $siteId, 'PATH' => $path, 'VALUES' => $values, 'VERSION' => substr(md5((string) json_encode($values, JSON_UNESCAPED_UNICODE)), 0, 12)];
    }

    /**
     * Проверяет правку. Ничего не меняет.
     *
     * @return array{errors:string[], warnings:string[], changes:array, unchanged:string[], write:array}
     */
    public static function plan(array $state, array $input): array
    {
        $plan = ['errors' => [], 'warnings' => [], 'changes' => [], 'unchanged' => [], 'write' => []];
        foreach ($input as $code => $value) {
            $code = mb_strtoupper((string) $code);
            if (!in_array($code, self::FIELDS, true)) {
                $plan['errors'][] = "Поля {$code} нет. Доступные: " . implode(', ', self::FIELDS) . '.';
                continue;
            }
            if (is_array($value) || is_object($value)) {
                $plan['errors'][] = "Поле {$code}: ожидается строка.";
                continue;
            }
            $normal = trim((string) $value);
            $length = mb_strlen($normal);
            if (preg_match('/[<>]/', $normal)) {
                $plan['errors'][] = "Поле {$code}: знаки «<» и «>» недопустимы.";
                continue;
            }
            if ($code === 'CANONICAL' && $normal !== '') {
                if ($normal[0] === '/') {
                    $normal = Config::siteUrl() . $normal;
                }
                $host = (string) parse_url($normal, PHP_URL_HOST);
                if (!preg_match('~^https?://~i', $normal) || strcasecmp($host, (string) preg_replace('/:\d+$/', '', Config::host())) !== 0 || $length > 255) {
                    $plan['errors'][] = 'Поле CANONICAL: нужен адрес страницы этого же сайта.';
                    continue;
                }
            }
            if ($code !== 'CANONICAL' && $length > 500) {
                $plan['errors'][] = "Поле {$code}: длиннее 500 знаков.";
                continue;
            }
            if ($code === 'TITLE' && $length > 70) {
                $plan['warnings'][] = "TITLE: {$length} знаков, в поиске обычно видно до 60–70.";
            }
            if ($code === 'DESCRIPTION' && $normal !== '' && ($length < 70 || $length > 200)) {
                $plan['warnings'][] = "DESCRIPTION: {$length} знаков, обычно хватает 120–180.";
            }
            if ($state['VALUES'][$code] === $normal) {
                $plan['unchanged'][] = $code;
                continue;
            }
            $plan['write'][$code] = $normal;
            $plan['changes'][$code] = ['before' => $state['VALUES'][$code], 'after' => $normal];
        }
        return $plan;
    }

    /** Записывает поля поиска для адреса. */
    public static function save(string $siteId, string $path, array $values, int $keyId): int
    {
        $fields = array_intersect_key($values, array_flip(self::FIELDS)) + ['KEY_ID' => $keyId, 'UPDATED_AT' => new DateTime()];
        $row = self::get($siteId, $path);
        if ($row) {
            SeoTable::update($row['ID'], $fields);
            $id = (int) $row['ID'];
        } else {
            $id = (int) SeoTable::add($fields + ['SITE_ID' => $siteId, 'PATH' => $path, 'PATH_HASH' => md5($path)])->getId();
        }
        Cache::createInstance()->cleanDir(self::CACHE_DIR);
        try {
            PageCache::dropByUrl($path); // страница могла лежать в композитном кэше
        } catch (\Throwable $e) {
            \Regiomedia\AgentGate\Shared\Log::error(Config::MODULE_ID, $e, 'UrlSeo::save');
        }
        return $id;
    }

    public static function restore(array $snapshot): void
    {
        self::save((string) $snapshot['SITE_ID'], (string) $snapshot['PATH'], (array) $snapshot['VALUES'], 0);
    }

    /** Все адреса сайта с заданными полями: путь => значения. Берётся из кэша. */
    public static function map(string $siteId): array
    {
        $cache = Cache::createInstance();
        if ($cache->initCache(3600, 'map_' . $siteId, self::CACHE_DIR)) {
            return (array) $cache->getVars();
        }
        $map = [];
        $rows = SeoTable::getList(['select' => ['PATH', 'TITLE', 'DESCRIPTION', 'H1', 'CANONICAL'], 'filter' => ['=SITE_ID' => $siteId]]);
        while ($row = $rows->fetch()) {
            $values = array_filter(['TITLE' => (string) $row['TITLE'], 'DESCRIPTION' => (string) $row['DESCRIPTION'], 'H1' => (string) $row['H1'], 'CANONICAL' => (string) $row['CANONICAL']], 'strlen');
            if ($values) {
                $map[(string) $row['PATH']] = $values;
            }
        }
        if ($cache->startDataCache()) {
            $cache->endDataCache($map);
        }
        return $map;
    }

    /** Подставляет поля поиска на текущей странице сайта. Вызывается в конце вывода страницы. */
    public static function apply(): void
    {
        global $APPLICATION;
        if (!is_object($APPLICATION) || (defined('ERROR_404') && ERROR_404 === 'Y')) {
            return;
        }
        $path = (string) preg_replace('~/+~', '/', (string) $APPLICATION->GetCurPage(false));
        $values = self::map((string) SITE_ID)[$path] ?? null;
        if (!$values) {
            return;
        }
        if (isset($values['TITLE'])) {
            $APPLICATION->SetPageProperty('title', $values['TITLE']);
        }
        if (isset($values['DESCRIPTION'])) {
            $APPLICATION->SetPageProperty('description', $values['DESCRIPTION']);
        }
        if (isset($values['H1'])) {
            $APPLICATION->SetTitle($values['H1']);
        }
        if (isset($values['CANONICAL'])) {
            $APPLICATION->SetPageProperty('canonical', $values['CANONICAL']);
        }
    }
}

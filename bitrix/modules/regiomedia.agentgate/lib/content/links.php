<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Data\Cache;
use Bitrix\Main\Web\HttpClient;
use Regiomedia\AgentGate\Config;

/**
 * Проверка ссылок при записи текста: каждая новая ссылка на страницу этого сайта
 * запрашивается у сайта, без перехода по переадресации. Несуществующая страница
 * и переадресация становятся предупреждением — запись они не останавливают.
 *
 * Проверяются только ссылки, которых в прежнем тексте не было, не больше десяти на
 * поле и сорока на вызов, параллельно и с коротким ожиданием: сайт отвечает не мгновенно.
 */
final class Links
{
    private const PER_FIELD = 10;
    private const PER_CALL = 40;
    private const TIMEOUT = 6;
    private const CACHE_SECONDS = 600;

    /** Сколько адресов ещё можно проверить в этом вызове. */
    private static int $budget = self::PER_CALL;

    /** @return string[] предупреждения */
    public static function check(string $html, string $current = '', string $field = ''): array
    {
        if (stripos($html, 'href') === false) {
            return [];
        }
        $site = Config::trustedUrl();
        $host = (string) parse_url($site, PHP_URL_HOST);
        if ($host === '') {
            return [];
        }
        $old = array_flip(self::hrefs($current));
        $paths = [];
        foreach (self::hrefs($html) as $href) {
            if (isset($old[$href])) {
                continue;
            }
            $path = self::internalPath($href, $host);
            if ($path !== null) {
                $paths[$path] = $href;
            }
        }
        if (!$paths) {
            return [];
        }
        $prefix = $field !== '' ? "Поле {$field}: " : '';
        $warnings = [];
        $total = count($paths);
        $take = min(self::PER_FIELD, self::$budget, $total);
        if ($take < $total) {
            $warnings[] = $prefix . "новых ссылок на страницы сайта {$total}, проверены первые {$take}. Остальные проверьте через page_inspect.";
        }
        if ($take <= 0) {
            return $warnings;
        }
        $paths = array_slice($paths, 0, $take, true);
        self::$budget -= $take;
        $statuses = self::statuses(array_keys($paths), $site);
        if (count(array_filter($statuses, static fn(array $row): bool => $row[0] === 0)) === count($statuses)) {
            // ни одного ответа: сайт не достаёт сам до себя или лежит — одно предупреждение вместо десяти
            return array_merge($warnings, [$prefix . 'ссылки на страницы сайта проверить не удалось: сайт не ответил на проверочные запросы. Проверьте ссылки через page_inspect.']);
        }
        foreach ($statuses as $path => [$status, $location]) {
            $href = $paths[$path];
            if ($status === 404 || $status === 410) {
                $warnings[] = $prefix . "ссылка {$href} ведёт на несуществующую страницу (ответ {$status}). Найдите верный адрес или уберите ссылку.";
            } elseif (in_array($status, [301, 302, 303, 307, 308], true)) {
                $target = $location !== '' ? self::shortTarget($location, $host) : '';
                $warnings[] = $prefix . "ссылка {$href} переадресует ({$status})" . ($target !== '' ? " на {$target}" : '') . '. Поставьте сразу конечный адрес, если это та страница, что нужна; если переадресация ведёт в раздел или на главную, страницы, скорее всего, больше нет.';
            } elseif ($status === 0) {
                $warnings[] = $prefix . "ссылку {$href} проверить не удалось: сайт не ответил за " . self::TIMEOUT . ' с.';
            } elseif ($status >= 500) {
                $warnings[] = $prefix . "ссылка {$href}: сайт ответил ошибкой {$status}.";
            }
        }
        return $warnings;
    }

    /** Ссылки из тегов <a>. */
    private static function hrefs(string $html): array
    {
        if ($html === '' || !preg_match_all('/<a\s[^>]*?href\s*=\s*(["\'])(.*?)\1/is', $html, $matches)) {
            return [];
        }
        return array_values(array_unique(array_map(static fn(string $href): string => trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8')), $matches[2])));
    }

    /** Путь страницы этого сайта или null, если ссылка внешняя, якорь, почта, телефон. */
    private static function internalPath(string $href, string $host): ?string
    {
        if ($href === '' || $href[0] === '#' || preg_match('/^(mailto|tel|javascript|data|sms|viber|tg|whatsapp):/i', $href)) {
            return null;
        }
        if (strpos($href, '//') === 0) {
            $href = 'https:' . $href;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $href)) {
            $parts = parse_url($href);
            $linkHost = mb_strtolower((string) ($parts['host'] ?? ''));
            if ($linkHost === '' || preg_replace('/^www\./', '', $linkHost) !== preg_replace('/^www\./', '', mb_strtolower($host))) {
                return null;
            }
            $path = (string) ($parts['path'] ?? '/');
            $query = isset($parts['query']) ? '?' . $parts['query'] : '';
            return ($path !== '' ? $path : '/') . $query;
        }
        if ($href[0] !== '/') {
            return null; // относительные ссылки без косой черты зависят от адреса страницы: не гадаем
        }
        $href = (string) preg_replace('/#.*$/', '', $href);
        return $href !== '' ? $href : '/';
    }

    /**
     * Что сайт отвечает по своим адресам, без перехода по переадресации.
     *
     * @return array<string, array{0:int, 1:string}> путь => [код ответа (0 — нет ответа), куда переадресует]
     */
    public static function probe(array $paths, bool $fresh = false): array
    {
        $site = Config::trustedUrl();
        return $site !== '' ? self::statuses($paths, $site, $fresh) : [];
    }

    /** @return array<string, array{0:int, 1:string}> путь => [код ответа, куда переадресует] */
    private static function statuses(array $paths, string $site, bool $fresh = false): array
    {
        $cache = Cache::createInstance();
        $result = [];
        $pending = [];
        foreach ($paths as $path) {
            $id = md5($site . $path);
            if (!$fresh && $cache->initCache(self::CACHE_SECONDS, $id, '/' . Config::MODULE_ID . '/links')) {
                $result[$path] = (array) $cache->getVars();
            } else {
                $pending[$path] = $id;
            }
        }
        if (!$pending) {
            return $result;
        }
        $fetched = function_exists('curl_multi_init') ? self::parallel(array_keys($pending), $site) : self::sequential(array_keys($pending), $site);
        foreach ($fetched as $path => [$code, $location]) {
            $result[$path] = [$code, $location];
            // запоминаем только определённые ответы: недоступность может быть минутной
            if ($code > 0 && $code < 500) {
                $store = Cache::createInstance();
                $store->forceRewriting(true);
                if ($store->startDataCache(self::CACHE_SECONDS, $pending[$path], '/' . Config::MODULE_ID . '/links')) {
                    $store->endDataCache([$code, $location]);
                }
            }
        }
        return $result;
    }

    /** По очереди через клиент ядра — там, где у PHP нет curl. Общее ожидание ограничено. */
    private static function sequential(array $paths, string $site): array
    {
        $result = [];
        $deadline = microtime(true) + 2 * self::TIMEOUT + 3;
        foreach ($paths as $path) {
            if (microtime(true) > $deadline) {
                $result[$path] = [0, ''];
                continue;
            }
            $http = new HttpClient(['redirect' => false, 'socketTimeout' => 3, 'streamTimeout' => self::TIMEOUT, 'disableSslVerification' => false]);
            $http->setHeader('User-Agent', 'OverplanAgentGate-LinkCheck');
            $http->head($site . self::encodePath($path));
            $result[$path] = [(int) $http->getStatus(), (string) ($http->getHeaders()->get('Location') ?? '')];
        }
        return $result;
    }

    /** Все адреса разом через curl. */
    private static function parallel(array $paths, string $site): array
    {
        $result = [];
        $multi = curl_multi_init();
        $handles = [];
        foreach ($paths as $path) {
            $handle = curl_init($site . self::encodePath($path));
            curl_setopt_array($handle, [
                CURLOPT_NOBODY => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HEADER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => self::TIMEOUT,
                CURLOPT_USERAGENT => 'OverplanAgentGate-LinkCheck',
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            ]);
            curl_multi_add_handle($multi, $handle);
            $handles[$path] = $handle;
        }
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi, 1.0);
            }
        } while ($running && $status === CURLM_OK);
        foreach ($handles as $path => $handle) {
            $code = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $location = (string) (curl_getinfo($handle, CURLINFO_REDIRECT_URL) ?: '');
            curl_multi_remove_handle($multi, $handle);
            curl_close($handle);
            $result[$path] = [$code, $location];
        }
        curl_multi_close($multi);
        return $result;
    }

    /** Кириллица и пробелы в пути — в виде, который поймёт сайт; уже закодированное не трогаем. */
    private static function encodePath(string $path): string
    {
        return (string) preg_replace_callback('/[^\x21-\x7E]/u', static fn(array $m): string => rawurlencode($m[0]), $path);
    }

    /** Куда ведёт переадресация: путь, если это тот же сайт. */
    private static function shortTarget(string $location, string $host): string
    {
        $parts = parse_url($location);
        $linkHost = (string) ($parts['host'] ?? '');
        if ($linkHost === '' || preg_replace('/^www\./', '', mb_strtolower($linkHost)) === preg_replace('/^www\./', '', mb_strtolower($host))) {
            return rawurldecode((string) ($parts['path'] ?? '/')) . (isset($parts['query']) ? '?' . $parts['query'] : '');
        }
        return $location;
    }
}

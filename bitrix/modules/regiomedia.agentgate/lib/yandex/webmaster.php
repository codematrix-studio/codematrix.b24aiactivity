<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Yandex;

use Regiomedia\AgentGate\Config;

/**
 * Яндекс Вебмастер, API v4: поисковые запросы, проблемы сайта, переобход.
 *
 * https://yandex.ru/dev/webmaster/doc/ru/concepts/getting-started
 */
final class Webmaster
{
    public const BASE = 'https://api.webmaster.yandex.net/v4';

    /** Что значат коды проблем из диагностики и что с ними может сделать агент. */
    public const PROBLEMS = [
        'CONNECT_FAILED' => ['Робот Яндекса не смог подключиться к сайту.', 'Это вопрос хостинга, не контента: сообщите владельцу.'],
        'DISALLOWED_IN_ROBOTS' => ['Сайт закрыт от индексации в robots.txt.', 'Сообщите владельцу: правится robots.txt, не страницы.'],
        'DNS_ERROR' => ['Ошибка DNS: робот не находит сайт.', 'Сообщите владельцу.'],
        'MAIN_PAGE_ERROR' => ['Главная страница отвечает ошибкой.', 'Проверьте главную через page_inspect и сообщите владельцу.'],
        'THREATS' => ['На сайте найдены угрозы безопасности.', 'Срочно сообщите владельцу. Контент не правьте, пока не разберутся.'],
        'INSIGNIFICANT_CGI_PARAMETER' => ['В адресах есть незначащие параметры, из-за них появляются дубли.', 'Сообщите владельцу: решается директивой Clean-param в robots.txt.'],
        'SLOW_AVG_RESPONSE_TIME' => ['Сайт медленно отвечает роботу.', 'Сообщите владельцу: это сервер или кэш, не тексты.'],
        'SSL_CERTIFICATE_ERROR' => ['Ошибка сертификата HTTPS.', 'Сообщите владельцу.'],
        'URL_ALERT_4XX' => ['Часть страниц отвечает ошибкой 4xx.', 'Найдите их в Вебмастере; если это удалённые страницы со ссылками на них — уберите ссылки из текстов.'],
        'URL_ALERT_5XX' => ['Часть страниц отвечает ошибкой сервера 5xx.', 'Сообщите владельцу.'],
        'DISALLOWED_URLS_ALERT' => ['Важные страницы закрыты от индексации.', 'Сообщите владельцу.'],
        'DOCUMENTS_MISSING_DESCRIPTION' => ['У многих страниц нет description.', 'Это ваша работа: export_snapshot покажет страницы с пустым SEO_DESCRIPTION, пакет batch_check + batch_apply заполнит их.'],
        'DOCUMENTS_MISSING_TITLE' => ['У многих страниц нет title.', 'Это ваша работа: найдите страницы с пустым SEO_TITLE через export_snapshot и заполните пакетом.'],
        'DUPLICATE_CONTENT_ATTRS' => ['У разных страниц одинаковые title и description.', 'Это ваша работа: сделайте title и description каждой страницы своими.'],
        'DUPLICATE_PAGES' => ['Найдены страницы-дубли.', 'Если дубли — разные страницы с одним текстом, перепишите или укажите canonical через seo_set; если дубли из-за адресов — сообщите владельцу.'],
        'ERROR_IN_ROBOTS_TXT' => ['Ошибки в robots.txt.', 'Сообщите владельцу.'],
        'ERRORS_IN_SITEMAPS' => ['Ошибки в файлах Sitemap.', 'Сообщите владельцу.'],
        'FAVICON_ERROR' => ['Не загружается значок сайта.', 'Сообщите владельцу.'],
        'MAIN_MIRROR_IS_NOT_HTTPS' => ['Главное зеркало сайта — без HTTPS.', 'Сообщите владельцу.'],
        'MAIN_PAGE_REDIRECTS' => ['Главная страница переадресует.', 'Сообщите владельцу.'],
        'NO_METRIKA_COUNTER_BINDING' => ['Счётчик Метрики не привязан к сайту в Вебмастере.', 'Сообщите владельцу: привязка делается в Вебмастере.'],
        'NO_METRIKA_COUNTER_CRAWL_ENABLED' => ['Не включён обход страниц по счётчику Метрики.', 'Сообщите владельцу.'],
        'NO_ROBOTS_TXT' => ['Нет файла robots.txt.', 'Сообщите владельцу.'],
        'NO_SITEMAPS' => ['Нет файла Sitemap.', 'Сообщите владельцу.'],
        'NO_SITEMAP_MODIFICATIONS' => ['Sitemap давно не обновлялся.', 'Сообщите владельцу.'],
        'NON_WORKING_VIDEO' => ['На страницах не работает видео.', 'Проверьте вставки видео в текстах страниц.'],
        'SOFT_404' => ['Страницы несуществующих адресов отвечают кодом 200, а не 404.', 'Сообщите владельцу.'],
        'TOO_MANY_DOMAINS_ON_SEARCH' => ['В поиске много поддоменов сайта.', 'Сообщите владельцу.'],
        'BIG_FAVICON_ABSENT' => ['Нет крупного значка сайта.', 'Сообщите владельцу.'],
        'FAVICON_PROBLEM' => ['Проблема со значком сайта.', 'Сообщите владельцу.'],
        'NO_METRIKA_COUNTER' => ['Нет счётчика Метрики.', 'Сообщите владельцу.'],
        'NO_REGIONS' => ['Не указан регион сайта.', 'Сообщите владельцу: регион задаётся в Вебмастере.'],
        'NOT_IN_SPRAV' => ['Организации нет в Яндекс Бизнесе.', 'Сообщите владельцу.'],
        'NOT_MOBILE_FRIENDLY' => ['Сайт неудобен на телефоне.', 'Сообщите владельцу: это вёрстка шаблона.'],
    ];

    public const SEVERITY = [
        'FATAL' => 'фатально',
        'CRITICAL' => 'критично',
        'POSSIBLE_PROBLEM' => 'возможная проблема',
        'RECOMMENDATION' => 'рекомендация',
    ];

    public static function userId(): string
    {
        $data = Api::get(self::BASE . '/user', [], 0);
        $id = (string) ($data['user_id'] ?? '');
        if ($id === '') {
            throw new YandexError('Вебмастер не вернул пользователя: проверьте права приложения.', 'no_user');
        }
        return $id;
    }

    /** @return array<int, array{host_id:string, ascii_host_url:string, unicode_host_url:string, verified:bool}> */
    public static function hosts(): array
    {
        $data = Api::get(self::base(false) . '/hosts', [], 600);
        return array_values((array) ($data['hosts'] ?? []));
    }

    public static function summary(): array
    {
        return Api::get(self::base() . '/summary', [], 3600);
    }

    /**
     * Проблемы сайта из диагностики Вебмастера.
     *
     * @return array<int, array{code:string, severity:string, state:string, updated:string}>
     */
    public static function diagnostics(): array
    {
        $data = Api::get(self::base() . '/diagnostics', [], 3600);
        $result = [];
        foreach ((array) ($data['problems'] ?? []) as $code => $problem) {
            $result[] = [
                'code' => (string) $code,
                'severity' => (string) ($problem['severity'] ?? ''),
                'state' => (string) ($problem['state'] ?? ''),
                'updated' => (string) ($problem['last_state_update'] ?? ''),
            ];
        }
        return $result;
    }

    /**
     * Популярные запросы: показы, клики, средние позиции. Вебмастер отдаёт до 3000 запросов.
     *
     * @param string $orderBy TOTAL_SHOWS | TOTAL_CLICKS
     * @param string $device ALL | DESKTOP | MOBILE_AND_TABLET | MOBILE | TABLET
     */
    public static function popularQueries(string $orderBy, string $dateFrom, string $dateTo, string $device, int $limit, int $offset): array
    {
        // пустые даты не передаём: тогда Вебмастер берёт последнюю неделю, за которую у него есть данные
        $data = Api::get(self::base() . '/search-queries/popular', array_filter([
            'order_by' => $orderBy,
            'query_indicator' => ['TOTAL_SHOWS', 'TOTAL_CLICKS', 'AVG_SHOW_POSITION', 'AVG_CLICK_POSITION'],
            'device_type_indicator' => $device,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'limit' => max(1, min(500, $limit)),
            'offset' => max(0, $offset),
        ], static fn($value): bool => $value !== '' && $value !== null), 6 * 3600);

        $queries = [];
        foreach ((array) ($data['queries'] ?? []) as $row) {
            $ind = (array) ($row['indicators'] ?? []);
            $shows = (float) ($ind['TOTAL_SHOWS'] ?? 0);
            $clicks = (float) ($ind['TOTAL_CLICKS'] ?? 0);
            $queries[] = [
                'query' => (string) ($row['query_text'] ?? ''),
                'shows' => (int) round($shows),
                'clicks' => (int) round($clicks),
                'ctr_percent' => $shows > 0 ? round($clicks / $shows * 100, 2) : 0,
                'avg_show_position' => isset($ind['AVG_SHOW_POSITION']) ? round((float) $ind['AVG_SHOW_POSITION'], 1) : null,
                'avg_click_position' => isset($ind['AVG_CLICK_POSITION']) ? round((float) $ind['AVG_CLICK_POSITION'], 1) : null,
            ];
        }
        // лишнего не отдаём, даже если Яндекс прислал больше
        $queries = array_slice($queries, 0, max(1, min(500, $limit)));
        return [
            'date_from' => (string) ($data['date_from'] ?? $dateFrom),
            'date_to' => (string) ($data['date_to'] ?? $dateTo),
            'total' => (int) ($data['count'] ?? count($queries)),
            'queries' => $queries,
        ];
    }

    /** Отправить страницу на переобход. @return array{task_id:string, quota_left:int} */
    public static function recrawl(string $url): array
    {
        $data = Api::post(self::base() . '/recrawl/queue', ['url' => $url]);
        return ['task_id' => (string) ($data['task_id'] ?? ''), 'quota_left' => (int) ($data['quota_remainder'] ?? 0)];
    }

    public static function recrawlQuota(): array
    {
        $data = Api::get(self::base() . '/recrawl/quota', [], 0);
        return ['daily' => (int) ($data['daily_quota'] ?? 0), 'left' => (int) ($data['quota_remainder'] ?? 0)];
    }

    /** Полный адрес страницы этого сайта в том виде, в каком его знает Вебмастер. */
    public static function pageUrl(string $path): string
    {
        // host_id вида https:example.ru:443
        $parts = explode(':', Connection::webmasterHost());
        $scheme = $parts[0] === 'http' ? 'http' : 'https';
        $host = $parts[1] ?? Config::host();
        $port = (int) ($parts[2] ?? 0);
        $portPart = $port && !in_array($port, [80, 443], true) ? ':' . $port : '';
        return $scheme . '://' . $host . $portPart . '/' . ltrim($path, '/');
    }

    private static function base(bool $withHost = true): string
    {
        // сначала — подключён ли Яндекс вообще: иначе агент получит невнятное «нет пользователя»
        Connection::token();
        $user = Connection::webmasterUser();
        if ($user === '') {
            throw new YandexError('Вебмастер не подключён: на странице «Яндекс» в админке нет пользователя Вебмастера. Переподключите Яндекс.', 'no_user');
        }
        $url = self::BASE . '/user/' . rawurlencode($user);
        if ($withHost) {
            $host = Connection::webmasterHost();
            if ($host === '') {
                throw new YandexError('В админке не выбран сайт Вебмастера. Владелец выбирает его на странице «Яндекс».', 'no_host');
            }
            // в примерах Яндекса двоеточия в host_id идут как есть: https:example.ru:443
            $url .= '/hosts/' . str_replace('%3A', ':', rawurlencode($host));
        }
        return $url;
    }
}

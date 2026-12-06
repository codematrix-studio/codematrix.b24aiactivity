<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Yandex;

use Bitrix\Main\Data\Cache;
use Bitrix\Main\Web\HttpClient;

/**
 * Запросы к API Яндекса с токеном сайта.
 *
 * Ответы на чтение кэшируются в кэше сайта: данные Вебмастера обновляются раз в
 * сутки-двое, Метрики — с задержкой, а у API есть суточные квоты. Агент, который
 * за минуту зовёт инструмент десять раз, не должен тратить квоту десять раз.
 */
final class Api
{
    private const CACHE_DIR = '/regiomedia.agentgate/yandex';

    /**
     * Подмена транспорта для проверок без сети: fn(string $method, string $url, ?string $body): array{0:int,1:string}.
     *
     * @var callable|null
     */
    public static $transport = null;

    /** Сколько обращений к Яндексу было в этом запросе: для журнала. */
    public static int $calls = 0;

    /**
     * @param int $ttl сколько секунд держать ответ в кэше; 0 — не кэшировать
     */
    public static function get(string $url, array $query = [], int $ttl = 3600): array
    {
        $full = $url . ($query ? '?' . self::query($query) : '');
        if ($ttl > 0) {
            $cache = Cache::createInstance();
            if ($cache->initCache($ttl, md5($full), self::CACHE_DIR)) {
                $vars = $cache->getVars();
                if (is_array($vars)) {
                    return $vars;
                }
            }
        }
        $data = self::request('GET', $full, null);
        if ($ttl > 0 && isset($cache) && $cache->startDataCache()) {
            $cache->endDataCache($data);
        }
        return $data;
    }

    public static function post(string $url, array $body): array
    {
        return self::request('POST', $url, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Сбросить кэш ответов: после подключения, смены сайта или счётчика. */
    public static function flush(): void
    {
        Cache::createInstance()->cleanDir(self::CACHE_DIR);
    }

    /**
     * Параметры запроса. Массив значений даёт повтор параметра: query_indicator=A&query_indicator=B.
     */
    public static function query(array $query): string
    {
        $parts = [];
        foreach ($query as $name => $value) {
            foreach ((array) $value as $item) {
                $parts[] = rawurlencode((string) $name) . '=' . rawurlencode((string) $item);
            }
        }
        return implode('&', $parts);
    }

    private static function request(string $method, string $url, ?string $body): array
    {
        $token = Connection::token();
        self::$calls++;
        if (self::$transport !== null) {
            [$status, $raw] = (self::$transport)($method, $url, $body);
        } else {
            $http = new HttpClient(['socketTimeout' => 20, 'streamTimeout' => 30, 'disableSslVerification' => false]);
            $http->setHeader('Authorization', 'OAuth ' . $token);
            $http->setHeader('Accept', 'application/json');
            if ($body !== null) {
                $http->setHeader('Content-Type', 'application/json; charset=utf-8');
            }
            $ok = $http->query($method, $url, $body);
            $status = $ok ? (int) $http->getStatus() : 0;
            $raw = $ok ? (string) $http->getResult() : '';
        }
        if ($status === 0) {
            throw new YandexError('Яндекс не ответил. Попробуйте ещё раз через минуту.', 'network');
        }
        $data = $raw !== '' ? json_decode($raw, true) : [];
        if (!is_array($data)) {
            throw new YandexError('Яндекс ответил не в том виде (код ' . $status . ').', 'bad_response');
        }
        if ($status >= 400) {
            throw self::error($status, $data);
        }
        return $data;
    }

    private static function error(int $status, array $data): YandexError
    {
        // Вебмастер: error_code / error_message; Метрика: errors[].error_type / message; общий: message
        $code = (string) ($data['error_code'] ?? ($data['errors'][0]['error_type'] ?? ''));
        $text = (string) ($data['error_message'] ?? ($data['errors'][0]['message'] ?? ($data['message'] ?? '')));
        $known = [
            'HOST_NOT_VERIFIED' => 'Права на сайт в Вебмастере не подтверждены у того аккаунта Яндекса, которым подключали шлюз.',
            'HOST_NOT_FOUND' => 'Этого сайта нет в Вебмастере у аккаунта, которым подключали шлюз.',
            'INVALID_USER_ID' => 'Аккаунт Яндекса сменился. Переподключите Яндекс в админке.',
            'QUOTA_EXCEEDED' => 'Суточная квота Яндекса исчерпана.',
            'URL_ALREADY_ADDED' => 'Эта страница уже стоит в очереди на переобход.',
            'INVALID_URL' => 'Яндекс не принял адрес страницы.',
            'access_denied' => 'У аккаунта Яндекса нет доступа к этому счётчику Метрики.',
            'quota_requests_by_uid' => 'Исчерпана квота запросов к Метрике. Попробуйте позже.',
        ];
        // на негодный токен Вебмастер и Метрика отвечают 403 со своим кодом, а не 401
        if ($status === 401 || in_array($code, ['INVALID_OAUTH_TOKEN', 'invalid_token', 'NO_OAUTH_TOKEN'], true)) {
            return new YandexError('Яндекс не принял токен: он отозван или устарел. Переподключите Яндекс в админке.', 'unauthorized');
        }
        $message = $known[$code] ?? ('Яндекс вернул ошибку ' . $status . ($code !== '' ? ' ' . $code : '') . ($text !== '' ? ': ' . mb_substr($text, 0, 300) : '') . '.');
        $error = new YandexError($message, $code !== '' ? $code : 'http_' . $status);
        return $error;
    }
}

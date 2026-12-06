<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\OAuth;

use Bitrix\Main\Application;
use Bitrix\Main\DB\SqlExpression;
use Bitrix\Main\Type\DateTime;
use Bitrix\Main\Web\HttpClient;
use Regiomedia\AgentGate\Access\Auth;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\Model\ClientTable;
use Regiomedia\AgentGate\Model\CounterTable;
use Regiomedia\AgentGate\Model\KeyTable;
use Regiomedia\AgentGate\Model\TokenTable;

/**
 * Вход через окно согласия (OAuth 2.1 для MCP). Сайт сам себе сервер авторизации:
 * человек входит администратором, выбирает права, программа получает временный
 * пропуск. Права и журнал живут в той же таблице ключей, что и обычные ключи.
 *
 * Программы — только открытые (без секрета), защита кода — PKCE S256.
 * Пропуск без секрета программы — норма для MCP: замок здесь держит PKCE, а не пароль.
 */
final class Provider
{
    public const SCOPE = 'site';

    private const CODE_TTL = 300;
    private const ACCESS_TTL = 3600;
    private const REFRESH_TTL = 30 * 86400;
    /** Сколько программ может зарегистрироваться с одного адреса за час. */
    private const REGISTER_LIMIT = 20;

    /** Запросов к token.php в час с одного адреса. */
    private const TOKEN_LIMIT = 300;

    /** Загрузок описаний программ по client_id в час: с одного адреса и всего по сайту. */
    private const FETCH_LIMIT_IP = 10;
    private const FETCH_LIMIT_ALL = 60;
    /** Как часто перечитывать документ программы. */
    private const DOCUMENT_TTL = 86400;

    // ---------- адреса и описания ----------

    /** Идентификатор сервера авторизации: адрес сайта без пути. */
    public static function issuer(): string
    {
        return Config::siteUrl();
    }

    /** Адрес шлюза как ресурса, для которого выдаются пропуска. */
    public static function resource(): string
    {
        return self::issuer() . Config::ENDPOINT;
    }

    public static function resourceMetadataUrl(): string
    {
        return self::issuer() . '/.well-known/oauth-protected-resource';
    }

    public static function resourceMetadata(): array
    {
        return [
            'resource' => self::resource(),
            'authorization_servers' => [self::issuer()],
            'scopes_supported' => [self::SCOPE],
            'bearer_methods_supported' => ['header'],
            'resource_name' => 'Агентский шлюз сайта ' . Config::host(),
        ];
    }

    public static function serverMetadata(): array
    {
        $services = self::issuer() . dirname(Config::ENDPOINT);
        return [
            'issuer' => self::issuer(),
            'authorization_endpoint' => self::issuer() . '/bitrix/admin/regiomedia_agentgate_consent.php',
            'token_endpoint' => $services . '/token.php',
            'registration_endpoint' => $services . '/register.php',
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'scopes_supported' => [self::SCOPE],
            'client_id_metadata_document_supported' => true,
            'authorization_response_iss_parameter_supported' => true,
        ];
    }

    // ---------- программы ----------

    /**
     * Регистрация программы по её собственному запросу (RFC 7591).
     *
     * @return array{0:int, 1:array} код ответа и тело
     */
    public static function register(array $body): array
    {
        if (!self::underLimit('r', Auth::ip(), self::REGISTER_LIMIT)) {
            return [429, ['error' => 'temporarily_unavailable', 'error_description' => 'Too many registrations from this address']];
        }
        $uris = array_values(array_filter((array) ($body['redirect_uris'] ?? []), 'is_string'));
        if (!$uris || count($uris) > 10) {
            return [400, ['error' => 'invalid_redirect_uri', 'error_description' => 'redirect_uris: from 1 to 10 URIs required']];
        }
        foreach ($uris as $uri) {
            if (!self::validRedirect($uri)) {
                return [400, ['error' => 'invalid_redirect_uri', 'error_description' => 'Not allowed: ' . mb_substr($uri, 0, 200)]];
            }
        }
        $name = trim((string) ($body['client_name'] ?? '')) ?: 'MCP client';
        $clientId = 'opcl_' . bin2hex(random_bytes(16));
        ClientTable::add([
            'CLIENT_ID' => $clientId,
            'KIND' => ClientTable::REGISTERED,
            'NAME' => mb_substr($name, 0, 120),
            'REDIRECT_URIS' => json_encode($uris, JSON_UNESCAPED_SLASHES),
        ]);
        return [201, [
            'client_id' => $clientId,
            'client_id_issued_at' => time(),
            'client_name' => mb_substr($name, 0, 120),
            'redirect_uris' => $uris,
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
        ]];
    }

    /**
     * Программа по её идентификатору: зарегистрированная либо описанная документом по адресу.
     *
     * @return array{ID:int, CLIENT_ID:string, NAME:string, URIS:string[], KIND:string}|null
     */
    /**
     * @param bool $allowFetch скачивать ли описание программы по её адресу. Только окно согласия,
     *                         где администратор уже вошёл; публичный token.php работает лишь с
     *                         программами, которые прошли окно согласия, и наружу не ходит
     */
    public static function client(string $clientId, bool $allowFetch = false): ?array
    {
        $clientId = trim($clientId);
        if ($clientId === '' || mb_strlen($clientId) > 255) {
            return null;
        }
        $row = ClientTable::getList(['filter' => ['=CLIENT_ID' => $clientId], 'limit' => 1])->fetch();
        $isDocument = strncmp($clientId, 'https://', 8) === 0;

        if ($isDocument) {
            $fresh = $row && $row['FETCHED_AT'] instanceof DateTime && time() - $row['FETCHED_AT']->getTimestamp() < self::DOCUMENT_TTL;
            // без права скачивать — только уже известная программа, пусть и с устаревшим описанием:
            // её адреса возврата проверены при согласии, а выданные коды и токены к ней привязаны
            if (!$fresh && $allowFetch) {
                // публичные адреса окна согласия не должны превращаться в генератор исходящих запросов
                if (!self::underLimit('f', Auth::ip(), self::FETCH_LIMIT_IP) || !self::underLimit('f', 'all', self::FETCH_LIMIT_ALL)) {
                    return null;
                }
                $document = self::fetchDocument($clientId);
                if ($document === null) {
                    return null; // документ недоступен или неверен: старым данным не доверяем
                }
                $fields = [
                    'KIND' => ClientTable::DOCUMENT,
                    'NAME' => mb_substr($document['name'], 0, 120),
                    'REDIRECT_URIS' => json_encode($document['uris'], JSON_UNESCAPED_SLASHES),
                    'FETCHED_AT' => new DateTime(),
                ];
                if ($row) {
                    ClientTable::update($row['ID'], $fields);
                } else {
                    ClientTable::add($fields + ['CLIENT_ID' => $clientId]);
                }
                $row = ClientTable::getList(['filter' => ['=CLIENT_ID' => $clientId], 'limit' => 1])->fetch();
            }
        }
        if (!$row) {
            return null;
        }
        return [
            'ID' => (int) $row['ID'],
            'CLIENT_ID' => (string) $row['CLIENT_ID'],
            'NAME' => (string) $row['NAME'],
            'URIS' => array_values(array_filter((array) json_decode((string) $row['REDIRECT_URIS'], true), 'is_string')),
            'KIND' => (string) $row['KIND'],
        ];
    }

    /** Разрешён ли программе этот адрес возврата. У локальных адресов порт может быть любым. */
    public static function redirectAllowed(array $client, string $uri): bool
    {
        if (in_array($uri, $client['URIS'], true)) {
            return true;
        }
        $given = parse_url($uri);
        if (!$given || !self::isLoopback((string) ($given['host'] ?? ''))) {
            return false;
        }
        foreach ($client['URIS'] as $allowed) {
            $known = parse_url($allowed);
            if ($known && self::isLoopback((string) ($known['host'] ?? ''))
                && ($known['scheme'] ?? '') === ($given['scheme'] ?? '')
                && ($known['host'] ?? '') === ($given['host'] ?? '')
                && ($known['path'] ?? '') === ($given['path'] ?? '')) {
                return true;
            }
        }
        return false;
    }

    /** Совпадает ли запрошенный ресурс с этим шлюзом. Программы присылают адрес шлюза либо адрес сайта. */
    public static function resourceMatches(string $resource): bool
    {
        if ($resource === '') {
            return true;
        }
        $normal = static fn(string $url): string => rtrim(mb_strtolower($url), '/');
        return in_array($normal($resource), [$normal(self::resource()), $normal(self::issuer())], true);
    }

    // ---------- код согласия и пропуска ----------

    /** Код согласия: одноразовый, на пять минут, привязан к программе, адресу возврата и проверочной строке. */
    public static function issueCode(array $client, int $keyId, string $redirectUri, string $challenge, string $resource): string
    {
        $code = 'opac_' . bin2hex(random_bytes(24));
        TokenTable::add([
            'KIND' => TokenTable::CODE,
            'HASH' => hash('sha256', $code),
            'KEY_ID' => $keyId,
            'CLIENT_REF' => $client['ID'],
            'EXPIRES_AT' => DateTime::createFromTimestamp(time() + self::CODE_TTL),
            'DATA' => json_encode(['redirect_uri' => $redirectUri, 'challenge' => $challenge, 'resource' => $resource], JSON_UNESCAPED_SLASHES),
        ]);
        return $code;
    }

    /**
     * Обмен кода на пропуск и продление пропуска.
     *
     * @return array{0:int, 1:array} код ответа и тело
     */
    public static function token(array $post): array
    {
        if (!self::underLimit('t', Auth::ip(), self::TOKEN_LIMIT)) {
            return [429, ['error' => 'temporarily_unavailable', 'error_description' => 'Too many token requests from this address']];
        }
        $fail = static fn(string $error, string $description): array => [400, ['error' => $error, 'error_description' => $description]];
        $grant = (string) ($post['grant_type'] ?? '');
        if (!in_array($grant, ['authorization_code', 'refresh_token'], true)) {
            return $fail('unsupported_grant_type', 'Supported: authorization_code, refresh_token');
        }
        // публичный адрес: описание программы здесь не скачивается — только известные программы
        $client = self::client((string) ($post['client_id'] ?? ''), false);
        if ($client === null) {
            return [401, ['error' => 'invalid_client', 'error_description' => 'Unknown client_id']];
        }
        if (!self::resourceMatches((string) ($post['resource'] ?? ''))) {
            return $fail('invalid_target', 'resource does not match this server');
        }

        if ($grant === 'authorization_code') {
            $row = self::find(TokenTable::CODE, (string) ($post['code'] ?? ''));
            if (!$row || (int) $row['CLIENT_REF'] !== $client['ID']) {
                return $fail('invalid_grant', 'Unknown or expired code');
            }
            if ($row['USED'] === 'Y') {
                // код предъявлен второй раз: кто-то его перехватил — отзываем всё, что по нему выдано
                self::revoke((int) $row['KEY_ID'], $client['ID']);
                return $fail('invalid_grant', 'Code already used');
            }
            TokenTable::update($row['ID'], ['USED' => 'Y']);
            $data = (array) json_decode((string) $row['DATA'], true);
            if ((string) ($post['redirect_uri'] ?? '') !== (string) ($data['redirect_uri'] ?? '')) {
                return $fail('invalid_grant', 'redirect_uri mismatch');
            }
            $verifier = (string) ($post['code_verifier'] ?? '');
            if (!preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier)
                || !hash_equals((string) ($data['challenge'] ?? ''), rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='))) {
                return $fail('invalid_grant', 'PKCE verification failed');
            }
            return self::issueTokens((int) $row['KEY_ID'], $client['ID']);
        }

        if ($grant === 'refresh_token') {
            $row = self::find(TokenTable::REFRESH, (string) ($post['refresh_token'] ?? ''));
            if (!$row || (int) $row['CLIENT_REF'] !== $client['ID']) {
                return $fail('invalid_grant', 'Unknown or expired refresh token');
            }
            // пропуск продления одноразовый: старый гасится, выдаётся новая пара
            TokenTable::delete($row['ID']);
            return self::issueTokens((int) $row['KEY_ID'], $client['ID']);
        }

        return $fail('unsupported_grant_type', 'Supported: authorization_code, refresh_token');
    }

    /** Номер подключения (строки таблицы ключей), которому выдан пропуск доступа; 0 — пропуск негоден. */
    public static function accessKeyId(string $token): int
    {
        $row = self::find(TokenTable::ACCESS, $token);
        return $row ? (int) $row['KEY_ID'] : 0;
    }

    /** Отзывает все пропуска подключения: при выключении ключа и при подозрении на перехват. */
    public static function revoke(int $keyId, ?int $clientRef = null): void
    {
        $filter = ['=KEY_ID' => $keyId] + ($clientRef !== null ? ['=CLIENT_REF' => $clientRef] : []);
        foreach (TokenTable::getList(['select' => ['ID'], 'filter' => $filter])->fetchAll() as $row) {
            TokenTable::delete($row['ID']);
        }
    }

    /** Убирает просроченные пропуска и программы, которые так и не подключились. */
    public static function cleanup(): void
    {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $connection->queryExecute('DELETE FROM ' . $helper->quote(TokenTable::getTableName()) . ' WHERE EXPIRES_AT < ' . $helper->convertToDbDateTime(new DateTime()));
        $week = DateTime::createFromTimestamp(time() - 7 * 86400);
        $used = array_filter(array_map('intval', array_column(KeyTable::getList(['select' => ['CLIENT_REF'], 'filter' => ['>CLIENT_REF' => 0]])->fetchAll(), 'CLIENT_REF')));
        $filter = ['<CREATED_AT' => $week] + ($used ? ['!@ID' => $used] : []);
        foreach (ClientTable::getList(['select' => ['ID'], 'filter' => $filter, 'limit' => 500])->fetchAll() as $row) {
            TokenTable::getCount(['=CLIENT_REF' => $row['ID']]) === 0 && ClientTable::delete($row['ID']);
        }
    }

    /** Допустим ли адрес возврата вообще: https, локальный http либо собственная схема приложения. */
    public static function validRedirect(string $uri): bool
    {
        if (mb_strlen($uri) > 500 || preg_match('/[\s<>"]/', $uri) || strpos($uri, '#') !== false) {
            return false;
        }
        $parts = parse_url($uri);
        $scheme = mb_strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme === 'https') {
            return !empty($parts['host']);
        }
        if ($scheme === 'http') {
            return self::isLoopback((string) ($parts['host'] ?? ''));
        }
        // собственные схемы настольных программ (cursor://, vscode://); опасные схемы закрыты
        return (bool) preg_match('/^[a-z][a-z0-9+.-]{1,40}$/', $scheme)
            && !in_array($scheme, ['javascript', 'data', 'vbscript', 'file', 'blob', 'about', 'ftp', 'ws', 'wss'], true);
    }

    // ---------- служебное ----------

    private static function issueTokens(int $keyId, int $clientRef): array
    {
        $key = KeyTable::getById($keyId)->fetch();
        $expired = $key && $key['EXPIRES_AT'] instanceof DateTime && $key['EXPIRES_AT']->getTimestamp() < time();
        if (!$key || $key['ACTIVE'] !== 'Y' || $expired) {
            return [400, ['error' => 'invalid_grant', 'error_description' => 'Access was revoked by the site owner']];
        }
        $access = 'opat_' . bin2hex(random_bytes(24));
        $refresh = 'oprt_' . bin2hex(random_bytes(24));
        foreach ([[TokenTable::ACCESS, $access, self::ACCESS_TTL], [TokenTable::REFRESH, $refresh, self::REFRESH_TTL]] as [$kind, $token, $ttl]) {
            TokenTable::add([
                'KIND' => $kind,
                'HASH' => hash('sha256', $token),
                'KEY_ID' => $keyId,
                'CLIENT_REF' => $clientRef,
                'EXPIRES_AT' => DateTime::createFromTimestamp(time() + $ttl),
            ]);
        }
        return [200, [
            'access_token' => $access,
            'token_type' => 'Bearer',
            'expires_in' => self::ACCESS_TTL,
            'refresh_token' => $refresh,
            'scope' => self::SCOPE,
        ]];
    }

    private static function find(string $kind, string $token): ?array
    {
        if ($token === '' || mb_strlen($token) > 200) {
            return null;
        }
        $row = TokenTable::getList(['filter' => ['=HASH' => hash('sha256', $token), '=KIND' => $kind], 'limit' => 1])->fetch();
        return $row && $row['EXPIRES_AT']->getTimestamp() >= time() ? $row : null;
    }

    /**
     * Документ программы по её адресу-идентификатору.
     *
     * @return array{name:string, uris:string[]}|null
     */
    private static function fetchDocument(string $url): ?array
    {
        $parts = parse_url($url);
        $host = (string) ($parts['host'] ?? '');
        if (($parts['scheme'] ?? '') !== 'https' || $host === '' || empty($parts['path']) || $parts['path'] === '/' || isset($parts['user']) || isset($parts['fragment'])) {
            return null;
        }
        // сайт не должен ходить по чужой указке во внутреннюю сеть: только публичные адреса, IPv4 и IPv6;
        // неудачную загрузку повторяем не чаще раза в 10 минут, чтобы адрес нельзя было дёргать вслепую
        if (!\Regiomedia\AgentGate\Net::publicHost($host)) {
            return null;
        }
        $cache = \Bitrix\Main\Data\Cache::createInstance();
        $failKey = 'fail_' . md5($url);
        if ($cache->initCache(600, $failKey, '/' . \Regiomedia\AgentGate\Config::MODULE_ID . '/oauth_fetch')) {
            return null;
        }
        $remember = static function () use ($failKey): void {
            $store = \Bitrix\Main\Data\Cache::createInstance();
            if ($store->startDataCache(600, $failKey, '/' . \Regiomedia\AgentGate\Config::MODULE_ID . '/oauth_fetch')) {
                $store->endDataCache(['failed' => true]);
            }
        };
        // клиент с защитой ядра: подключается только к проверенному публичному адресу, без переадресаций
        $http = \Regiomedia\AgentGate\Net::client(5);
        $http->setBodyLengthMax(65536);
        $http->setHeader('Accept', 'application/json');
        $body = $http->get($url);
        if ($body === false || $http->getStatus() !== 200 || !\Regiomedia\AgentGate\Net::peerIsPublic($http)) {
            $remember();
            return null;
        }
        $document = json_decode((string) $body, true);
        if (!is_array($document) || ($document['client_id'] ?? null) !== $url) {
            return null;
        }
        $uris = array_values(array_filter((array) ($document['redirect_uris'] ?? []), 'is_string'));
        $name = trim((string) ($document['client_name'] ?? ''));
        if ($name === '' || !$uris || count($uris) > 20) {
            return null;
        }
        foreach ($uris as $uri) {
            if (!self::validRedirect($uri)) {
                return null;
            }
        }
        return ['name' => $name, 'uris' => $uris];
    }

    private static function isLoopback(string $host): bool
    {
        return in_array(mb_strtolower($host), ['localhost', '127.0.0.1', '[::1]', '::1'], true);
    }

    /** Счётчик на адрес и час: true, пока не превышен предел. */
    private static function underLimit(string $prefix, string $ip, int $limit): bool
    {
        $bucket = $prefix . substr(md5($ip), 0, 10) . date('ymdH');
        $connection = Application::getConnection();
        $queries = $connection->getSqlHelper()->prepareMerge(
            CounterTable::getTableName(),
            ['KEY_ID', 'BUCKET'],
            ['KEY_ID' => 0, 'BUCKET' => $bucket, 'HITS' => 1],
            ['HITS' => new SqlExpression('?# + 1', 'HITS')]
        );
        foreach ($queries as $query) {
            $connection->queryExecute($query);
        }
        $row = CounterTable::getList(['select' => ['HITS'], 'filter' => ['=KEY_ID' => 0, '=BUCKET' => $bucket], 'limit' => 1])->fetch();
        return !$row || (int) $row['HITS'] <= $limit;
    }
}

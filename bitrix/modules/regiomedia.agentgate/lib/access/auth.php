<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Access;

use Bitrix\Main\Context;
use Bitrix\Main\Type\DateTime;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\Model\KeyTable;
use Regiomedia\AgentGate\OAuth\Provider;

/**
 * Выдача ключей и вход по ключу.
 */
final class Auth
{
    public const MISSING = 'missing'; // ключа в запросе нет
    public const UNKNOWN = 'unknown'; // такого ключа нет
    public const OFF = 'off';         // ключ выключен
    public const EXPIRED = 'expired'; // срок действия истёк
    public const IP = 'ip';           // ключ пришёл не с разрешённого адреса
    public const URL = 'url';         // ключ передан в адресе, а этому ключу так нельзя

    private const PREFIX = 'opag_';

    /** Сколько адресов запоминать за ключом. */
    private const KNOWN_IPS = 20;

    /** Почему вход не удался (после resolve() === null). */
    public static string $reason = self::MISSING;

    /** Ключ, которым пытались войти, если он нашёлся: для журнала и уведомлений. */
    public static ?array $attempted = null;

    /** В запросе был пропуск OAuth, а не ключ: в отказе нужно сказать, что пропуск негоден. */
    public static bool $tokenPresented = false;

    /** Адреса, с которых ключ использовался раньше, если нынешний — новый. */
    public static ?array $newIpAfter = null;

    /**
     * Создаёт ключ. Сам ключ возвращается один раз и больше нигде не хранится.
     *
     * @return array{id:int, token:string}
     */
    public static function issue(string $name, array $rules = [], ?DateTime $expires = null): array
    {
        $token = self::PREFIX . bin2hex(random_bytes(24));
        $result = KeyTable::add([
            'NAME' => mb_substr(trim($name), 0, 100),
            'KEY_HASH' => self::hash($token),
            'KEY_PREFIX' => substr($token, 0, 11),
            'RULES' => json_encode(Key::normalize($rules), JSON_UNESCAPED_UNICODE),
            'ACTIVE' => 'Y',
            'EXPIRES_AT' => $expires,
        ]);
        return ['id' => (int) $result->getId(), 'token' => $token];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Ключ из заголовка запроса; null — вход не удался, причина в Auth::$reason. */
    public static function resolve(): ?Key
    {
        self::$attempted = null;
        self::$newIpAfter = null;
        self::$tokenPresented = false;
        $token = self::tokenFromRequest();
        $fromUrl = false;
        if ($token === '') {
            // запасной путь для программ, которые умеют только адрес сервера
            $token = trim((string) Context::getCurrent()->getRequest()->getQuery('key'));
            $fromUrl = $token !== '';
        }
        if ($token === '') {
            self::$reason = self::MISSING;
            return null;
        }
        $row = null;
        if (strncmp($token, self::PREFIX, strlen(self::PREFIX)) === 0) {
            $row = KeyTable::getList(['filter' => ['=KEY_HASH' => self::hash($token)], 'limit' => 1])->fetch();
        } elseif (strncmp($token, 'opat_', 5) === 0 && !$fromUrl && Config::oauthEnabled()) {
            // временный пропуск, выданный через окно согласия: права берутся из его подключения
            $keyId = Provider::accessKeyId($token);
            $row = $keyId > 0 ? KeyTable::getById($keyId)->fetch() : null;
            self::$tokenPresented = true;
        }
        if (!$row) {
            self::$reason = self::UNKNOWN;
            return null;
        }
        self::$attempted = ['ID' => (int) $row['ID'], 'NAME' => (string) $row['NAME']];
        if ($row['ACTIVE'] !== 'Y') {
            self::$reason = self::OFF;
            return null;
        }
        if ($row['EXPIRES_AT'] instanceof DateTime && $row['EXPIRES_AT']->getTimestamp() < time()) {
            self::$reason = self::EXPIRED;
            return null;
        }
        $key = new Key((int) $row['ID'], (string) $row['NAME'], (array) json_decode((string) $row['RULES'], true));
        if ($fromUrl && !$key->urlKey()) {
            self::$reason = self::URL;
            return null;
        }
        $ip = self::ip();
        if ($key->ips() && !in_array($ip, $key->ips(), true)) {
            self::$reason = self::IP;
            return null;
        }

        $update = [];
        $known = array_values(array_filter((array) json_decode((string) $row['KNOWN_IPS'], true), 'is_string'));
        if ($ip !== '' && !in_array($ip, $known, true)) {
            if ($known) {
                self::$newIpAfter = $known;
            }
            $known[] = $ip;
            $update['KNOWN_IPS'] = json_encode(array_slice($known, -self::KNOWN_IPS));
        }
        // отметка об использовании — не чаще раза в минуту, чтобы не писать в базу на каждом запросе
        $last = $row['LAST_USED_AT'] instanceof DateTime ? $row['LAST_USED_AT']->getTimestamp() : 0;
        if (time() - $last > 60 || $row['LAST_IP'] !== $ip) {
            $update += ['LAST_USED_AT' => new DateTime(), 'LAST_IP' => $ip];
        }
        if ($update) {
            KeyTable::update($key->id, $update);
        }
        return $key;
    }

    public static function ip(): string
    {
        return (string) Context::getCurrent()->getServer()->get('REMOTE_ADDR');
    }

    /**
     * Ключ из заголовка Authorization: Bearer. Веб-сервер отдаёт этот заголовок
     * по-разному, поэтому смотрим несколько мест; запасной заголовок — X-Agent-Key.
     */
    private static function tokenFromRequest(): string
    {
        $candidates = [];
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION', 'REMOTE_USER', 'REDIRECT_REMOTE_USER'] as $name) {
            $candidates[] = (string) ($_SERVER[$name] ?? '');
        }
        if (function_exists('apache_request_headers')) {
            foreach ((array) apache_request_headers() as $name => $value) {
                if (strcasecmp((string) $name, 'Authorization') === 0) {
                    $candidates[] = (string) $value;
                }
            }
        }
        foreach ($candidates as $value) {
            if (preg_match('/^Bearer\s+(\S+)$/i', trim($value), $m)) {
                return $m[1];
            }
        }
        return trim((string) ($_SERVER['HTTP_X_AGENT_KEY'] ?? ''));
    }
}

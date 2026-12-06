<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate;

use Bitrix\Main\Config\Option;
use Bitrix\Main\ModuleManager;

/**
 * Настройки модуля со значениями по умолчанию.
 */
final class Config
{
    public const MODULE_ID = 'regiomedia.agentgate';

    /** Имя сервера в ответах протокола. */
    public const SERVER_NAME = 'regiomedia-agentgate';

    /** Адрес MCP на сайте. */
    public const ENDPOINT = '/bitrix/services/regiomedia.agentgate/mcp.php';

    /** Ревизия MCP без сессий: версия и возможности клиента приходят в каждом запросе. */
    public const MODERN_VERSION = '2026-07-28';

    /** Ревизии с рукопожатием initialize, от новой к старой. */
    public const LEGACY_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

    /** Сколько минут действует результат проверки перед записью. */
    public const CHECK_MINUTES = 15;

    public static function get(string $name, string $default = ''): string
    {
        return (string) Option::get(self::MODULE_ID, $name, $default);
    }

    /** Общий выключатель: при «N» не работает ни один ключ. По окончании пробного периода шлюз тоже не работает. */
    public static function enabled(): bool
    {
        return self::get('enabled', 'Y') === 'Y' && !self::trialExpired();
    }

    /** Модуль с Маркетплейса в пробном режиме: признак ставит сам Маркетплейс при скачивании пробной версии. */
    public static function trial(): bool
    {
        return in_array(self::shareware(), [\Bitrix\Main\Loader::MODULE_DEMO, \Bitrix\Main\Loader::MODULE_DEMO_EXPIRED], true);
    }

    /** Пробный период закончился, модуль не куплен. */
    public static function trialExpired(): bool
    {
        return self::shareware() === \Bitrix\Main\Loader::MODULE_DEMO_EXPIRED;
    }

    private static function shareware(): int
    {
        static $state = null;
        return $state ??= (int) \Bitrix\Main\Loader::includeSharewareModule(self::MODULE_ID);
    }

    /**
     * Принимать ли запросы без HTTPS. В настройках не показывается: включают
     * только на локальной копии сайта без сертификата.
     */
    public static function allowHttp(): bool
    {
        return self::get('allow_http', 'N') === 'Y';
    }

    /** Принимать ли подключения через окно согласия (OAuth). */
    public static function oauthEnabled(): bool
    {
        return self::get('oauth_enabled', 'Y') === 'Y';
    }

    /** Правила сайта и стиль текстов: агент получает их вместе со списком инструментов. */
    public static function siteRules(): string
    {
        return trim(self::get('site_rules'));
    }

    /** Поля поиска по адресу: подставлять ли их и давать ли агентам. Выключают, если на сайте это решено иначе. */
    public static function urlSeoEnabled(): bool
    {
        return self::get('urlseo_enabled', 'Y') === 'Y';
    }

    /** Переадресации 301 модуля. Выключены — не работают и смена адресов разделов агентом. */
    public static function redirectsEnabled(): bool
    {
        return self::get('redirects_enabled', 'Y') === 'Y';
    }

    // ---------- профили прав ----------

    /**
     * Профили прав: общий набор прав для нескольких ключей. Хранятся в настройках модуля.
     *
     * @return array<int, array{name:string, rules:array}>
     */
    private static ?array $profiles = null;

    public static function profiles(): array
    {
        if (self::$profiles === null) {
            $data = json_decode(self::get('profiles', '{}'), true);
            self::$profiles = [];
            foreach (is_array($data) ? $data : [] as $id => $profile) {
                if ((int) $id > 0 && is_array($profile) && isset($profile['name'], $profile['rules'])) {
                    self::$profiles[(int) $id] = ['name' => (string) $profile['name'], 'rules' => (array) $profile['rules']];
                }
            }
        }
        return self::$profiles;
    }

    public static function saveProfiles(array $profiles): void
    {
        Option::set(self::MODULE_ID, 'profiles', (string) json_encode($profiles, JSON_UNESCAPED_UNICODE));
        self::$profiles = null;
    }

    // ---------- защита входа ----------

    /** После скольких неудачных попыток входа за десять минут адрес блокируется. */
    public static function failLimit(): int
    {
        return max(3, min(1000, (int) self::get('fail_limit', '10')));
    }

    /** На сколько минут блокируется адрес. */
    public static function failLockMinutes(): int
    {
        return max(1, min(1440, (int) self::get('fail_lock_minutes', '15')));
    }

    // ---------- уведомления владельцу ----------

    public static function alertsEnabled(): bool
    {
        return self::get('alerts_enabled', 'Y') === 'Y';
    }

    /** Сообщать, когда ключ впервые пришёл с нового адреса. */
    public static function alertNewIp(): bool
    {
        return self::get('alert_new_ip', 'Y') === 'Y';
    }

    public static function dailySummary(): bool
    {
        return self::get('daily_summary', 'Y') === 'Y';
    }

    /** Куда писать владельцу; по умолчанию — почта сайта. */
    public static function notifyEmail(): string
    {
        return trim(self::get('notify_email')) ?: trim((string) Option::get('main', 'email_from'));
    }

    /** Адрес сайта с протоколом, без слэша на конце. Работает и там, где запроса нет (агенты по расписанию). */
    public static function siteUrl(): string
    {
        $host = self::host();
        return $host !== '' ? 'https://' . $host : '';
    }

    /**
     * Активные сайты установки: LID => название, адрес, сайт по умолчанию.
     *
     * @return array<string, array{NAME:string, SERVER_NAME:string, DEF:bool}>
     */
    public static function sites(): array
    {
        static $sites = null;
        if ($sites === null) {
            $sites = [];
            $rows = \Bitrix\Main\SiteTable::getList([
                'select' => ['LID', 'NAME', 'SERVER_NAME', 'DEF'],
                'filter' => ['=ACTIVE' => 'Y'],
                'order' => ['DEF' => 'DESC', 'SORT' => 'ASC'],
                'cache' => ['ttl' => 3600],
            ]);
            while ($row = $rows->fetch()) {
                $sites[(string) $row['LID']] = ['NAME' => (string) $row['NAME'], 'SERVER_NAME' => (string) $row['SERVER_NAME'], 'DEF' => $row['DEF'] === 'Y'];
            }
        }
        return $sites;
    }

    /**
     * Сайт, на котором работает шлюз. В многосайтовой установке выбирается в настройках;
     * по умолчанию — сайт, отмеченный в Битриксе как сайт по умолчанию.
     */
    public static function siteId(): string
    {
        $sites = self::sites();
        $chosen = self::get('site_id');
        if ($chosen !== '' && isset($sites[$chosen])) {
            return $chosen;
        }
        return (string) (array_key_first($sites) ?? 's1');
    }

    /** Текущий запрос пришёл на сайт шлюза. На другом сайте той же установки шлюза нет. */
    public static function isOwnSite(): bool
    {
        return !defined('SITE_ID') || (string) SITE_ID === self::siteId() || count(self::sites()) < 2;
    }

    /**
     * Публичное имя сайта шлюза без схемы и служебного порта: его агенты видят в адресах и описаниях.
     * Порядок: явная настройка модуля, адрес сайта в настройках Битрикса, адрес из запроса, адрес главного модуля.
     */
    public static function host(): string
    {
        $host = self::trustedHost();
        // имя из запроса — только если в настройках не задано ни одно: его присылает клиент
        return $host !== '' ? $host : self::requestHost();
    }

    /**
     * Адрес сайта только из настроек: модуля, сайта, главного модуля. Для запросов, которые
     * шлюз сам отправляет на свой сайт, — заголовку Host запроса здесь не доверяем.
     */
    public static function trustedHost(): string
    {
        foreach ([self::get('public_host'), (string) (self::sites()[self::siteId()]['SERVER_NAME'] ?? ''), (string) Option::get('main', 'server_name')] as $value) {
            $host = self::cleanHost((string) $value);
            if ($host !== '') {
                return $host;
            }
        }
        return '';
    }

    /** Публичный адрес сайта из настроек для запросов шлюза к своему сайту; пусто — не задан. */
    public static function trustedUrl(): string
    {
        $host = self::trustedHost();
        return $host !== '' ? 'https://' . $host : '';
    }

    /** Имя сайта из текущего запроса, как его передал веб-сервер (за прокси может отличаться от публичного). */
    public static function requestHost(): string
    {
        return empty($_SERVER['HTTP_HOST']) ? '' : self::cleanHost((string) \Bitrix\Main\Context::getCurrent()->getServer()->getHttpHost());
    }

    /** Адрес без схемы, пути и служебных портов 80 и 443, в нижнем регистре. */
    public static function cleanHost(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = (string) preg_replace('~^[a-z]+://~', '', $value);
        $value = (string) preg_replace('~[/?#].*$~', '', $value);
        return (string) preg_replace('/:(80|443)$/', '', $value);
    }

    /** Сколько дней хранить журнал запросов. */
    public static function logDays(): int
    {
        return max(1, min(3650, (int) self::get('log_days', '90')));
    }

    /** Сколько дней хранить копии страниц для отката. */
    public static function backupDays(): int
    {
        return max(1, min(3650, (int) self::get('backup_days', '180')));
    }

    public static function version(): string
    {
        return (string) (ModuleManager::getVersion(self::MODULE_ID) ?: '0.0.0');
    }

    public static function salt(): string
    {
        $salt = self::get('salt');
        if ($salt === '') {
            $salt = bin2hex(random_bytes(32));
            Option::set(self::MODULE_ID, 'salt', $salt);
        }
        return $salt;
    }
}

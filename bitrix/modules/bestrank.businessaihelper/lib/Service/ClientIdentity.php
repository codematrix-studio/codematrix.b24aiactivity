<?php

namespace Bestrank\BusinessAiHelper\Service;

use Bestrank\BusinessAiHelper\Helpers\Options;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\SiteTable;

/**
 * Идентификация клиента для облачных сервисов BestRank.
 *
 * Один и тот же облачный конвертер обслуживает коробочный модуль и облачное приложение,
 * поэтому каждый запрос помечается типом клиента и идентификатором портала —
 * по ним на стороне облака ведётся тарификация.
 *
 * Контракт (одинаковый для коробки и облачного приложения):
 *   X-Bestrank-Client-Type     box | cloud
 *   X-Bestrank-Portal-Id       стабильный идентификатор портала
 *   X-Bestrank-Portal-Domain   домен портала (для поддержки и отчётов)
 *   X-Bestrank-Module-Version  версия модуля/приложения
 *   X-Bestrank-Request-Id      идентификатор задания, одинаковый для всех повторных
 *                              попыток одного и того же задания (ключ идемпотентности)
 */
class ClientIdentity
{
    public const CLIENT_TYPE = 'box';

    public const HEADER_CLIENT_TYPE = 'X-Bestrank-Client-Type';
    public const HEADER_PORTAL_ID = 'X-Bestrank-Portal-Id';
    public const HEADER_PORTAL_DOMAIN = 'X-Bestrank-Portal-Domain';
    public const HEADER_MODULE_VERSION = 'X-Bestrank-Module-Version';
    public const HEADER_REQUEST_ID = 'X-Bestrank-Request-Id';

    /**
     * Значение LICENSE_KEY на демо-порталах и в незарегистрированных копиях —
     * идентификатором служить не может, одинаково у всех.
     */
    private const DEMO_LICENSE_KEY = 'DEMO';

    private static ?string $portalId = null;
    private static ?string $portalDomain = null;
    private static ?string $moduleVersion = null;

    /**
     * Заголовки идентификации для запроса в облако.
     *
     * @param string|null $requestId ключ идемпотентности задания, см. buildRequestId()
     * @return array<string, string>
     */
    public static function getHeaders(?string $requestId = null): array
    {
        $headers = [
            self::HEADER_CLIENT_TYPE => self::CLIENT_TYPE,
            self::HEADER_PORTAL_ID => self::getPortalId(),
            self::HEADER_PORTAL_DOMAIN => self::getPortalDomain(),
            self::HEADER_MODULE_VERSION => self::getModuleVersion(),
        ];

        if ($requestId !== null && $requestId !== '') {
            $headers[self::HEADER_REQUEST_ID] = $requestId;
        }

        return $headers;
    }

    /**
     * Идентификатор портала: хеш лицензионного ключа.
     * Ключ наружу не передаётся, а сам идентификатор переживает смену домена.
     * Если ключа нет (демо-копия), идентификатор строится по домену.
     */
    public static function getPortalId(): string
    {
        if (self::$portalId !== null) {
            return self::$portalId;
        }

        $licenseKey = self::getLicenseKey();
        $base = $licenseKey !== ''
            ? 'license:' . $licenseKey
            : 'domain:' . self::getPortalDomain();

        return self::$portalId = hash('sha256', $base);
    }

    /**
     * Домен портала. $_SERVER['HTTP_HOST'] не используется: код исполняется в агентах,
     * в том числе запущенных из cron, где переменных запроса нет.
     */
    public static function getPortalDomain(): string
    {
        if (self::$portalDomain !== null) {
            return self::$portalDomain;
        }

        $domain = trim((string)Option::get('main', 'server_name', ''));

        if ($domain === '') {
            try {
                $site = SiteTable::getList([
                    'select' => ['SERVER_NAME'],
                    'filter' => ['=DEF' => 'Y', '=ACTIVE' => 'Y'],
                    'limit' => 1,
                ])->fetch();
                $domain = trim((string)($site['SERVER_NAME'] ?? ''));
            } catch (\Throwable $e) {
                $domain = '';
            }
        }

        if ($domain === '' && !empty($_SERVER['HTTP_HOST'])) {
            $domain = trim((string)$_SERVER['HTTP_HOST']);
        }

        return self::$portalDomain = $domain;
    }

    public static function getModuleVersion(): string
    {
        if (self::$moduleVersion !== null) {
            return self::$moduleVersion;
        }

        $version = ModuleManager::getVersion(Options::getModuleId());

        if (!is_string($version) || $version === '') {
            $version = self::getVersionFromFile();
        }

        return self::$moduleVersion = $version;
    }

    /**
     * Ключ идемпотентности задания: одинаков для всех повторных попыток одного задания
     * и различен для разных порталов. Нужен, чтобы ретраи не тарифицировались повторно.
     */
    public static function buildRequestId(string ...$parts): string
    {
        return hash('sha1', implode('|', array_merge([self::getPortalId()], $parts)));
    }

    public static function resetCache(): void
    {
        self::$portalId = null;
        self::$portalDomain = null;
        self::$moduleVersion = null;
    }

    /**
     * Константа LICENSE_KEY объявлена в ядре как deprecated (bitrix/modules/main/start.php),
     * поэтому ключ берётся из Main\License.
     */
    protected static function getLicenseKey(): string
    {
        $application = Application::getInstance();

        if (method_exists($application, 'getLicense')) {
            $license = $application->getLicense();

            return $license->isDemoKey() ? '' : trim($license->getKey());
        }

        return self::getLicenseKeyFromFile();
    }

    /**
     * Запасной путь для ядер, где Main\License ещё нет: файл лицензии читается так же,
     * как это делает License::getKey(), без обращения к устаревшей константе.
     */
    protected static function getLicenseKeyFromFile(): string
    {
        $licenseFile = Application::getDocumentRoot() . '/bitrix/license_key.php';

        $LICENSE_KEY = '';
        if (file_exists($licenseFile)) {
            include $licenseFile;
        }

        $LICENSE_KEY = trim((string)$LICENSE_KEY);

        return strtoupper($LICENSE_KEY) === self::DEMO_LICENSE_KEY ? '' : $LICENSE_KEY;
    }

    protected static function getVersionFromFile(): string
    {
        $versionFile = Options::getModuleDir(true) . 'install/version.php';
        if (!file_exists($versionFile)) {
            return '';
        }

        $arModuleVersion = [];
        include $versionFile;

        return (string)($arModuleVersion['VERSION'] ?? '');
    }
}

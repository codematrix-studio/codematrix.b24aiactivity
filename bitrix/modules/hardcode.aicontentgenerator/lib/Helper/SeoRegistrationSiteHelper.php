<?php

namespace Hardcode\AiContentGenerator\Helper;

use Bitrix\Main\Application;

class SeoRegistrationSiteHelper
{
    /**
     * @return array{
     *   shop_name: string,
     *   shop_url: string,
     *   shop_host: string,
     *   additional_domains: list<string>
     * }
     */
    public static function collectSiteContext(): array
    {
        $sites = self::collectActiveSites();
        $primary = self::pickPrimarySite($sites);
        $primaryHost = self::normalizeHost((string)($primary['host'] ?? ''));

        if ($primaryHost === '') {
            throw new \RuntimeException(
                'Не удалось определить домен сайта из настроек Bitrix. Укажите домен в настройках сайта.'
            );
        }

        $additional = [];
        foreach ($sites as $site) {
            $host = self::normalizeHost((string)($site['host'] ?? ''));
            if ($host === '' || $host === $primaryHost || in_array($host, $additional, true)) {
                continue;
            }
            $additional[] = $host;
            if (count($additional) >= 10) {
                break;
            }
        }

        return [
            'shop_name' => trim((string)($primary['name'] ?? '')) ?: $primaryHost,
            'shop_url' => self::buildShopUrl($primaryHost),
            'shop_host' => $primaryHost,
            'additional_domains' => self::filterAdditionalDomains($additional, $primaryHost),
        ];
    }

    /**
     * @param list<string> $domains
     * @return list<string>
     */
    public static function filterAdditionalDomains(array $domains, string $primaryHost): array
    {
        $primaryHost = self::normalizeHost($primaryHost);
        if ($primaryHost === '') {
            return [];
        }

        $filtered = [];
        foreach ($domains as $domain) {
            $host = self::normalizeHost((string)$domain);
            if ($host === '' || $host === $primaryHost || in_array($host, $filtered, true)) {
                continue;
            }
            if (!self::isSubdomainOf($host, $primaryHost)) {
                continue;
            }
            $filtered[] = $host;
            if (count($filtered) >= 10) {
                break;
            }
        }

        return $filtered;
    }

    public static function buildShopUrl(string $host): string
    {
        $host = self::normalizeHost($host);
        if ($host === '') {
            throw new \RuntimeException('Не удалось определить домен магазина');
        }

        return 'https://' . $host;
    }

    public static function assertShopUrlForRegistration(string $shopUrl): string
    {
        $shopUrl = trim($shopUrl);
        if ($shopUrl === '') {
            throw new \RuntimeException('URL магазина не задан');
        }

        $host = self::normalizeHost($shopUrl);
        if ($host === '') {
            throw new \RuntimeException('URL магазина должен содержать доменное имя');
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            throw new \RuntimeException('URL магазина не может быть IP-адресом. Укажите домен в настройках сайта Bitrix.');
        }

        $blockedHosts = ['localhost', '127.0.0.1', '0.0.0.0'];
        if (in_array($host, $blockedHosts, true) || str_ends_with($host, '.local')) {
            throw new \RuntimeException('URL магазина должен быть публичным доменом (не localhost и не .local).');
        }

        return self::buildShopUrl($host);
    }

    public static function getBitrixLicenseKeyRaw(): string
    {
        if (defined('LICENSE_KEY') && LICENSE_KEY !== '') {
            return (string)LICENSE_KEY;
        }

        if (!empty($_SERVER['LICENSE_KEY'])) {
            return (string)$_SERVER['LICENSE_KEY'];
        }

        if (Application::getInstance()->getLicense()) {
            $license = Application::getInstance()->getLicense();
            if (method_exists($license, 'getKey')) {
                $key = trim((string)$license->getKey());
                if ($key !== '') {
                    return $key;
                }
            }
        }

        return '';
    }

    public static function getBxSecurityTokenHash(): string
    {
        if (!defined('BX_SECURITY_TOKEN') || BX_SECURITY_TOKEN === '') {
            throw new \RuntimeException('BX_SECURITY_TOKEN недоступен');
        }

        return hash('sha256', (string)BX_SECURITY_TOKEN);
    }

    public static function getLicenseKeyMasked(): string
    {
        $raw = self::getBitrixLicenseKeyRaw();
        if ($raw === '') {
            throw new \RuntimeException('Не удалось определить лицензионный ключ Bitrix');
        }

        return self::maskLicensePrefix($raw);
    }

    public static function buildSiteAdminUrl(): string
    {
        $lang = defined('LANGUAGE_ID') && LANGUAGE_ID !== '' ? LANGUAGE_ID : 'ru';

        return '/bitrix/admin/site_admin.php?lang=' . rawurlencode($lang);
    }

    public static function getCurrentShopDomain(): string
    {
        try {
            return self::collectSiteContext()['shop_host'];
        } catch (\Throwable) {
            $host = self::normalizeHost((string)($_SERVER['HTTP_HOST'] ?? ''));
            if ($host === '' && defined('SITE_SERVER_NAME')) {
                $host = self::normalizeHost((string)SITE_SERVER_NAME);
            }

            return $host;
        }
    }

    public static function getBitrixLicenseKeyHash(): string
    {
        $raw = self::getBitrixLicenseKeyRaw();
        if ($raw === '') {
            throw new \RuntimeException('Не удалось определить лицензионный ключ Bitrix');
        }

        return hash('sha256', $raw);
    }

    /**
     * @return array<string, mixed>
     */
    public static function buildCmsMetadata(): array
    {
        $metadata = [
            'cms' => '1c-bitrix',
            'module_id' => 'hardcode.aicontentgenerator',
        ];

        if (defined('SM_VERSION')) {
            $metadata['bitrix_version'] = SM_VERSION;
        }

        if (defined('MODULE_VERSION')) {
            $metadata['module_version'] = MODULE_VERSION;
        } else {
            $versionFile = dirname(__DIR__, 2) . '/install/version.php';
            if (is_file($versionFile)) {
                $arModuleVersion = [];
                include $versionFile;
                $metadata['module_version'] = (string)($arModuleVersion['VERSION'] ?? '');
            }
        }

        if (defined('LICENSE_KEY')) {
            $metadata['bitrix_license_key_prefix'] = self::maskLicensePrefix((string)LICENSE_KEY);
        }

        return $metadata;
    }

    /**
     * @param array<string, mixed> $metadata
     * @return array<string, mixed>
     */
    public static function withBitrixLicenseKeyInCmsMetadata(array $metadata): array
    {
        $licenseKey = self::getBitrixLicenseKeyRaw();
        if ($licenseKey === '') {
            throw new \RuntimeException(
                'Не удалось определить лицензионный ключ Bitrix. Проверьте LICENSE_KEY в настройках сайта.'
            );
        }

        $metadata['bitrix_license_key'] = $licenseKey;

        return $metadata;
    }

    private static function maskLicensePrefix(string $key): string
    {
        $key = trim($key);
        if (strlen($key) <= 8) {
            return $key;
        }

        return substr($key, 0, 4) . '…' . substr($key, -4);
    }

    /**
     * @return list<array{name: string, host: string, is_default: bool}>
     */
    private static function collectActiveSites(): array
    {
        $sites = [];

        if (!class_exists(\CSite::class)) {
            return $sites;
        }

        $rs = \CSite::GetList('sort', 'asc', ['ACTIVE' => 'Y']);
        while ($site = $rs->Fetch()) {
            foreach (self::extractSiteHosts($site) as $host) {
                $sites[] = [
                    'name' => trim((string)($site['NAME'] ?? '')),
                    'host' => $host,
                    'is_default' => ($site['DEF'] ?? 'N') === 'Y',
                ];
            }
        }

        return $sites;
    }

    /**
     * @param list<array{name: string, host: string, is_default: bool}> $sites
     * @return array{name: string, host: string, is_default: bool}
     */
    private static function pickPrimarySite(array $sites): array
    {
        foreach ($sites as $site) {
            if (!empty($site['is_default']) && ($site['host'] ?? '') !== '') {
                return $site;
            }
        }

        foreach ($sites as $site) {
            if (($site['host'] ?? '') !== '') {
                return $site;
            }
        }

        return ['name' => '', 'host' => '', 'is_default' => false];
    }

    /**
     * @param array<string, mixed> $site
     * @return list<string>
     */
    private static function extractSiteHosts(array $site): array
    {
        $hosts = [];

        $serverName = self::normalizeHost((string)($site['SERVER_NAME'] ?? ''));
        if ($serverName !== '') {
            $hosts[] = $serverName;
        }

        $domainsRaw = (string)($site['DOMAINS'] ?? '');
        if ($domainsRaw !== '') {
            foreach (preg_split('/[\r\n,;]+/', $domainsRaw) ?: [] as $domain) {
                $host = self::normalizeHost($domain);
                if ($host !== '' && !in_array($host, $hosts, true)) {
                    $hosts[] = $host;
                }
            }
        }

        if ($hosts === [] && !empty($site['DIR'])) {
            $docRoot = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');
            if ($docRoot !== '' && defined('SITE_SERVER_NAME') && SITE_SERVER_NAME !== '') {
                $hosts[] = self::normalizeHost((string)SITE_SERVER_NAME);
            }
        }

        return $hosts;
    }

    public static function normalizeHost(string $value): string
    {
        $value = trim(strtolower($value));
        if ($value === '') {
            return '';
        }

        if (str_contains($value, '://')) {
            $parsed = parse_url($value, PHP_URL_HOST);
            $value = is_string($parsed) ? $parsed : $value;
        }

        $value = preg_replace('#/.*$#', '', $value) ?? $value;
        $value = preg_replace('#:\d+$#', '', $value) ?? $value;

        if (str_starts_with($value, 'www.')) {
            $value = substr($value, 4);
        }

        return $value;
    }

    public static function normalizeContactPhone(string $phone): string
    {
        $phone = trim($phone);
        if ($phone === '') {
            return '';
        }

        $hasPlus = str_starts_with($phone, '+');
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return '';
        }

        if ($hasPlus) {
            return '+' . $digits;
        }

        if (str_starts_with($digits, '8') && strlen($digits) === 11) {
            return '+7' . substr($digits, 1);
        }

        if (str_starts_with($digits, '7') && strlen($digits) === 11) {
            return '+' . $digits;
        }

        if (strlen($digits) === 10) {
            return '+7' . $digits;
        }

        return '+' . $digits;
    }

    public static function assertAllowedContactPhone(string $phone): void
    {
        $allowedPrefixes = ['+7', '+375', '+380', '+374', '+373', '+998'];
        foreach ($allowedPrefixes as $prefix) {
            if (str_starts_with($phone, $prefix)) {
                return;
            }
        }

        throw new \RuntimeException(
            'Телефон должен быть в формате E.164 с кодом страны (+7, +375, +380, +374, +373 или +998)'
        );
    }

    private static function isSubdomainOf(string $host, string $primaryHost): bool
    {
        if ($host === $primaryHost) {
            return false;
        }

        return str_ends_with($host, '.' . $primaryHost);
    }
}

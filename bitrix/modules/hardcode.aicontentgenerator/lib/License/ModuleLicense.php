<?php



namespace Hardcode\AiContentGenerator\License;



use Bitrix\Main\Application;
use Bitrix\Main\Loader;

use Bitrix\Main\ModuleManager;



class ModuleLicense

{

    public const MODULE_ID = 'hardcode.aicontentgenerator';

    public const MODULE_DISPLAY_NAME = 'AI генерация ИИ-контента для SEO и GEO';

    public const DEMO_DAYS = 5;

    public const DEMO_PRODUCT_LIMIT = 50;

    public const OPTION_INSTANCE_ID = 'instance_id';

    public const OPTION_REGISTER_IDEMPOTENCY = 'seo_register_idempotency_key';

    public const OPTION_DEMO_INSTALL_DATE = 'demo_install_date';

    public const DEMO_CONSTANT = 'hardcode_aicontentgenerator_DEMO';

    public const SITE_EXPIRE_DATE_GLOBAL = 'SiteExpireDate_hardcode_aicontentgenerator';

    public const MARKETPLACE_BUY_URL = 'https://marketplace.1c-bitrix.ru/tobasket.php?ID=hardcode.aicontentgenerator';

    public const INSTALL_CONTEXT_CONSTANT = 'HCAIG_INSTALL_CONTEXT';

    private const INCLUDE_BRIDGE_MIN_BYTES = 16;



    /** @var int|null */

    private static $sharewareStatusCache = null;



    /** @var bool */

    private static $sharewareLoading = false;



    /** @var array<string, mixed>|null */

    private static $marketplaceUpdateInfoCache = null;



    /** @var bool */

    private static $marketplaceUpdateInfoLoaded = false;



    public static function defineDemoConstant(): void

    {

        if (defined(self::DEMO_CONSTANT)) {

            return;

        }



        if (self::$sharewareLoading) {

            define(self::DEMO_CONSTANT, 'Y');



            return;

        }



        if (self::getSharewareStatus() === Loader::MODULE_INSTALLED) {

            return;

        }



        define(self::DEMO_CONSTANT, 'Y');

    }



    public static function registerSiteExpireDate(): void

    {

        if (self::getSharewareStatus() === Loader::MODULE_INSTALLED) {

            return;

        }



        if (!defined(self::DEMO_CONSTANT) || constant(self::DEMO_CONSTANT) !== 'Y') {

            return;

        }



        self::publishSiteExpireDate();

    }



    public static function publishSiteExpireDateIfDemo(): void

    {

        self::ensureSharewareEnvironment();

    }



    public static function ensureSharewareEnvironment(): void

    {

        self::getSharewareInfo();

    }



    public static function publishSiteExpireDate(): void

    {

        $expiresAt = self::resolveDemoExpiresAtTimestamp(self::getMarketplaceUpdateModuleInfo());

        if ($expiresAt === null) {

            return;

        }



        $GLOBALS[self::SITE_EXPIRE_DATE_GLOBAL] = $expiresAt;

    }



    /**

     * Контекст страниц маркетплейса Bitrix (установка/обновление решений).

     * Используется для безопасного определения shareware-статуса без повторного include модуля.

     * Не скрывает пункт меню модуля на partner_modules.php и update_system_partner.php.

     */

    public static function isInstallWizardContext(): bool

    {

        if (defined(self::INSTALL_CONTEXT_CONSTANT) && constant(self::INSTALL_CONTEXT_CONSTANT)) {

            return true;

        }



        $script = (string)($_SERVER['SCRIPT_NAME'] ?? '');



        return str_ends_with($script, '/bitrix/admin/partner_modules.php')

            || str_contains($script, 'update_system_partner');

    }



    public static function ensureInstanceId(): string

    {

        $instanceId = self::getInstanceId();

        if ($instanceId !== '') {

            return $instanceId;

        }



        $instanceId = self::generateUuid();

        \COption::SetOptionString(self::MODULE_ID, self::OPTION_INSTANCE_ID, $instanceId);



        return $instanceId;

    }



    public static function getInstanceId(): string

    {

        return (string)\COption::GetOptionString(self::MODULE_ID, self::OPTION_INSTANCE_ID, '');

    }



    public static function ensureRegisterIdempotencyKey(): string

    {

        $key = self::getRegisterIdempotencyKey();

        if ($key !== '') {

            return $key;

        }



        $key = self::generateUuid();

        \COption::SetOptionString(self::MODULE_ID, self::OPTION_REGISTER_IDEMPOTENCY, $key);



        return $key;

    }



    public static function getRegisterIdempotencyKey(): string

    {

        return (string)\COption::GetOptionString(self::MODULE_ID, self::OPTION_REGISTER_IDEMPOTENCY, '');

    }



    public static function ensureDemoInstallDate(): void

    {

        $installDate = (string)\COption::GetOptionString(self::MODULE_ID, self::OPTION_DEMO_INSTALL_DATE, '');

        if ($installDate !== '') {

            return;

        }



        \COption::SetOptionString(self::MODULE_ID, self::OPTION_DEMO_INSTALL_DATE, date('Y-m-d H:i:s'));

    }



    public static function isLicensed(): bool

    {

        return self::getSharewareStatus() === Loader::MODULE_INSTALLED;

    }



    public static function isDemoMode(): bool

    {

        return self::includeShareware() === Loader::MODULE_DEMO && !self::isDemoExpired();

    }



    public static function getDemoProductsGeneratedCount(): int

    {

        if (!Loader::includeModule('main')) {

            return 0;

        }



        $connection = Application::getConnection();

        if (!$connection->isTableExists('hcaig_history')) {

            return 0;

        }



        return (int)($connection->query(

            "SELECT COUNT(DISTINCT ELEMENT_ID) CNT FROM hcaig_history WHERE STATUS = 'ok' AND ELEMENT_ID > 0"

        )->fetch()['CNT'] ?? 0);

    }



    public static function isDemoProductLimitReached(): bool

    {

        if (!self::isDemoMode()) {

            return false;

        }



        return self::getDemoProductsGeneratedCount() >= self::DEMO_PRODUCT_LIMIT;

    }



    public static function isElementAlreadyGenerated(int $elementId): bool

    {

        if ($elementId <= 0 || !Loader::includeModule('main')) {

            return false;

        }



        $connection = Application::getConnection();

        if (!$connection->isTableExists('hcaig_history')) {

            return false;

        }



        $row = $connection->query(

            "SELECT ID FROM hcaig_history WHERE STATUS = 'ok' AND ELEMENT_ID = " . $elementId . ' LIMIT 1'

        )->fetch();



        return is_array($row);

    }



    public static function canGenerateForElement(int $elementId): bool

    {

        if (!self::isDemoMode()) {

            return true;

        }



        if ($elementId <= 0) {

            return false;

        }



        if (self::isElementAlreadyGenerated($elementId)) {

            return true;

        }



        return self::getDemoProductsGeneratedCount() < self::DEMO_PRODUCT_LIMIT;

    }



    public static function getDemoProductLimitMessage(): string

    {

        return 'Сгенерировано 50 товаров в демо режиме, для продолжения купите полную версию модуля.';

    }



    /**

     * @param list<int> $elementIds

     */

    public static function assertDemoProductQuotaForElementIds(array $elementIds): void

    {

        if (!self::isDemoMode()) {

            return;

        }



        if (self::isDemoProductLimitReached()) {

            throw new \RuntimeException(self::getDemoProductLimitMessage());

        }



        $newCount = 0;

        foreach ($elementIds as $elementId) {

            $elementId = (int)$elementId;

            if ($elementId <= 0) {

                continue;

            }

            if (!self::isElementAlreadyGenerated($elementId)) {

                $newCount++;

            }

        }



        if ($newCount <= 0) {

            return;

        }



        if (self::getDemoProductsGeneratedCount() + $newCount > self::DEMO_PRODUCT_LIMIT) {

            throw new \RuntimeException(self::getDemoProductLimitMessage());

        }

    }



    /**

     * @param array<string, mixed> $payload

     */

    public static function assertDemoProductQuotaForPayload(array $payload): void

    {

        if (!self::isDemoMode()) {

            return;

        }



        $iblockId = (int)($payload['iblockId'] ?? 0);

        if ($iblockId <= 0) {

            return;

        }



        $sectionIds = is_array($payload['sectionIds'] ?? null) ? $payload['sectionIds'] : [];

        $scope = ($payload['productScope'] ?? 'selected') === 'all' ? 'all' : 'selected';

        $productIds = is_array($payload['productIds'] ?? null) ? $payload['productIds'] : [];

        $products = \Hardcode\AiContentGenerator\Service\QueueService::resolveJobProducts(

            $iblockId,

            $sectionIds,

            $scope,

            $productIds

        );



        $elementIds = array_map(

            static fn(array $product): int => (int)($product['id'] ?? 0),

            $products

        );



        self::assertDemoProductQuotaForElementIds($elementIds);

    }



    public static function clearMarketplaceLicenseCache(): void

    {

        self::$sharewareStatusCache = null;

        self::$marketplaceUpdateInfoCache = null;

        self::$marketplaceUpdateInfoLoaded = false;

        Loader::clearModuleCache(self::MODULE_ID);

    }



    public static function getDemoExpiresAt(): ?int

    {

        if (self::getSharewareStatus() === Loader::MODULE_INSTALLED) {

            return null;

        }



        return self::resolveDemoExpiresAtTimestamp(self::getMarketplaceUpdateModuleInfo());

    }



    public static function getDemoExpiresAtFromInstallDate(): ?int

    {

        $installTimestamp = self::getDemoInstallTimestamp();

        if ($installTimestamp === null) {

            return null;

        }



        return $installTimestamp + self::DEMO_DAYS * 86400;

    }



    public static function isDemoExpired(): bool

    {

        if (self::isInstallWizardContext()) {

            return self::isDemoExpiredByDate();

        }



        $status = self::getSharewareStatus();

        if ($status === Loader::MODULE_INSTALLED) {

            return false;

        }



        return self::isDemoExpiredByDate();

    }



    public static function includeShareware(): int

    {

        $status = self::getSharewareStatus();

        if ($status === Loader::MODULE_DEMO && self::isDemoExpired()) {

            return Loader::MODULE_DEMO_EXPIRED;

        }



        return $status;

    }



    public static function getExpiredMessage(): string

    {

        return 'Демо-период модуля «' . self::MODULE_DISPLAY_NAME . '» истёк (' . self::DEMO_DAYS . ' дней). '

            . 'Приобретите лицензию для продолжения работы.';

    }



    public static function isDemoExpiredStatus(int $status): bool

    {

        return $status === Loader::MODULE_DEMO_EXPIRED

            || ($status === Loader::MODULE_DEMO && self::isDemoExpired());

    }



    /**

     * @return array<string, mixed>

     */

    public static function getExpiredSystemStatus(): array

    {

        $version = '';

        $versionFile = dirname(__DIR__, 2) . '/install/version.php';

        if (is_file($versionFile)) {

            $arModuleVersion = [];

            include $versionFile;

            $version = (string)($arModuleVersion['VERSION'] ?? '');

        }



        return [

            'tables' => [],

            'moduleVersion' => $version,

            'readOnly' => true,

            'shareware' => self::getSharewareInfo(),

        ];

    }



    /**

     * @return array<string, mixed>

     */

    public static function getSharewareInfo(): array

    {

        $status = self::includeShareware();

        $expiresAt = self::resolveDemoExpiresAtTimestamp(self::getMarketplaceUpdateModuleInfo());



        $info = [

            'status' => $status,

            'statusLabel' => self::statusLabel($status),

            'instanceId' => self::getInstanceId(),

            'licensed' => $status === Loader::MODULE_INSTALLED,

            'demoDays' => self::DEMO_DAYS,

            'demoDaysLeft' => null,

            'demoExpiresAt' => null,

            'buyUrl' => self::MARKETPLACE_BUY_URL,

        ];



        if ($info['licensed'] === false && $expiresAt !== null) {

            $info['demoExpiresAt'] = date('c', $expiresAt);

            $daysLeft = max(0, (int)ceil(($expiresAt - time()) / 86400));

            $info['demoDaysLeft'] = min($daysLeft, self::DEMO_DAYS);

        }



        if ($info['licensed'] === false && self::isDemoMode()) {

            $generated = self::getDemoProductsGeneratedCount();

            $info['demoProductLimit'] = self::DEMO_PRODUCT_LIMIT;

            $info['demoProductsGenerated'] = $generated;

            $info['demoProductsRemaining'] = max(0, self::DEMO_PRODUCT_LIMIT - $generated);

            $info['demoProductsLimitReached'] = $generated >= self::DEMO_PRODUCT_LIMIT;

        }



        return $info;

    }



    private static function getSharewareStatus(): int

    {

        if (self::$sharewareStatusCache !== null) {

            return self::$sharewareStatusCache;

        }



        if (self::$sharewareLoading) {

            return Loader::MODULE_DEMO;

        }



        if (self::isInstallWizardContext()) {

            self::$sharewareStatusCache = (defined(self::DEMO_CONSTANT) && constant(self::DEMO_CONSTANT) === 'Y')

                ? Loader::MODULE_DEMO

                : Loader::MODULE_INSTALLED;



            return self::$sharewareStatusCache;

        }



        if (!Loader::includeModule('main')) {

            return Loader::MODULE_NOT_FOUND;

        }



        if (!ModuleManager::isModuleInstalled(self::MODULE_ID)) {

            self::$sharewareStatusCache = Loader::MODULE_NOT_FOUND;



            return self::$sharewareStatusCache;

        }



        self::$sharewareLoading = true;

        try {

            if (!ModuleManager::isModuleInstalled(self::MODULE_ID)) {

                self::$sharewareStatusCache = Loader::MODULE_NOT_FOUND;



                return self::$sharewareStatusCache;

            }



            $status = self::mapIncludeModuleExResult((int)\CModule::IncludeModuleEx(self::MODULE_ID));



            $fromDemoConstant = self::resolveStatusFromDemoConstant();

            if ($fromDemoConstant !== null) {

                $status = $fromDemoConstant;

            } elseif ($status === Loader::MODULE_INSTALLED && self::isDemoBridgeBroken()) {

                $fallbackStatus = self::resolveFallbackDemoStatus();

                if ($fallbackStatus !== null) {

                    $status = $fallbackStatus;

                }

            }



            self::syncDemoEnvironment($status);

            self::$sharewareStatusCache = $status;



            return self::$sharewareStatusCache;

        } finally {

            self::$sharewareLoading = false;

        }

    }



    private static function mapIncludeModuleExResult(int $sharewareStatus): int

    {

        if ($sharewareStatus === 0) {

            return Loader::MODULE_NOT_FOUND;

        }



        if ($sharewareStatus === 1) {

            return Loader::MODULE_INSTALLED;

        }



        if ($sharewareStatus === 2) {

            return self::isDemoExpiredByDate()

                ? Loader::MODULE_DEMO_EXPIRED

                : Loader::MODULE_DEMO;

        }



        if ($sharewareStatus === 3) {

            return Loader::MODULE_DEMO_EXPIRED;

        }



        return Loader::MODULE_NOT_FOUND;

    }



    private static function resolveStatusFromDemoConstant(): ?int

    {

        if (!defined(self::DEMO_CONSTANT) || constant(self::DEMO_CONSTANT) !== 'Y') {

            return null;

        }



        return self::isDemoExpiredByDate()

            ? Loader::MODULE_DEMO_EXPIRED

            : Loader::MODULE_DEMO;

    }



    private static function resolveFallbackDemoStatus(): ?int

    {

        $marketplaceInfo = self::getMarketplaceUpdateModuleInfo();

        if ($marketplaceInfo !== null && self::isMarketplaceLicensedModule($marketplaceInfo)) {

            return null;

        }



        $expiresAt = self::resolveDemoExpiresAtTimestamp($marketplaceInfo);

        if ($expiresAt === null) {

            return null;

        }



        return time() >= $expiresAt

            ? Loader::MODULE_DEMO_EXPIRED

            : Loader::MODULE_DEMO;

    }



    /**

     * @param array<string, mixed> $marketplaceInfo

     */

    private static function isMarketplaceLicensedModule(array $marketplaceInfo): bool

    {

        $dateTo = trim((string)($marketplaceInfo['DATE_TO'] ?? ''));

        if ($dateTo === '') {

            return false;

        }



        $dateToTimestamp = self::parseMarketplaceDate($dateTo);

        $installTimestamp = self::getDemoInstallTimestamp();

        if ($dateToTimestamp === null || $installTimestamp === null) {

            return false;

        }



        $daysFromInstall = (int)floor(($dateToTimestamp - $installTimestamp) / 86400);



        return $daysFromInstall > 45;

    }



    private static function syncDemoEnvironment(int $status): void

    {

        if ($status !== Loader::MODULE_DEMO && $status !== Loader::MODULE_DEMO_EXPIRED) {

            return;

        }



        if (!defined(self::DEMO_CONSTANT)) {

            define(self::DEMO_CONSTANT, 'Y');

        }



        self::publishSiteExpireDate();

    }



    private static function isDemoBridgeBroken(): bool

    {

        $includePath = self::getModuleIncludePath();



        return $includePath === null || filesize($includePath) < self::INCLUDE_BRIDGE_MIN_BYTES;

    }



    private static function getModuleIncludePath(): ?string

    {

        $documentRoot = Loader::getDocumentRoot();

        $paths = [

            $documentRoot . '/local/modules/' . self::MODULE_ID . '/include.php',

            $documentRoot . '/bitrix/modules/' . self::MODULE_ID . '/include.php',

        ];



        foreach ($paths as $path) {

            if (is_file($path)) {

                return $path;

            }

        }



        return null;

    }



    /**

     * @return array<string, mixed>|null

     */

    private static function getMarketplaceUpdateModuleInfo(): ?array

    {

        if (self::$marketplaceUpdateInfoLoaded) {

            return self::$marketplaceUpdateInfoCache;

        }



        self::$marketplaceUpdateInfoLoaded = true;



        if (!Loader::includeModule('main')) {

            return null;

        }



        $partnerFile = Loader::getDocumentRoot() . '/bitrix/modules/main/classes/general/update_client_partner.php';

        if (!is_file($partnerFile)) {

            return null;

        }



        require_once $partnerFile;

        if (!class_exists('CUpdateClientPartner')) {

            return null;

        }



        $strError = '';

        $lang = defined('LANGUAGE_ID') ? LANGUAGE_ID : 'ru';

        $stableVersionsOnly = (string)\COption::GetOptionString('main', 'stable_versions_only', 'Y');

        $requestedModules = \CUpdateClientPartner::GetRequestedModules('');

        $updateList = \CUpdateClientPartner::GetUpdatesList(

            $strError,

            $lang,

            $stableVersionsOnly,

            $requestedModules,

            ['fullmoduleinfo' => 'Y']

        );



        if (!is_array($updateList) || empty($updateList['MODULE']) || !is_array($updateList['MODULE'])) {

            return null;

        }



        foreach ($updateList['MODULE'] as $moduleEntry) {

            if (!is_array($moduleEntry) || !isset($moduleEntry['@']) || !is_array($moduleEntry['@'])) {

                continue;

            }



            if (($moduleEntry['@']['ID'] ?? '') !== self::MODULE_ID) {

                continue;

            }



            self::$marketplaceUpdateInfoCache = $moduleEntry['@'];



            return self::$marketplaceUpdateInfoCache;

        }



        return null;

    }



    /**

     * @param array<string, mixed>|null $marketplaceInfo

     */

    private static function resolveDemoExpiresAtTimestamp(?array $marketplaceInfo): ?int

    {

        $fromInstall = self::getDemoExpiresAtFromInstallDate();

        $marketplaceExpiresAt = null;

        if ($marketplaceInfo !== null) {

            $dateTo = trim((string)($marketplaceInfo['DATE_TO'] ?? ''));

            if ($dateTo !== '') {

                $marketplaceExpiresAt = self::parseMarketplaceDate($dateTo);

            }

        }



        if ($fromInstall !== null && $marketplaceExpiresAt !== null) {

            return min($fromInstall, $marketplaceExpiresAt);

        }



        if ($fromInstall !== null) {

            return $fromInstall;

        }



        return $marketplaceExpiresAt;

    }



    private static function parseMarketplaceDate(string $date): ?int

    {

        $date = trim($date);

        if ($date === '') {

            return null;

        }



        if (function_exists('MakeTimeStamp')) {

            $timestamp = (int)MakeTimeStamp($date, 'SHORT');

            if ($timestamp > 0) {

                return $timestamp;

            }

        }



        $timestamp = strtotime($date);



        return $timestamp !== false ? $timestamp : null;

    }



    private static function getDemoInstallTimestamp(): ?int

    {

        $installDate = (string)\COption::GetOptionString(self::MODULE_ID, self::OPTION_DEMO_INSTALL_DATE, '');

        if ($installDate === '') {

            return null;

        }



        $timestamp = strtotime($installDate);



        return $timestamp !== false ? $timestamp : null;

    }



    private static function isDemoExpiredByDate(): bool

    {

        $expiresAt = self::resolveDemoExpiresAtTimestamp(self::getMarketplaceUpdateModuleInfo());



        return $expiresAt !== null && time() >= $expiresAt;

    }



    private static function statusLabel(int $status): string

    {

        return match ($status) {

            Loader::MODULE_INSTALLED => 'installed',

            Loader::MODULE_DEMO => 'demo',

            Loader::MODULE_DEMO_EXPIRED => 'demo_expired',

            default => 'not_found',

        };

    }



    private static function generateUuid(): string

    {

        $data = random_bytes(16);

        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);

        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);



        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));

    }

}



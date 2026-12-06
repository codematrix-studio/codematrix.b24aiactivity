<?php



namespace Hardcode\AiContentGenerator\Access;



use CUser;

use Hardcode\AiContentGenerator\Config\Options;

use Hardcode\AiContentGenerator\License\ModuleLicense;



class Permission

{

    public const PAGES = [

        'dashboard' => 'Дашборд',

        'seo' => 'Генерация SEO',

        'queue' => 'Очередь заданий',

        'settings' => 'Настройки',

        'docs' => 'Документация',

        'seo_billing' => 'Биллинг SEO PRO',

    ];



    private static function currentUserId(?int $userId): int

    {

        if ($userId !== null) {

            return $userId;

        }



        global $USER;



        return ($USER instanceof CUser) ? (int)$USER->GetID() : 0;

    }



    private static function isAdmin(?int $userId = null): bool

    {

        if ($userId !== null) {

            if ($userId <= 0) {

                return false;

            }



            return in_array(1, CUser::GetUserGroup($userId), true);

        }



        global $USER;



        return $USER instanceof CUser && $USER->IsAdmin();

    }



    public static function isBitrixAdmin(?int $userId = null): bool

    {

        return self::isAdmin($userId);

    }



    public static function requireBitrixAdmin(): void

    {

        if (!self::isBitrixAdmin()) {

            throw new \RuntimeException('Недостаточно прав администратора Bitrix');

        }

    }



    public static function canAccessModule(?int $userId = null): bool

    {

        $userId = self::currentUserId($userId);

        if ($userId <= 0) {

            return false;

        }



        if (self::isAdmin($userId)) {

            return true;

        }



        $allowed = Options::getGroupIds('module_access_groups');

        if ($allowed === []) {

            return false;

        }



        return count(array_intersect($allowed, CUser::GetUserGroup($userId))) > 0;

    }



    public static function getPageAccessGroups(string $pageId): array

    {

        if (!isset(self::PAGES[$pageId])) {

            return [];

        }



        return Options::getGroupIds('page_access_' . $pageId);

    }



    public static function canAccessPage(string $pageId, ?int $userId = null): bool

    {

        if (!isset(self::PAGES[$pageId])) {

            return false;

        }



        if (!self::canAccessModule($userId)) {

            return false;

        }



        if (self::isAdmin($userId)) {

            return true;

        }



        $pageGroups = self::getPageAccessGroups($pageId);

        if ($pageId === 'seo_billing' && $pageGroups === []) {

            return false;

        }

        if ($pageGroups === []) {

            return true;

        }



        $userId = self::currentUserId($userId);



        return count(array_intersect($pageGroups, CUser::GetUserGroup($userId))) > 0;

    }



    public static function hasAnyPageAccess(?int $userId = null): bool

    {

        if (!self::canAccessModule($userId)) {

            return false;

        }



        if (self::isAdmin($userId)) {

            return true;

        }



        foreach (array_keys(self::PAGES) as $pageId) {

            if (self::canAccessPage($pageId, $userId)) {

                return true;

            }

        }



        return false;

    }



    public static function getAccessiblePageIds(?int $userId = null): array

    {

        $pages = [];

        foreach (array_keys(self::PAGES) as $pageId) {

            if (self::canAccessPage($pageId, $userId)) {

                $pages[] = $pageId;

            }

        }



        return $pages;

    }



    /** @var array<int, string> */
    public const AI_PROVIDERS = [
        'openrouter',
        'openai',
        'gemini',
        'anthropic',
        'deepseek',
        'gigachat',
    ];

    public static function canUseAiProvider(string $providerId, ?int $userId = null): bool
    {
        $providerId = trim($providerId);
        if (!in_array($providerId, self::AI_PROVIDERS, true)) {
            return false;
        }

        $userId = self::currentUserId($userId);
        if ($userId <= 0) {
            return false;
        }

        if (self::isAdmin($userId)) {
            return true;
        }

        $allowed = Options::getGroupIds($providerId . '_allowed_groups');
        if ($allowed === []) {
            return false;
        }

        return count(array_intersect($allowed, CUser::GetUserGroup($userId))) > 0;
    }

    public static function canUseProvider(?int $userId = null): bool
    {
        foreach (self::AI_PROVIDERS as $providerId) {
            if (\Hardcode\AiContentGenerator\Service\AiProvider\AiProviderService::canUseProvider($providerId, $userId)) {
                return true;
            }
        }

        return false;
    }

    public static function requireAiProviderAccess(string $providerId): void
    {
        self::requireModuleAccess();
        if (!self::canUseAiProvider($providerId)) {
            throw new \RuntimeException('Нет прав на использование AI-провайдера');
        }
    }

    public static function requireProviderAccess(): void
    {
        self::requireModuleAccess();
        if (!self::canUseProvider()) {
            throw new \RuntimeException('Нет прав на использование AI-провайдеров');
        }
    }



    public static function canUseSeoPro(?int $userId = null): bool

    {

        $userId = self::currentUserId($userId);

        if ($userId <= 0) {

            return false;

        }



        if (self::isAdmin($userId)) {

            return true;

        }



        $allowed = Options::getGroupIds('seo_pro_allowed_groups');

        if ($allowed === []) {

            return false;

        }



        return count(array_intersect($allowed, CUser::GetUserGroup($userId))) > 0;

    }



    public static function requireModuleAccess(): void

    {

        if (!self::canAccessModule()) {

            throw new \RuntimeException('Доступ к модулю запрещён');

        }

    }



    public static function requirePageAccess(string $pageId): void

    {

        if (!self::canAccessPage($pageId)) {

            throw new \RuntimeException('Доступ к разделу запрещён');

        }

    }



    public static function requireActiveModule(): void

    {

        self::requireModuleAccess();

        if (ModuleLicense::includeShareware() === \Bitrix\Main\Loader::MODULE_DEMO_EXPIRED) {

            throw new \RuntimeException(ModuleLicense::getExpiredMessage());

        }

        if (ModuleLicense::isDemoProductLimitReached()) {

            throw new \RuntimeException(ModuleLicense::getDemoProductLimitMessage());

        }

    }



    public static function requireActivePage(string $pageId): void

    {

        self::requirePageAccess($pageId);

        if (ModuleLicense::includeShareware() === \Bitrix\Main\Loader::MODULE_DEMO_EXPIRED) {

            throw new \RuntimeException(ModuleLicense::getExpiredMessage());

        }

        if (ModuleLicense::isDemoProductLimitReached()) {

            throw new \RuntimeException(ModuleLicense::getDemoProductLimitMessage());

        }

    }



    public static function requireSeoProAccess(): void

    {

        self::requireModuleAccess();

        if (!self::canUseSeoPro()) {

            throw new \RuntimeException('Нет прав на использование SEO PRO');

        }

    }

}



<?php

namespace Hardcode\AiContentGenerator\Service;

use Bitrix\Main\Web\HttpClient;
use Hardcode\AiContentGenerator\Config\Options;
use Hardcode\AiContentGenerator\Helper\SeoRegistrationSiteHelper;
use Hardcode\AiContentGenerator\License\ModuleLicense;

class SeoModuleVerificationService
{
    public const MODULE_CODE = 'hardcode.aicontentgenerator';

    public static function isVerificationEnabled(): bool
    {
        $cached = Options::get('seo_registration_policy_cache');
        if ($cached !== '') {
            $policy = json_decode($cached, true);
            if (is_array($policy) && isset($policy['bitrix_module_verification']['enabled'])) {
                return (bool)$policy['bitrix_module_verification']['enabled'];
            }
        }

        return Options::getBool('seo_bitrix_module_verification_enabled', false);
    }

    public static function hasInstanceToken(): bool
    {
        return Options::get('seo_module_instance_token') !== '';
    }

    public static function applyVerificationHeaders(HttpClient $client): void
    {
        if (!self::isVerificationEnabled() || Options::get('seo_api_key') === '') {
            return;
        }

        $token = Options::get('seo_module_instance_token');
        $bxHash = Options::get('seo_module_bx_token_hash');
        $licenseMasked = Options::get('seo_module_license_key_masked');
        if ($token === '' || $bxHash === '' || $licenseMasked === '') {
            return;
        }

        $client->setHeader('X-Module-Code', self::MODULE_CODE);
        $client->setHeader('X-Module-Instance-Token', $token);
        $client->setHeader('X-Bx-Token-Hash', $bxHash);
        $client->setHeader('X-License-Key-Masked', $licenseMasked);
        $client->setHeader('X-Shop-Domain', SeoRegistrationSiteHelper::getCurrentShopDomain());
    }

    /**
     * @return array<string, mixed>
     */
    public static function moduleBind(): array
    {
        if (Options::get('seo_api_key') === '') {
            throw new \RuntimeException('API key SEO PRO не задан');
        }

        $bxHash = SeoRegistrationSiteHelper::getBxSecurityTokenHash();
        $licenseMasked = SeoRegistrationSiteHelper::getLicenseKeyMasked();
        $domain = SeoRegistrationSiteHelper::getCurrentShopDomain();

        $payload = [
            'domain' => $domain,
            'module_code' => self::MODULE_CODE,
            'bx_token_hash' => $bxHash,
            'license_key_masked' => $licenseMasked,
            'module_version' => self::getModuleVersion(),
        ];
        if (defined('SM_VERSION')) {
            $payload['bitrix_version'] = SM_VERSION;
        }

        $response = SeoExternalService::requestApi('POST', '/api/external/shops/module-bind', $payload);
        $data = (array)($response['data'] ?? $response);

        $instanceToken = trim((string)($data['module_instance_token'] ?? ''));
        if ($instanceToken !== '') {
            Options::set('seo_module_instance_token', $instanceToken);
        }
        Options::set('seo_module_bx_token_hash', $bxHash);
        Options::set('seo_module_license_key_masked', $licenseMasked);

        $marketplaceStatus = trim((string)($data['marketplace_status'] ?? ''));
        if ($marketplaceStatus !== '') {
            Options::set('seo_marketplace_status', $marketplaceStatus);
        }
        if (array_key_exists('marketplace_purchase_confirmed', $data)) {
            Options::set(
                'seo_marketplace_purchase_confirmed',
                !empty($data['marketplace_purchase_confirmed']) ? 'Y' : 'N'
            );
        }

        return [
            'bound' => $instanceToken !== '' || self::hasInstanceToken(),
            'marketplace_status' => $marketplaceStatus,
            'marketplace_purchase_confirmed' => self::isMarketplacePurchaseConfirmed(),
            'message' => SeoApiCatalogService::extractSuccessMessage($response),
            'data' => $data,
        ];
    }

    public static function moduleUnbind(): void
    {
        if (Options::get('seo_api_key') === '') {
            self::clearLocalBinding();

            return;
        }

        try {
            SeoExternalService::requestApi('POST', '/api/external/shops/module-unbind');
        } catch (\Throwable) {
            /* best effort */
        }

        self::clearLocalBinding();
    }

    /**
     * @return array<string, mixed>
     */
    public static function marketplaceSync(?string $domain = null): array
    {
        if (Options::get('seo_api_key') === '') {
            throw new \RuntimeException('API key SEO PRO не задан');
        }

        $payload = [];
        if ($domain !== null && trim($domain) !== '') {
            $payload['domain'] = SeoRegistrationSiteHelper::normalizeHost($domain);
        }

        try {
            $response = SeoExternalService::requestApi(
                'POST',
                '/api/external/shops/marketplace-sync',
                $payload !== [] ? $payload : null
            );
            $data = (array)($response['data'] ?? $response);
            self::storeMarketplaceSyncResult($data);

            return [
                'ok' => !empty($data['bitrix_partner_sync_ok']),
                'message' => SeoApiCatalogService::extractSuccessMessage($response),
                'data' => $data,
            ];
        } catch (\RuntimeException $e) {
            if (str_contains($e->getMessage(), 'HTTP 502')) {
                return [
                    'ok' => false,
                    'message' => $e->getMessage(),
                    'data' => [
                        'bitrix_partner_sync_ok' => false,
                        'marketplace_status' => Options::get('seo_marketplace_status'),
                    ],
                ];
            }

            throw $e;
        }
    }

    public static function ensureModuleBound(): void
    {
        if (!self::isVerificationEnabled() || !SeoRegistrationService::isRegistrationActive()) {
            return;
        }

        if (self::hasInstanceToken()) {
            return;
        }

        self::moduleBind();
    }

    public static function getMarketplaceStatus(): string
    {
        return Options::get('seo_marketplace_status');
    }

    public static function isMarketplacePurchaseConfirmed(): bool
    {
        if (Options::getBool('seo_marketplace_purchase_confirmed', false)) {
            return true;
        }

        return in_array(self::getMarketplaceStatus(), ['paid', 'active', 'subscribed'], true);
    }

    public static function isPurchaseBonusEligible(): bool
    {
        if (!self::isVerificationEnabled()) {
            return ModuleLicense::isLicensed();
        }

        return ModuleLicense::isLicensed() && self::isMarketplacePurchaseConfirmed();
    }

    /**
     * @return array<string, mixed>
     */
    public static function createOrganizationLinkToken(): array
    {
        $response = SeoExternalService::requestApi('POST', '/api/external/shops/organization-link-token');
        $data = (array)($response['data'] ?? $response);
        $linkToken = trim((string)($data['link_token'] ?? ''));
        if ($linkToken !== '') {
            Options::set('seo_organization_link_token', $linkToken);
            if (!empty($data['expires_at'])) {
                Options::set('seo_organization_link_token_expires', (string)$data['expires_at']);
            }
        }

        return [
            'organization_link_token_configured' => $linkToken !== '',
            'organization_link_token_masked' => SeoRegistrationService::maskSecret($linkToken),
            'expires_at' => (string)($data['expires_at'] ?? ''),
            'organization_name' => (string)($data['organization_name'] ?? ''),
            'message' => SeoApiCatalogService::extractSuccessMessage($response),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function addShop(
        string $organizationLinkToken,
        ?string $shopName,
        ?string $contactEmail,
        ?string $contactPhone,
        ?string $captchaToken
    ): array {
        $organizationLinkToken = trim($organizationLinkToken);
        if ($organizationLinkToken === '') {
            throw new \RuntimeException('Укажите organization_link_token');
        }

        $policy = SeoRegistrationService::getRegistrationPolicy();
        $verification = (array)($policy['verification'] ?? []);
        $contactEmail = trim($contactEmail ?? '');
        $contactPhone = trim($contactPhone ?? '');

        if (($verification['email'] ?? true) !== false) {
            if ($contactEmail === '') {
                throw new \RuntimeException('Укажите email для подключения магазина');
            }
            $payloadContactEmail = $contactEmail;
        }

        if (($verification['phone'] ?? false) === true) {
            if ($contactPhone === '') {
                throw new \RuntimeException('Укажите телефон для подключения магазина');
            }
            $payloadContactPhone = $contactPhone;
        }

        $captcha = (array)($policy['captcha'] ?? []);
        if (!empty($captcha['enabled']) && trim($captchaToken ?? '') === '') {
            throw new \RuntimeException('Пройдите проверку captcha');
        }

        $site = SeoRegistrationSiteHelper::collectSiteContext();
        $cmsMetadata = SeoRegistrationSiteHelper::buildCmsMetadata();
        if (!self::isVerificationEnabled()) {
            $cmsMetadata = SeoRegistrationSiteHelper::withBitrixLicenseKeyInCmsMetadata($cmsMetadata);
        }

        $payload = [
            'organization_link_token' => $organizationLinkToken,
            'shop_name' => trim($shopName ?? '') !== '' ? trim($shopName) : $site['shop_name'],
            'shop_url' => SeoRegistrationSiteHelper::assertShopUrlForRegistration($site['shop_url']),
            'cms_type' => 'bitrix',
            'cms_metadata' => $cmsMetadata,
            'idempotency_key' => \Hardcode\AiContentGenerator\License\ModuleLicense::ensureRegisterIdempotencyKey(),
        ];

        if (isset($payloadContactEmail)) {
            $payload['contact_email'] = $payloadContactEmail;
        }
        if (isset($payloadContactPhone)) {
            $payload['contact_phone'] = $payloadContactPhone;
        }

        $additionalDomains = SeoRegistrationSiteHelper::filterAdditionalDomains(
            $site['additional_domains'],
            $site['shop_host']
        );
        if ($additionalDomains !== []) {
            $payload['additional_domains'] = $additionalDomains;
        }

        if ($captchaToken !== null && trim($captchaToken) !== '') {
            $payload['captcha_token'] = trim($captchaToken);
        }

        $response = SeoExternalService::requestPublicApi('POST', '/api/external/shops/add-shop', $payload);
        $data = (array)($response['data'] ?? $response);

        $apiKey = trim((string)($data['api_key'] ?? ''));
        if ($apiKey !== '') {
            Options::set('seo_api_key', $apiKey);
        }

        $registrationId = trim((string)($data['registration_id'] ?? ''));
        if ($registrationId !== '') {
            Options::set('seo_registration_id', $registrationId);
        }

        $status = trim((string)($data['status'] ?? 'active'));
        Options::set('seo_registration_status', $status);
        Options::set('seo_shop_connected_via_org_link', 'Y');

        unset($data['api_key']);

        if (SeoRegistrationService::isRegistrationActive($status)) {
            try {
                SeoModuleVerificationService::ensureModuleBound();
            } catch (\Throwable) {
                /* bind may fail until manual retry */
            }
        }

        return [
            'added' => true,
            'api_key_saved' => $apiKey !== '',
            'registration' => $data,
            'registration_status' => $status,
            'message' => SeoApiCatalogService::extractSuccessMessage($response),
        ];
    }

    private static function isRegistrationActive(string $status): bool
    {
        return in_array($status, ['active', 'approved'], true);
    }

    private static function clearLocalBinding(): void
    {
        Options::set('seo_module_instance_token', '');
        Options::set('seo_module_bx_token_hash', '');
        Options::set('seo_module_license_key_masked', '');
        Options::set('seo_marketplace_status', '');
        Options::set('seo_marketplace_purchase_confirmed', 'N');
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function storeMarketplaceSyncResult(array $data): void
    {
        if (!empty($data['bitrix_partner_sync_ok'])) {
            $status = trim((string)($data['marketplace_status'] ?? ''));
            if ($status !== '') {
                Options::set('seo_marketplace_status', $status);
            }
            if (array_key_exists('marketplace_purchase_confirmed', $data)) {
                Options::set(
                    'seo_marketplace_purchase_confirmed',
                    !empty($data['marketplace_purchase_confirmed']) ? 'Y' : 'N'
                );
            }
            if (self::isPurchaseBonusEligible()) {
                try {
                    SeoBillingService::requestBitrixModulePurchaseBonusIfEligible();
                } catch (\Throwable) {
                    /* bonus can be retried on next access load */
                }
            }
        } elseif (!empty($data['code'])) {
            Options::set('seo_marketplace_last_error_code', (string)$data['code']);
        }
    }

    private static function getModuleVersion(): string
    {
        $versionFile = dirname(__DIR__, 2) . '/install/version.php';
        if (!is_file($versionFile)) {
            return '';
        }

        $arModuleVersion = [];
        include $versionFile;

        return (string)($arModuleVersion['VERSION'] ?? '');
    }
}

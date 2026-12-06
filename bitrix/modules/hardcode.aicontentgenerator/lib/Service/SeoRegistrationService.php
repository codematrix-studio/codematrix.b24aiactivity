<?php

namespace Hardcode\AiContentGenerator\Service;

use Hardcode\AiContentGenerator\Config\Options;
use Hardcode\AiContentGenerator\Helper\SeoRegistrationSiteHelper;
use Hardcode\AiContentGenerator\License\ModuleLicense;

class SeoRegistrationService
{
    /**
     * @return array<string, mixed>
     */
    public static function isRegistrationActive(?string $status = null): bool
    {
        $status = $status ?? Options::get('seo_registration_status');
        if ($status === '') {
            return true;
        }

        return in_array($status, ['active', 'approved'], true);
    }

    public static function isSeoProActive(): bool
    {
        if (Options::get('seo_api_key') === '') {
            return false;
        }

        return self::isRegistrationActive();
    }

    /**
     * @return array<string, mixed>
     */
    public static function getRegistrationPolicy(): array
    {
        $response = self::requestPublic('GET', '/api/external/shops/registration-policy');
        $policy = self::normalizeRegistrationPolicy($response);
        if ($policy !== []) {
            Options::set('seo_registration_policy_cache', json_encode($policy, JSON_UNESCAPED_UNICODE));
            if (!empty($policy['bitrix_module_verification']['enabled'])) {
                Options::set('seo_bitrix_module_verification_enabled', 'Y');
            } else {
                Options::set('seo_bitrix_module_verification_enabled', 'N');
            }
            if (!empty($policy['privacy_policy_url'])) {
                Options::set('seo_privacy_policy_url', (string)$policy['privacy_policy_url']);
            }
            if (!empty($policy['public_offer_url'])) {
                Options::set('seo_public_offer_url', (string)$policy['public_offer_url']);
            }
        }

        return $policy !== [] ? $policy : $response;
    }

    public static function getAccessState(): array
    {
        $hasKey = Options::get('seo_api_key') !== '';
        $registrationStatus = Options::get('seo_registration_status');
        $isActive = self::isRegistrationActive($registrationStatus);
        $state = [
            'seo_api_base_url' => Options::get('seo_api_base_url', 'https://api.bot-gena.ru'),
            'seo_api_key_configured' => $hasKey,
            'seo_pro_configured' => $hasKey && $isActive,
            'seo_pro_active' => $hasKey && $isActive,
            'registration_id' => Options::get('seo_registration_id'),
            'registration_status' => $registrationStatus,
            'privacy_policy_url' => Options::get('seo_privacy_policy_url'),
            'public_offer_url' => Options::get('seo_public_offer_url'),
            'registration_pending_verification' => $hasKey && !$isActive,
            'bitrix_module_verification' => SeoModuleVerificationService::isVerificationEnabled(),
            'marketplace_status' => SeoModuleVerificationService::getMarketplaceStatus(),
            'module_bound' => SeoModuleVerificationService::hasInstanceToken(),
        ];

        try {
            $site = SeoRegistrationSiteHelper::collectSiteContext();
            $state['prefill'] = [
                'shop_name' => $site['shop_name'],
                'shop_url' => $site['shop_url'],
                'shop_host' => $site['shop_host'],
                'additional_domains' => $site['additional_domains'],
            ];
        } catch (\Throwable $e) {
            $state['prefill'] = ['error' => $e->getMessage()];
        }

        if ($hasKey) {
            try {
                $status = self::getRegistrationStatus();
                $state['registration'] = $status;
                $state['registration_status'] = (string)($status['status'] ?? $state['registration_status']);
                if (!empty($status['privacy_policy_url'])) {
                    $state['privacy_policy_url'] = (string)$status['privacy_policy_url'];
                    Options::set('seo_privacy_policy_url', $state['privacy_policy_url']);
                }
            } catch (\Throwable $e) {
                $state['registration_error'] = $e->getMessage();
            }
        }

        if ($state['seo_pro_configured']) {
            try {
                $state['wallet'] = SeoBillingService::getWalletBalances();
            } catch (\Throwable) {
                $state['wallet'] = null;
            }

            try {
                $state['bitrix_bonus'] = SeoBillingService::requestBitrixModulePurchaseBonusIfEligible();
            } catch (\Throwable) {
                $state['bitrix_bonus'] = null;
            }
        }

        if ($hasKey) {
            $state['seo_api_key_masked'] = self::maskSecret(Options::get('seo_api_key'));
        }

        $organizationLinkToken = Options::get('seo_organization_link_token');
        if ($organizationLinkToken !== '') {
            $state['organization_link_token_configured'] = true;
            $state['organization_link_token_masked'] = self::maskSecret($organizationLinkToken);
            $expires = Options::get('seo_organization_link_token_expires');
            if ($expires !== '') {
                $state['organization_link_token_expires'] = $expires;
            }
        }

        $state['seo_pro_allowed_groups'] = Options::getGroupIds('seo_pro_allowed_groups');
        $state['registration_contacts'] = [
            'contact_email' => Options::get('seo_registration_contact_email'),
            'contact_phone' => Options::get('seo_registration_contact_phone'),
        ];
        $state['bitrix_site_settings_url'] = SeoRegistrationSiteHelper::buildSiteAdminUrl();

        $registration = is_array($state['registration'] ?? null) ? $state['registration'] : [];
        $state['is_secondary_shop'] = self::isSecondaryShop($registration);

        try {
            $state['policy'] = self::getRegistrationPolicy();
        } catch (\Throwable $e) {
            $cached = Options::get('seo_registration_policy_cache');
            $state['policy'] = $cached !== '' ? (json_decode($cached, true) ?: []) : ['load_error' => $e->getMessage()];
        }

        return $state;
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param array<string, mixed> $consents
     */
    public static function register(
        string $contactEmail,
        string $contactPhone,
        ?string $shopName = null,
        ?string $captchaToken = null,
        array $consents = []
    ): array {
        $policy = self::resolveRegistrationPolicy();
        if (($policy['enabled'] ?? true) === false) {
            throw new \RuntimeException('Саморегистрация отключена. Получите API key у администратора SEO PRO.');
        }

        $verification = (array)($policy['verification'] ?? []);
        $emailRequired = ($verification['email'] ?? true) !== false;

        $contactEmail = trim($contactEmail);
        if ($emailRequired && $contactEmail === '') {
            throw new \RuntimeException('Укажите email для регистрации');
        }

        $phoneRequired = ($verification['phone'] ?? false) === true;
        $normalizedPhone = SeoRegistrationSiteHelper::normalizeContactPhone($contactPhone);
        if ($phoneRequired && $normalizedPhone === '') {
            throw new \RuntimeException('Укажите телефон для регистрации');
        }
        if ($normalizedPhone !== '') {
            SeoRegistrationSiteHelper::assertAllowedContactPhone($normalizedPhone);
        }

        $captchaEnabled = !empty($policy['captcha']['enabled']);
        if ($captchaEnabled && ($captchaToken === null || trim($captchaToken) === '')) {
            throw new \RuntimeException('Пройдите проверку captcha');
        }

        $payload = self::buildRegisterPayload($contactEmail, $normalizedPhone, $shopName, $policy);
        self::applyRegisterConsents($payload, $consents);
        if ($captchaToken !== null && trim($captchaToken) !== '') {
            $payload['captcha_token'] = trim($captchaToken);
        }

        if ($contactEmail !== '') {
            Options::set('seo_registration_contact_email', $contactEmail);
        }
        if ($normalizedPhone !== '') {
            Options::set('seo_registration_contact_phone', $normalizedPhone);
        }

        $response = SeoExternalService::requestPublicApi('POST', '/api/external/shops/register', $payload);
        $data = (array)($response['data'] ?? $response);

        $apiKey = trim((string)($data['api_key'] ?? ''));
        if ($apiKey !== '') {
            Options::set('seo_api_key', $apiKey);
        }

        $registrationId = trim((string)($data['registration_id'] ?? ''));
        if ($registrationId !== '') {
            Options::set('seo_registration_id', $registrationId);
        }

        $status = trim((string)($data['status'] ?? 'pending_verification'));
        Options::set('seo_registration_status', $status);
        Options::set('seo_shop_connected_via_org_link', 'N');

        unset($data['api_key']);

        return [
            'registered' => true,
            'api_key_saved' => $apiKey !== '',
            'registration' => $data,
            'registration_status' => $status,
            'message' => SeoApiCatalogService::extractSuccessMessage($response)
                ?: (string)($response['message'] ?? 'Коды подтверждения отправлены. Подтвердите email и SMS.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function verifyEmail(string $code): array
    {
        return self::verifyChannel('/api/external/shops/verify-email', $code);
    }

    /**
     * @return array<string, mixed>
     */
    public static function verifyPhone(string $code): array
    {
        return self::verifyChannel('/api/external/shops/verify-phone', $code);
    }

    /**
     * @return array<string, mixed>
     */
    public static function resendEmail(?string $captchaToken = null): array
    {
        return self::resendChannel('/api/external/shops/resend-email', $captchaToken);
    }

    /**
     * @return array<string, mixed>
     */
    public static function resendPhone(?string $captchaToken = null): array
    {
        return self::resendChannel('/api/external/shops/resend-phone', $captchaToken);
    }

    /**
     * @return array<string, mixed>
     */
    private static function verifyChannel(string $path, string $code): array
    {
        $code = trim($code);
        if ($code === '') {
            throw new \RuntimeException('Укажите код подтверждения');
        }

        $response = self::requestAuthorized('POST', $path, ['code' => $code]);
        $data = (array)($response['data'] ?? $response);
        $status = trim((string)($data['status'] ?? ''));
        if ($status !== '') {
            Options::set('seo_registration_status', $status);
        }

        if (self::isRegistrationActive($status)) {
            try {
                SeoModuleVerificationService::ensureModuleBound();
                SeoModuleVerificationService::marketplaceSync();
            } catch (\Throwable) {
                /* bind/sync can be retried manually */
            }
        }

        return [
            'verified' => true,
            'registration' => $data,
            'registration_status' => $status,
            'message' => SeoApiCatalogService::extractSuccessMessage($response)
                ?: (string)($response['message'] ?? 'Код принят'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function resendChannel(string $path, ?string $captchaToken): array
    {
        $payload = [];
        if ($captchaToken !== null && trim($captchaToken) !== '') {
            $payload['captcha_token'] = trim($captchaToken);
        }

        $response = self::requestAuthorized('POST', $path, $payload);

        return [
            'resent' => true,
            'data' => (array)($response['data'] ?? $response),
            'message' => SeoApiCatalogService::extractSuccessMessage($response)
                ?: (string)($response['message'] ?? 'Код отправлен повторно'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function getRegistrationStatus(): array
    {
        if (Options::get('seo_api_key') === '') {
            throw new \RuntimeException('API key SEO PRO не сохранён');
        }

        $response = self::requestAuthorized('GET', '/api/external/shops/registration-status');
        if (!is_array($response)) {
            throw new \RuntimeException('SEO-сервис вернул некорректный статус регистрации');
        }

        $status = trim((string)($response['status'] ?? ''));
        if ($status !== '') {
            Options::set('seo_registration_status', $status);
        }

        if (!empty($response['privacy_policy_url'])) {
            Options::set('seo_privacy_policy_url', (string)$response['privacy_policy_url']);
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private static function buildRegisterPayload(
        string $contactEmail,
        string $contactPhone,
        ?string $shopName,
        array $policy
    ): array {
        $site = SeoRegistrationSiteHelper::collectSiteContext();
        $shopNameValue = trim($shopName ?? '') !== '' ? trim($shopName) : $site['shop_name'];
        if (mb_strlen($shopNameValue) < 3) {
            throw new \RuntimeException('Название магазина должно содержать не менее 3 символов');
        }

        $verification = (array)($policy['verification'] ?? []);
        $verificationEnabled = !empty($policy['bitrix_module_verification']['enabled']);

        $cmsMetadata = SeoRegistrationSiteHelper::buildCmsMetadata();
        if (!$verificationEnabled) {
            $cmsMetadata = SeoRegistrationSiteHelper::withBitrixLicenseKeyInCmsMetadata($cmsMetadata);
        }

        $payload = [
            'shop_name' => $shopNameValue,
            'shop_url' => SeoRegistrationSiteHelper::assertShopUrlForRegistration($site['shop_url']),
            'cms_type' => 'bitrix',
            'cms_metadata' => $cmsMetadata,
            'idempotency_key' => ModuleLicense::ensureRegisterIdempotencyKey(),
        ];

        $additionalDomains = SeoRegistrationSiteHelper::filterAdditionalDomains(
            $site['additional_domains'],
            $site['shop_host']
        );
        if ($additionalDomains !== []) {
            $payload['additional_domains'] = $additionalDomains;
        }

        if (($verification['email'] ?? true) !== false && $contactEmail !== '') {
            $payload['contact_email'] = $contactEmail;
        }
        if (($verification['phone'] ?? false) === true && $contactPhone !== '') {
            $payload['contact_phone'] = $contactPhone;
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $consents
     */
    private static function applyRegisterConsents(array &$payload, array $consents): void
    {
        $required = [
            'consent_terms_accepted' => 'Примите пользовательское соглашение',
            'consent_personal_data_accepted' => 'Дайте согласие на обработку персональных данных',
            'consent_cross_border_transfer_accepted' => 'Дайте согласие на трансграничную передачу данных',
        ];

        foreach ($required as $field => $message) {
            if (!self::isTruthyConsent($consents[$field] ?? null)) {
                throw new \RuntimeException($message);
            }
            $payload[$field] = true;
        }

        if (array_key_exists('consent_marketing_accepted', $consents)) {
            $payload['consent_marketing_accepted'] = self::isTruthyConsent($consents['consent_marketing_accepted']);
        }
    }

    private static function isTruthyConsent(mixed $value): bool
    {
        if ($value === true || $value === 1 || $value === '1') {
            return true;
        }

        if (is_string($value)) {
            return in_array(strtolower($value), ['true', 'y', 'yes', 'on'], true);
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private static function resolveRegistrationPolicy(): array
    {
        try {
            $response = self::getRegistrationPolicy();

            return self::normalizeRegistrationPolicy(is_array($response) ? $response : []);
        } catch (\Throwable) {
            $cached = self::getCachedRegistrationPolicy();

            return $cached !== [] ? $cached : [];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function getCachedRegistrationPolicy(): array
    {
        $cached = Options::get('seo_registration_policy_cache');
        if ($cached === '') {
            return [];
        }

        $policy = json_decode($cached, true);

        return is_array($policy) ? self::normalizeRegistrationPolicy($policy) : [];
    }

    /**
     * @param array<string, mixed> $response
     * @return array<string, mixed>
     */
    private static function normalizeRegistrationPolicy(array $response): array
    {
        if (isset($response['data']) && is_array($response['data'])) {
            return $response['data'];
        }

        return $response;
    }

    public static function maskSecret(string $secret): string
    {
        $secret = trim($secret);
        if ($secret === '') {
            return '';
        }

        $length = strlen($secret);
        if ($length <= 8) {
            return str_repeat('•', $length);
        }

        return substr($secret, 0, 4) . '...' . substr($secret, -4);
    }

    /**
     * @return array{type: string, value: string}
     */
    public static function revealAccessSecret(string $type): array
    {
        $type = trim($type);
        if ($type === 'seo_api_key') {
            $secret = Options::get('seo_api_key');
            if ($secret === '') {
                throw new \RuntimeException('API key SEO PRO не настроен');
            }

            return ['type' => $type, 'value' => $secret];
        }

        if ($type === 'organization_link_token') {
            $secret = Options::get('seo_organization_link_token');
            if ($secret === '') {
                throw new \RuntimeException('Organization link token не создан');
            }

            return ['type' => $type, 'value' => $secret];
        }

        throw new \RuntimeException('Неизвестный тип секрета');
    }

    /**
     * @param array<string, mixed> $registration
     */
    private static function isSecondaryShop(array $registration = []): bool
    {
        if (Options::get('seo_shop_connected_via_org_link') === 'Y') {
            return true;
        }

        if (!self::inferSecondaryShopFromRegistration($registration)) {
            return false;
        }

        Options::set('seo_shop_connected_via_org_link', 'Y');

        return true;
    }

    /**
     * Магазин подключён через add-shop: все обязательные каналы verify уже skipped на стороне org.
     *
     * @param array<string, mixed> $registration
     */
    private static function inferSecondaryShopFromRegistration(array $registration): bool
    {
        if ($registration === []) {
            return false;
        }

        $verification = (array)($registration['verification'] ?? []);
        $required = (array)($verification['required'] ?? []);
        if ($required === []) {
            return false;
        }

        foreach ($required as $channel) {
            $channel = (string)$channel;
            if ($channel === '') {
                continue;
            }
            if (($verification[$channel] ?? '') !== 'skipped') {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private static function requestPublic(string $method, string $path, ?array $payload = null): array
    {
        return SeoExternalService::requestPublicApi($method, $path, $payload);
    }

    /**
     * @return array<string, mixed>
     */
    private static function requestAuthorized(string $method, string $path, ?array $payload = null): array
    {
        $apiKey = Options::get('seo_api_key');
        if ($apiKey === '') {
            throw new \RuntimeException('API key SEO PRO не задан');
        }

        return SeoExternalService::requestApi($method, $path, $payload, $apiKey);
    }
}

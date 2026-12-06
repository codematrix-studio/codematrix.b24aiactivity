<?php

namespace Hardcode\AiContentGenerator\Controller;

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use CGroup;
use Hardcode\AiContentGenerator\Access\ModuleRightsSync;
use Hardcode\AiContentGenerator\Access\Permission;
use Hardcode\AiContentGenerator\Config\Options;
use Hardcode\AiContentGenerator\Helper\BillingPageUrl;
use Hardcode\AiContentGenerator\Helper\GeneratedHtmlSanitizer;
use Hardcode\AiContentGenerator\Helper\OutboundUrlGuard;
use Hardcode\AiContentGenerator\Helper\SecretRevealGuard;
use Hardcode\AiContentGenerator\License\ModuleLicense;
use Hardcode\AiContentGenerator\Service\AgentService;
use Hardcode\AiContentGenerator\Service\DashboardService;
use Hardcode\AiContentGenerator\Service\DocsWikiService;
use Hardcode\AiContentGenerator\Service\HistoryService;
use Hardcode\AiContentGenerator\Service\DirectoryLabelService;
use Hardcode\AiContentGenerator\Service\GenerationService;
use Hardcode\AiContentGenerator\Service\IblockCatalogService;
use Hardcode\AiContentGenerator\Service\AiProvider\AiProviderService;
use Hardcode\AiContentGenerator\Service\AiProvider\GigaChatAiProvider;
use Hardcode\AiContentGenerator\Service\OpenRouterService;
use Hardcode\AiContentGenerator\Service\PropertyMapService;
use Hardcode\AiContentGenerator\Service\QueueService;
use Hardcode\AiContentGenerator\Exception\SeoPaymentRequiredException;
use Hardcode\AiContentGenerator\Service\SeoBillingService;
use Hardcode\AiContentGenerator\Service\SeoExternalService;
use Hardcode\AiContentGenerator\Service\SeoJobProcessor;
use Hardcode\AiContentGenerator\Service\SeoModuleVerificationService;
use Hardcode\AiContentGenerator\Service\SeoPaymentProfileValidator;
use Hardcode\AiContentGenerator\Service\SeoRegistrationService;
use Hardcode\AiContentGenerator\Service\SystemService;

class AdminApi
{
    public static function handle(): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
        }

        try {
            if (!Loader::includeModule('hardcode.aicontentgenerator')) {
                throw new \RuntimeException('Модуль не установлен');
            }

            if (!check_bitrix_sessid()) {
                throw new \RuntimeException('Сессия истекла. Обновите страницу.');
            }

            \Hardcode\AiContentGenerator\Helper\SchemaService::ensureSchema();

            $action = (string)($_REQUEST['action'] ?? '');

            if ($action === 'seoBilling.downloadDocument') {
                self::seoBillingDownloadDocument();

                return;
            }

            if ($action === 'seoBilling.downloadBillingFile') {
                self::seoBillingDownloadBillingFile();

                return;
            }

            $response = match ($action) {
                'dashboard.get' => self::dashboardGet(),
                'system.status' => self::systemStatus(),
                'iblock.list' => self::iblockList(),
                'iblock.sections' => self::iblockSections(),
                'iblock.products' => self::iblockProducts(),
                'iblock.fields' => self::iblockFields(),
                'iblock.generationTargets' => self::iblockGenerationTargets(),
                'iblock.filterProperties' => self::filterProperties(),
                'propertyMap.get' => self::propertyMapGet(),
                'propertyMap.save' => self::propertyMapSave(),
                'openrouter.models' => self::openRouterModels(),
                'provider.models' => self::providerModels(),
                'settings.saveProvider' => self::settingsSaveProvider(),
                'settings.testProviderKey' => self::settingsTestProviderKey(),
                'settings.revealProviderSecret' => self::settingsRevealProviderSecret(),
                'settings.get' => self::settingsGet(),
                'settings.save' => self::settingsSave(),
                'settings.testKey' => self::settingsTestKey(),
                'groups.list' => self::groupsList(),
                'queue.list' => self::queueList(),
                'queue.items' => self::queueItems(),
                'queue.restart' => self::queueRestart(),
                'queue.restartItems' => self::queueRestartItems(),
                'queue.cancel' => self::queueCancel(),
                'queue.cancelItems' => self::queueCancelItems(),
                'queue.refreshStatus' => self::queueRefreshStatus(),
                'queue.previewResult' => self::queuePreviewResult(),
                'queue.previewSave' => self::queuePreviewSave(),
                'history.list' => self::historyList(),
                'history.filters' => self::historyFilters(),
                'docs.wikiTree' => self::docsWikiTree(),
                'generation.create' => self::generationCreate(),
                'generation.preview' => self::generationPreview(),
                'generation.preview.poll' => self::generationPreviewPoll(),
                'generation.estimate' => self::generationEstimate(),
                'generation.save' => self::generationSave(),
                'generation.status' => self::generationStatus(),
                'utility.sanitizeHtml' => self::utilitySanitizeHtml(),
                'seoBilling.overview' => self::seoBillingOverview(),
                'seoBilling.paymentProfilesList' => self::seoBillingPaymentProfilesList(),
                'seoBilling.paymentProfileGet' => self::seoBillingPaymentProfileGet(),
                'seoBilling.paymentProfileSave' => self::seoBillingPaymentProfileSave(),
                'seoBilling.paymentProfileArchive' => self::seoBillingPaymentProfileArchive(),
                'seoBilling.paymentProfileMakeDefault' => self::seoBillingPaymentProfileMakeDefault(),
                'seoBilling.requestBitrixBonus' => self::seoBillingRequestBitrixBonus(),
                'seoBilling.createOrder' => self::seoBillingCreateOrder(),
                'seoBilling.ordersList' => self::seoBillingOrdersList(),
                'seoBilling.orderGet' => self::seoBillingOrderGet(),
                'seoBilling.orderCancel' => self::seoBillingOrderCancel(),
                'seoBilling.documentFlowSnapshot' => self::seoBillingDocumentFlowSnapshot(),
                'seoBilling.documentFlowStatement' => self::seoBillingDocumentFlowStatement(),
                'seoBilling.paymentsList' => self::seoBillingPaymentsList(),
                'seoBilling.paymentGet' => self::seoBillingPaymentGet(),
                'seoBilling.acquiringPayment' => self::seoBillingAcquiringPayment(),
                'seoBilling.syncAcquiringPayment' => self::seoBillingSyncAcquiringPayment(),
                'seoAccess.get' => self::seoAccessGet(),
                'seoAccess.save' => self::seoAccessSave(),
                'seoAccess.testKey' => self::seoAccessTestKey(),
                'seoAccess.register' => self::seoAccessRegister(),
                'seoAccess.status' => self::seoAccessStatus(),
                'seoAccess.policy' => self::seoAccessPolicy(),
                'seoAccess.verifyEmail' => self::seoAccessVerifyEmail(),
                'seoAccess.verifyPhone' => self::seoAccessVerifyPhone(),
                'seoAccess.resendEmail' => self::seoAccessResendEmail(),
                'seoAccess.resendPhone' => self::seoAccessResendPhone(),
                'seoAccess.marketplaceSync' => self::seoAccessMarketplaceSync(),
                'seoAccess.moduleBind' => self::seoAccessModuleBind(),
                'seoAccess.createOrganizationLinkToken' => self::seoAccessCreateOrganizationLinkToken(),
                'seoAccess.revealSecret' => self::seoAccessRevealSecret(),
                'seoAccess.addShop' => self::seoAccessAddShop(),
                default => throw new \RuntimeException('Unknown action'),
            };

            echo json_encode(['success' => true, 'data' => $response], JSON_UNESCAPED_UNICODE);
        } catch (SeoPaymentRequiredException $e) {
            echo json_encode(array_merge(
                ['success' => false, 'error' => $e->getMessage()],
                $e->toApiPayload()
            ), JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            echo json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ], JSON_UNESCAPED_UNICODE);
        }

        die();
    }

    private static function systemStatus(): array
    {
        Permission::requireModuleAccess();
        HistoryService::syncMissingFromJobItems();

        return SystemService::getDbStatus();
    }

    private static function dashboardGet(): array
    {
        Permission::requireActivePage('dashboard');
        HistoryService::syncMissingFromJobItems();

        $filters = HistoryService::restrictFiltersForCurrentUser(HistoryService::parseFilters($_REQUEST));

        return [
            'stats' => DashboardService::getStats(),
            'chart' => DashboardService::getChart($filters),
            'historySynced' => HistoryService::getLastSyncCount(),
        ];
    }

    private static function iblockList(): array
    {
        Permission::requireActivePage('seo');

        return IblockCatalogService::getIblocksGroupedByType();
    }

    private static function iblockSections(): array
    {
        Permission::requireActivePage('seo');
        $iblockId = (int)($_REQUEST['iblockId'] ?? 0);

        return IblockCatalogService::getSectionsTree($iblockId);
    }

    private static function iblockProducts(): array
    {
        Permission::requireActivePage('seo');
        $iblockId = (int)($_REQUEST['iblockId'] ?? 0);
        $sectionIds = array_map('intval', (array)($_REQUEST['sectionIds'] ?? []));
        $filters = [
            'name' => (string)($_REQUEST['name'] ?? ''),
            'properties' => self::decodeRequestMap('properties'),
        ];

        return IblockCatalogService::getProducts($iblockId, $sectionIds, $filters);
    }

    private static function iblockFields(): array
    {
        Permission::requireActivePage('seo');
        $iblockId = (int)($_REQUEST['iblockId'] ?? 0);

        return IblockCatalogService::getElementFieldsAndProperties($iblockId);
    }

    private static function iblockGenerationTargets(): array
    {
        Permission::requireActivePage('seo');
        $iblockId = (int)($_REQUEST['iblockId'] ?? 0);

        return IblockCatalogService::getGenerationTargetOptions($iblockId);
    }

    private static function filterProperties(): array
    {
        Permission::requireActivePage('seo');
        $iblockId = (int)($_REQUEST['iblockId'] ?? 0);

        return IblockCatalogService::getFilterableProperties($iblockId);
    }

    private static function propertyMapGet(): array
    {
        Permission::requireActivePage('seo');
        $iblockId = (int)($_REQUEST['iblockId'] ?? 0);

        return self::buildPropertyMapResponse($iblockId);
    }

    private static function propertyMapSave(): array
    {
        Permission::requireActivePage('seo');
        $iblockId = (int)($_REQUEST['iblockId'] ?? 0);
        if ($iblockId <= 0) {
            throw new \RuntimeException('Не выбран инфоблок для сохранения сопоставления');
        }

        $map = PropertyMapService::normalizeMapInput(self::decodeRequestMap('map'));
        PropertyMapService::saveMap($iblockId, $map);
        DirectoryLabelService::saveLabelFieldMap($iblockId, self::decodeRequestMap('directoryLabels'));

        return self::buildPropertyMapResponse($iblockId);
    }

    /**
     * @return array<string, mixed>
     */
    private static function buildPropertyMapResponse(int $iblockId): array
    {
        return [
            'map' => PropertyMapService::getMap($iblockId),
            'directoryLabels' => DirectoryLabelService::getLabelFieldMap($iblockId),
            'directoryProperties' => DirectoryLabelService::getDirectoryPropertiesMetadata($iblockId),
        ];
    }

    private static function openRouterModels(): array
    {
        Permission::requireActivePage('seo');
        Permission::requireAiProviderAccess('openrouter');
        AiProviderService::requireConfigured('openrouter');

        return AiProviderService::get('openrouter')->getModels();
    }

    private static function providerModels(): array
    {
        Permission::requireActivePage('seo');
        $providerId = trim((string)($_REQUEST['provider'] ?? ''));
        if ($providerId === '') {
            throw new \RuntimeException('Не указан провайдер');
        }
        Permission::requireAiProviderAccess($providerId);
        AiProviderService::requireConfigured($providerId);

        return AiProviderService::get($providerId)->getModels();
    }

    private static function settingsSaveProvider(): array
    {
        Permission::requireActivePage('settings');
        $providerId = trim((string)($_REQUEST['provider'] ?? ''));
        if ($providerId === '') {
            throw new \RuntimeException('Не указан провайдер');
        }

        AiProviderService::saveProviderSettings($providerId, $_REQUEST);

        if (isset($_REQUEST['ai_token_limit'])) {
            Options::set('ai_token_limit', (string)max(0, (int)$_REQUEST['ai_token_limit']));
        }
        if (isset($_REQUEST['ai_timeout'])) {
            Options::set('ai_timeout', (string)max(10, (int)$_REQUEST['ai_timeout']));
        }
        if (isset($_REQUEST['openrouter_history_days'])) {
            Options::set('openrouter_history_days', (string)max(1, (int)$_REQUEST['openrouter_history_days']));
        }

        return ['saved' => true, 'provider' => AiProviderService::get($providerId)->getSettingsState()];
    }

    private static function settingsTestProviderKey(): array
    {
        Permission::requireActivePage('settings');
        $providerId = trim((string)($_REQUEST['provider'] ?? ''));
        if ($providerId === '') {
            throw new \RuntimeException('Не указан провайдер');
        }

        $key = (string)($_REQUEST['api_key'] ?? '');
        if ($key === '***' || $key === '') {
            $key = Options::get($providerId . '_api_key');
        }

        if (isset($_REQUEST['base_url']) && trim((string)$_REQUEST['base_url']) !== '') {
            $baseUrl = rtrim(trim((string)$_REQUEST['base_url']), '/');
            OutboundUrlGuard::assertUrlAllowed($baseUrl, true);
            Options::set($providerId . '_base_url', $baseUrl);
        }
        if ($providerId === 'gigachat' && isset($_REQUEST['scope'])) {
            Options::set('gigachat_scope', trim((string)$_REQUEST['scope']));
        }
        if ($providerId === 'gigachat' && array_key_exists('disable_ssl_verify', $_REQUEST)) {
            Permission::requireBitrixAdmin();
            $disable = filter_var($_REQUEST['disable_ssl_verify'], FILTER_VALIDATE_BOOLEAN)
                || $_REQUEST['disable_ssl_verify'] === '1'
                || $_REQUEST['disable_ssl_verify'] === 'Y';
            Options::set('gigachat_disable_ssl_verify', $disable ? 'Y' : 'N');
        }

        OutboundUrlGuard::assertProxySettingsAllowed($_REQUEST, true);
        AiProviderService::setProxyOverride($providerId, $_REQUEST);
        try {
            $provider = AiProviderService::get($providerId);
            $provider->validateKey($key);

            return [
                'valid' => true,
                'balance' => $provider->getBalance($key),
            ];
        } finally {
            AiProviderService::clearProxyOverride($providerId);
        }
    }

    private static function settingsRevealProviderSecret(): array
    {
        Permission::requireActivePage('settings');
        SecretRevealGuard::requireAdminAndRateLimit('settings.revealProviderSecret');
        $providerId = trim((string)($_REQUEST['provider'] ?? ''));
        if ($providerId === '') {
            throw new \RuntimeException('Не указан провайдер');
        }

        return AiProviderService::revealSecret($providerId);
    }

    private static function settingsGet(): array
    {
        Permission::requireActivePage('settings');
        $options = Options::getAll();
        $hasKey = $options['openrouter_api_key_configured'];
        $options['openrouter_api_key'] = $hasKey ? '***' : '';
        $hasSeoKey = $options['seo_api_key_configured'];
        $options['seo_api_key'] = $hasSeoKey ? '***' : '';
        $options = array_merge($options, AiProviderService::getAllSettingsState());
        $options['shareware'] = ModuleLicense::getSharewareInfo();
        $options['can_use_seo_pro'] = Permission::canUseSeoPro();
        $options['can_use_provider'] = Permission::canUseProvider();
        $options['can_access_settings'] = true;
        $options['is_bitrix_admin'] = Permission::isBitrixAdmin();
        $options['can_manage_module_access'] = Permission::isBitrixAdmin();
        $options['allow_internal_outbound_urls'] = Options::getBool('allow_internal_outbound_urls', false);

        foreach (AiProviderService::getAllSettingsState()['providers'] as $providerId => $state) {
            if (!empty($state['configured'])) {
                try {
                    $options['provider_balances'][$providerId] = AiProviderService::get($providerId)->getBalance();
                } catch (\Throwable $e) {
                    $options['provider_balances'][$providerId] = ['error' => $e->getMessage()];
                }
            }
        }

        if ($hasKey) {
            $options['openrouter_balance'] = $options['provider_balances']['openrouter'] ?? null;
        } else {
            $options['openrouter_balance'] = null;
        }

        return $options;
    }

    private static function generationStatus(): array
    {
        Permission::requireActivePage('seo');

        $hasKey = Options::get('openrouter_api_key') !== '';
        $hasSeoKey = Options::get('seo_api_key') !== '';
        $seoProActive = SeoRegistrationService::isSeoProActive();

        $lang = defined('LANGUAGE_ID') ? LANGUAGE_ID : 'ru';

        $seoContext = null;
        if ($seoProActive) {
            try {
                $seoContext = SeoBillingService::getSeoCatalogContext();
            } catch (\Throwable) {
                $seoContext = null;
            }
        }

        return [
            'openrouter_api_key_configured' => $hasKey,
            'openrouter_api_key' => $hasKey ? '***' : '',
            'seo_api_key_configured' => $hasSeoKey,
            'seo_pro_configured' => $seoProActive,
            'seo_pro_active' => $seoProActive,
            'registration_pending_verification' => $hasSeoKey && !$seoProActive,
            'can_use_seo_pro' => Permission::canUseSeoPro(),
            'can_use_provider' => Permission::canUseProvider(),
            'ai_providers' => AiProviderService::getAvailableForUser(),
            'can_access_settings' => Permission::canAccessPage('settings'),
            'can_access_seo_billing' => Permission::canAccessPage('seo_billing'),
            'billingUrl' => BillingPageUrl::app($lang),
            'seo_wallet' => $seoContext['wallet'] ?? null,
            'seo_generation_balances' => $seoContext['wallet'] ?? null,
            'seo_pipelines' => $seoContext['pipelines'] ?? [],
            'default_pipeline_code' => $seoContext['default_pipeline_code'] ?? SeoExternalService::PIPELINE,
            'default_pipeline_version' => $seoContext['default_pipeline_version']
                ?? SeoExternalService::getResolvedPipelineVersion(),
            'seo_pipeline_version' => $seoContext['default_pipeline_version']
                ?? SeoExternalService::getResolvedPipelineVersion(),
            'seo_offers' => $seoContext['offers'] ?? [],
        ];
    }

    private static function requireSeoBillingAccess(): void
    {
        Permission::requireActivePage('seo_billing');
        if (!SeoRegistrationService::isSeoProActive()) {
            if (Options::get('seo_api_key') !== '' && !SeoRegistrationService::isRegistrationActive()) {
                throw new \RuntimeException(
                    'Подтвердите регистрацию на вкладке «Доступ» (email/SMS), чтобы использовать биллинг SEO PRO.'
                );
            }

            throw new \RuntimeException('SEO PRO не настроен. Подключите API key на вкладке «Доступ» в разделе «Биллинг SEO PRO».');
        }
    }

    private static function requireSeoAccessManagement(): void
    {
        Permission::requireActiveModule();
        if (!Permission::canAccessPage('seo_billing') && !Permission::canAccessPage('seo')) {
            throw new \RuntimeException('Доступ к разделу запрещён');
        }
    }

    private static function seoAccessGet(): array
    {
        self::requireSeoAccessManagement();
        ModuleLicense::ensureRegisterIdempotencyKey();

        return SeoRegistrationService::getAccessState();
    }

    private static function seoAccessSave(): array
    {
        self::requireSeoAccessManagement();

        if (isset($_REQUEST['seo_api_base_url'])) {
            $seoBaseUrl = rtrim(trim((string)$_REQUEST['seo_api_base_url']), '/');
            if ($seoBaseUrl !== '') {
                OutboundUrlGuard::assertUrlAllowed($seoBaseUrl, true);
            }
            Options::set('seo_api_base_url', $seoBaseUrl);
        }

        if (isset($_REQUEST['seo_api_key'])) {
            $seoKey = trim((string)$_REQUEST['seo_api_key']);
            if ($seoKey !== '' && $seoKey !== '***') {
                Options::set('seo_api_key', $seoKey);
            }
        }

        if (isset($_REQUEST['seo_pro_allowed_groups'])) {
            Options::setGroupIds('seo_pro_allowed_groups', (array)$_REQUEST['seo_pro_allowed_groups']);
        }

        return ['saved' => true, 'access' => SeoRegistrationService::getAccessState()];
    }

    private static function seoAccessTestKey(): array
    {
        self::requireSeoAccessManagement();
        $key = (string)($_REQUEST['seo_api_key'] ?? '');
        if ($key === '***' || $key === '') {
            $key = Options::get('seo_api_key');
        }
        if (isset($_REQUEST['seo_api_base_url']) && trim((string)$_REQUEST['seo_api_base_url']) !== '') {
            $seoBaseUrl = rtrim(trim((string)$_REQUEST['seo_api_base_url']), '/');
            OutboundUrlGuard::assertUrlAllowed($seoBaseUrl, true);
            Options::set('seo_api_base_url', $seoBaseUrl);
        }
        SeoExternalService::validateKey($key);

        return ['valid' => true];
    }

    private static function seoAccessRegister(): array
    {
        self::requireSeoAccessManagement();

        return SeoRegistrationService::register(
            (string)($_REQUEST['contact_email'] ?? ''),
            (string)($_REQUEST['contact_phone'] ?? ''),
            isset($_REQUEST['shop_name']) ? (string)$_REQUEST['shop_name'] : null,
            isset($_REQUEST['captcha_token']) ? (string)$_REQUEST['captcha_token'] : null,
            [
                'consent_terms_accepted' => $_REQUEST['consent_terms_accepted'] ?? null,
                'consent_personal_data_accepted' => $_REQUEST['consent_personal_data_accepted'] ?? null,
                'consent_cross_border_transfer_accepted' => $_REQUEST['consent_cross_border_transfer_accepted'] ?? null,
                'consent_marketing_accepted' => $_REQUEST['consent_marketing_accepted'] ?? null,
            ]
        );
    }

    private static function seoAccessStatus(): array
    {
        self::requireSeoAccessManagement();

        return ['registration' => SeoRegistrationService::getRegistrationStatus()];
    }

    private static function seoAccessPolicy(): array
    {
        self::requireSeoAccessManagement();

        return ['policy' => SeoRegistrationService::getRegistrationPolicy()];
    }

    private static function seoAccessVerifyEmail(): array
    {
        self::requireSeoAccessManagement();

        return SeoRegistrationService::verifyEmail((string)($_REQUEST['code'] ?? ''));
    }

    private static function seoAccessVerifyPhone(): array
    {
        self::requireSeoAccessManagement();

        return SeoRegistrationService::verifyPhone((string)($_REQUEST['code'] ?? ''));
    }

    private static function seoAccessResendEmail(): array
    {
        self::requireSeoAccessManagement();

        return SeoRegistrationService::resendEmail(
            isset($_REQUEST['captcha_token']) ? (string)$_REQUEST['captcha_token'] : null
        );
    }

    private static function seoAccessResendPhone(): array
    {
        self::requireSeoAccessManagement();

        return SeoRegistrationService::resendPhone(
            isset($_REQUEST['captcha_token']) ? (string)$_REQUEST['captcha_token'] : null
        );
    }

    private static function seoAccessMarketplaceSync(): array
    {
        self::requireSeoAccessManagement();

        $domain = isset($_REQUEST['domain']) ? trim((string)$_REQUEST['domain']) : null;

        return SeoModuleVerificationService::marketplaceSync($domain !== '' ? $domain : null);
    }

    private static function seoAccessModuleBind(): array
    {
        self::requireSeoAccessManagement();

        return SeoModuleVerificationService::moduleBind();
    }

    private static function seoAccessCreateOrganizationLinkToken(): array
    {
        self::requireSeoAccessManagement();

        return SeoModuleVerificationService::createOrganizationLinkToken();
    }

    private static function seoAccessRevealSecret(): array
    {
        self::requireSeoAccessManagement();
        SecretRevealGuard::requireAdminAndRateLimit('seoAccess.revealSecret');

        return SeoRegistrationService::revealAccessSecret((string)($_REQUEST['type'] ?? ''));
    }

    private static function seoAccessAddShop(): array
    {
        self::requireSeoAccessManagement();

        return SeoModuleVerificationService::addShop(
            (string)($_REQUEST['organization_link_token'] ?? ''),
            isset($_REQUEST['shop_name']) ? (string)$_REQUEST['shop_name'] : null,
            isset($_REQUEST['contact_email']) ? (string)$_REQUEST['contact_email'] : null,
            isset($_REQUEST['contact_phone']) ? (string)$_REQUEST['contact_phone'] : null,
            isset($_REQUEST['captcha_token']) ? (string)$_REQUEST['captcha_token'] : null
        );
    }

    private static function seoBillingOverview(): array
    {
        self::requireSeoBillingAccess();

        $context = SeoBillingService::getSeoCatalogContext();
        $catalog = $context['catalog'];

        $paymentProfiles = [];
        try {
            $paymentProfiles = SeoBillingService::listPaymentProfiles();
        } catch (\Throwable $e) {
            $paymentProfiles = ['load_error' => $e->getMessage()];
        }

        return [
            'configured' => true,
            'catalog' => $catalog,
            'wallet' => $context['wallet'],
            'balances' => $context['wallet'],
            'tariffs' => $context['offers'],
            'offers' => $context['offers'],
            'pipelines' => $context['pipelines'],
            'paymentProfiles' => is_array($paymentProfiles) && !isset($paymentProfiles['load_error'])
                ? $paymentProfiles
                : [],
            'payment_profiles_error' => is_array($paymentProfiles) && isset($paymentProfiles['load_error'])
                ? (string)$paymentProfiles['load_error']
                : null,
            'default_pipeline_code' => $context['default_pipeline_code'],
            'default_pipeline_version' => $context['default_pipeline_version'],
            'minimum_deposit' => SeoBillingService::getMinimumDeposit(),
            'catalog_meta' => SeoBillingService::getCatalogMeta(),
        ];
    }

    private static function seoBillingPaymentProfilesList(): array
    {
        self::requireSeoBillingAccess();

        return ['profiles' => SeoBillingService::listPaymentProfiles()];
    }

    private static function seoBillingPaymentProfileGet(): array
    {
        self::requireSeoBillingAccess();

        $profileId = trim((string)($_REQUEST['profileId'] ?? ''));
        if ($profileId === '') {
            throw new \RuntimeException('Не указан ID профиля');
        }

        return ['profile' => SeoBillingService::getPaymentProfile($profileId)];
    }

    private static function seoBillingPaymentProfileSave(): array
    {
        self::requireSeoBillingAccess();

        $fields = self::decodeRequestMap('fields');
        if ($fields === []) {
            $fields = self::decodeRequestMap('profile');
        }
        if ($fields === []) {
            throw new \RuntimeException('Не переданы данные профиля');
        }

        $profileId = trim((string)($_REQUEST['profileId'] ?? $fields['id'] ?? ''));
        $type = (string)($fields['type'] ?? SeoPaymentProfileValidator::TYPE_LEGAL);
        $fields = SeoPaymentProfileValidator::sanitize($fields);
        SeoPaymentProfileValidator::assertValid($fields, $type);

        if ($profileId !== '') {
            unset($fields['id'], $fields['type']);

            return ['profile' => SeoBillingService::updatePaymentProfile($profileId, $fields)];
        }

        return ['profile' => SeoBillingService::createPaymentProfile($fields)];
    }

    private static function seoBillingPaymentProfileArchive(): array
    {
        self::requireSeoBillingAccess();

        $profileId = trim((string)($_REQUEST['profileId'] ?? ''));
        if ($profileId === '') {
            throw new \RuntimeException('Не указан ID профиля');
        }

        return ['profile' => SeoBillingService::archivePaymentProfile($profileId)];
    }

    private static function seoBillingPaymentProfileMakeDefault(): array
    {
        self::requireSeoBillingAccess();

        $profileId = trim((string)($_REQUEST['profileId'] ?? ''));
        if ($profileId === '') {
            throw new \RuntimeException('Не указан ID профиля');
        }

        return ['profile' => SeoBillingService::makeDefaultPaymentProfile($profileId)];
    }

    private static function seoBillingRequestBitrixBonus(): array
    {
        self::requireSeoBillingAccess();

        if (!ModuleLicense::isLicensed()) {
            throw new \RuntimeException('Бонус доступен только при лицензии модуля (не демо)');
        }

        if (!SeoModuleVerificationService::isPurchaseBonusEligible()) {
            throw new \RuntimeException('Бонус за покупку модуля доступен после подтверждения покупки в маркетплейсе');
        }

        return ['bonus' => SeoBillingService::requestBitrixModulePurchaseBonusIfEligible()];
    }

    private static function seoBillingCreateOrder(): array
    {
        self::requireSeoBillingAccess();

        $order = self::decodeRequestMap('order');
        if ($order === []) {
            throw new \RuntimeException('Не переданы параметры заказа');
        }

        if (empty($order['idempotency_key'])) {
            $order['idempotency_key'] = 'hcaig-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4));
        }
        unset($order['pipeline_code'], $order['pipeline_version']);

        $quantity = (int)($order['quantity'] ?? 0);
        if ($quantity <= 0) {
            throw new \RuntimeException('Укажите количество генераций в пакете');
        }
        $order['quantity'] = $quantity;

        if (!empty($order['save_payment_profile'])) {
            $order['save_payment_profile'] = true;
        } else {
            unset($order['save_payment_profile'], $order['save_payer_legal']);
        }

        SeoBillingService::validateOrderMinimumDeposit($order);

        $payerType = (string)($order['payer_type'] ?? '');
        if ($payerType === 'individual' && empty($order['payment_method'])) {
            $order['payment_method'] = 'tbank_acquiring';
        }

        return ['order' => SeoBillingService::createGenerationOrder($order)];
    }

    private static function seoBillingOrdersList(): array
    {
        self::requireSeoBillingAccess();

        $query = [];
        if (isset($_REQUEST['status']) && (string)$_REQUEST['status'] !== '') {
            $query['status'] = preg_replace('/[^a-z0-9_-]/i', '', (string)$_REQUEST['status']);
        }
        if (isset($_REQUEST['page']) && (string)$_REQUEST['page'] !== '') {
            $query['page'] = max(1, (int)$_REQUEST['page']);
        }
        if (isset($_REQUEST['per_page']) && (string)$_REQUEST['per_page'] !== '') {
            $query['per_page'] = max(1, min(100, (int)$_REQUEST['per_page']));
        }

        return ['orders' => SeoBillingService::listGenerationOrders($query)];
    }

    private static function seoBillingOrderGet(): array
    {
        self::requireSeoBillingAccess();

        $orderId = trim((string)($_REQUEST['orderId'] ?? ''));
        if ($orderId === '') {
            throw new \RuntimeException('Не указан ID заказа');
        }

        return [
            'order' => SeoBillingService::getGenerationOrder($orderId),
            'documents' => SeoBillingService::getOrderDocuments($orderId),
        ];
    }

    private static function seoBillingOrderCancel(): array
    {
        self::requireSeoBillingAccess();

        $orderId = trim((string)($_REQUEST['orderId'] ?? ''));
        if ($orderId === '') {
            throw new \RuntimeException('Не указан ID заказа');
        }

        return [
            'order' => SeoBillingService::cancelGenerationOrder(
                $orderId,
                trim((string)($_REQUEST['reason'] ?? ''))
            ),
        ];
    }

    private static function seoBillingDownloadDocument(): void
    {
        self::requireSeoBillingAccess();

        $orderId = trim((string)($_REQUEST['orderId'] ?? ''));
        $documentId = trim((string)($_REQUEST['documentId'] ?? ''));
        if ($orderId === '' || $documentId === '') {
            throw new \RuntimeException('Не указан заказ или документ');
        }

        $file = SeoBillingService::downloadDocument($orderId, $documentId);

        self::outputBillingBinary($file);
    }

    private static function seoBillingDownloadBillingFile(): void
    {
        self::requireSeoBillingAccess();

        $kind = trim((string)($_REQUEST['kind'] ?? ''));
        $documentId = trim((string)($_REQUEST['documentId'] ?? ''));
        $orderId = trim((string)($_REQUEST['orderId'] ?? ''));
        $format = trim((string)($_REQUEST['format'] ?? 'pdf'));

        if ($kind === 'order') {
            if ($orderId === '' || $documentId === '') {
                throw new \RuntimeException('Не указан заказ или документ');
            }
            $file = SeoBillingService::downloadDocument($orderId, $documentId);
        } elseif ($documentId === '') {
            throw new \RuntimeException('Не указан документ');
        } else {
            $file = match ($kind) {
                'accounting' => SeoBillingService::downloadAccountingDocument($documentId),
                'upd' => SeoBillingService::downloadUpdDocument($documentId),
                'monthly_report' => SeoBillingService::downloadMonthlyReport($documentId, $format),
                default => throw new \RuntimeException('Неизвестный тип файла'),
            };
        }

        self::outputBillingBinary($file);
    }

    /**
     * @param array{body: string, contentType: string, filename: string} $file
     */
    private static function outputBillingBinary(array $file): void
    {
        while (ob_get_level()) {
            ob_end_clean();
        }

        $filename = (string)($file['filename'] ?? 'document');
        $safeFilename = preg_replace('/[^\w.\-() ]+/u', '_', $filename) ?: 'document';

        header('Content-Type: ' . $file['contentType']);
        header(
            'Content-Disposition: attachment; filename="' . str_replace('"', '', $safeFilename) . '"'
        );
        header('Content-Length: ' . strlen($file['body']));
        echo $file['body'];
        die();
    }

    private static function seoBillingDocumentFlowSnapshot(): array
    {
        self::requireSeoBillingAccess();

        $query = [];
        if (isset($_REQUEST['locale']) && (string)$_REQUEST['locale'] !== '') {
            $query['locale'] = preg_replace('/[^a-z]/i', '', (string)$_REQUEST['locale']);
        }
        if (isset($_REQUEST['payment_profile_id']) && (string)$_REQUEST['payment_profile_id'] !== '') {
            $query['payment_profile_id'] = trim((string)$_REQUEST['payment_profile_id']);
        }

        return ['snapshot' => SeoBillingService::getDocumentFlowSnapshot($query)];
    }

    private static function seoBillingDocumentFlowStatement(): array
    {
        self::requireSeoBillingAccess();

        $from = trim((string)($_REQUEST['from'] ?? ''));
        $to = trim((string)($_REQUEST['to'] ?? ''));
        if ($from === '' || $to === '') {
            throw new \RuntimeException('Укажите период from и to');
        }

        $query = [];
        if (isset($_REQUEST['locale']) && (string)$_REQUEST['locale'] !== '') {
            $query['locale'] = preg_replace('/[^a-z]/i', '', (string)$_REQUEST['locale']);
        }
        if (isset($_REQUEST['payment_profile_id']) && (string)$_REQUEST['payment_profile_id'] !== '') {
            $query['payment_profile_id'] = trim((string)$_REQUEST['payment_profile_id']);
        }

        return ['statement' => SeoBillingService::getDocumentFlowStatement($from, $to, $query)];
    }

    private static function seoBillingPaymentsList(): array
    {
        self::requireSeoBillingAccess();

        $query = [];
        if (isset($_REQUEST['payment_profile_id']) && (string)$_REQUEST['payment_profile_id'] !== '') {
            $query['payment_profile_id'] = trim((string)$_REQUEST['payment_profile_id']);
        }
        if (isset($_REQUEST['order_id']) && (string)$_REQUEST['order_id'] !== '') {
            $query['order_id'] = trim((string)$_REQUEST['order_id']);
        }

        return ['payments' => SeoBillingService::listPayments($query)];
    }

    private static function seoBillingPaymentGet(): array
    {
        self::requireSeoBillingAccess();

        $paymentId = trim((string)($_REQUEST['paymentId'] ?? ''));
        if ($paymentId === '') {
            throw new \RuntimeException('Не указан ID оплаты');
        }

        return ['payment' => SeoBillingService::getPayment($paymentId)];
    }

    private static function seoBillingAcquiringPayment(): array
    {
        self::requireSeoBillingAccess();

        $orderId = trim((string)($_REQUEST['orderId'] ?? ''));
        if ($orderId === '') {
            throw new \RuntimeException('Не указан ID заказа');
        }

        $payload = [];
        if (self::requestBool('force_new', false)) {
            $payload['force_new'] = true;
        }

        return ['order' => SeoBillingService::createAcquiringPayment($orderId, $payload)];
    }

    private static function seoBillingSyncAcquiringPayment(): array
    {
        self::requireSeoBillingAccess();

        $orderId = trim((string)($_REQUEST['orderId'] ?? ''));
        if ($orderId === '') {
            throw new \RuntimeException('Не указан ID заказа');
        }

        return ['order' => SeoBillingService::syncAcquiringPayment($orderId)];
    }

    private static function settingsSave(): array
    {
        Permission::requireActivePage('settings');

        $fields = [
            'openrouter_history_days', 'openrouter_timeout',
            'agent_interval', 'agent_batch_size', 'agent_max_jobs',
            'agent_retry_count', 'agent_retry_delay', 'agent_on_error',
            'default_product_filters',
        ];

        $agentSettingsChanged = false;

        foreach ($fields as $field) {
            if (isset($_REQUEST[$field])) {
                $value = (string)$_REQUEST[$field];
                if ($field === 'agent_batch_size') {
                    $value = (string)Options::normalizeAgentBatchSize((int)$_REQUEST[$field]);
                }
                Options::set($field, $value);
                if (str_starts_with($field, 'agent_')) {
                    $agentSettingsChanged = true;
                }
            }
        }

        if (isset($_REQUEST['agent_enabled'])) {
            Options::set('agent_enabled', (string)$_REQUEST['agent_enabled'] === 'Y' ? 'Y' : 'N');
            $agentSettingsChanged = true;
        }

        if ($agentSettingsChanged) {
            AgentService::syncFromOptions();
            AgentService::wakeAgent();
        }

        if (isset($_REQUEST['openrouter_api_key'])) {
            $key = trim((string)$_REQUEST['openrouter_api_key']);
            if ($key !== '' && $key !== '***') {
                Options::set('openrouter_api_key', $key);
            }
        }

        if (isset($_REQUEST['openrouter_allowed_groups'])) {
            Options::setGroupIds('openrouter_allowed_groups', (array)$_REQUEST['openrouter_allowed_groups']);
        }

        if (isset($_REQUEST['seo_pro_allowed_groups'])) {
            Options::setGroupIds('seo_pro_allowed_groups', (array)$_REQUEST['seo_pro_allowed_groups']);
        }

        if (isset($_REQUEST['module_access_groups'])) {
            Permission::requireBitrixAdmin();
            Options::setGroupIds('module_access_groups', (array)$_REQUEST['module_access_groups']);
            ModuleRightsSync::syncFromOptions();
        }

        foreach (array_keys(Permission::PAGES) as $pageId) {
            $key = 'page_access_' . $pageId;
            if (isset($_REQUEST[$key])) {
                Permission::requireBitrixAdmin();
                Options::setGroupIds($key, (array)$_REQUEST[$key]);
            }
        }

        if (isset($_REQUEST['allow_internal_outbound_urls'])) {
            Permission::requireBitrixAdmin();
            Options::set(
                'allow_internal_outbound_urls',
                filter_var($_REQUEST['allow_internal_outbound_urls'], FILTER_VALIDATE_BOOLEAN)
                || $_REQUEST['allow_internal_outbound_urls'] === '1'
                || $_REQUEST['allow_internal_outbound_urls'] === 'Y'
                    ? 'Y'
                    : 'N'
            );
        }

        if (isset($_REQUEST['ai_token_limit'])) {
            Options::set('ai_token_limit', (string)max(0, (int)$_REQUEST['ai_token_limit']));
        }

        return ['saved' => true];
    }

    private static function settingsTestKey(): array
    {
        Permission::requireActivePage('settings');
        $key = (string)($_REQUEST['openrouter_api_key'] ?? '');
        if ($key === '***' || $key === '') {
            $key = Options::get('openrouter_api_key');
        }
        OpenRouterService::validateKey($key);

        $balance = null;
        try {
            $balance = OpenRouterService::getAccountBalance($key);
        } catch (\Throwable $e) {
            $balance = ['error' => $e->getMessage()];
        }

        return ['valid' => true, 'balance' => $balance];
    }

    private static function groupsList(): array
    {
        Permission::requireActiveModule();
        if (!Permission::canAccessPage('settings') && !Permission::canAccessPage('seo_billing')) {
            throw new \RuntimeException('Доступ к разделу запрещён');
        }
        $groups = [];
        $rs = CGroup::GetList('c_sort', 'asc', ['ACTIVE' => 'Y']);
        while ($group = $rs->Fetch()) {
            $groups[] = [
                'id' => (int)$group['ID'],
                'name' => (string)$group['NAME'],
            ];
        }

        return $groups;
    }

    private static function queueList(): array
    {
        Permission::requireActivePage('queue');

        $status = (string)($_REQUEST['status'] ?? '');
        $page = max(1, (int)($_REQUEST['page'] ?? 1));
        $pageSize = max(1, min(100, (int)($_REQUEST['pageSize'] ?? QueueService::DEFAULT_PAGE_SIZE)));

        return QueueService::getJobs($status !== '' ? $status : null, $page, $pageSize);
    }

    private static function queueItems(): array
    {
        Permission::requireActivePage('queue');

        $jobIdRaw = (string)($_REQUEST['jobId'] ?? '');
        $jobId = (int)str_replace('job-', '', $jobIdRaw);
        if ($jobId <= 0) {
            throw new \RuntimeException('Не указано задание');
        }

        $iblockId = (int)($_REQUEST['iblockId'] ?? 0);
        if ($iblockId <= 0) {
            $connection = Application::getConnection();
            $row = $connection->query('SELECT IBLOCK_ID FROM hcaig_jobs WHERE ID = ' . $jobId . ' LIMIT 1')->fetch();
            $iblockId = (int)($row['IBLOCK_ID'] ?? 0);
        }

        return [
            'items' => QueueService::getJobItems($jobId, null, $iblockId),
        ];
    }

    private static function queueRestart(): array
    {
        Permission::requireActivePage('queue');
        $ids = array_map(static fn($id) => (int)str_replace('job-', '', (string)$id), (array)($_REQUEST['ids'] ?? []));
        QueueService::restartJobs($ids);

        return ['restarted' => $ids];
    }

    private static function queueRestartItems(): array
    {
        Permission::requireActivePage('queue');
        $ids = array_map('intval', (array)($_REQUEST['ids'] ?? []));
        QueueService::restartJobItems($ids);

        return ['restarted' => $ids];
    }

    private static function queueCancel(): array
    {
        Permission::requireActivePage('queue');
        $ids = array_map(static fn($id) => (int)str_replace('job-', '', (string)$id), (array)($_REQUEST['ids'] ?? []));
        QueueService::cancelJobs($ids);

        return ['cancelled' => $ids];
    }

    private static function queueCancelItems(): array
    {
        Permission::requireActivePage('queue');
        QueueService::cancelJobItems(array_map('intval', (array)($_REQUEST['ids'] ?? [])));

        return ['cancelled' => true];
    }

    private static function queueRefreshStatus(): array
    {
        Permission::requireActivePage('queue');

        SeoJobProcessor::tick();

        $connection = Application::getConnection();
        $rs = $connection->query(
            "SELECT ID FROM hcaig_jobs WHERE STATUS IN ('pending', 'running') ORDER BY ID ASC"
        );
        $refreshed = 0;
        while ($row = $rs->fetch()) {
            QueueService::recalculateJobProgressPublic((int)$row['ID']);
            $refreshed++;
        }

        return ['refreshed' => $refreshed];
    }

    private static function queuePreviewResult(): array
    {
        Permission::requireActivePage('queue');

        $jobIdRaw = (string)($_REQUEST['jobId'] ?? '');
        $jobId = (int)str_replace('job-', '', $jobIdRaw);
        $itemId = (int)($_REQUEST['itemId'] ?? 0);
        if ($jobId <= 0 || $itemId <= 0) {
            throw new \RuntimeException('Не указано задание предпросмотра');
        }

        return QueueService::getPreviewResult($jobId, $itemId);
    }

    private static function queuePreviewSave(): array
    {
        Permission::requireActivePage('queue');

        $jobIdRaw = (string)($_REQUEST['jobId'] ?? '');
        $jobId = (int)str_replace('job-', '', $jobIdRaw);
        $itemId = (int)($_REQUEST['itemId'] ?? 0);
        if ($jobId <= 0 || $itemId <= 0) {
            throw new \RuntimeException('Не указано задание предпросмотра');
        }

        return QueueService::savePreviewResult($jobId, $itemId);
    }

    private static function utilitySanitizeHtml(): array
    {
        Permission::requireModuleAccess();

        $html = (string)($_REQUEST['html'] ?? '');

        return [
            'html' => GeneratedHtmlSanitizer::sanitize($html),
        ];
    }

    private static function historyList(): array
    {
        Permission::requireActivePage('dashboard');

        $page = max(1, (int)($_REQUEST['page'] ?? 1));
        $pageSize = max(1, min(100, (int)($_REQUEST['pageSize'] ?? HistoryService::DEFAULT_PAGE_SIZE)));

        return HistoryService::getList(
            HistoryService::restrictFiltersForCurrentUser(HistoryService::parseFilters($_REQUEST)),
            $page,
            $pageSize
        );
    }

    private static function historyFilters(): array
    {
        Permission::requireActivePage('dashboard');

        return HistoryService::getFilterOptions();
    }

    private static function docsWikiTree(): array
    {
        Permission::requireActivePage('docs');

        return [
            'sections' => DocsWikiService::getTree(),
            'source' => 'https://bot-gena.ru/wiki.xml',
        ];
    }

    private static function generationCreate(): array
    {
        global $USER;

        $payload = self::buildGenerationPayloadFromRequest();
        Permission::requireActivePage('seo');
        if (!empty($payload['seoMode'])) {
            Permission::requireSeoProAccess();
        } else {
            self::assertLlmGenerationAccess($payload);
        }
        GenerationService::assertSeoProPayload($payload);

        ModuleLicense::assertDemoProductQuotaForPayload($payload);

        if (!empty($payload['seoMode'])) {
            $payload['htmlFormat'] = true;
            $payload['model'] = 'SEO PRO';
            $payload['prompt'] = '';
            $payload['provider'] = 'seo_pro';
            $payload['previewJobId'] = (int)($_REQUEST['previewJobId'] ?? 0);
            $payload['previewItemId'] = (int)($_REQUEST['previewItemId'] ?? 0);
            $payload['previewElementId'] = (int)($_REQUEST['previewElementId'] ?? 0);
            GenerationService::assertSeoProBalance($payload);
        } else {
            $payload = self::normalizeGenerationModel($payload);
        }

        $jobId = QueueService::createJob($payload, (int)$USER->GetID());
        GenerationService::tryReusePreviewOnJob($jobId, $payload, (int)$USER->GetID());
        $itemsCount = count(QueueService::getJobItems($jobId));
        AgentService::wakeAgent();

        return ['jobId' => $jobId, 'itemsCount' => $itemsCount];
    }

    private static function generationEstimate(): array
    {
        Permission::requireActivePage('seo');

        $payload = self::buildGenerationPayloadFromRequest();
        $payload['elementId'] = (int)($_REQUEST['elementId'] ?? 0);
        $payload['productCount'] = max(0, (int)($_REQUEST['productCount'] ?? 0));
        $payload['previewJobId'] = (int)($_REQUEST['previewJobId'] ?? 0);
        $payload['previewItemId'] = (int)($_REQUEST['previewItemId'] ?? 0);
        $payload['previewElementId'] = (int)($_REQUEST['previewElementId'] ?? 0);

        if (!empty($payload['seoMode'])) {
            GenerationService::assertSeoProPayload($payload);
        } else {
            self::assertLlmGenerationAccess($payload);
            $payload = self::normalizeGenerationModel($payload);
        }

        return GenerationService::estimate($payload);
    }

    private static function generationPreview(): array
    {
        $payload = self::buildGenerationPayloadFromRequest();
        Permission::requireActivePage('seo');
        $elementId = (int)($_REQUEST['elementId'] ?? 0);
        if ($elementId <= 0) {
            throw new \RuntimeException('Не указан товар для предпросмотра');
        }
        $payload['elementId'] = $elementId;
        ModuleLicense::assertDemoProductQuotaForElementIds([$elementId]);

        if (!empty($payload['seoMode'])) {
            Permission::requireSeoProAccess();
            GenerationService::assertSeoProPayload($payload);
            if (!SeoExternalService::isConfigured()) {
                throw new \RuntimeException('SEO PRO не настроен. Укажите URL и API key на вкладке «Доступ».');
            }
            $payload['htmlFormat'] = true;
            $payload['model'] = 'SEO PRO';
            $payload['productCount'] = 1;
            GenerationService::assertSeoProBalance($payload);

            return GenerationService::preview($payload);
        }

        self::assertLlmGenerationAccess($payload);

        $payload = self::normalizeGenerationModel($payload);

        return GenerationService::preview($payload);
    }

    private static function generationPreviewPoll(): array
    {
        $payload = self::buildGenerationPayloadFromRequest();
        Permission::requireActivePage('seo');
        Permission::requireSeoProAccess();
        GenerationService::assertSeoProPayload($payload);
        if (!SeoExternalService::isConfigured()) {
            throw new \RuntimeException('SEO PRO не настроен. Укажите URL и API key на вкладке «Доступ».');
        }
        $payload['elementId'] = (int)($_REQUEST['elementId'] ?? 0);
        $payload['previewKey'] = (string)($_REQUEST['previewKey'] ?? '');
        $payload['jobId'] = (int)($_REQUEST['jobId'] ?? 0);
        $payload['itemId'] = (int)($_REQUEST['itemId'] ?? 0);

        return GenerationService::previewSeoProPoll($payload);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function assertLlmGenerationAccess(array $payload): void
    {
        $providerId = AiProviderService::resolveProviderId($payload);
        Permission::requireAiProviderAccess($providerId);
        AiProviderService::requireConfigured($providerId);
    }

    private static function generationSave(): array
    {
        Permission::requireActivePage('seo');
        $payload = self::buildGenerationPayloadFromRequest();
        if (!empty($payload['seoMode'])) {
            Permission::requireSeoProAccess();
        } else {
            self::assertLlmGenerationAccess($payload);
        }

        return GenerationService::savePreview([
            'elementId' => (int)($_REQUEST['elementId'] ?? 0),
            'iblockId' => (int)($_REQUEST['iblockId'] ?? 0),
            'targetField' => (string)($_REQUEST['targetField'] ?? ''),
            'content' => (string)($_REQUEST['content'] ?? ''),
            'overwrite' => self::requestBool('overwrite'),
            'htmlFormat' => self::requestBool('htmlFormat'),
            'elementName' => (string)($_REQUEST['elementName'] ?? ''),
            'generationType' => (string)($_REQUEST['generationType'] ?? ''),
            'provider' => (string)($_REQUEST['provider'] ?? ''),
            'model' => (string)($_REQUEST['model'] ?? ''),
            'tokens' => (int)($_REQUEST['tokens'] ?? 0),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function buildGenerationPayloadFromRequest(): array
    {
        $payload = [
            'iblockId' => (int)($_REQUEST['iblockId'] ?? 0),
            'sectionIds' => array_map('intval', (array)($_REQUEST['sectionIds'] ?? [])),
            'productScope' => (string)($_REQUEST['productScope'] ?? 'selected'),
            'productIds' => array_map('intval', (array)($_REQUEST['productIds'] ?? [])),
            'generationType' => (string)($_REQUEST['generationType'] ?? ''),
            'targetField' => (string)($_REQUEST['targetField'] ?? ''),
            'overwrite' => self::requestBool('overwrite'),
            'htmlFormat' => self::requestBool('htmlFormat'),
            'provider' => (string)($_REQUEST['provider'] ?? ''),
            'model' => (string)($_REQUEST['model'] ?? ''),
            'prompt' => (string)($_REQUEST['prompt'] ?? ''),
            'temperature' => isset($_REQUEST['temperature']) ? (float)$_REQUEST['temperature'] : null,
            'maxTokens' => (int)($_REQUEST['maxTokens'] ?? 0),
            'seoMode' => self::requestBool('seoMode'),
            'seoBrief' => (string)($_REQUEST['seoBrief'] ?? ''),
            'seoMaxWords' => (int)($_REQUEST['seoMaxWords'] ?? 400),
            'seoPipeline' => (string)($_REQUEST['seoPipeline'] ?? ''),
            'seoPipelineVersion' => (int)($_REQUEST['seoPipelineVersion'] ?? 0),
        ];

        return self::normalizeGenerationVolumePayload($payload);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private static function normalizeGenerationVolumePayload(array $payload): array
    {
        if (!GenerationService::isTextGenerationType((string)($payload['generationType'] ?? ''))) {
            $payload['maxTokens'] = null;
            $payload['seoMaxWords'] = null;
        }

        return $payload;
    }

    private static function requestBool(string $key, bool $default = false): bool
    {
        if (!array_key_exists($key, $_REQUEST)) {
            return $default;
        }

        return filter_var($_REQUEST[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private static function normalizeGenerationModel(array $payload): array
    {
        $providerId = AiProviderService::resolveProviderId($payload);
        $model = trim((string)($payload['model'] ?? ''));
        if ($model === '') {
            throw new \RuntimeException('Не выбрана модель для генерации');
        }

        $provider = AiProviderService::get($providerId);
        if ($provider instanceof GigaChatAiProvider) {
            $payload['model'] = $provider->normalizeChatModel($model);

            return $payload;
        }

        $ids = array_column($provider->getModels(), 'id');
        if (in_array($model, $ids, true)) {
            return $payload;
        }

        foreach ($ids as $id) {
            if (strcasecmp($id, $model) === 0) {
                $payload['model'] = $id;

                return $payload;
            }
        }

        throw new \RuntimeException(
            'Модель «' . $model . '» недоступна для провайдера ' . $provider->getLabel()
            . '. Обновите страницу и выберите модель из списка.'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function decodeRequestMap(string $key): array
    {
        $raw = $_REQUEST[$key] ?? null;
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }
}

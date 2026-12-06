<?php

namespace Hardcode\AiContentGenerator\Service;

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Main\Type\DateTime;
use CIBlockElement;
use Hardcode\AiContentGenerator\Config\Options;
use Hardcode\AiContentGenerator\Exception\SeoPaymentRequiredException;
use Hardcode\AiContentGenerator\Helper\DbDateTime;
use Hardcode\AiContentGenerator\Helper\GeneratedHtmlSanitizer;
use Hardcode\AiContentGenerator\License\ModuleLicense;
use Hardcode\AiContentGenerator\Service\AiProvider\AiProviderService;

class GenerationService
{
    public const SEO_PRO_LONG_RUNNING_MESSAGE =
        'Генерация выполняется дольше чем обычно, напишите в Техническую поддержку';

    public static function isSeoProAllowed(array $payload): bool
    {
        $generationType = (string)($payload['generationType'] ?? '');

        return in_array($generationType, ['description', 'short_description'], true);
    }

    public static function assertSeoProPayload(array $payload): void
    {
        if (empty($payload['seoMode'])) {
            return;
        }

        if (!self::isSeoProAllowed($payload)) {
            throw new \RuntimeException(
                'SEO PRO доступен только для типов «Описание товара» и «Краткое описание товара»'
            );
        }

        if (!SeoExternalService::isConfigured()) {
            throw new \RuntimeException('SEO PRO не настроен. Укажите URL и API key в настройках модуля.');
        }

        if (!\Hardcode\AiContentGenerator\Access\Permission::canUseSeoPro()) {
            throw new \RuntimeException('Нет прав на использование SEO PRO');
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function resolvePayloadProductCount(array $payload): int
    {
        $explicit = (int)($payload['productCount'] ?? 0);
        if ($explicit > 0) {
            return $explicit;
        }

        return QueueService::countProductsForPayload($payload);
    }

    /**
     * Сколько товаров уже оплачено через предпросмотр и не будут повторно тарифицироваться.
     *
     * @param array<string, mixed> $payload
     */
    public static function resolvePreviewCreditProducts(array $payload): int
    {
        $previewJobId = (int)($payload['previewJobId'] ?? 0);
        $previewItemId = (int)($payload['previewItemId'] ?? 0);
        $previewElementId = (int)($payload['previewElementId'] ?? 0);
        if ($previewJobId <= 0 || $previewItemId <= 0 || $previewElementId <= 0) {
            return 0;
        }

        global $USER;
        $userId = ($USER instanceof \CUser) ? (int)$USER->GetID() : 0;
        if ($userId <= 0) {
            return 0;
        }

        $connection = Application::getConnection();
        $previewJob = $connection->query(
            'SELECT * FROM hcaig_jobs WHERE ID = ' . $previewJobId
            . " AND IS_PREVIEW = 'Y' AND CREATED_BY = " . $userId . ' LIMIT 1'
        )->fetch();
        if (!$previewJob) {
            return 0;
        }

        $previewItem = $connection->query(
            'SELECT ID FROM hcaig_job_items WHERE ID = ' . $previewItemId
            . ' AND JOB_ID = ' . $previewJobId
            . ' AND ELEMENT_ID = ' . $previewElementId
            . " AND STATUS = 'done' AND GENERATED_CONTENT IS NOT NULL AND GENERATED_CONTENT <> '' LIMIT 1"
        )->fetch();
        if (!$previewItem) {
            return 0;
        }

        $productIds = array_map('intval', (array)($payload['productIds'] ?? []));
        if ($productIds !== [] && !in_array($previewElementId, $productIds, true)) {
            return 0;
        }

        return 1;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function assertSeoProBalance(array $payload): void
    {
        if (empty($payload['seoMode'])) {
            return;
        }

        self::assertSeoProPayload($payload);

        $productCount = self::resolvePayloadProductCount($payload);
        if ($productCount <= 0) {
            throw new \RuntimeException('Выберите товары для генерации');
        }

        $billableCount = max(0, $productCount - self::resolvePreviewCreditProducts($payload));
        if ($billableCount <= 0) {
            return;
        }

        $pipelineCode = trim((string)($payload['seoPipeline'] ?? ''));
        if ($pipelineCode === '') {
            $pipelineCode = SeoExternalService::PIPELINE;
        }
        $pipelineVersion = (int)($payload['seoPipelineVersion'] ?? 0);

        $context = SeoBillingService::getSeoCatalogContext();
        if ($pipelineVersion <= 0) {
            $pipelineVersion = (int)$context['default_pipeline_version'];
        }

        $estimate = SeoBillingService::buildSeoEstimate(
            $context['catalog'],
            $pipelineCode,
            $pipelineVersion,
            $billableCount,
            $context['wallet']
        );
        $estimate['product_count'] = $productCount;
        $estimate['billable_product_count'] = $billableCount;
        $estimate['preview_credit_products'] = $productCount - $billableCount;

        if (empty($estimate['sufficient'])) {
            throw SeoPaymentRequiredException::fromEstimate($estimate);
        }
    }

    public static function estimate(array $payload): array
    {
        $iblockId = (int)($payload['iblockId'] ?? 0);
        $elementId = (int)($payload['elementId'] ?? 0);
        $model = (string)($payload['model'] ?? '');
        $prompt = (string)($payload['prompt'] ?? '');
        $generationType = (string)($payload['generationType'] ?? '');
        $htmlFormat = !empty($payload['htmlFormat']);
        $seoMode = !empty($payload['seoMode']);
        $productCount = max(0, (int)($payload['productCount'] ?? 0));

        if ($seoMode) {
            GenerationService::assertSeoProPayload($payload);

            $pipelineCode = trim((string)($payload['seoPipeline'] ?? ''));
            if ($pipelineCode === '') {
                $pipelineCode = SeoExternalService::PIPELINE;
            }
            $pipelineVersion = (int)($payload['seoPipelineVersion'] ?? 0);

            try {
                $context = SeoBillingService::getSeoCatalogContext();
                if ($pipelineVersion <= 0) {
                    $pipelineVersion = (int)$context['default_pipeline_version'];
                }
                $previewCredit = self::resolvePreviewCreditProducts($payload);
                $billableCount = max(0, $productCount - $previewCredit);
                $estimate = SeoBillingService::buildSeoEstimate(
                    $context['catalog'],
                    $pipelineCode,
                    $pipelineVersion,
                    $billableCount,
                    $context['wallet']
                );
                $estimate['product_count'] = $productCount;
                $estimate['billable_product_count'] = $billableCount;
                $estimate['preview_credit_products'] = $previewCredit;
                $estimate['preview_credit_gen'] = $previewCredit * (float)($estimate['gen_cost_per_run'] ?? 0);

                return array_merge([
                    'provider' => 'seo_pro',
                    'estimated' => true,
                    'productCount' => $productCount,
                    'sampleElementId' => $elementId > 0 ? $elementId : null,
                ], $estimate);
            } catch (\Throwable $e) {
                return [
                    'provider' => 'seo_pro',
                    'estimated' => false,
                    'productCount' => max(0, (int)($payload['productCount'] ?? 0)),
                    'sampleElementId' => $elementId > 0 ? $elementId : null,
                    'error' => $e->getMessage(),
                ];
            }
        }

        $context = [];
        if ($elementId > 0 && $iblockId > 0) {
            IblockCatalogService::ensureIblock();
            $element = CIBlockElement::GetList([], ['ID' => $elementId, 'IBLOCK_ID' => $iblockId], false, false, ['ID'])->Fetch();
            if ($element) {
                $context = PropertyMapService::buildElementContext($iblockId, $elementId);
            }
        }

        $estimate = AiProviderService::get(AiProviderService::resolveProviderId($payload))
            ->estimateGenerationCost(
                $model,
                $prompt,
                $context,
                $generationType,
                $htmlFormat,
                $productCount
            );
        $estimate['sampleElementId'] = $elementId > 0 ? $elementId : null;

        return $estimate;
    }

    public static function preview(array $payload): array
    {
        global $USER;

        $elementId = (int)($payload['elementId'] ?? 0);
        $iblockId = (int)($payload['iblockId'] ?? 0);
        if ($elementId <= 0 || $iblockId <= 0) {
            throw new \RuntimeException('Не указан товар для предпросмотра');
        }

        $userId = ($USER instanceof \CUser) ? (int)$USER->GetID() : 0;
        $queue = QueueService::createPreviewJob($payload, $userId);
        $jobId = (int)$queue['jobId'];
        $itemId = (int)$queue['itemId'];
        $meta = self::buildPreviewQueueMeta($jobId, $itemId);

        if (!empty($payload['seoMode']) && SeoExternalService::isConfigured()) {
            $result = self::previewSeoProStart($payload, $elementId, $iblockId, $jobId, $itemId);
            AgentService::wakeAgent();

            return array_merge($meta, $result);
        }

        IblockCatalogService::ensureIblock();
        $targetField = (string)($payload['targetField'] ?? '');
        if ($targetField === '') {
            throw new \RuntimeException('Не выбрано поле для записи');
        }

        $row = QueueService::getItemWithJob($itemId);
        if ($row === null) {
            throw new \RuntimeException('Не удалось загрузить задание предпросмотра');
        }

        $result = self::runPreviewItem($row);

        return array_merge($meta, $result);
    }

    /**
     * @return array{jobId: int, itemId: int, jobLabel: string}
     */
    private static function buildPreviewQueueMeta(int $jobId, int $itemId): array
    {
        return [
            'jobId' => $jobId,
            'itemId' => $itemId,
            'jobLabel' => HistoryService::formatJobLabel($jobId),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public static function previewSeoProPoll(array $payload): array
    {
        $key = trim((string)($payload['previewKey'] ?? ''));
        if ($key === '') {
            throw new \RuntimeException('Не указан идентификатор предпросмотра SEO PRO');
        }

        $elementId = (int)($payload['elementId'] ?? 0);
        $iblockId = (int)($payload['iblockId'] ?? 0);
        if ($elementId <= 0 || $iblockId <= 0) {
            throw new \RuntimeException('Не указан товар для предпросмотра');
        }

        $data = SeoExternalService::getGeneration($key);
        self::ensureSeoProGenerationStarted($key, $data);
        $data = SeoExternalService::getGeneration($key);
        $status = trim((string)($data['status'] ?? ''));

        if ($status === 'completed') {
            return self::buildSeoProPreviewResult(
                $data,
                $payload,
                $elementId,
                $iblockId,
                (int)($payload['jobId'] ?? 0),
                (int)($payload['itemId'] ?? 0)
            );
        }

        if (in_array($status, ['failed', 'cancelled', 'presale_failed'], true)) {
            throw new \RuntimeException(self::SEO_PRO_LONG_RUNNING_MESSAGE);
        }

        return [
            'pending' => true,
            'previewKey' => $key,
            'status' => $status,
            'progress' => self::mapSeoProPreviewProgress($status),
            'jobId' => (int)($payload['jobId'] ?? 0),
            'itemId' => (int)($payload['itemId'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private static function previewSeoProStart(
        array $payload,
        int $elementId,
        int $iblockId,
        int $jobId,
        int $itemId
    ): array {
        @set_time_limit(180);

        self::markJobRunning($jobId);
        self::updateItemStatus($itemId, 'running', 5, 'Запуск предпросмотра SEO PRO');

        IblockCatalogService::ensureIblock();
        $element = CIBlockElement::GetList([], ['ID' => $elementId, 'IBLOCK_ID' => $iblockId], false, false, ['ID', 'NAME'])->Fetch();
        if (!$element) {
            throw new \RuntimeException('Товар не найден');
        }

        $targetField = (string)($payload['targetField'] ?? '');
        if ($targetField === '') {
            throw new \RuntimeException('Не выбрано поле для записи');
        }

        $maxWords = self::isTextGenerationType((string)($payload['generationType'] ?? ''))
            ? (int)($payload['seoMaxWords'] ?? 400)
            : 400;
        $brief = (string)($payload['seoBrief'] ?? $payload['prompt'] ?? '');

        $pipelineCode = trim((string)($payload['seoPipeline'] ?? ''));
        $pipelineVersion = (int)($payload['seoPipelineVersion'] ?? 0);
        if ($pipelineCode === '') {
            $pipelineCode = SeoExternalService::PIPELINE;
        }
        if ($pipelineVersion <= 0) {
            try {
                $context = SeoBillingService::getSeoCatalogContext();
                $pipelineVersion = (int)($context['default_pipeline_version'] ?? 0);
            } catch (\Throwable) {
                $pipelineVersion = 0;
            }
        }

        $generationPayload = SeoExternalService::buildProductPayload(
            $iblockId,
            $elementId,
            $brief,
            $maxWords,
            true,
            $pipelineCode,
            $pipelineVersion > 0 ? $pipelineVersion : null
        );

        $created = SeoExternalService::createGeneration($generationPayload);
        $key = trim((string)($created['key'] ?? ''));
        if ($key === '') {
            throw new \RuntimeException('SEO-сервис не вернул идентификатор задания');
        }

        // Ключ сохраняем сразу — иначе «Обновить статус» не сможет синхронизировать
        // задание, если poll/HTTP оборвётся до attachPreviewExternalKey.
        self::attachPreviewExternalKey($itemId, $jobId, $key, trim((string)($created['status'] ?? 'queued')));

        $checksReady = SeoExternalService::pollUntilChecksReady($key, 120);
        if (trim((string)($checksReady['status'] ?? '')) === 'failed') {
            throw new \RuntimeException(self::SEO_PRO_LONG_RUNNING_MESSAGE);
        }

        self::ensureSeoProGenerationStarted($key, $checksReady);
        self::attachPreviewExternalKey($itemId, $jobId, $key, trim((string)($checksReady['status'] ?? '')));

        $data = SeoExternalService::getGeneration($key);
        $status = trim((string)($data['status'] ?? ''));
        if ($status === 'completed') {
            return self::buildSeoProPreviewResult($data, $payload, $elementId, $iblockId, $jobId, $itemId);
        }

        return [
            'pending' => true,
            'previewKey' => $key,
            'status' => $status,
            'progress' => self::mapSeoProPreviewProgress($status),
            'elementId' => $elementId,
            'elementName' => (string)$element['NAME'],
            'iblockId' => $iblockId,
            'jobId' => $jobId,
            'itemId' => $itemId,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private static function buildSeoProPreviewResult(
        array $data,
        array $payload,
        int $elementId,
        int $iblockId,
        int $jobId = 0,
        int $itemId = 0
    ): array {
        IblockCatalogService::ensureIblock();
        $element = CIBlockElement::GetList([], ['ID' => $elementId, 'IBLOCK_ID' => $iblockId], false, false, ['ID', 'NAME'])->Fetch();
        if (!$element) {
            throw new \RuntimeException('Товар не найден');
        }

        $targetField = (string)($payload['targetField'] ?? '');
        $result = (array)($data['result'] ?? []);
        $content = (string)($result['text_html'] ?? '');
        if ($content === '') {
            $content = (string)($result['text_plain'] ?? '');
        }
        if ($content === '') {
            $content = (string)($result['text'] ?? '');
        }
        if ($content === '') {
            throw new \RuntimeException('SEO-сервис вернул пустой результат');
        }

        $seoCosts = GenerationCostService::resolveFromSeoBilling(
            is_array($data['billing'] ?? null) ? $data['billing'] : null,
            $data
        );

        if ($itemId > 0) {
            self::saveItemGeneratedContent($itemId, $content);
            self::updateItemStatus($itemId, 'done', 100, 'Предпросмотр готов');
            if ($jobId > 0) {
                self::incrementJobProgress($jobId);
            }
        }

        self::logHistory([
            'jobId' => $jobId,
            'itemId' => $itemId,
            'elementId' => $elementId,
            'elementName' => (string)$element['NAME'],
            'generationType' => (string)($payload['generationType'] ?? ''),
            'provider' => 'seo_pro',
            'model' => 'SEO PRO',
            'tokens' => 0,
            'genCharged' => $seoCosts['genCharged'],
            'costRub' => $seoCosts['costRub'],
            'status' => 'preview',
        ]);

        return array_merge([
            'content' => $content,
            'tokens' => 0,
            'elementId' => $elementId,
            'elementName' => (string)$element['NAME'],
            'iblockId' => $iblockId,
            'targetField' => $targetField,
            'generationType' => (string)($payload['generationType'] ?? ''),
            'before' => self::getFieldValueRaw($elementId, $iblockId, $targetField),
            'overwrite' => !empty($payload['overwrite']),
            'htmlFormat' => true,
            'provider' => 'seo_pro',
            'jobId' => $jobId,
            'itemId' => $itemId,
        ], self::buildPreviewCostPayload('seo_pro', $seoCosts));
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function runPreviewItem(array $row): array
    {
        if (($row['SEO_MODE'] ?? 'N') === 'Y') {
            return [];
        }

        $itemId = (int)$row['ID'];
        $jobId = (int)$row['JOB_ID'];
        $elementId = (int)$row['ELEMENT_ID'];
        $iblockId = (int)$row['IBLOCK_ID'];
        $targetField = (string)($row['TARGET_FIELD'] ?? '');

        if (!ModuleLicense::canGenerateForElement($elementId)) {
            self::updateItemStatus($itemId, 'error', 100, ModuleLicense::getDemoProductLimitMessage());

            return [];
        }

        self::markJobRunning($jobId);
        self::updateItemStatus($itemId, 'running', 10, 'Предпросмотр');

        $providerId = trim((string)($row['PROVIDER'] ?? ''));
        if ($providerId === '') {
            $providerId = 'openrouter';
        }

        $result = null;
        try {
            $context = PropertyMapService::buildElementContext($iblockId, $elementId);
            $genOptions = [
                'htmlFormat' => ($row['HTML_FORMAT'] ?? 'N') === 'Y',
            ];
            if (isset($row['TEMPERATURE']) && $row['TEMPERATURE'] !== null && $row['TEMPERATURE'] !== '') {
                $genOptions['temperature'] = (float)$row['TEMPERATURE'];
            }
            if (isset($row['MAX_TOKENS']) && (int)$row['MAX_TOKENS'] > 0) {
                $genOptions['maxTokens'] = (int)$row['MAX_TOKENS'];
            }

            $result = AiProviderService::get($providerId)->generateText(
                (string)$row['MODEL'],
                (string)$row['PROMPT'],
                $context,
                $genOptions
            );

            $content = self::normalizeGeneratedContent((string)$result['content']);
            if ($content === '') {
                throw new \RuntimeException(self::buildEmptyModelContentMessage($providerId, $result));
            }
            self::saveItemGeneratedContent($itemId, $content);
            self::updateItemStatus($itemId, 'done', 100, 'Предпросмотр готов', null, (int)$result['tokens']);
            self::incrementJobProgress($jobId);
            self::logHistory(self::buildHistoryEntryFromResult($providerId, (string)$row['MODEL'], $result, [
                'jobId' => $jobId,
                'itemId' => $itemId,
                'elementId' => $elementId,
                'elementName' => (string)$row['ELEMENT_NAME'],
                'generationType' => (string)$row['GENERATION_TYPE'],
                'provider' => $providerId,
                'model' => (string)$row['MODEL'],
                'status' => 'preview',
                'userId' => (int)($row['CREATED_BY'] ?? 0),
            ]));

            $costs = GenerationCostService::resolveFromProviderResult($providerId, (string)$row['MODEL'], $result);

            return array_merge([
                'content' => $content,
                'elementId' => $elementId,
                'elementName' => (string)$row['ELEMENT_NAME'],
                'iblockId' => $iblockId,
                'targetField' => $targetField,
                'generationType' => (string)$row['GENERATION_TYPE'],
                'before' => self::getFieldValueRaw($elementId, $iblockId, $targetField),
                'overwrite' => ($row['OVERWRITE'] ?? 'N') === 'Y',
                'htmlFormat' => ($row['HTML_FORMAT'] ?? 'N') === 'Y',
                'provider' => $providerId,
            ], self::buildPreviewCostPayload($providerId, $costs));
        } catch (\Throwable $e) {
            $errorTokens = isset($result) && is_array($result) ? (int)($result['tokens'] ?? 0) : 0;
            self::updateItemStatus($itemId, 'error', 0, null, $e->getMessage(), $errorTokens);
            self::handleItemError($jobId, $e->getMessage());
            if (isset($result) && is_array($result)) {
                self::logHistory(self::buildHistoryEntryFromResult($providerId, (string)$row['MODEL'], $result, [
                    'jobId' => $jobId,
                    'itemId' => $itemId,
                    'elementId' => $elementId,
                    'elementName' => (string)$row['ELEMENT_NAME'],
                    'generationType' => (string)$row['GENERATION_TYPE'],
                    'provider' => $providerId,
                    'model' => (string)$row['MODEL'],
                    'status' => 'error',
                    'userId' => (int)($row['CREATED_BY'] ?? 0),
                ]));
            } else {
                self::logHistory([
                    'jobId' => $jobId,
                    'itemId' => $itemId,
                    'elementId' => $elementId,
                    'elementName' => (string)$row['ELEMENT_NAME'],
                    'generationType' => (string)$row['GENERATION_TYPE'],
                    'provider' => $providerId,
                    'model' => (string)$row['MODEL'],
                    'tokens' => 0,
                    'status' => 'error',
                    'userId' => (int)($row['CREATED_BY'] ?? 0),
                ]);
            }
            throw $e;
        }
    }

    public static function completePreviewFromSeo(
        int $itemId,
        int $jobId,
        string $content,
        array $batchItem,
        array $jobRow
    ): void {
        $content = self::normalizeGeneratedContent($content);
        self::saveItemGeneratedContent($itemId, $content);

        $seoCosts = GenerationCostService::resolveFromSeoBilling(
            is_array($batchItem['billing'] ?? null) ? $batchItem['billing'] : null,
            $batchItem
        );

        self::logHistory([
            'jobId' => $jobId,
            'itemId' => $itemId,
            'elementId' => (int)($jobRow['ELEMENT_ID'] ?? 0),
            'elementName' => (string)($jobRow['ELEMENT_NAME'] ?? ''),
            'generationType' => (string)($jobRow['GENERATION_TYPE'] ?? $jobRow['generationType'] ?? ''),
            'provider' => 'seo_pro',
            'model' => 'SEO PRO',
            'tokens' => 0,
            'genCharged' => $seoCosts['genCharged'],
            'costRub' => $seoCosts['costRub'],
            'status' => 'preview',
            'userId' => (int)($jobRow['CREATED_BY'] ?? 0),
        ]);
    }

    private static function attachPreviewExternalKey(int $itemId, int $jobId, string $key, string $status): void
    {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $connection->queryExecute(
            'UPDATE hcaig_job_items SET EXTERNAL_KEY = '
            . $helper->convertToDbString($key)
            . ', EXTERNAL_STATUS = ' . $helper->convertToDbString($status)
            . ", STATUS = 'running', PROGRESS = 20, LOG_MESSAGE = 'SEO PRO: предпросмотр', DATE_UPDATE = "
            . DbDateTime::nowSqlLiteral()
            . ' WHERE ID = ' . $itemId
        );
        self::markJobRunning($jobId);
    }

    private static function markJobRunning(int $jobId): void
    {
        if ($jobId <= 0) {
            return;
        }

        $connection = Application::getConnection();
        $connection->queryExecute(
            "UPDATE hcaig_jobs SET STATUS = 'running', DATE_UPDATE = "
            . DbDateTime::nowSqlLiteral() . ' WHERE ID = ' . $jobId
            . " AND STATUS = 'pending'"
        );
    }

    private static function saveItemGeneratedContent(int $itemId, string $content): void
    {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $connection->queryExecute(
            'UPDATE hcaig_job_items SET GENERATED_CONTENT = '
            . $helper->convertToDbString($content)
            . ', DATE_UPDATE = ' . DbDateTime::nowSqlLiteral()
            . ' WHERE ID = ' . $itemId
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function ensureSeoProGenerationStarted(string $key, array $data): void
    {
        $status = trim((string)($data['status'] ?? ''));
        if (!SeoExternalService::isChecksReady($data)) {
            return;
        }

        if (!in_array($status, ['presale', 'queued', ''], true)) {
            return;
        }

        try {
            SeoExternalService::startGeneration($key);
        } catch (\Throwable) {
            // Уже запущено на стороне SEO PRO.
        }
    }

    private static function mapSeoProPreviewProgress(string $status): int
    {
        return match ($status) {
            'presale' => 15,
            'queued' => 35,
            'running' => 65,
            'completed' => 100,
            default => 25,
        };
    }

    public static function applyToElement(
        int $elementId,
        int $iblockId,
        string $targetField,
        string $content,
        bool $overwrite,
        bool $htmlFormat,
        int $actingUserId = 0
    ): void {
        if (!self::applyResultToElement($elementId, $iblockId, $targetField, $content, $overwrite, $htmlFormat, $actingUserId)) {
            throw new \RuntimeException(self::SKIP_FILLED_FIELD_MESSAGE);
        }
    }

    public static function savePreview(array $payload): array
    {
        $elementId = (int)($payload['elementId'] ?? 0);
        $iblockId = (int)($payload['iblockId'] ?? 0);
        $targetField = (string)($payload['targetField'] ?? '');
        $content = (string)($payload['content'] ?? '');

        if ($elementId <= 0 || $iblockId <= 0 || $targetField === '' || trim($content) === '') {
            throw new \RuntimeException('Нет результата предпросмотра для сохранения');
        }

        self::applyToElement(
            $elementId,
            $iblockId,
            $targetField,
            $content,
            !empty($payload['overwrite']),
            !empty($payload['htmlFormat'])
        );

        $elementName = (string)($payload['elementName'] ?? '');
        if ($elementName === '') {
            $element = CIBlockElement::GetList([], ['ID' => $elementId], false, false, ['NAME'])->Fetch();
            $elementName = (string)($element['NAME'] ?? '');
        }

        self::logHistory([
            'elementId' => $elementId,
            'elementName' => $elementName,
            'generationType' => (string)($payload['generationType'] ?? ''),
            'provider' => (string)($payload['provider'] ?? ''),
            'model' => (string)($payload['model'] ?? ''),
            'tokens' => (int)($payload['tokens'] ?? 0),
            'jobId' => (int)($payload['jobId'] ?? 0),
            'itemId' => (int)($payload['itemId'] ?? 0),
            'status' => 'ok',
        ]);

        return [
            'saved' => true,
            'elementId' => $elementId,
        ];
    }

    public static function getFieldValue(int $elementId, int $iblockId, string $targetField): string
    {
        IblockCatalogService::ensureIblock();

        if (str_starts_with($targetField, 'PROPERTY_')) {
            return self::getPropertyValue($elementId, $iblockId, substr($targetField, 9));
        }

        if (str_starts_with($targetField, 'IPROPERTY_TEMPLATES_')) {
            return self::getSeoFieldValue($elementId, $iblockId, $targetField);
        }

        $row = CIBlockElement::GetList([], ['ID' => $elementId], false, false, [$targetField])->Fetch();

        return trim(strip_tags((string)($row[$targetField] ?? '')));
    }

    public static function getFieldValueRaw(int $elementId, int $iblockId, string $targetField): string
    {
        IblockCatalogService::ensureIblock();

        if (str_starts_with($targetField, 'PROPERTY_')) {
            return self::getPropertyValue($elementId, $iblockId, substr($targetField, 9));
        }

        if (str_starts_with($targetField, 'IPROPERTY_TEMPLATES_')) {
            return self::getSeoFieldValue($elementId, $iblockId, $targetField);
        }

        $select = [$targetField];
        if (in_array($targetField, ['PREVIEW_TEXT', 'DETAIL_TEXT'], true)) {
            $select[] = $targetField . '_TYPE';
        }
        $row = CIBlockElement::GetList([], ['ID' => $elementId], false, false, $select)->Fetch();

        return trim((string)($row[$targetField] ?? ''));
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function tryReusePreviewOnJob(int $jobId, array $payload, int $userId): bool
    {
        $previewJobId = (int)($payload['previewJobId'] ?? 0);
        $previewItemId = (int)($payload['previewItemId'] ?? 0);
        $previewElementId = (int)($payload['previewElementId'] ?? 0);
        if ($previewJobId <= 0 || $previewItemId <= 0 || $previewElementId <= 0) {
            return false;
        }

        $connection = Application::getConnection();
        $previewJob = $connection->query(
            'SELECT * FROM hcaig_jobs WHERE ID = ' . $previewJobId
            . " AND IS_PREVIEW = 'Y' AND CREATED_BY = " . (int)$userId . ' LIMIT 1'
        )->fetch();
        if (!$previewJob) {
            return false;
        }

        $previewItem = $connection->query(
            'SELECT * FROM hcaig_job_items WHERE ID = ' . $previewItemId
            . ' AND JOB_ID = ' . $previewJobId
            . ' AND ELEMENT_ID = ' . $previewElementId
            . " AND STATUS = 'done' LIMIT 1"
        )->fetch();
        if (!$previewItem) {
            return false;
        }

        $content = trim((string)($previewItem['GENERATED_CONTENT'] ?? ''));
        if ($content === '') {
            return false;
        }

        $newJob = $connection->query('SELECT * FROM hcaig_jobs WHERE ID = ' . $jobId . ' LIMIT 1')->fetch();
        if (!$newJob || (int)($newJob['CREATED_BY'] ?? 0) !== (int)$userId) {
            return false;
        }

        if (!self::previewJobMatchesGenerationJob($previewJob, $newJob, $payload)) {
            return false;
        }

        $targetItem = $connection->query(
            'SELECT * FROM hcaig_job_items WHERE JOB_ID = ' . $jobId
            . ' AND ELEMENT_ID = ' . $previewElementId
            . " AND STATUS = 'pending' LIMIT 1"
        )->fetch();
        if (!$targetItem) {
            return false;
        }

        $itemId = (int)$targetItem['ID'];
        $iblockId = (int)$newJob['IBLOCK_ID'];
        $targetField = (string)$newJob['TARGET_FIELD'];
        $overwrite = ($newJob['OVERWRITE'] ?? 'N') === 'Y';
        $htmlFormat = ($newJob['HTML_FORMAT'] ?? 'N') === 'Y' || ($newJob['SEO_MODE'] ?? 'N') === 'Y';

        try {
            if (!self::applyResultToElement(
                $previewElementId,
                $iblockId,
                $targetField,
                $content,
                $overwrite,
                $htmlFormat,
                $userId
            )) {
                return false;
            }
            self::saveItemGeneratedContent($itemId, $content);
            self::updateItemStatus($itemId, 'done', 100, 'Сохранено из предпросмотра');
            self::incrementJobProgress($jobId);
            QueueService::recalculateJobProgressPublic($jobId);

            $provider = ($newJob['SEO_MODE'] ?? 'N') === 'Y'
                ? 'seo_pro'
                : trim((string)($newJob['PROVIDER'] ?? 'openrouter'));

            self::logHistory([
                'jobId' => $jobId,
                'itemId' => $itemId,
                'elementId' => $previewElementId,
                'elementName' => (string)$targetItem['ELEMENT_NAME'],
                'generationType' => (string)$newJob['GENERATION_TYPE'],
                'provider' => $provider !== '' ? $provider : 'openrouter',
                'model' => (string)$newJob['MODEL'],
                'tokens' => 0,
                'genCharged' => 0,
                'costUsd' => null,
                'costRub' => null,
                'status' => 'ok',
                'userId' => $userId,
            ]);

            return true;
        } catch (\Throwable $e) {
            self::updateItemStatus($itemId, 'error', 0, null, $e->getMessage());
            QueueService::recalculateJobProgressPublic($jobId);

            return false;
        }
    }

    /**
     * @param array<string, mixed> $previewJob
     * @param array<string, mixed> $newJob
     * @param array<string, mixed> $payload
     */
    private static function previewJobMatchesGenerationJob(array $previewJob, array $newJob, array $payload): bool
    {
        if ((int)($previewJob['IBLOCK_ID'] ?? 0) !== (int)($newJob['IBLOCK_ID'] ?? 0)) {
            return false;
        }

        $scalarFields = ['GENERATION_TYPE', 'TARGET_FIELD', 'OVERWRITE', 'HTML_FORMAT', 'SEO_MODE'];
        foreach ($scalarFields as $field) {
            if ((string)($previewJob[$field] ?? '') !== (string)($newJob[$field] ?? '')) {
                return false;
            }
        }

        if (($newJob['SEO_MODE'] ?? 'N') === 'Y') {
            if (trim((string)($previewJob['SEO_BRIEF'] ?? '')) !== trim((string)($newJob['SEO_BRIEF'] ?? ''))) {
                return false;
            }
            if ((int)($previewJob['SEO_MAX_WORDS'] ?? 0) !== (int)($newJob['SEO_MAX_WORDS'] ?? 0)) {
                return false;
            }
            if (trim((string)($previewJob['SEO_PIPELINE'] ?? '')) !== trim((string)($newJob['SEO_PIPELINE'] ?? ''))) {
                return false;
            }

            return (int)($previewJob['SEO_PIPELINE_VERSION'] ?? 0) === (int)($newJob['SEO_PIPELINE_VERSION'] ?? 0);
        }

        $provider = trim((string)($payload['provider'] ?? ''));
        if ($provider === '') {
            $provider = 'openrouter';
        }
        if (trim((string)($previewJob['PROVIDER'] ?? '')) !== $provider) {
            return false;
        }
        if (trim((string)($previewJob['MODEL'] ?? '')) !== trim((string)($payload['model'] ?? ''))) {
            return false;
        }

        return trim((string)($previewJob['PROMPT'] ?? '')) === trim((string)($payload['prompt'] ?? ''));
    }

    public static function processItem(array $row): void
    {
        if (($row['SEO_MODE'] ?? 'N') === 'Y') {
            return;
        }

        if (($row['IS_PREVIEW'] ?? 'N') === 'Y') {
            self::runPreviewItem($row);

            return;
        }

        $itemId = (int)$row['ID'];
        $jobId = (int)$row['JOB_ID'];
        $elementId = (int)$row['ELEMENT_ID'];
        $iblockId = (int)$row['IBLOCK_ID'];

        if (!ModuleLicense::canGenerateForElement($elementId)) {
            self::updateItemStatus($itemId, 'error', 100, ModuleLicense::getDemoProductLimitMessage());

            return;
        }

        if (self::shouldSkipGenerationForItem(
            ($row['OVERWRITE'] ?? 'N') === 'Y',
            $elementId,
            $iblockId,
            (string)($row['TARGET_FIELD'] ?? '')
        )) {
            self::skipItemDueToFilledField($itemId, $jobId);

            return;
        }

        self::updateItemStatus($itemId, 'running', 10, 'Генерация текста');

        $providerId = trim((string)($row['PROVIDER'] ?? ''));
        if ($providerId === '') {
            $providerId = 'openrouter';
        }

        $result = null;
        try {
            $context = PropertyMapService::buildElementContext($iblockId, $elementId);
            $genOptions = [
                'htmlFormat' => ($row['HTML_FORMAT'] ?? 'N') === 'Y',
            ];
            if (isset($row['TEMPERATURE']) && $row['TEMPERATURE'] !== null && $row['TEMPERATURE'] !== '') {
                $genOptions['temperature'] = (float)$row['TEMPERATURE'];
            }
            if (isset($row['MAX_TOKENS']) && (int)$row['MAX_TOKENS'] > 0) {
                $genOptions['maxTokens'] = (int)$row['MAX_TOKENS'];
            }
            $result = AiProviderService::get($providerId)->generateText(
                (string)$row['MODEL'],
                (string)$row['PROMPT'],
                $context,
                $genOptions
            );

            $content = self::normalizeGeneratedContent((string)$result['content']);
            if ($content === '') {
                $emptyMessage = self::buildEmptyModelContentMessage($providerId, $result);
                self::updateItemStatus($itemId, 'error', 0, null, $emptyMessage, (int)($result['tokens'] ?? 0));
                self::handleItemError($jobId, $emptyMessage);
                self::logHistory(self::buildHistoryEntryFromResult($providerId, (string)$row['MODEL'], $result, [
                    'jobId' => (int)$row['JOB_ID'],
                    'itemId' => $itemId,
                    'elementId' => $elementId,
                    'elementName' => (string)$row['ELEMENT_NAME'],
                    'generationType' => (string)$row['GENERATION_TYPE'],
                    'provider' => $providerId,
                    'model' => (string)$row['MODEL'],
                    'status' => 'error',
                    'userId' => (int)($row['CREATED_BY'] ?? 0),
                ]));

                return;
            }

            $applied = self::applyResultToElement(
                $elementId,
                $iblockId,
                (string)$row['TARGET_FIELD'],
                $content,
                ($row['OVERWRITE'] ?? 'N') === 'Y',
                ($row['HTML_FORMAT'] ?? 'N') === 'Y',
                (int)($row['CREATED_BY'] ?? 0)
            );
            if (!$applied) {
                self::skipItemDueToFilledField($itemId, $jobId);

                return;
            }

            self::saveItemGeneratedContent($itemId, $content);
            self::updateItemStatus($itemId, 'done', 100, 'Результат применён', null, (int)$result['tokens']);
            self::incrementJobProgress($jobId);
            self::logHistory(self::buildHistoryEntryFromResult($providerId, (string)$row['MODEL'], $result, [
                'jobId' => (int)$row['JOB_ID'],
                'itemId' => $itemId,
                'elementId' => $elementId,
                'elementName' => (string)$row['ELEMENT_NAME'],
                'generationType' => (string)$row['GENERATION_TYPE'],
                'provider' => $providerId,
                'model' => (string)$row['MODEL'],
                'status' => 'ok',
                'userId' => (int)($row['CREATED_BY'] ?? 0),
            ]));
        } catch (\Throwable $e) {
            $errorTokens = isset($result) && is_array($result) ? (int)($result['tokens'] ?? 0) : 0;
            self::updateItemStatus($itemId, 'error', 0, null, $e->getMessage(), $errorTokens);
            self::handleItemError($jobId, $e->getMessage());
            if (isset($result) && is_array($result)) {
                self::logHistory(self::buildHistoryEntryFromResult($providerId, (string)$row['MODEL'], $result, [
                    'jobId' => (int)$row['JOB_ID'],
                    'itemId' => $itemId,
                    'elementId' => $elementId,
                    'elementName' => (string)$row['ELEMENT_NAME'],
                    'generationType' => (string)$row['GENERATION_TYPE'],
                    'provider' => $providerId,
                    'model' => (string)$row['MODEL'],
                    'status' => 'error',
                    'userId' => (int)($row['CREATED_BY'] ?? 0),
                ]));
            } else {
                self::logHistory([
                    'jobId' => (int)$row['JOB_ID'],
                    'itemId' => $itemId,
                    'elementId' => $elementId,
                    'elementName' => (string)$row['ELEMENT_NAME'],
                    'generationType' => (string)$row['GENERATION_TYPE'],
                    'provider' => $providerId,
                    'model' => (string)$row['MODEL'],
                    'tokens' => 0,
                    'status' => 'error',
                    'userId' => (int)($row['CREATED_BY'] ?? 0),
                ]);
            }
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private static function buildGenerationOptions(array $payload): array
    {
        $options = [
            'htmlFormat' => !empty($payload['htmlFormat']),
        ];
        if (array_key_exists('temperature', $payload) && $payload['temperature'] !== '' && $payload['temperature'] !== null) {
            $options['temperature'] = (float)$payload['temperature'];
        }
        if (
            self::isTextGenerationType((string)($payload['generationType'] ?? ''))
            && !empty($payload['maxTokens'])
        ) {
            $options['maxTokens'] = (int)$payload['maxTokens'];
        }

        return $options;
    }

    public static function isTextGenerationType(string $generationType): bool
    {
        return in_array($generationType, ['description', 'short_description'], true);
    }

    public const SKIP_FILLED_FIELD_MESSAGE = 'Пропущено: поле уже заполнено';

    public static function shouldSkipGenerationForItem(
        bool $overwrite,
        int $elementId,
        int $iblockId,
        string $targetField
    ): bool {
        if ($overwrite || $targetField === '' || $elementId <= 0 || $iblockId <= 0) {
            return false;
        }

        return self::isTargetFieldFilled($elementId, $iblockId, $targetField);
    }

    public static function isTargetFieldFilled(int $elementId, int $iblockId, string $targetField): bool
    {
        $value = self::getFieldValueRaw($elementId, $iblockId, $targetField);
        if (str_starts_with($targetField, 'IPROPERTY_TEMPLATES_') || str_starts_with($targetField, 'PROPERTY_')) {
            return trim($value) !== '';
        }

        return trim(strip_tags($value)) !== '';
    }

    public static function skipItemDueToFilledField(int $itemId, int $jobId): void
    {
        self::updateItemStatus($itemId, 'skipped', 100, self::SKIP_FILLED_FIELD_MESSAGE);
        QueueService::recalculateJobProgressPublic($jobId);
    }

    private static function applyResultToElement(
        int $elementId,
        int $iblockId,
        string $targetField,
        string $content,
        bool $overwrite,
        bool $htmlFormat,
        int $actingUserId = 0
    ): bool {
        IblockCatalogService::ensureIblock();
        $content = self::normalizeGeneratedContent($content);
        if ($content === '') {
            throw new \RuntimeException('Нет содержимого для сохранения');
        }

        $actingUserId = self::resolveActingUserId($actingUserId);
        $preparedContent = $content;

        if (str_starts_with($targetField, 'PROPERTY_')) {
            $code = substr($targetField, 9);
            $current = self::getPropertyValue($elementId, $iblockId, $code);
            if (!$overwrite && $current !== '') {
                return false;
            }
            $propertyValue = $htmlFormat ? self::sanitizeGeneratedHtml($content) : $content;
            if ($propertyValue === '') {
                throw new \RuntimeException('После обработки HTML не осталось содержимого для сохранения');
            }
            self::runAsUser($actingUserId, static function () use ($elementId, $iblockId, $code, $propertyValue): void {
                CIBlockElement::SetPropertyValuesEx($elementId, $iblockId, [$code => $propertyValue]);
            });
            self::assertFieldPersisted($elementId, $iblockId, $targetField, $propertyValue, false);

            return true;
        }

        if (str_starts_with($targetField, 'IPROPERTY_TEMPLATES_')) {
            $current = self::getSeoFieldValue($elementId, $iblockId, $targetField);
            if (!$overwrite && $current !== '') {
                return false;
            }
            self::runAsUser($actingUserId, static function () use ($elementId, $iblockId, $targetField, $content, $overwrite): void {
                self::applySeoField($elementId, $iblockId, $targetField, $content, $overwrite);
            });

            return true;
        }

        $currentEl = CIBlockElement::GetList([], ['ID' => $elementId], false, false, [$targetField])->Fetch();
        $current = (string)($currentEl[$targetField] ?? '');
        if (!$overwrite && trim(strip_tags($current)) !== '') {
            return false;
        }

        $fields = [];
        if ($htmlFormat && in_array($targetField, ['PREVIEW_TEXT', 'DETAIL_TEXT'], true)) {
            $preparedContent = self::sanitizeGeneratedHtml($content);
            if ($preparedContent === '') {
                throw new \RuntimeException('После обработки HTML не осталось содержимого для сохранения');
            }
            $fields[$targetField . '_TYPE'] = 'html';
            $fields[$targetField] = $preparedContent;
        } else {
            $fields[$targetField] = $content;
        }

        self::updateElementFields($elementId, $fields, $actingUserId);
        self::assertFieldPersisted($elementId, $iblockId, $targetField, $preparedContent, false);

        return true;
    }

    private static function resolveActingUserId(int $preferredUserId = 0): int
    {
        if ($preferredUserId > 0) {
            return $preferredUserId;
        }

        global $USER;

        return ($USER instanceof \CUser && $USER->IsAuthorized()) ? (int)$USER->GetID() : 0;
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private static function runAsUser(int $userId, callable $callback)
    {
        if ($userId <= 0) {
            return $callback();
        }

        if (!Loader::includeModule('main')) {
            return $callback();
        }

        global $USER;
        if (!($USER instanceof \CUser)) {
            $USER = new \CUser();
        }

        $wasAuthorized = $USER->IsAuthorized();
        $previousUserId = $wasAuthorized ? (int)$USER->GetID() : 0;
        $switched = false;

        if (!$wasAuthorized || $previousUserId !== $userId) {
            if (!$USER->Authorize($userId)) {
                throw new \RuntimeException('Не удалось выполнить сохранение от имени пользователя задания');
            }
            $switched = true;
        }

        try {
            return $callback();
        } finally {
            if ($switched) {
                if ($wasAuthorized && $previousUserId > 0) {
                    $USER->Authorize($previousUserId);
                } else {
                    $USER->Logout();
                }
            }
        }
    }

    private static function updateElementFields(int $elementId, array $fields, int $actingUserId): void
    {
        self::runAsUser($actingUserId, static function () use ($elementId, $fields): void {
            $el = new CIBlockElement();
            if (!$el->Update($elementId, $fields)) {
                $error = trim((string)$el->LAST_ERROR);
                throw new \RuntimeException(
                    $error !== '' ? $error : 'Не удалось сохранить результат в элемент инфоблока'
                );
            }
        });
    }

    private static function assertFieldPersisted(
        int $elementId,
        int $iblockId,
        string $targetField,
        string $expectedContent,
        bool $allowHtmlCompare
    ): void {
        if (trim(strip_tags($expectedContent)) === '') {
            return;
        }

        $saved = self::getFieldValueRaw($elementId, $iblockId, $targetField);
        if (trim(strip_tags($saved)) !== '') {
            return;
        }

        if ($allowHtmlCompare && trim($saved) !== '' && trim($expectedContent) !== '') {
            return;
        }

        throw new \RuntimeException('Результат не сохранился в поле элемента инфоблока');
    }

    private static function applySeoField(int $elementId, int $iblockId, string $targetField, string $content, bool $overwrite): void
    {
        $map = [
            'IPROPERTY_TEMPLATES_ELEMENT_META_TITLE' => 'ELEMENT_META_TITLE',
            'IPROPERTY_TEMPLATES_ELEMENT_META_DESCRIPTION' => 'ELEMENT_META_DESCRIPTION',
            'IPROPERTY_TEMPLATES_ELEMENT_META_KEYWORDS' => 'ELEMENT_META_KEYWORDS',
        ];
        $code = $map[$targetField] ?? null;
        if (!$code) {
            throw new \RuntimeException('Неизвестное SEO-поле');
        }

        if (class_exists('\Bitrix\Iblock\InheritedProperty\ElementValues')) {
            $values = new \Bitrix\Iblock\InheritedProperty\ElementValues($iblockId, $elementId);
            $current = (string)($values->getValues()[$code] ?? '');
            if (!$overwrite && trim($current) !== '') {
                return;
            }
        }

        if (class_exists('\Bitrix\Iblock\InheritedProperty\ElementTemplates')) {
            $templates = new \Bitrix\Iblock\InheritedProperty\ElementTemplates($iblockId, $elementId);
            $content = strip_tags($content);
            $templates->set([$code => $content]);
            return;
        }

        throw new \RuntimeException('Запись SEO-полей недоступна в текущей версии ядра');
    }

    private static function getSeoFieldValue(int $elementId, int $iblockId, string $targetField): string
    {
        $map = [
            'IPROPERTY_TEMPLATES_ELEMENT_META_TITLE' => 'ELEMENT_META_TITLE',
            'IPROPERTY_TEMPLATES_ELEMENT_META_DESCRIPTION' => 'ELEMENT_META_DESCRIPTION',
            'IPROPERTY_TEMPLATES_ELEMENT_META_KEYWORDS' => 'ELEMENT_META_KEYWORDS',
        ];
        $code = $map[$targetField] ?? null;
        if (!$code || !class_exists('\Bitrix\Iblock\InheritedProperty\ElementValues')) {
            return '';
        }

        $values = new \Bitrix\Iblock\InheritedProperty\ElementValues($iblockId, $elementId);

        return trim(strip_tags((string)($values->getValues()[$code] ?? '')));
    }

    private static function getPropertyValue(int $elementId, int $iblockId, string $code): string
    {
        $rs = CIBlockElement::GetProperty($iblockId, $elementId, [], ['CODE' => $code]);
        if ($prop = $rs->Fetch()) {
            return (string)($prop['VALUE'] ?? '');
        }

        return '';
    }

    private static function updateItemStatus(
        int $itemId,
        string $status,
        int $progress,
        ?string $log = null,
        ?string $error = null,
        int $tokens = 0
    ): void {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $connection->queryExecute(
            'UPDATE hcaig_job_items SET STATUS = ' . $helper->convertToDbString($status)
            . ', PROGRESS = ' . $progress
            . ', LOG_MESSAGE = ' . $helper->convertToDbString((string)$log)
            . ', ERROR_MESSAGE = ' . $helper->convertToDbString($error !== null ? self::sanitizeErrorMessage($error) : '')
            . ', TOKENS = ' . $tokens
            . ', DATE_UPDATE = ' . DbDateTime::nowSqlLiteral()
            . ' WHERE ID = ' . $itemId
        );
    }

    private static function incrementJobProgress(int $jobId): void
    {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $connection->queryExecute(
            'UPDATE hcaig_jobs SET DONE_ITEMS = DONE_ITEMS + 1, STATUS = \'running\', DATE_UPDATE = '
            . DbDateTime::nowSqlLiteral() . ' WHERE ID = ' . $jobId
        );

        $job = $connection->query('SELECT TOTAL_ITEMS, DONE_ITEMS FROM hcaig_jobs WHERE ID = ' . $jobId)->fetch();
        if ($job && (int)$job['DONE_ITEMS'] >= (int)$job['TOTAL_ITEMS']) {
            $connection->queryExecute(
                'UPDATE hcaig_jobs SET STATUS = \'done\', DATE_UPDATE = ' . DbDateTime::nowSqlLiteral()
                . ' WHERE ID = ' . $jobId
            );
        }
    }

    private static function handleItemError(int $jobId, string $message): void
    {
        $onError = Options::get('agent_on_error', 'stop_item');
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();

        if ($onError === 'stop_all') {
            $connection->queryExecute(
                "UPDATE hcaig_jobs SET STATUS = 'error', ERROR_MESSAGE = " . $helper->convertToDbString(self::sanitizeErrorMessage($message))
                . ', DATE_UPDATE = ' . DbDateTime::nowSqlLiteral() . ' WHERE ID = ' . $jobId
            );
            $connection->queryExecute(
                "UPDATE hcaig_job_items SET STATUS = 'cancelled', DATE_UPDATE = "
                . DbDateTime::nowSqlLiteral()
                . " WHERE JOB_ID = {$jobId} AND STATUS = 'pending'"
            );
        }
    }

    public static function logHistory(array $entry): void
    {
        try {
            HistoryService::add($entry);
        } catch (\Throwable) {
            HistoryService::syncMissingFromJobItems();
        }
    }

    /**
     * @param array<string, mixed> $result
     * @param array<string, mixed> $base
     * @return array<string, mixed>
     */
    private static function buildHistoryEntryFromResult(string $providerId, string $model, array $result, array $base): array
    {
        $costs = GenerationCostService::resolveFromProviderResult($providerId, $model, $result);

        return array_merge($base, [
            'tokens' => $costs['tokens'],
            'genCharged' => $costs['genCharged'],
            'costUsd' => $costs['costUsd'],
            'costRub' => $costs['costRub'],
        ]);
    }

    /**
     * @param array<string, mixed> $costs
     * @return array<string, mixed>
     */
    private static function buildPreviewCostPayload(string $providerId, array $costs): array
    {
        $genBonus = (float)($costs['genBonus'] ?? 0);
        $costUsd = $costs['costUsd'] ?? null;
        $costRub = $costs['costRub'] ?? null;

        return [
            'tokens' => (int)($costs['tokens'] ?? 0),
            'genCharged' => (float)($costs['genCharged'] ?? 0),
            'genBonus' => $genBonus,
            'costUsd' => $providerId === 'seo_pro' ? null : (is_numeric($costUsd) && (float)$costUsd > 0 ? (float)$costUsd : null),
            'costRub' => $providerId === 'seo_pro' ? null : (is_numeric($costRub) ? (float)$costRub : null),
            'costLabel' => GenerationCostService::formatCostLabel(
                $providerId,
                is_numeric($costUsd) ? (float)$costUsd : null,
                is_numeric($costRub) ? (float)$costRub : null,
                $genBonus
            ),
        ];
    }

    private static function sanitizeGeneratedHtml(string $content): string
    {
        return GeneratedHtmlSanitizer::sanitize($content);
    }

    public static function normalizeGeneratedContent(string $content): string
    {
        $content = trim($content);
        if ($content === '') {
            return '';
        }

        if (preg_match('/^```(?:html)?\s*\R(.*)\R```\s*$/isu', $content, $matches)) {
            return trim($matches[1]);
        }

        if (preg_match("/^'''(?:html)?\s*\R(.*)\R'''\s*$/isu", $content, $matches)) {
            return trim($matches[1]);
        }

        $content = preg_replace('/^```(?:html)?\s*/iu', '', $content) ?? $content;
        $content = preg_replace('/\s*```$/u', '', $content) ?? $content;
        $content = preg_replace("/^'''(?:html)?\s*/iu", '', $content) ?? $content;
        $content = preg_replace("/\s*'''$/u", '', $content) ?? $content;

        return trim($content);
    }

    /**
     * @param array<string, mixed> $result
     */
    private static function buildEmptyModelContentMessage(string $providerId, array $result): string
    {
        $tokens = (int)($result['tokens'] ?? 0);
        $raw = is_array($result['raw'] ?? null) ? $result['raw'] : [];
        $choice = is_array($raw['choices'][0] ?? null) ? $raw['choices'][0] : [];
        $message = is_array($choice['message'] ?? null) ? $choice['message'] : [];
        $finishReason = strtolower((string)($choice['finish_reason'] ?? $choice['finishReason'] ?? ''));
        if ($finishReason === '' && isset($raw['candidates'][0]['finishReason'])) {
            $finishReason = strtolower((string)$raw['candidates'][0]['finishReason']);
        }
        $hasReasoning = trim((string)($message['reasoning_content'] ?? '')) !== '';

        if ($tokens > 0 || $hasReasoning || $finishReason === 'length' || $finishReason === 'max_tokens') {
            return 'Модель не вернула итоговый текст для сохранения'
                . ($tokens > 0 ? ' (токены списались: ' . $tokens . ')' : '')
                . '. Увеличьте «Объём текста», повторите или выберите другую модель.';
        }

        return 'Модель вернула пустой ответ. Попробуйте ещё раз или выберите другую модель.';
    }

    private static function sanitizeErrorMessage(string $message): string
    {
        $docRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
        if ($docRoot !== '') {
            $message = str_replace($docRoot, '[DOCROOT]', $message);
        }

        return mb_substr($message, 0, 1000);
    }
}

<?php

namespace Hardcode\AiContentGenerator\Service;

use Bitrix\Main\Application;
use Bitrix\Main\Type\DateTime;
use Hardcode\AiContentGenerator\Config\Options;
use Hardcode\AiContentGenerator\Helper\DbDateTime;
use Hardcode\AiContentGenerator\Helper\SchemaService;

class QueueService
{
    public const DEFAULT_PAGE_SIZE = 25;

    public static function createJob(array $payload, int $userId): int
    {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $now = new DateTime();

        $productIds = $payload['productIds'] ?? [];
        $sectionIds = $payload['sectionIds'] ?? [];
        $scope = ($payload['productScope'] ?? 'selected') === 'all' ? 'all' : 'selected';

        $seoPipeline = trim((string)($payload['seoPipeline'] ?? ''));
        $seoPipelineVersion = (int)($payload['seoPipelineVersion'] ?? 0);
        $provider = trim((string)($payload['provider'] ?? ''));
        if ($provider === '' && empty($payload['seoMode'])) {
            $provider = 'openrouter';
        }
        $temperature = array_key_exists('temperature', $payload) && $payload['temperature'] !== '' && $payload['temperature'] !== null
            ? (float)$payload['temperature']
            : null;
        $maxTokens = !empty($payload['maxTokens']) ? (int)$payload['maxTokens'] : null;

        $connection->queryExecute(
            'INSERT INTO hcaig_jobs (
                DATE_CREATE, DATE_UPDATE, CREATED_BY, STATUS, GENERATION_TYPE, TARGET_FIELD,
                IBLOCK_ID, SECTION_IDS, PRODUCT_SCOPE, PRODUCT_IDS, OVERWRITE, HTML_FORMAT,
                MODEL, PROVIDER, TEMPERATURE, MAX_TOKENS, PROMPT, SEO_MODE, SEO_BRIEF, SEO_MAX_WORDS, SEO_PIPELINE, SEO_PIPELINE_VERSION,
                TOTAL_ITEMS, DONE_ITEMS
            ) VALUES (
                ' . DbDateTime::toSqlLiteral($now) . ',
                ' . DbDateTime::toSqlLiteral($now) . ',
                ' . (int)$userId . ',
                \'pending\',
                ' . $helper->convertToDbString($payload['generationType']) . ',
                ' . $helper->convertToDbString($payload['targetField']) . ',
                ' . (int)$payload['iblockId'] . ',
                ' . $helper->convertToDbString(json_encode($sectionIds, JSON_UNESCAPED_UNICODE)) . ',
                ' . $helper->convertToDbString($scope) . ',
                ' . $helper->convertToDbString(json_encode($productIds, JSON_UNESCAPED_UNICODE)) . ',
                ' . $helper->convertToDbString(!empty($payload['overwrite']) ? 'Y' : 'N') . ',
                ' . $helper->convertToDbString(!empty($payload['htmlFormat']) ? 'Y' : 'N') . ',
                ' . $helper->convertToDbString((string)($payload['model'] ?? '')) . ',
                ' . $helper->convertToDbString($provider) . ',
                ' . ($temperature !== null ? $helper->convertToDbString((string)$temperature) : 'NULL') . ',
                ' . ($maxTokens !== null ? (int)$maxTokens : 'NULL') . ',
                ' . $helper->convertToDbString((string)($payload['prompt'] ?? '')) . ',
                ' . $helper->convertToDbString(!empty($payload['seoMode']) ? 'Y' : 'N') . ',
                ' . $helper->convertToDbString((string)($payload['seoBrief'] ?? '')) . ',
                ' . (int)max(50, min(5000, (int)($payload['seoMaxWords'] ?? 400))) . ',
                ' . $helper->convertToDbString($seoPipeline !== '' ? $seoPipeline : SeoExternalService::PIPELINE) . ',
                ' . ($seoPipelineVersion > 0 ? $seoPipelineVersion : SeoExternalService::getResolvedPipelineVersion()) . ',
                0, 0
            )'
        );

        $jobId = (int)$connection->getInsertedId();
        if ($jobId <= 0) {
            throw new \RuntimeException('Не удалось создать задание в базе данных');
        }

        self::populateJobItems(
            $jobId,
            (int)$payload['iblockId'],
            $sectionIds,
            $scope,
            $productIds,
            (string)($payload['targetField'] ?? ''),
            !empty($payload['overwrite'])
        );

        return $jobId;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{jobId: int, itemId: int}
     */
    public static function createPreviewJob(array $payload, int $userId): array
    {
        SchemaService::ensureSchema();

        $elementId = (int)($payload['elementId'] ?? 0);
        $iblockId = (int)($payload['iblockId'] ?? 0);
        if ($elementId <= 0 || $iblockId <= 0) {
            throw new \RuntimeException('Не указан товар для предпросмотра');
        }

        IblockCatalogService::ensureIblock();
        $element = \CIBlockElement::GetList(
            [],
            ['ID' => $elementId, 'IBLOCK_ID' => $iblockId],
            false,
            false,
            ['ID', 'NAME']
        )->Fetch();
        $productName = $element ? (string)$element['NAME'] : 'Товар #' . $elementId;

        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $now = new DateTime();

        $seoPipeline = trim((string)($payload['seoPipeline'] ?? ''));
        $seoPipelineVersion = (int)($payload['seoPipelineVersion'] ?? 0);
        $provider = trim((string)($payload['provider'] ?? ''));
        if ($provider === '' && empty($payload['seoMode'])) {
            $provider = 'openrouter';
        }
        $temperature = array_key_exists('temperature', $payload) && $payload['temperature'] !== '' && $payload['temperature'] !== null
            ? (float)$payload['temperature']
            : null;
        $maxTokens = !empty($payload['maxTokens']) ? (int)$payload['maxTokens'] : null;

        $connection->queryExecute(
            'INSERT INTO hcaig_jobs (
                DATE_CREATE, DATE_UPDATE, CREATED_BY, STATUS, GENERATION_TYPE, TARGET_FIELD,
                IBLOCK_ID, SECTION_IDS, PRODUCT_SCOPE, PRODUCT_IDS, OVERWRITE, HTML_FORMAT,
                MODEL, PROVIDER, TEMPERATURE, MAX_TOKENS, PROMPT, SEO_MODE, SEO_BRIEF, SEO_MAX_WORDS, SEO_PIPELINE, SEO_PIPELINE_VERSION,
                IS_PREVIEW, TOTAL_ITEMS, DONE_ITEMS
            ) VALUES (
                ' . DbDateTime::toSqlLiteral($now) . ',
                ' . DbDateTime::toSqlLiteral($now) . ',
                ' . (int)$userId . ',
                \'pending\',
                ' . $helper->convertToDbString((string)($payload['generationType'] ?? '')) . ',
                ' . $helper->convertToDbString((string)($payload['targetField'] ?? '')) . ',
                ' . $iblockId . ',
                ' . $helper->convertToDbString('[]') . ',
                ' . $helper->convertToDbString('selected') . ',
                ' . $helper->convertToDbString(json_encode([$elementId], JSON_UNESCAPED_UNICODE)) . ',
                ' . $helper->convertToDbString(!empty($payload['overwrite']) ? 'Y' : 'N') . ',
                ' . $helper->convertToDbString(!empty($payload['htmlFormat']) ? 'Y' : 'N') . ',
                ' . $helper->convertToDbString((string)($payload['model'] ?? '')) . ',
                ' . $helper->convertToDbString($provider) . ',
                ' . ($temperature !== null ? $helper->convertToDbString((string)$temperature) : 'NULL') . ',
                ' . ($maxTokens !== null ? (int)$maxTokens : 'NULL') . ',
                ' . $helper->convertToDbString((string)($payload['prompt'] ?? '')) . ',
                ' . $helper->convertToDbString(!empty($payload['seoMode']) ? 'Y' : 'N') . ',
                ' . $helper->convertToDbString((string)($payload['seoBrief'] ?? '')) . ',
                ' . (int)max(50, min(5000, (int)($payload['seoMaxWords'] ?? 400))) . ',
                ' . $helper->convertToDbString($seoPipeline !== '' ? $seoPipeline : SeoExternalService::PIPELINE) . ',
                ' . ($seoPipelineVersion > 0 ? $seoPipelineVersion : SeoExternalService::getResolvedPipelineVersion()) . ',
                \'Y\',
                1, 0
            )'
        );

        $jobId = (int)$connection->getInsertedId();
        if ($jobId <= 0) {
            throw new \RuntimeException('Не удалось создать задание предпросмотра');
        }

        $connection->queryExecute(
            'INSERT INTO hcaig_job_items (JOB_ID, ELEMENT_ID, ELEMENT_NAME, STATUS, PROGRESS)
             VALUES (' . $jobId . ', ' . $elementId . ', '
            . $helper->convertToDbString($productName) . ", 'pending', 0)"
        );
        $itemId = (int)$connection->getInsertedId();
        if ($itemId <= 0) {
            throw new \RuntimeException('Не удалось создать позицию предпросмотра');
        }

        return ['jobId' => $jobId, 'itemId' => $itemId];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function getItemWithJob(int $itemId): ?array
    {
        if ($itemId <= 0) {
            return null;
        }

        $connection = Application::getConnection();
        $row = $connection->query(
            'SELECT i.*, j.MODEL, j.PROVIDER, j.TEMPERATURE, j.MAX_TOKENS, j.PROMPT, j.TARGET_FIELD, j.OVERWRITE, j.HTML_FORMAT,
                    j.GENERATION_TYPE, j.IBLOCK_ID, j.SEO_MODE, j.CREATED_BY, j.IS_PREVIEW, j.SEO_BRIEF, j.SEO_MAX_WORDS
             FROM hcaig_job_items i
             INNER JOIN hcaig_jobs j ON j.ID = i.JOB_ID
             WHERE i.ID = ' . $itemId . ' LIMIT 1'
        )->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function getPreviewResult(int $jobId, int $itemId): array
    {
        $jobIds = self::filterOwnedJobIds([$jobId]);
        if ($jobIds === []) {
            throw new \RuntimeException('Нет доступа к заданию');
        }

        $connection = Application::getConnection();
        $row = $connection->query(
            'SELECT i.*, j.IBLOCK_ID, j.TARGET_FIELD, j.OVERWRITE, j.HTML_FORMAT, j.GENERATION_TYPE, j.MODEL, j.PROVIDER, j.SEO_MODE
             FROM hcaig_job_items i
             INNER JOIN hcaig_jobs j ON j.ID = i.JOB_ID
             WHERE i.ID = ' . $itemId . ' AND i.JOB_ID = ' . $jobId
            . " AND j.IS_PREVIEW = 'Y' LIMIT 1"
        )->fetch();

        if (!$row) {
            throw new \RuntimeException('Предпросмотр не найден');
        }
        if ((string)$row['STATUS'] !== 'done') {
            throw new \RuntimeException('Результат предпросмотра ещё не готов');
        }

        $content = trim((string)($row['GENERATED_CONTENT'] ?? ''));
        if ($content === '') {
            throw new \RuntimeException('Результат предпросмотра пуст');
        }

        $elementId = (int)$row['ELEMENT_ID'];
        $iblockId = (int)$row['IBLOCK_ID'];
        $provider = ($row['SEO_MODE'] ?? 'N') === 'Y' ? 'seo_pro' : (string)($row['PROVIDER'] ?? '');
        $costs = self::resolvePreviewItemCosts($jobId, $itemId, $row, $provider);

        return array_merge([
            'jobId' => $jobId,
            'itemId' => $itemId,
            'jobLabel' => HistoryService::formatJobLabel($jobId),
            'content' => $content,
            'elementId' => $elementId,
            'elementName' => (string)$row['ELEMENT_NAME'],
            'iblockId' => $iblockId,
            'targetField' => (string)$row['TARGET_FIELD'],
            'generationType' => (string)$row['GENERATION_TYPE'],
            'before' => GenerationService::getFieldValueRaw($elementId, $iblockId, (string)$row['TARGET_FIELD']),
            'overwrite' => ($row['OVERWRITE'] ?? 'N') === 'Y',
            'htmlFormat' => ($row['HTML_FORMAT'] ?? 'N') === 'Y' || ($row['SEO_MODE'] ?? 'N') === 'Y',
            'provider' => $provider,
            'model' => ($row['SEO_MODE'] ?? 'N') === 'Y' ? 'SEO PRO' : (string)($row['MODEL'] ?? ''),
        ], $costs);
    }

    /**
     * @return array<string, mixed>
     */
    public static function savePreviewResult(int $jobId, int $itemId): array
    {
        $preview = self::getPreviewResult($jobId, $itemId);
        $elementId = (int)$preview['elementId'];
        $iblockId = (int)$preview['iblockId'];
        $targetField = (string)$preview['targetField'];
        $overwrite = !empty($preview['overwrite']);

        if (!$overwrite) {
            $current = GenerationService::getFieldValueRaw($elementId, $iblockId, $targetField);
            if (trim($current) !== '') {
                throw new \RuntimeException(
                    'Поле уже заполнено. При создании задания не была включена перезапись существующего контента.'
                );
            }
        }

        $result = GenerationService::savePreview([
            'elementId' => $elementId,
            'iblockId' => $iblockId,
            'targetField' => $targetField,
            'content' => (string)$preview['content'],
            'overwrite' => $overwrite,
            'htmlFormat' => !empty($preview['htmlFormat']),
            'elementName' => (string)$preview['elementName'],
            'generationType' => (string)$preview['generationType'],
            'provider' => (string)($preview['provider'] ?? ''),
            'model' => (string)($preview['model'] ?? ''),
            'tokens' => (int)($preview['tokens'] ?? 0),
            // Без jobId/itemId: запись preview уже есть, иначе HistoryService пропустит insert ok.
        ]);

        return array_merge($result, [
            'fieldLabel' => HistoryService::formatTypeLabel((string)$preview['generationType']),
            'elementName' => (string)$preview['elementName'],
            'before' => GenerationService::getFieldValueRaw($elementId, $iblockId, $targetField),
            'content' => (string)$preview['content'],
        ]);
    }

    /**
     * @param array<string, mixed> $itemRow
     * @return array<string, mixed>
     */
    private static function resolvePreviewItemCosts(int $jobId, int $itemId, array $itemRow, string $provider): array
    {
        $connection = Application::getConnection();
        if ($connection->isTableExists('hcaig_history')) {
            $history = $connection->query(
                'SELECT h.*, i.SEO_BILLING AS ITEM_SEO_BILLING
                 FROM hcaig_history h
                 LEFT JOIN hcaig_job_items i ON i.JOB_ID = h.JOB_ID AND i.ID = h.ITEM_ID
                 WHERE h.JOB_ID = ' . $jobId . ' AND h.ITEM_ID = ' . $itemId . ' LIMIT 1'
            )->fetch();
            if (is_array($history)) {
                $resolved = GenerationCostService::resolveHistoryRowCosts($history);

                return [
                    'tokens' => $resolved['tokens'],
                    'genCharged' => $resolved['genCharged'],
                    'genBonus' => $resolved['genBonus'],
                    'costUsd' => $resolved['costUsd'],
                    'costRub' => $resolved['costRub'],
                    'costLabel' => $resolved['costLabel'],
                ];
            }
        }

        $tokens = (int)($itemRow['TOKENS'] ?? 0);
        $model = (string)($itemRow['MODEL'] ?? '');
        $costUsd = null;
        if ($provider !== 'seo_pro' && $provider !== 'gigachat' && $tokens > 0) {
            $costUsd = GenerationCostService::calculateUsdCost(
                $provider !== '' ? $provider : 'openrouter',
                $model,
                (int)round($tokens * 0.7),
                max(0, $tokens - (int)round($tokens * 0.7))
            );
        }

        $costRub = null;
        if ($provider === 'gigachat' && $tokens > 0) {
            $costRub = GenerationCostService::calculateGigaChatRubCost(
                $model,
                (int)round($tokens * 0.7),
                max(0, $tokens - (int)round($tokens * 0.7)),
                $tokens
            );
        }

        $providerId = $provider !== '' ? $provider : 'openrouter';
        $genBonus = 0.0;

        return [
            'tokens' => $tokens,
            'genCharged' => 0.0,
            'genBonus' => $genBonus,
            'costUsd' => $costUsd !== null && $costUsd > 0 ? $costUsd : null,
            'costRub' => $costRub,
            'costLabel' => GenerationCostService::formatCostLabel($providerId, $costUsd, $costRub, $genBonus),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function countProductsForPayload(array $payload): int
    {
        $iblockId = (int)($payload['iblockId'] ?? 0);
        if ($iblockId <= 0) {
            return 0;
        }

        $productIds = array_map('intval', (array)($payload['productIds'] ?? []));
        $sectionIds = array_map('intval', (array)($payload['sectionIds'] ?? []));
        $scope = ($payload['productScope'] ?? 'selected') === 'all' ? 'all' : 'selected';

        return count(self::resolveProductsForJob($iblockId, $sectionIds, $scope, $productIds));
    }

    /**
     * @param list<int> $sectionIds
     * @param list<int> $productIds
     * @return list<array<string, mixed>>
     */
    public static function resolveJobProducts(int $iblockId, array $sectionIds, string $scope, array $productIds): array
    {
        return self::resolveProductsForJob($iblockId, $sectionIds, $scope, $productIds);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function resolveProductsForJob(int $iblockId, array $sectionIds, string $scope, array $productIds): array
    {
        $allInScope = IblockCatalogService::getProducts($iblockId, $sectionIds, []);
        if ($scope === 'all' || $productIds === []) {
            return $allInScope;
        }

        $selected = array_map('intval', $productIds);

        return array_values(array_filter(
            $allInScope,
            static fn($p) => in_array((int)$p['id'], $selected, true)
        ));
    }

    public static function populateJobItems(
        int $jobId,
        int $iblockId,
        array $sectionIds,
        string $scope,
        array $productIds,
        string $targetField = '',
        bool $overwrite = true
    ): void {
        $products = self::resolveJobProducts($iblockId, $sectionIds, $scope, $productIds);

        if ($products === []) {
            throw new \RuntimeException(
                'Не найдены товары для задания. Выберите товары вручную или проверьте разделы инфоблока.'
            );
        }

        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $count = 0;

        foreach ($products as $product) {
            $elementId = (int)$product['id'];
            $status = 'pending';
            $progress = 0;
            $logMessage = '';

            if (GenerationService::shouldSkipGenerationForItem($overwrite, $elementId, $iblockId, $targetField)) {
                $status = 'skipped';
                $progress = 100;
                $logMessage = GenerationService::SKIP_FILLED_FIELD_MESSAGE;
            }

            $connection->queryExecute(
                'INSERT INTO hcaig_job_items (JOB_ID, ELEMENT_ID, ELEMENT_NAME, STATUS, PROGRESS, LOG_MESSAGE)
                 VALUES (' . $jobId . ', ' . $elementId . ', '
                . $helper->convertToDbString($product['name']) . ', '
                . $helper->convertToDbString($status) . ', '
                . $progress . ', '
                . $helper->convertToDbString($logMessage) . ')'
            );
            $count++;
        }

        $connection->queryExecute(
            'UPDATE hcaig_jobs SET TOTAL_ITEMS = ' . $count . ', DATE_UPDATE = '
            . DbDateTime::nowSqlLiteral() . ' WHERE ID = ' . $jobId
        );

        self::recalculateJobProgress($jobId);
    }

    public static function getJobs(?string $status = null, int $page = 1, int $pageSize = self::DEFAULT_PAGE_SIZE): array
    {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $whereParts = [];
        if ($status) {
            $whereParts[] = "STATUS = '" . $helper->forSql($status) . "'";
        }
        self::appendOwnershipWhere($whereParts);
        $where = $whereParts !== [] ? 'WHERE ' . implode(' AND ', $whereParts) : '';

        $total = (int)($connection->query(
            'SELECT COUNT(*) CNT FROM hcaig_jobs ' . $where
        )->fetch()['CNT']);

        $page = max(1, $page);
        $pageSize = max(1, min(100, $pageSize));
        $offset = ($page - 1) * $pageSize;

        $rs = $connection->query(
            'SELECT * FROM hcaig_jobs ' . $where . ' ORDER BY ID DESC LIMIT ' . $pageSize . ' OFFSET ' . $offset
        );

        $jobs = [];
        while ($row = $rs->fetch()) {
            $jobs[] = self::formatJob($row);
        }

        return [
            'items' => $jobs,
            'total' => $total,
            'page' => $page,
            'pageSize' => $pageSize,
            'totalPages' => $total > 0 ? (int)ceil($total / $pageSize) : 1,
        ];
    }

    public static function getJobItems(int $jobId, ?string $status = null, int $iblockId = 0): array
    {
        self::filterOwnedJobIds([$jobId]);

        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $where = 'WHERE JOB_ID = ' . $jobId;
        if ($status) {
            $where .= " AND STATUS = '" . $helper->forSql($status) . "'";
        }

        $rs = $connection->query('SELECT * FROM hcaig_job_items ' . $where . ' ORDER BY ID ASC');
        $isPreviewJob = false;
        $jobRow = $connection->query('SELECT IS_PREVIEW FROM hcaig_jobs WHERE ID = ' . $jobId . ' LIMIT 1')->fetch();
        if ($jobRow) {
            $isPreviewJob = ($jobRow['IS_PREVIEW'] ?? 'N') === 'Y';
        }
        $items = [];
        while ($row = $rs->fetch()) {
            $items[] = self::formatJobItem($row, $iblockId, $isPreviewJob);
        }

        return $items;
    }

    public static function restartJobs(array $jobIds): void
    {
        $jobIds = self::filterOwnedJobIds($jobIds);
        if ($jobIds === []) {
            return;
        }
        $connection = Application::getConnection();
        $ids = implode(',', $jobIds);
        $now = DbDateTime::nowSqlLiteral();

        $connection->queryExecute(
            "UPDATE hcaig_job_items SET STATUS = 'pending', PROGRESS = 0, ERROR_MESSAGE = NULL, LOG_MESSAGE = NULL, TOKENS = 0, SEO_BILLING = NULL,
             EXTERNAL_KEY = NULL, EXTERNAL_STATUS = NULL, GENERATED_CONTENT = NULL, DATE_UPDATE = {$now}
             WHERE JOB_ID IN ({$ids}) AND STATUS <> 'pending'"
        );

        self::reapplySkipRulesForJobs($jobIds);

        foreach ($jobIds as $jobId) {
            self::recalculateJobProgress((int)$jobId);
        }

        $connection->queryExecute(
            "UPDATE hcaig_jobs SET EXTERNAL_BATCH_KEY = NULL, DATE_UPDATE = {$now} WHERE ID IN ({$ids})"
        );
    }

    public static function restartJobItems(array $itemIds): void
    {
        $itemIds = self::filterOwnedJobItemIds($itemIds);
        if ($itemIds === []) {
            return;
        }
        $connection = Application::getConnection();
        $ids = implode(',', $itemIds);
        $now = DbDateTime::nowSqlLiteral();

        $jobIds = [];
        $rs = $connection->query("SELECT DISTINCT JOB_ID FROM hcaig_job_items WHERE ID IN ({$ids})");
        while ($row = $rs->fetch()) {
            $jobIds[] = (int)$row['JOB_ID'];
        }
        if ($jobIds === []) {
            return;
        }

        $connection->queryExecute(
            "UPDATE hcaig_job_items SET STATUS = 'pending', PROGRESS = 0, ERROR_MESSAGE = NULL, LOG_MESSAGE = NULL, TOKENS = 0, SEO_BILLING = NULL,
             EXTERNAL_KEY = NULL, EXTERNAL_STATUS = NULL, GENERATED_CONTENT = NULL, DATE_UPDATE = {$now}
             WHERE ID IN ({$ids}) AND STATUS <> 'pending'"
        );

        $connection->queryExecute(
            "UPDATE hcaig_jobs SET EXTERNAL_BATCH_KEY = NULL, DATE_UPDATE = {$now}
             WHERE ID IN (" . implode(',', array_map('intval', $jobIds)) . ')'
        );

        self::reapplySkipRulesForJobs($jobIds);

        foreach ($jobIds as $jobId) {
            self::recalculateJobProgress($jobId);
        }
    }

    /**
     * @param list<int> $jobIds
     */
    public static function reapplySkipRulesForJobs(array $jobIds): void
    {
        foreach ($jobIds as $jobId) {
            self::reapplySkipRulesForJob((int)$jobId);
        }
    }

    private static function reapplySkipRulesForJob(int $jobId): void
    {
        if ($jobId <= 0) {
            return;
        }

        $connection = Application::getConnection();
        $job = $connection->query(
            'SELECT IBLOCK_ID, TARGET_FIELD, OVERWRITE FROM hcaig_jobs WHERE ID = ' . $jobId . ' LIMIT 1'
        )->fetch();
        if (!$job || ($job['OVERWRITE'] ?? 'N') === 'Y') {
            return;
        }

        $iblockId = (int)($job['IBLOCK_ID'] ?? 0);
        $targetField = (string)($job['TARGET_FIELD'] ?? '');
        if ($iblockId <= 0 || $targetField === '') {
            return;
        }

        $rs = $connection->query(
            "SELECT ID, ELEMENT_ID FROM hcaig_job_items WHERE JOB_ID = {$jobId} AND STATUS = 'pending'"
        );
        while ($row = $rs->fetch()) {
            if (GenerationService::shouldSkipGenerationForItem(
                false,
                (int)$row['ELEMENT_ID'],
                $iblockId,
                $targetField
            )) {
                GenerationService::skipItemDueToFilledField((int)$row['ID'], $jobId);
            }
        }
    }

    public static function recalculateJobProgressPublic(int $jobId): void
    {
        self::recalculateJobProgress($jobId);
    }

    private static function recalculateJobProgress(int $jobId): void
    {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $now = DbDateTime::nowSqlLiteral();

        $stats = $connection->query(
            'SELECT COUNT(*) TOTAL,
                SUM(CASE WHEN STATUS = \'done\' THEN 1 ELSE 0 END) DONE,
                SUM(CASE WHEN STATUS = \'skipped\' THEN 1 ELSE 0 END) SKIPPED,
                SUM(CASE WHEN STATUS IN (\'done\', \'skipped\') THEN 1 ELSE 0 END) FINISHED,
                SUM(CASE WHEN STATUS = \'pending\' THEN 1 ELSE 0 END) PENDING,
                SUM(CASE WHEN STATUS = \'running\' THEN 1 ELSE 0 END) RUNNING,
                SUM(CASE WHEN STATUS = \'error\' THEN 1 ELSE 0 END) ERRORS
             FROM hcaig_job_items WHERE JOB_ID = ' . $jobId
        )->fetch();

        $finished = (int)($stats['FINISHED'] ?? 0);
        $pending = (int)($stats['PENDING'] ?? 0);
        $running = (int)($stats['RUNNING'] ?? 0);
        $total = (int)($stats['TOTAL'] ?? 0);
        $errors = (int)($stats['ERRORS'] ?? 0);

        if ($running > 0) {
            $status = 'running';
        } elseif ($pending > 0) {
            $status = 'pending';
        } elseif ($errors > 0 && $finished === 0) {
            $status = 'error';
        } elseif ($errors > 0) {
            $status = 'error';
        } elseif ($finished >= $total && $total > 0) {
            $status = 'done';
        } else {
            $status = 'pending';
        }

        $connection->queryExecute(
            'UPDATE hcaig_jobs SET DONE_ITEMS = ' . $finished
            . ', STATUS = ' . $helper->convertToDbString($status)
            . ', ERROR_MESSAGE = NULL, DATE_UPDATE = ' . $now
            . ' WHERE ID = ' . $jobId
        );
    }

    public static function cancelJobs(array $jobIds): void
    {
        $jobIds = self::filterOwnedJobIds($jobIds);
        if ($jobIds === []) {
            return;
        }
        $connection = Application::getConnection();
        $ids = implode(',', $jobIds);
        $now = DbDateTime::nowSqlLiteral();

        $connection->queryExecute("UPDATE hcaig_jobs SET STATUS = 'cancelled', EXTERNAL_BATCH_KEY = NULL, DATE_UPDATE = {$now} WHERE ID IN ({$ids}) AND STATUS IN ('pending', 'running')");
        $connection->queryExecute("UPDATE hcaig_job_items SET STATUS = 'cancelled', DATE_UPDATE = {$now} WHERE JOB_ID IN ({$ids}) AND STATUS IN ('pending', 'running')");
    }

    public static function cancelJobItems(array $itemIds): void
    {
        $itemIds = self::filterOwnedJobItemIds($itemIds);
        if ($itemIds === []) {
            return;
        }
        $connection = Application::getConnection();
        $ids = implode(',', $itemIds);
        $now = DbDateTime::nowSqlLiteral();
        $connection->queryExecute("UPDATE hcaig_job_items SET STATUS = 'cancelled', DATE_UPDATE = {$now} WHERE ID IN ({$ids}) AND STATUS IN ('pending', 'running')");
    }

    public static function getRunningJobsCount(): int
    {
        $connection = Application::getConnection();
        $row = $connection->query("SELECT COUNT(*) CNT FROM hcaig_jobs WHERE STATUS = 'running'")->fetch();

        return (int)($row['CNT'] ?? 0);
    }

    public static function getPendingItems(int $limit): array
    {
        $connection = Application::getConnection();
        $rs = $connection->query(
            "SELECT i.*, j.MODEL, j.PROVIDER, j.TEMPERATURE, j.MAX_TOKENS, j.PROMPT, j.TARGET_FIELD, j.OVERWRITE, j.HTML_FORMAT, j.GENERATION_TYPE, j.IBLOCK_ID, j.SEO_MODE, j.CREATED_BY, j.IS_PREVIEW
             FROM hcaig_job_items i
             INNER JOIN hcaig_jobs j ON j.ID = i.JOB_ID
             WHERE i.STATUS = 'pending' AND j.STATUS IN ('pending', 'running')
               AND j.SEO_MODE <> 'Y'
             ORDER BY i.ID ASC
             LIMIT " . (int)$limit
        );

        $items = [];
        while ($row = $rs->fetch()) {
            $items[] = $row;
        }

        return $items;
    }

    private static function isBitrixAdmin(): bool
    {
        return \Hardcode\AiContentGenerator\Access\Permission::isBitrixAdmin();
    }

    /**
     * @param list<string> $whereParts
     */
    private static function appendOwnershipWhere(array &$whereParts): void
    {
        if (self::isBitrixAdmin()) {
            return;
        }

        $userId = self::currentUserId();
        if ($userId <= 0) {
            $whereParts[] = '1=0';

            return;
        }

        $whereParts[] = 'CREATED_BY = ' . $userId;
    }

    private static function currentUserId(): int
    {
        global $USER;

        return ($USER instanceof \CUser) ? (int)$USER->GetID() : 0;
    }

    /**
     * @param list<int> $jobIds
     * @return list<int>
     */
    private static function filterOwnedJobIds(array $jobIds): array
    {
        $jobIds = array_values(array_unique(array_filter(array_map('intval', $jobIds))));
        if ($jobIds === []) {
            return [];
        }

        if (self::isBitrixAdmin()) {
            return $jobIds;
        }

        $userId = self::currentUserId();
        if ($userId <= 0) {
            throw new \RuntimeException('Нет прав на изменение этих заданий');
        }

        $connection = Application::getConnection();
        $allowed = [];
        $rs = $connection->query(
            'SELECT ID FROM hcaig_jobs WHERE ID IN (' . implode(',', $jobIds) . ') AND CREATED_BY = ' . $userId
        );
        while ($row = $rs->fetch()) {
            $allowed[] = (int)$row['ID'];
        }

        if ($allowed === []) {
            throw new \RuntimeException('Нет прав на изменение этих заданий');
        }

        return $allowed;
    }

    /**
     * @param list<int> $itemIds
     * @return list<int>
     */
    private static function filterOwnedJobItemIds(array $itemIds): array
    {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds))));
        if ($itemIds === []) {
            return [];
        }

        if (self::isBitrixAdmin()) {
            return $itemIds;
        }

        $userId = self::currentUserId();
        if ($userId <= 0) {
            throw new \RuntimeException('Нет прав на изменение этих заданий');
        }

        $connection = Application::getConnection();
        $allowed = [];
        $rs = $connection->query(
            'SELECT i.ID
             FROM hcaig_job_items i
             INNER JOIN hcaig_jobs j ON j.ID = i.JOB_ID
             WHERE i.ID IN (' . implode(',', $itemIds) . ') AND j.CREATED_BY = ' . $userId
        );
        while ($row = $rs->fetch()) {
            $allowed[] = (int)$row['ID'];
        }

        if ($allowed === []) {
            throw new \RuntimeException('Нет прав на изменение этих заданий');
        }

        return $allowed;
    }

    private static function formatJob(array $row): array
    {
        $total = (int)$row['TOTAL_ITEMS'];
        $done = (int)$row['DONE_ITEMS'];
        $progress = $total > 0 ? (int)round($done / $total * 100) : 0;

        $jobId = (int)$row['ID'];
        $isPreview = ($row['IS_PREVIEW'] ?? 'N') === 'Y';
        $typeLabel = self::generationTypeLabel((string)$row['GENERATION_TYPE']);
        if ($isPreview) {
            $typeLabel = 'Предпросмотр · ' . $typeLabel;
        }

        return [
            'id' => 'job-' . $jobId,
            'jobId' => $jobId,
            'label' => HistoryService::formatJobLabel($jobId),
            'isPreview' => $isPreview,
            'iblockId' => (int)$row['IBLOCK_ID'],
            'type' => $typeLabel,
            'status' => (string)$row['STATUS'],
            'progress' => $progress,
            'log' => (string)($row['ERROR_MESSAGE'] ?: self::statusLog($row)),
            'generationType' => (string)$row['GENERATION_TYPE'],
            'provider' => ($row['SEO_MODE'] ?? 'N') === 'Y' ? 'seo_pro' : (string)($row['PROVIDER'] ?? ''),
            'model' => ($row['SEO_MODE'] ?? 'N') === 'Y' ? 'SEO PRO' : (string)$row['MODEL'],
            'seoMode' => ($row['SEO_MODE'] ?? 'N') === 'Y',
            'dateCreate' => (string)$row['DATE_CREATE'],
            'dateStart' => (string)$row['DATE_CREATE'],
            'dateEnd' => self::jobEndDate($row),
        ];
    }

    private static function jobEndDate(array $row): string
    {
        $status = (string)$row['STATUS'];
        if (!in_array($status, ['done', 'error', 'cancelled', 'skipped'], true)) {
            return '';
        }

        return (string)($row['DATE_UPDATE'] ?? '');
    }

    private static function formatJobItem(array $row, int $iblockId = 0, bool $isPreviewJob = false): array
    {
        $elementId = (int)$row['ELEMENT_ID'];
        $hasContent = trim((string)($row['GENERATED_CONTENT'] ?? '')) !== '';
        $isDone = (string)$row['STATUS'] === 'done';

        return [
            'id' => (int)$row['ID'],
            'elementId' => $elementId,
            'iblockId' => $iblockId,
            'name' => (string)$row['ELEMENT_NAME'],
            'status' => self::mapItemStatusUi((string)$row['STATUS']),
            'statusCode' => (string)$row['STATUS'],
            'log' => (string)($row['LOG_MESSAGE'] ?: $row['ERROR_MESSAGE'] ?: ''),
            'progress' => (int)$row['PROGRESS'],
            'externalStatus' => (string)($row['EXTERNAL_STATUS'] ?? ''),
            'hasPreviewResult' => $isPreviewJob && $hasContent && $isDone,
            'seoBilling' => SeoBillingService::decodeBillingJson(
                isset($row['SEO_BILLING']) ? (string)$row['SEO_BILLING'] : null
            ),
            'genCharged' => (int)($row['TOKENS'] ?? 0),
            'publicUrl' => $iblockId > 0 ? IblockCatalogService::getElementPublicUrl($iblockId, $elementId) : '',
            'adminUrl' => $iblockId > 0 ? IblockCatalogService::getElementAdminUrl($iblockId, $elementId) : '',
        ];
    }

    private static function mapItemStatusUi(string $status): string
    {
        return match ($status) {
            'done' => 'Выполнено',
            'running' => 'В процессе',
            'error' => 'ошибка',
            'cancelled' => 'отменено',
            'skipped' => 'Пропущено',
            default => 'ожидает',
        };
    }

    private static function generationTypeLabel(string $type): string
    {
        return match ($type) {
            'seo_title', 'seo_description', 'keywords' => 'SEO',
            'description', 'preview_description' => 'Описания',
            'short_description' => 'Краткое описание',
            default => $type,
        };
    }

    private static function statusLog(array $row): string
    {
        return match ((string)$row['STATUS']) {
            'running' => self::runningStatusLog($row),
            'done' => 'Завершено успешно',
            'skipped' => GenerationService::SKIP_FILLED_FIELD_MESSAGE,
            'error' => 'Ошибка выполнения',
            'cancelled' => 'Отменено',
            default => 'Ожидает запуска агента',
        };
    }

    private static function runningStatusLog(array $row): string
    {
        $minutes = self::estimateRunningMinutes($row);

        return 'Задание выполняется. Среднее время выполнения ' . $minutes . ' минут.';
    }

    private static function estimateRunningMinutes(array $row): int
    {
        $total = max(0, (int)$row['TOTAL_ITEMS']);
        if ($total === 0) {
            return 0;
        }

        if (($row['SEO_MODE'] ?? 'N') === 'Y') {
            return $total * 3;
        }

        return (int)max(1, (int)ceil($total * 30 / 60));
    }
}

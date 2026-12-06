<?php

namespace Hardcode\AiContentGenerator\Service;

use Bitrix\Main\Application;
use Hardcode\AiContentGenerator\Config\Options;
use Hardcode\AiContentGenerator\Helper\DbDateTime;
use Hardcode\AiContentGenerator\Helper\SchemaService;
use Hardcode\AiContentGenerator\License\ModuleLicense;

class SeoJobProcessor
{
    public static function tick(): void
    {
        if (!SeoExternalService::isConfigured()) {
            return;
        }

        SchemaService::ensureSchema();
        self::failOrphanedSeoPreviewItems();
        self::pollActiveBatches();
        self::pollExternalGenerationItems();
        self::submitPendingBatches();
    }

    /**
     * Preview SEO без EXTERNAL_KEY refresh не подхватит — помечаем ошибкой после таймаута.
     */
    private static function failOrphanedSeoPreviewItems(): void
    {
        $connection = Application::getConnection();
        $rs = $connection->query(
            "SELECT i.ID AS ITEM_ID, i.JOB_ID, i.DATE_UPDATE, j.DATE_CREATE AS JOB_DATE_CREATE
             FROM hcaig_job_items i
             INNER JOIN hcaig_jobs j ON j.ID = i.JOB_ID
             WHERE j.SEO_MODE = 'Y'
               AND j.IS_PREVIEW = 'Y'
               AND j.STATUS IN ('pending', 'running')
               AND i.STATUS IN ('pending', 'running')
               AND (i.EXTERNAL_KEY IS NULL OR i.EXTERNAL_KEY = '')
             ORDER BY i.ID ASC
             LIMIT 20"
        );

        $now = time();
        while ($row = $rs->fetch()) {
            $stamp = strtotime((string)($row['DATE_UPDATE'] ?? '')) ?: strtotime((string)($row['JOB_DATE_CREATE'] ?? ''));
            if ($stamp <= 0 || ($now - $stamp) < 180) {
                continue;
            }
            self::failItem(
                (int)$row['ITEM_ID'],
                (int)$row['JOB_ID'],
                'Не удалось получить ключ SEO PRO. Обновите страницу и запустите предпросмотр снова.'
            );
        }
    }

    private static function pollActiveBatches(): void
    {
        $connection = Application::getConnection();
        $rs = $connection->query(
            "SELECT * FROM hcaig_jobs
             WHERE SEO_MODE = 'Y'
               AND STATUS IN ('pending', 'running')
               AND EXTERNAL_BATCH_KEY IS NOT NULL
               AND EXTERNAL_BATCH_KEY <> ''
             ORDER BY ID ASC
             LIMIT 5"
        );

        while ($job = $rs->fetch()) {
            try {
                self::pollJobBatch($job);
            } catch (\Throwable $e) {
                self::markJobError((int)$job['ID'], $e->getMessage());
            }
        }
    }

    /**
     * @param array<string, mixed> $job
     */
    private static function pollJobBatch(array $job): void
    {
        $jobId = (int)$job['ID'];
        $batchKey = (string)$job['EXTERNAL_BATCH_KEY'];
        if ($batchKey === '') {
            return;
        }

        $batch = SeoExternalService::getBatch($batchKey);
        $items = (array)($batch['items'] ?? []);

        foreach ($items as $batchItem) {
            self::processBatchItem($job, (array)$batchItem);
        }

        if (self::isBatchFinished($jobId, $batchKey)) {
            $connection = Application::getConnection();
            $connection->queryExecute(
                'UPDATE hcaig_jobs SET EXTERNAL_BATCH_KEY = NULL, DATE_UPDATE = '
                . DbDateTime::nowSqlLiteral() . ' WHERE ID = ' . $jobId
            );
            QueueService::recalculateJobProgressPublic($jobId);
        }
    }

    private static function pollExternalGenerationItems(): void
    {
        $connection = Application::getConnection();
        $rs = $connection->query(
            "SELECT i.ID AS ITEM_ID, i.ELEMENT_ID, i.EXTERNAL_KEY, i.STATUS AS ITEM_STATUS
             FROM hcaig_job_items i
             INNER JOIN hcaig_jobs j ON j.ID = i.JOB_ID
             WHERE j.SEO_MODE = 'Y'
               AND j.STATUS IN ('pending', 'running', 'error')
               AND i.STATUS IN ('pending', 'running', 'error')
               AND i.EXTERNAL_KEY IS NOT NULL
               AND i.EXTERNAL_KEY <> ''
             ORDER BY i.DATE_UPDATE ASC
             LIMIT 30"
        );

        while ($row = $rs->fetch()) {
            $externalKey = trim((string)($row['EXTERNAL_KEY'] ?? ''));
            if ($externalKey === '') {
                continue;
            }

            try {
                $generation = SeoExternalService::getGeneration($externalKey);
                $itemRow = $connection->query(
                    'SELECT * FROM hcaig_job_items WHERE ID = ' . (int)$row['ITEM_ID'] . ' LIMIT 1'
                )->fetch();
                if (!$itemRow || !in_array((string)$itemRow['STATUS'], ['pending', 'running', 'error'], true)) {
                    continue;
                }

                $job = self::fetchJobRow((int)$itemRow['JOB_ID']);
                if ($job === null) {
                    continue;
                }

                $batchItem = is_array($generation) ? $generation : [];
                $batchItem['client_ref'] = (string)($batchItem['client_ref'] ?? $itemRow['ELEMENT_ID']);
                $batchItem['key'] = (string)($batchItem['key'] ?? $externalKey);
                self::processBatchItem($job, $batchItem);
            } catch (\Throwable) {
                /* skip item until next poll */
            }
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function fetchJobRow(int $jobId): ?array
    {
        if ($jobId <= 0) {
            return null;
        }

        $connection = Application::getConnection();
        $job = $connection->query('SELECT * FROM hcaig_jobs WHERE ID = ' . $jobId . ' LIMIT 1')->fetch();

        return is_array($job) ? $job : null;
    }

    /**
     * @param array<string, mixed> $batchItem
     */
    private static function resolveBatchItemStatus(array $batchItem): string
    {
        $status = trim((string)($batchItem['status'] ?? $batchItem['generation_status'] ?? ''));
        if ($status !== '') {
            return $status;
        }

        $checks = (array)($batchItem['checks'] ?? []);
        if (($checks['ready_to_start'] ?? null) === false && !empty($checks['failed'])) {
            return 'presale_failed';
        }

        return '';
    }

    /**
     * @param array<string, mixed> $job
     * @param array<string, mixed> $batchItem
     */
    private static function processBatchItem(array $job, array $batchItem): void
    {
        $clientRef = (string)($batchItem['client_ref'] ?? '');
        $elementId = (int)$clientRef;
        if ($elementId <= 0) {
            return;
        }

        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $row = $connection->query(
            'SELECT * FROM hcaig_job_items WHERE JOB_ID = ' . (int)$job['ID']
            . ' AND ELEMENT_ID = ' . $elementId
            . " AND STATUS IN ('pending', 'running', 'error')"
            . ' LIMIT 1'
        )->fetch();

        if (!$row) {
            return;
        }

        $itemId = (int)$row['ID'];
        $status = self::resolveBatchItemStatus($batchItem);
        $externalKey = (string)($batchItem['key'] ?? '');

        self::persistItemBilling($connection, $itemId, $batchItem);

        if ($externalKey !== '' && ($row['EXTERNAL_KEY'] ?? '') === '') {
            $connection->queryExecute(
                'UPDATE hcaig_job_items SET EXTERNAL_KEY = '
                . $helper->convertToDbString($externalKey)
                . ', EXTERNAL_STATUS = ' . $helper->convertToDbString($status)
                . ", STATUS = 'running', PROGRESS = 20, LOG_MESSAGE = 'SEO PRO: "
                . $helper->forSql((string)($batchItem['status_description'] ?? $status))
                . "', DATE_UPDATE = " . DbDateTime::nowSqlLiteral()
                . ' WHERE ID = ' . $itemId
            );
        }

        if ($status === 'presale') {
            $presaleLog = self::formatPresaleLogMessage($batchItem);
            if ($presaleLog !== '') {
                $connection->queryExecute(
                    'UPDATE hcaig_job_items SET LOG_MESSAGE = '
                    . $helper->convertToDbString($presaleLog)
                    . ', DATE_UPDATE = ' . DbDateTime::nowSqlLiteral()
                    . ' WHERE ID = ' . $itemId
                );
            }
            if ($externalKey !== '' && SeoExternalService::isChecksReady($batchItem)) {
                try {
                    SeoExternalService::startGeneration($externalKey);
                } catch (\Throwable $e) {
                    self::failItem($itemId, (int)$job['ID'], $e->getMessage());

                    return;
                }
            }
        }

        if ($status === 'completed') {
            $result = (array)($batchItem['result'] ?? []);
            $html = (string)($result['text_html'] ?? '');
            if ($html === '') {
                $html = (string)($result['text_plain'] ?? '');
            }
            if ($html === '') {
                $html = (string)($result['text'] ?? '');
            }
            if ($html === '') {
                self::failItem($itemId, (int)$job['ID'], 'SEO-сервис вернул пустой результат');

                return;
            }

            $isPreview = ($job['IS_PREVIEW'] ?? 'N') === 'Y';
            if ($isPreview) {
                GenerationService::completePreviewFromSeo(
                    $itemId,
                    (int)$job['ID'],
                    $html,
                    $batchItem,
                    array_merge($row, [
                        'GENERATION_TYPE' => (string)$job['GENERATION_TYPE'],
                        'CREATED_BY' => (int)($job['CREATED_BY'] ?? 0),
                    ])
                );
            } else {
                try {
                    GenerationService::applyToElement(
                        $elementId,
                        (int)$job['IBLOCK_ID'],
                        (string)$job['TARGET_FIELD'],
                        $html,
                        ($job['OVERWRITE'] ?? 'N') === 'Y',
                        true,
                        (int)($job['CREATED_BY'] ?? 0)
                    );
                } catch (\Throwable $e) {
                    self::failItem($itemId, (int)$job['ID'], $e->getMessage());

                    return;
                }
            }

            $logMessage = $isPreview ? 'Предпросмотр готов' : self::formatCompletedLogMessage($batchItem);
            $tokensCharged = self::resolveTokensCharged($batchItem);
            $billingSql = self::buildBillingSql($batchItem, $helper);
            $connection->queryExecute(
                'UPDATE hcaig_job_items SET STATUS = \'done\', PROGRESS = 100,'
                . ' EXTERNAL_STATUS = ' . $helper->convertToDbString($status)
                . ', LOG_MESSAGE = ' . $helper->convertToDbString($logMessage)
                . ', TOKENS = ' . $tokensCharged
                . $billingSql
                . ', ERROR_MESSAGE = NULL, DATE_UPDATE = '
                . DbDateTime::nowSqlLiteral() . ' WHERE ID = ' . $itemId
            );
            QueueService::recalculateJobProgressPublic((int)$job['ID']);

            return;
        }

        if (in_array($status, ['failed', 'cancelled', 'presale_failed'], true)) {
            self::handleFailedBatchItem($job, $row, $batchItem, $status);
        } elseif ($status !== '') {
            $progress = match ($status) {
                'presale' => 15,
                'queued' => 30,
                'running' => 60,
                default => 20,
            };
            $recoverFromError = ($row['STATUS'] ?? '') === 'error'
                && !in_array($status, ['failed', 'cancelled', 'presale_failed'], true);
            $connection->queryExecute(
                'UPDATE hcaig_job_items SET EXTERNAL_STATUS = '
                . $helper->convertToDbString($status)
                . ($recoverFromError ? ", STATUS = 'running', ERROR_MESSAGE = NULL" : '')
                . ', PROGRESS = ' . $progress
                . ", LOG_MESSAGE = 'SEO PRO: "
                . $helper->forSql((string)($batchItem['status_description'] ?? $status))
                . "', DATE_UPDATE = " . DbDateTime::nowSqlLiteral()
                . ' WHERE ID = ' . $itemId
            );
            if ($recoverFromError) {
                QueueService::recalculateJobProgressPublic((int)$job['ID']);
            }
        }
    }

    /**
     * @param array<string, mixed> $job
     * @param array<string, mixed> $row
     * @param array<string, mixed> $batchItem
     */
    private static function handleFailedBatchItem(array $job, array $row, array $batchItem, string $status): void
    {
        $itemId = (int)$row['ID'];
        $jobId = (int)$job['ID'];
        $message = SeoExternalService::formatJobError($batchItem);

        if ($status === 'cancelled') {
            $message = 'Отменено';
        }

        self::failItem($itemId, $jobId, $message, $status);
    }

    private static function failItem(int $itemId, int $jobId, string $message, ?string $externalStatus = null): void
    {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $connection->queryExecute(
            'UPDATE hcaig_job_items SET STATUS = \'error\', PROGRESS = 0, ERROR_MESSAGE = '
            . $helper->convertToDbString($message)
            . ', EXTERNAL_STATUS = ' . $helper->convertToDbString($externalStatus ?? 'failed')
            . ', DATE_UPDATE = ' . DbDateTime::nowSqlLiteral()
            . ' WHERE ID = ' . $itemId
        );
        QueueService::recalculateJobProgressPublic($jobId);
    }

    private static function isBatchFinished(int $jobId, string $batchKey): bool
    {
        $connection = Application::getConnection();
        $running = (int)($connection->query(
            "SELECT COUNT(*) CNT FROM hcaig_job_items
             WHERE JOB_ID = {$jobId} AND STATUS IN ('pending', 'running')"
        )->fetch()['CNT'] ?? 0);

        if ($running > 0) {
            return false;
        }

        try {
            $batch = SeoExternalService::getBatch($batchKey);
            $summary = (array)($batch['summary'] ?? []);
            $active = (int)($summary['presale_pending'] ?? 0)
                + (int)($summary['queued'] ?? 0)
                + (int)($summary['running'] ?? 0)
                + (int)($summary['ready_to_start'] ?? 0);

            return $active === 0;
        } catch (\Throwable) {
            return true;
        }
    }

    private static function submitPendingBatches(): void
    {
        $connection = Application::getConnection();
        $rs = $connection->query(
            "SELECT * FROM hcaig_jobs
             WHERE SEO_MODE = 'Y'
               AND (IS_PREVIEW IS NULL OR IS_PREVIEW <> 'Y')
               AND STATUS IN ('pending', 'running')
               AND (EXTERNAL_BATCH_KEY IS NULL OR EXTERNAL_BATCH_KEY = '')
             ORDER BY ID ASC
             LIMIT 3"
        );

        while ($job = $rs->fetch()) {
            $jobId = (int)$job['ID'];
            $pendingCount = (int)($connection->query(
                "SELECT COUNT(*) CNT FROM hcaig_job_items WHERE JOB_ID = {$jobId} AND STATUS = 'pending'"
            )->fetch()['CNT'] ?? 0);

            if ($pendingCount <= 0) {
                QueueService::recalculateJobProgressPublic($jobId);
                continue;
            }

            try {
                self::submitJobBatch($job);
            } catch (\Throwable $e) {
                self::markJobError($jobId, $e->getMessage());
            }
        }
    }

    /**
     * @param array<string, mixed> $job
     */
    private static function submitJobBatch(array $job): void
    {
        $jobId = (int)$job['ID'];
        $iblockId = (int)$job['IBLOCK_ID'];
        $brief = (string)($job['SEO_BRIEF'] ?? '');
        $maxWords = max(50, min(5000, (int)($job['SEO_MAX_WORDS'] ?? 400)));
        $pipelineCode = trim((string)($job['SEO_PIPELINE'] ?? ''));
        $pipelineVersion = (int)($job['SEO_PIPELINE_VERSION'] ?? 0);
        if ($pipelineCode === '') {
            $pipelineCode = SeoExternalService::PIPELINE;
        }
        if ($pipelineVersion <= 0) {
            $pipelineVersion = SeoExternalService::getResolvedPipelineVersion();
        }

        $connection = Application::getConnection();
        $rs = $connection->query(
            'SELECT * FROM hcaig_job_items WHERE JOB_ID = ' . $jobId
            . " AND STATUS = 'pending' ORDER BY ID ASC LIMIT " . Options::getAgentBatchSize()
        );

        $batchItems = [];
        while ($row = $rs->fetch()) {
            $elementId = (int)$row['ELEMENT_ID'];
            if (!ModuleLicense::canGenerateForElement($elementId)) {
                self::failItem((int)$row['ID'], $jobId, ModuleLicense::getDemoProductLimitMessage());
                continue;
            }
            if (GenerationService::shouldSkipGenerationForItem(
                ($job['OVERWRITE'] ?? 'N') === 'Y',
                $elementId,
                $iblockId,
                (string)($job['TARGET_FIELD'] ?? '')
            )) {
                GenerationService::skipItemDueToFilledField((int)$row['ID'], $jobId);
                continue;
            }
            try {
                $payload = SeoExternalService::buildBatchItemPayload(
                    $iblockId,
                    $elementId,
                    $brief,
                    $maxWords
                );
                $batchItems[] = $payload;
            } catch (\Throwable $e) {
                self::failItem((int)$row['ID'], $jobId, $e->getMessage());
            }
        }

        if ($batchItems === []) {
            return;
        }

        $response = SeoExternalService::createBatch($batchItems, true, $pipelineCode, $pipelineVersion);
        $batchKey = (string)($response['batch_key'] ?? '');
        if ($batchKey === '') {
            throw new \RuntimeException('SEO-сервис не вернул batch_key');
        }

        $helper = $connection->getSqlHelper();
        $connection->queryExecute(
            'UPDATE hcaig_jobs SET STATUS = \'running\', EXTERNAL_BATCH_KEY = '
            . $helper->convertToDbString($batchKey)
            . ', DATE_UPDATE = ' . DbDateTime::nowSqlLiteral()
            . ' WHERE ID = ' . $jobId
        );

        foreach ((array)($response['items'] ?? []) as $accepted) {
            $accepted = (array)$accepted;
            $elementId = (int)($accepted['client_ref'] ?? 0);
            $externalKey = (string)($accepted['key'] ?? '');
            if ($elementId <= 0) {
                continue;
            }

            $connection->queryExecute(
                'UPDATE hcaig_job_items SET STATUS = \'running\', PROGRESS = 10, EXTERNAL_KEY = '
                . $helper->convertToDbString($externalKey)
                . ', EXTERNAL_STATUS = ' . $helper->convertToDbString((string)($accepted['status'] ?? 'presale'))
                . ", LOG_MESSAGE = 'SEO PRO: отправлено', DATE_UPDATE = "
                . DbDateTime::nowSqlLiteral()
                . ' WHERE JOB_ID = ' . $jobId . ' AND ELEMENT_ID = ' . $elementId
                . " AND STATUS = 'pending'"
            );
        }

        foreach ((array)($response['rejected'] ?? []) as $rejected) {
            $rejected = (array)$rejected;
            $index = (int)($rejected['index'] ?? -1);
            if ($index < 0 || !isset($batchItems[$index])) {
                continue;
            }
            $elementId = (int)$batchItems[$index]['client_ref'];
            $errors = [];
            foreach ((array)($rejected['errors'] ?? []) as $field => $messages) {
                $codes = array_map('strval', (array)$messages);
                $text = SeoApiCatalogService::translateValidationCodes($codes);
                $errors[] = (string)$field . ': ' . ($text !== '' ? $text : implode('; ', $codes));
            }
            $itemRow = $connection->query(
                'SELECT ID FROM hcaig_job_items WHERE JOB_ID = ' . $jobId
                . ' AND ELEMENT_ID = ' . $elementId . ' LIMIT 1'
            )->fetch();
            if ($itemRow) {
                self::failItem((int)$itemRow['ID'], $jobId, $errors !== [] ? implode('. ', $errors) : 'Отклонено SEO-сервисом');
            }
        }
    }

    /**
     * @param array<string, mixed> $batchItem
     */
    private static function formatPresaleLogMessage(array $batchItem): string
    {
        $messages = SeoExternalService::extractMessages($batchItem);
        if ($messages === []) {
            $status = trim((string)($batchItem['status_description'] ?? 'Проверка входных данных'));

            return 'SEO PRO: ' . $status;
        }

        return 'SEO PRO: ' . implode('; ', $messages);
    }

    /**
     * @param array<string, mixed> $batchItem
     */
    private static function formatCompletedLogMessage(array $batchItem): string
    {
        $result = (array)($batchItem['result'] ?? []);
        $parts = ['готово'];
        $wordCount = (int)($result['word_count'] ?? 0);
        if ($wordCount > 0) {
            $parts[] = $wordCount . ' слов';
        }
        $genCharged = self::parseGenCharged($batchItem);
        $bonusCharged = self::parseBonusCharged($batchItem);
        if ($genCharged > 0) {
            $parts[] = 'списано ' . self::formatGenAmount($genCharged) . ' ГЕН';
        }
        if ($bonusCharged > 0) {
            $parts[] = 'бонус ' . self::formatGenAmount($bonusCharged) . ' ГЕН';
        }

        return 'SEO PRO: ' . implode(', ', $parts);
    }

    /**
     * @param array<string, mixed> $batchItem
     */
    private static function resolveTokensCharged(array $batchItem): int
    {
        $total = self::parseGenCharged($batchItem) + self::parseBonusCharged($batchItem);
        if ($total <= 0) {
            return 0;
        }

        return (int)max(1, round($total));
    }

    /**
     * @param array<string, mixed> $result
     */
    private static function parseGenCharged(array $result): float
    {
        if (isset($result['gen_charged'])) {
            return SeoBillingService::parseAmount($result['gen_charged']);
        }

        $billing = $result['billing'] ?? null;
        if (is_array($billing)) {
            $gen = $billing['gen'] ?? null;
            if (is_array($gen) && isset($gen['charged'])) {
                return SeoBillingService::parseAmount($gen['charged']);
            }
        }

        $resultBody = $result['result'] ?? null;
        if (is_array($resultBody) && isset($resultBody['gen_charged'])) {
            return SeoBillingService::parseAmount($resultBody['gen_charged']);
        }

        return (float)(int)($result['generations_charged'] ?? 0);
    }

    /**
     * @param array<string, mixed> $result
     */
    private static function parseBonusCharged(array $result): float
    {
        $billing = $result['billing'] ?? null;
        if (!is_array($billing)) {
            return 0.0;
        }

        $bonus = $billing['bonus'] ?? null;
        if (!is_array($bonus)) {
            return 0.0;
        }

        return SeoBillingService::parseAmount($bonus['charged'] ?? 0);
    }

    private static function formatGenAmount(float $value): string
    {
        if (abs($value - round($value)) < 0.00001) {
            return (string)(int)round($value);
        }

        return rtrim(rtrim(number_format($value, 4, '.', ' '), '0'), '.');
    }

    /**
     * @param array<string, mixed> $batchItem
     */
    private static function buildBillingSql(array $batchItem, $helper): string
    {
        $snapshot = self::encodeBillingSnapshot($batchItem);
        if ($snapshot === null) {
            return '';
        }

        return ', SEO_BILLING = ' . $helper->convertToDbString($snapshot);
    }

    /**
     * @param array<string, mixed> $batchItem
     */
    private static function encodeBillingSnapshot(array $batchItem): ?string
    {
        $billing = $batchItem['billing'] ?? null;
        if (!is_array($billing)) {
            return null;
        }

        $snapshot = SeoBillingService::normalizeBillingSnapshot($billing, $batchItem);
        if ($snapshot === null) {
            return null;
        }

        $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE);

        return $json !== false ? $json : null;
    }

    /**
     * @param array<string, mixed> $batchItem
     */
    private static function persistItemBilling($connection, int $itemId, array $batchItem): void
    {
        $snapshot = self::encodeBillingSnapshot($batchItem);
        if ($snapshot === null) {
            return;
        }

        $helper = $connection->getSqlHelper();
        $connection->queryExecute(
            'UPDATE hcaig_job_items SET SEO_BILLING = '
            . $helper->convertToDbString($snapshot)
            . ', DATE_UPDATE = ' . DbDateTime::nowSqlLiteral()
            . ' WHERE ID = ' . $itemId
        );
    }

    private static function markJobError(int $jobId, string $message): void
    {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $connection->queryExecute(
            'UPDATE hcaig_jobs SET STATUS = \'error\', ERROR_MESSAGE = '
            . $helper->convertToDbString($message)
            . ', EXTERNAL_BATCH_KEY = NULL, DATE_UPDATE = '
            . DbDateTime::nowSqlLiteral() . ' WHERE ID = ' . $jobId
        );
    }
}

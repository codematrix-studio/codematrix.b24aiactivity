<?php

namespace Hardcode\AiContentGenerator\Service;

use Bitrix\Main\Application;
use Bitrix\Main\Type\DateTime;
use CUser;
use Hardcode\AiContentGenerator\Helper\DbDateTime;
use Hardcode\AiContentGenerator\Helper\SchemaService;

class HistoryService
{
    public const DEFAULT_PAGE_SIZE = 25;

    private const TYPE_LABELS = [
        'seo_title' => 'SEO title',
        'seo_description' => 'SEO description',
        'keywords' => 'Keywords',
        'description' => 'Описание товара',
        'short_description' => 'Краткое описание',
    ];

    private static bool $schemaChecked = false;
    private static int $lastSyncCount = 0;

    public static function getLastSyncCount(): int
    {
        return self::$lastSyncCount;
    }

    public static function ensureSchema(): void
    {
        if (self::$schemaChecked) {
            return;
        }

        SchemaService::ensureSchema();

        $connection = Application::getConnection();
        if ($connection->isTableExists('hcaig_history')) {
            self::$schemaChecked = true;

            return;
        }

        $connection->queryExecute(
            'CREATE TABLE IF NOT EXISTS hcaig_history (
                ID INT(11) NOT NULL AUTO_INCREMENT,
                DATE_CREATE DATETIME NOT NULL,
                JOB_ID INT(11) NULL,
                ITEM_ID INT(11) NULL,
                ELEMENT_ID INT(11) NULL,
                ELEMENT_NAME VARCHAR(500) NULL,
                GENERATION_TYPE VARCHAR(64) NULL,
                PROVIDER VARCHAR(32) NULL,
                MODEL VARCHAR(255) NULL,
                TOKENS INT(11) NOT NULL DEFAULT 0,
                GEN_CHARGED DECIMAL(12,4) NULL,
                COST_USD DECIMAL(12,6) NULL,
                COST_RUB DECIMAL(12,2) NULL,
                STATUS VARCHAR(32) NULL,
                USER_ID INT(11) NOT NULL DEFAULT 0,
                PRIMARY KEY (ID),
                KEY IX_HCAIG_HISTORY_DATE (DATE_CREATE),
                KEY IX_HCAIG_HISTORY_JOB_ITEM (JOB_ID, ITEM_ID)
            )'
        );

        self::$schemaChecked = true;
    }

    /**
     * @param array<string, mixed> $entry
     */
    public static function add(array $entry): void
    {
        self::ensureSchema();

        $jobId = (int)($entry['jobId'] ?? 0);
        $itemId = (int)($entry['itemId'] ?? 0);
        if ($jobId > 0 && $itemId > 0 && self::existsForJobItem($jobId, $itemId)) {
            return;
        }

        global $USER;

        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $userId = (int)($entry['userId'] ?? 0);
        if ($userId <= 0 && is_object($USER) && method_exists($USER, 'GetID')) {
            $userId = (int)$USER->GetID();
        }

        $dateCreate = $entry['dateCreate'] ?? null;
        if (!$dateCreate instanceof DateTime) {
            $dateCreate = new DateTime();
        }

        $connection->queryExecute(
            'INSERT INTO hcaig_history (DATE_CREATE, JOB_ID, ITEM_ID, ELEMENT_ID, ELEMENT_NAME, GENERATION_TYPE, PROVIDER, MODEL, TOKENS, GEN_CHARGED, COST_USD, COST_RUB, STATUS, USER_ID)
             VALUES (' . DbDateTime::toSqlLiteral($dateCreate) . ', '
            . $jobId . ', '
            . $itemId . ', '
            . (int)($entry['elementId'] ?? 0) . ', '
            . $helper->convertToDbString((string)($entry['elementName'] ?? '')) . ', '
            . $helper->convertToDbString((string)($entry['generationType'] ?? '')) . ', '
            . $helper->convertToDbString((string)($entry['provider'] ?? '')) . ', '
            . $helper->convertToDbString((string)($entry['model'] ?? '')) . ', '
            . (int)($entry['tokens'] ?? 0) . ', '
            . self::sqlNullableFloat($entry['genCharged'] ?? null) . ', '
            . self::sqlNullableFloat($entry['costUsd'] ?? null) . ', '
            . self::sqlNullableFloat($entry['costRub'] ?? null) . ', '
            . $helper->convertToDbString((string)($entry['status'] ?? '')) . ', '
            . $userId . ')'
        );
    }

    public static function syncMissingFromJobItems(): int
    {
        self::$lastSyncCount = 0;

        try {
            self::ensureSchema();
            self::repairHistoryDates();

            $connection = Application::getConnection();
            if (!$connection->isTableExists('hcaig_job_items') || !$connection->isTableExists('hcaig_jobs')) {
                return 0;
            }

            $rs = $connection->query(
                'SELECT i.ID AS ITEM_ID, i.JOB_ID, i.ELEMENT_ID, i.ELEMENT_NAME, i.TOKENS, i.STATUS AS ITEM_STATUS, i.DATE_UPDATE,
                        i.SEO_BILLING,
                        j.GENERATION_TYPE, j.MODEL, j.PROVIDER, j.SEO_MODE, j.CREATED_BY, j.DATE_CREATE AS JOB_DATE_CREATE
                 FROM hcaig_job_items i
                 INNER JOIN hcaig_jobs j ON j.ID = i.JOB_ID
                 LEFT JOIN hcaig_history h ON h.JOB_ID = i.JOB_ID AND h.ITEM_ID = i.ID
                 WHERE LOWER(i.STATUS) IN (\'done\', \'error\') AND h.ID IS NULL'
            );

            while ($row = $rs->fetch()) {
                try {
                    $itemStatus = strtolower((string)($row['ITEM_STATUS'] ?? ''));
                    $provider = trim((string)($row['PROVIDER'] ?? ''));
                    if (($row['SEO_MODE'] ?? 'N') === 'Y' || (string)$row['MODEL'] === 'SEO PRO') {
                        $provider = 'seo_pro';
                    } elseif ($provider === '') {
                        $provider = 'openrouter';
                    }

                    $entry = [
                        'jobId' => (int)$row['JOB_ID'],
                        'itemId' => (int)$row['ITEM_ID'],
                        'elementId' => (int)$row['ELEMENT_ID'],
                        'elementName' => (string)$row['ELEMENT_NAME'],
                        'generationType' => (string)$row['GENERATION_TYPE'],
                        'provider' => $provider,
                        'model' => (string)$row['MODEL'],
                        'status' => $itemStatus === 'done' ? 'ok' : 'error',
                        'userId' => (int)$row['CREATED_BY'],
                        'dateCreate' => self::resolveRowDate($row['DATE_UPDATE'] ?? null, $row['JOB_DATE_CREATE'] ?? null, true),
                        'tokens' => 0,
                        'genCharged' => null,
                        'costUsd' => null,
                        'costRub' => null,
                    ];

                    if ($provider === 'seo_pro') {
                        $billing = SeoBillingService::decodeBillingJson(isset($row['SEO_BILLING']) ? (string)$row['SEO_BILLING'] : null);
                        $costs = GenerationCostService::resolveFromSeoBilling($billing, is_array($billing) ? $billing : []);
                        $entry['genCharged'] = $costs['genCharged'];
                        $entry['costRub'] = $costs['costRub'];
                    } else {
                        $entry['tokens'] = (int)$row['TOKENS'];
                    }

                    self::add($entry);
                    self::$lastSyncCount++;
                } catch (\Throwable) {
                    continue;
                }
            }
        } catch (\Throwable) {
            self::$lastSyncCount = 0;
        }

        return self::$lastSyncCount;
    }

    public static function repairHistoryDates(): void
    {
        $connection = Application::getConnection();
        if (!$connection->isTableExists('hcaig_history') || !$connection->isTableExists('hcaig_job_items')) {
            return;
        }

        try {
            $connection->queryExecute(
                'UPDATE hcaig_history h
                 INNER JOIN hcaig_job_items i ON h.JOB_ID = i.JOB_ID AND h.ITEM_ID = i.ID
                 SET h.DATE_CREATE = COALESCE(i.DATE_UPDATE, CURRENT_TIMESTAMP)
                 WHERE LOWER(i.STATUS) = \'done\'
                   AND (h.DATE_CREATE IS NULL OR h.DATE_CREATE < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 8 DAY))'
            );
        } catch (\Throwable) {
            /* ignore repair errors */
        }
    }

    public static function formatJobLabel(int $jobId): string
    {
        return $jobId > 0 ? 'Задание-' . $jobId : '—';
    }

    public static function repairHistoryUsage(): void
    {
        self::ensureSchema();

        $connection = Application::getConnection();
        if (!$connection->isTableExists('hcaig_history')) {
            return;
        }

        try {
            $connection->queryExecute(
                "UPDATE hcaig_history
                 SET TOKENS = 0
                 WHERE STATUS = 'ok'
                   AND (PROVIDER = 'seo_pro' OR MODEL = 'SEO PRO')"
            );
        } catch (\Throwable) {
            /* ignore repair errors */
        }
    }

    /**
     * @param array<string, mixed> $request
     * @return array<string, mixed>
     */
    public static function parseFilters(array $request): array
    {
        return [
            'periodDays' => (int)($request['periodDays'] ?? 0),
            'provider' => (string)($request['provider'] ?? ''),
            'model' => (string)($request['model'] ?? ''),
            'userId' => (int)($request['userId'] ?? 0),
            'type' => (string)($request['type'] ?? ''),
            'jobId' => (int)($request['jobId'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public static function restrictFiltersForCurrentUser(array $filters): array
    {
        if (\Hardcode\AiContentGenerator\Access\Permission::isBitrixAdmin()) {
            return $filters;
        }

        global $USER;
        $filters['userId'] = ($USER instanceof \CUser) ? (int)$USER->GetID() : 0;

        return $filters;
    }

    private static function existsForJobItem(int $jobId, int $itemId): bool
    {
        $connection = Application::getConnection();
        $row = $connection->query(
            'SELECT ID FROM hcaig_history WHERE JOB_ID = ' . $jobId . ' AND ITEM_ID = ' . $itemId . ' LIMIT 1'
        )->fetch();

        return (bool)$row;
    }

    private static function resolveRowDate(mixed $itemDate, mixed $jobDate, bool $useNowIfMissing = false): DateTime
    {
        $parsed = self::parseDateValue($itemDate);
        if ($parsed !== null) {
            return $parsed;
        }

        if (!$useNowIfMissing) {
            $parsed = self::parseDateValue($jobDate);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        return new DateTime();
    }

    private static function parseDateValue(mixed $value): ?DateTime
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof DateTime) {
            return $value;
        }

        if ($value instanceof \DateTimeImmutable) {
            return DateTime::createFromPhp(\DateTime::createFromImmutable($value));
        }

        if ($value instanceof \Bitrix\Main\Type\DateTime) {
            return DateTime::createFromPhp(
                \DateTime::createFromFormat('Y-m-d H:i:s', $value->format('Y-m-d H:i:s')) ?: new \DateTime()
            );
        }

        if ($value instanceof \Bitrix\Main\Type\Date) {
            return DateTime::createFromPhp(
                \DateTime::createFromFormat('Y-m-d', $value->format('Y-m-d')) ?: new \DateTime()
            );
        }

        if (is_string($value) && trim($value) !== '') {
            try {
                return new DateTime($value);
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public static function getList(array $filters, int $page = 1, int $pageSize = self::DEFAULT_PAGE_SIZE): array
    {
        self::syncMissingFromJobItems();
        self::repairHistoryUsage();

        $filters = self::restrictFiltersForCurrentUser($filters);

        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $where = self::buildWhere($filters, $helper, 'h.');
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $joinItems = $connection->isTableExists('hcaig_job_items')
            ? 'LEFT JOIN hcaig_job_items i ON i.JOB_ID = h.JOB_ID AND i.ID = h.ITEM_ID'
            : '';
        $joinJobs = $connection->isTableExists('hcaig_jobs')
            ? 'LEFT JOIN hcaig_jobs j ON j.ID = h.JOB_ID'
            : '';

        $fromSql = 'FROM hcaig_history h ' . $joinItems . ' ' . $joinJobs;

        $total = (int)($connection->query(
            'SELECT COUNT(*) CNT ' . $fromSql . ' ' . $whereSql
        )->fetch()['CNT']);

        $unfilteredTotal = (int)($connection->query(
            'SELECT COUNT(*) CNT FROM hcaig_history'
        )->fetch()['CNT']);

        $page = max(1, $page);
        $pageSize = max(1, min(100, $pageSize));
        $offset = ($page - 1) * $pageSize;

        $rs = $connection->query(
            'SELECT h.*, i.SEO_BILLING AS ITEM_SEO_BILLING, j.SEO_MODE AS JOB_SEO_MODE '
            . $fromSql . ' ' . $whereSql
            . ' ORDER BY h.ID DESC LIMIT ' . $pageSize . ' OFFSET ' . $offset
        );

        $userCache = [];
        $items = [];
        while ($row = $rs->fetch()) {
            $items[] = self::formatListItem($row, $userCache);
        }

        return [
            'items' => $items,
            'total' => $total,
            'unfilteredTotal' => $unfilteredTotal,
            'synced' => self::$lastSyncCount,
            'page' => $page,
            'pageSize' => $pageSize,
            'totalPages' => $total > 0 ? (int)ceil($total / $pageSize) : 1,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, string> $userCache
     * @return array<string, mixed>
     */
    private static function formatListItem(array $row, array &$userCache): array
    {
        $costs = GenerationCostService::resolveHistoryRowCosts($row);
        $userId = (int)$row['USER_ID'];
        $provider = trim((string)($row['PROVIDER'] ?? ''));
        if ($provider === '' && $costs['isSeoPro']) {
            $provider = 'seo_pro';
        }

        return [
            'id' => (int)$row['ID'],
            'type' => (string)$row['GENERATION_TYPE'],
            'typeLabel' => self::formatTypeLabel((string)$row['GENERATION_TYPE']),
            'provider' => $provider,
            'model' => (string)$row['MODEL'],
            'tokens' => $costs['tokens'],
            'genCharged' => $costs['genCharged'],
            'genBonus' => $costs['genBonus'],
            'genTotal' => $costs['genTotal'],
            'costUsd' => $costs['costUsd'],
            'costRub' => $costs['costRub'],
            'costLabel' => $costs['costLabel'],
            'status' => (string)$row['STATUS'],
            'userId' => $userId,
            'user' => self::resolveUserName($userId, $userCache),
            'date' => (string)$row['DATE_CREATE'],
            'product' => (string)$row['ELEMENT_NAME'],
            'elementId' => (int)$row['ELEMENT_ID'],
            'jobId' => (int)($row['JOB_ID'] ?? 0),
            'jobLabel' => self::formatJobLabel((int)($row['JOB_ID'] ?? 0)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function getFilterOptions(): array
    {
        self::syncMissingFromJobItems();

        $connection = Application::getConnection();

        $models = [];
        $modelSet = [];
        $rs = $connection->query(
            "SELECT DISTINCT MODEL FROM hcaig_history WHERE MODEL IS NOT NULL AND MODEL <> '' ORDER BY MODEL"
        );
        while ($row = $rs->fetch()) {
            $model = (string)$row['MODEL'];
            if ($model !== '' && !isset($modelSet[$model])) {
                $modelSet[$model] = true;
                $models[] = $model;
            }
        }
        if ($connection->isTableExists('hcaig_jobs')) {
            $rs = $connection->query(
                "SELECT DISTINCT MODEL FROM hcaig_jobs WHERE MODEL IS NOT NULL AND MODEL <> '' ORDER BY MODEL"
            );
            while ($row = $rs->fetch()) {
                $model = (string)$row['MODEL'];
                if ($model !== '' && !isset($modelSet[$model])) {
                    $modelSet[$model] = true;
                    $models[] = $model;
                }
            }
        }
        sort($models);

        $providers = [];
        $providerSet = [];
        $rs = $connection->query(
            "SELECT DISTINCT PROVIDER FROM hcaig_history WHERE PROVIDER IS NOT NULL AND PROVIDER <> '' ORDER BY PROVIDER"
        );
        while ($row = $rs->fetch()) {
            $provider = (string)$row['PROVIDER'];
            if ($provider !== '' && !isset($providerSet[$provider])) {
                $providerSet[$provider] = true;
                $providers[] = $provider;
            }
        }
        if ($connection->isTableExists('hcaig_jobs')) {
            $rs = $connection->query(
                "SELECT DISTINCT PROVIDER FROM hcaig_jobs WHERE PROVIDER IS NOT NULL AND PROVIDER <> '' ORDER BY PROVIDER"
            );
            while ($row = $rs->fetch()) {
                $provider = (string)$row['PROVIDER'];
                if ($provider !== '' && !isset($providerSet[$provider])) {
                    $providerSet[$provider] = true;
                    $providers[] = $provider;
                }
            }
        }
        sort($providers);

        $types = [];
        $typeSet = [];
        $rs = $connection->query(
            "SELECT DISTINCT GENERATION_TYPE FROM hcaig_history WHERE GENERATION_TYPE IS NOT NULL AND GENERATION_TYPE <> '' ORDER BY GENERATION_TYPE"
        );
        while ($row = $rs->fetch()) {
            $code = (string)$row['GENERATION_TYPE'];
            if ($code !== '' && !isset($typeSet[$code])) {
                $typeSet[$code] = true;
                $types[] = [
                    'id' => $code,
                    'label' => self::formatTypeLabel($code),
                ];
            }
        }
        if ($connection->isTableExists('hcaig_jobs')) {
            $rs = $connection->query(
                "SELECT DISTINCT GENERATION_TYPE FROM hcaig_jobs WHERE GENERATION_TYPE IS NOT NULL AND GENERATION_TYPE <> '' ORDER BY GENERATION_TYPE"
            );
            while ($row = $rs->fetch()) {
                $code = (string)$row['GENERATION_TYPE'];
                if ($code !== '' && !isset($typeSet[$code])) {
                    $typeSet[$code] = true;
                    $types[] = [
                        'id' => $code,
                        'label' => self::formatTypeLabel($code),
                    ];
                }
            }
        }
        usort($types, static fn($a, $b) => strcmp($a['label'], $b['label']));

        $users = [];
        if (\Hardcode\AiContentGenerator\Access\Permission::isBitrixAdmin()) {
            $userCache = [];
            $rs = $connection->query(
                'SELECT DISTINCT USER_ID FROM hcaig_history WHERE USER_ID > 0 ORDER BY USER_ID'
            );
            while ($row = $rs->fetch()) {
                $userId = (int)$row['USER_ID'];
                $users[] = [
                    'id' => $userId,
                    'label' => self::resolveUserName($userId, $userCache),
                ];
            }
        }

        $jobs = [];
        $jobSet = [];
        $rs = $connection->query(
            'SELECT DISTINCT JOB_ID FROM hcaig_history WHERE JOB_ID > 0 ORDER BY JOB_ID DESC LIMIT 500'
        );
        while ($row = $rs->fetch()) {
            $jobId = (int)$row['JOB_ID'];
            if ($jobId > 0 && !isset($jobSet[$jobId])) {
                $jobSet[$jobId] = true;
                $jobs[] = [
                    'id' => $jobId,
                    'label' => self::formatJobLabel($jobId),
                ];
            }
        }

        return [
            'providers' => $providers,
            'models' => $models,
            'types' => $types,
            'users' => $users,
            'jobs' => $jobs,
            'canFilterByUser' => \Hardcode\AiContentGenerator\Access\Permission::isBitrixAdmin(),
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @return string[]
     */
    public static function buildFilterWhere(array $filters, $helper, string $alias = 'h.'): array
    {
        return self::buildWhere($filters, $helper, $alias);
    }

    /**
     * @param array<string, mixed> $filters
     * @return string[]
     */
    private static function buildWhere(array $filters, $helper, string $alias = ''): array
    {
        $where = [];

        $periodDays = (int)($filters['periodDays'] ?? 0);
        if ($periodDays > 0) {
            $from = (new DateTime())->add('-' . $periodDays . ' days');
            $where[] = $alias . 'DATE_CREATE >= ' . DbDateTime::toSqlLiteral($from);
        }

        $model = trim((string)($filters['model'] ?? ''));
        if ($model !== '') {
            $where[] = $alias . 'MODEL = ' . $helper->convertToDbString($model);
        }

        $provider = trim((string)($filters['provider'] ?? ''));
        if ($provider !== '') {
            if ($provider === 'seo_pro') {
                $where[] = '(' . $alias . "PROVIDER = 'seo_pro' OR " . $alias . "MODEL = 'SEO PRO')";
            } else {
                $where[] = $alias . 'PROVIDER = ' . $helper->convertToDbString($provider);
            }
        }

        $userId = (int)($filters['userId'] ?? 0);
        if ($userId > 0) {
            $where[] = $alias . 'USER_ID = ' . $userId;
        }

        $type = trim((string)($filters['type'] ?? ''));
        if ($type !== '') {
            $where[] = $alias . 'GENERATION_TYPE = ' . $helper->convertToDbString($type);
        }

        $jobId = (int)($filters['jobId'] ?? 0);
        if ($jobId > 0) {
            $where[] = $alias . 'JOB_ID = ' . $jobId;
        }

        return $where;
    }

    private static function sqlNullableFloat(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'NULL';
        }

        return (string)(float)$value;
    }

    public static function formatTypeLabel(string $type): string
    {
        if ($type === '') {
            return '—';
        }

        return self::TYPE_LABELS[$type] ?? $type;
    }

    /**
     * @param array<int, string> $cache
     */
    private static function resolveUserName(int $userId, array &$cache): string
    {
        if ($userId <= 0) {
            return '—';
        }
        if (isset($cache[$userId])) {
            return $cache[$userId];
        }

        $name = (string)$userId;
        $user = CUser::GetByID($userId)->Fetch();
        if ($user) {
            $fullName = trim((string)($user['NAME'] ?? '') . ' ' . (string)($user['LAST_NAME'] ?? ''));
            $name = $fullName !== '' ? $fullName : (string)($user['LOGIN'] ?? $userId);
        }

        $cache[$userId] = $name;

        return $name;
    }
}

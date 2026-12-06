<?php



namespace Hardcode\AiContentGenerator\Service;



use Bitrix\Main\Application;
use Bitrix\Main\Type\DateTime;
use Hardcode\AiContentGenerator\Config\Options;
use Hardcode\AiContentGenerator\Helper\DbDateTime;
use Hardcode\AiContentGenerator\Service\AiProvider\AiProviderRegistry;



class DashboardService

{

    public static function getStats(): array

    {

        HistoryService::syncMissingFromJobItems();



        $connection = Application::getConnection();



        $products = (int)($connection->query(
            "SELECT COUNT(*) CNT FROM hcaig_history WHERE STATUS = 'ok'"
        )->fetch()['CNT'] ?? 0);

        $previews = (int)($connection->query(
            "SELECT COUNT(*) CNT FROM hcaig_history WHERE STATUS = 'preview'"
        )->fetch()['CNT'] ?? 0);

        $tokens = (int)($connection->query(
            "SELECT COALESCE(SUM(TOKENS), 0) CNT FROM hcaig_history
             WHERE (PROVIDER IS NULL OR PROVIDER <> 'seo_pro') AND MODEL <> 'SEO PRO'"
        )->fetch()['CNT'] ?? 0);

        $balance = [
            'remaining' => null,
            'formatted' => '—',
            'module_tokens_used' => Options::getInt('openrouter_tokens_used', 0),
        ];
        $timeSavedMinutes = self::calculateTimeSavedMinutes();
        $popularModel = self::getPopularModel();

        return [
            'productsGenerated' => $products,
            'previewsGenerated' => $previews,
            'tokensSpent' => $tokens,
            'timeSavedMinutes' => $timeSavedMinutes,
            'timeSavedHours' => round($timeSavedMinutes / 60, 1),
            'popularModel' => $popularModel,
            'tokenBalance' => $balance,
        ];
    }

    /**
     * @return array{provider: string, providerLabel: string, model: string, usageCount: int}
     */
    public static function getPopularModel(): array
    {
        $empty = [
            'provider' => '',
            'providerLabel' => '',
            'model' => '',
            'usageCount' => 0,
        ];

        HistoryService::syncMissingFromJobItems();

        $connection = Application::getConnection();
        if (!$connection->isTableExists('hcaig_history')) {
            return $empty;
        }

        $hasJobs = $connection->isTableExists('hcaig_jobs');
        $joinJobs = $hasJobs ? 'LEFT JOIN hcaig_jobs j ON j.ID = h.JOB_ID' : '';
        $seoModeExpr = $hasJobs ? "COALESCE(j.SEO_MODE, 'N') = 'Y'" : '0 = 1';

        $row = $connection->query(
            "SELECT resolved_provider AS PROVIDER, MODEL, COUNT(*) AS CNT
             FROM (
                 SELECT
                     CASE
                         WHEN h.MODEL = 'SEO PRO' OR {$seoModeExpr} THEN 'seo_pro'
                         ELSE NULLIF(TRIM(h.PROVIDER), '')
                     END AS resolved_provider,
                     TRIM(h.MODEL) AS MODEL
                 FROM hcaig_history h
                 {$joinJobs}
                 WHERE h.STATUS = 'ok'
                   AND h.MODEL IS NOT NULL AND TRIM(h.MODEL) <> ''
                   AND (
                       (h.PROVIDER IS NOT NULL AND TRIM(h.PROVIDER) <> '')
                       OR h.MODEL = 'SEO PRO'
                       OR {$seoModeExpr}
                   )
             ) popular
             WHERE resolved_provider IS NOT NULL AND resolved_provider <> ''
             GROUP BY resolved_provider, MODEL
             ORDER BY CNT DESC
             LIMIT 1"
        )->fetch();

        if (!$row) {
            return $empty;
        }

        $provider = trim((string)($row['PROVIDER'] ?? ''));
        $model = trim((string)($row['MODEL'] ?? ''));
        if ($provider === 'seo_pro' && strcasecmp($model, 'SEO PRO') === 0) {
            $model = '';
        }

        return [
            'provider' => $provider,
            'providerLabel' => self::providerLabel($provider),
            'model' => $model,
            'usageCount' => (int)($row['CNT'] ?? 0),
        ];
    }

    private const TIME_SAVED_MINUTES_BY_TYPE = [
        'seo_title' => 10,
        'seo_description' => 10,
        'keywords' => 10,
        'short_description' => 20,
        'preview_description' => 20,
        'description' => 40,
    ];

    public static function getTimeSavedMinutesForType(string $generationType): int
    {
        return self::TIME_SAVED_MINUTES_BY_TYPE[$generationType] ?? 10;
    }

    public static function calculateTimeSavedMinutes(): int
    {
        HistoryService::syncMissingFromJobItems();

        $connection = Application::getConnection();
        $rs = $connection->query(
            "SELECT GENERATION_TYPE, COUNT(*) CNT
             FROM hcaig_history
             WHERE STATUS = 'ok'
             GROUP BY GENERATION_TYPE"
        );

        $totalMinutes = 0;
        while ($row = $rs->fetch()) {
            $type = (string)($row['GENERATION_TYPE'] ?? '');
            $count = (int)($row['CNT'] ?? 0);
            if ($count <= 0) {
                continue;
            }
            $totalMinutes += $count * self::getTimeSavedMinutesForType($type);
        }

        return $totalMinutes;
    }

    public static function getRecent(int $limit = 10): array

    {

        HistoryService::syncMissingFromJobItems();



        $connection = Application::getConnection();

        $rs = $connection->query(

            'SELECT * FROM hcaig_history ORDER BY ID DESC LIMIT ' . (int)$limit

        );



        $rows = [];

        while ($row = $rs->fetch()) {

            $rows[] = [

                'product' => (string)$row['ELEMENT_NAME'],

                'type' => HistoryService::formatTypeLabel((string)$row['GENERATION_TYPE']),

                'status' => (string)$row['STATUS'],

                'provider' => self::resolveHistoryProvider($row),

                'model' => (string)$row['MODEL'],

                'date' => (string)$row['DATE_CREATE'],

            ];

        }



        return $rows;

    }



    public static function getChart(array $filters = [], int $days = 14): array
    {
        HistoryService::syncMissingFromJobItems();
        HistoryService::repairHistoryUsage();

        $periodDays = (int)($filters['periodDays'] ?? 0);
        if ($periodDays > 0) {
            $days = max(7, min(90, $periodDays));
        } else {
            $days = max(7, min(90, $days));
        }

        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();

        $fromDate = DateTime::createFromPhp(new \DateTime('today'));
        $fromDate->add('-' . ($days - 1) . ' days');
        $fromDate->setTime(0, 0, 0);

        $joinItems = $connection->isTableExists('hcaig_job_items')
            ? 'LEFT JOIN hcaig_job_items i ON i.JOB_ID = h.JOB_ID AND i.ID = h.ITEM_ID'
            : '';
        $joinJobs = $connection->isTableExists('hcaig_jobs')
            ? 'LEFT JOIN hcaig_jobs j ON j.ID = h.JOB_ID'
            : '';

        $where = ['h.DATE_CREATE >= ' . DbDateTime::toSqlLiteral($fromDate)];
        $where = array_merge($where, HistoryService::buildFilterWhere($filters, $helper, 'h.'));
        $whereSql = 'WHERE ' . implode(' AND ', $where);

        $rs = $connection->query(
            "SELECT h.*, i.SEO_BILLING AS ITEM_SEO_BILLING,
                    j.PROVIDER AS JOB_PROVIDER, j.SEO_MODE AS JOB_SEO_MODE
             FROM hcaig_history h
             {$joinItems}
             {$joinJobs}
             {$whereSql}"
        );

        $dates = self::buildDateRange($days);
        $points = [];
        $providerSet = [];
        $typeSet = [];
        $hasCost = false;

        while ($row = $rs->fetch()) {
            $dateKey = self::normalizeChartDateKey($row['DATE_CREATE'] ?? '');
            if ($dateKey === '') {
                continue;
            }

            $provider = self::resolveHistoryProvider($row);
            $generationType = trim((string)($row['GENERATION_TYPE'] ?? ''));
            $costs = GenerationCostService::resolveHistoryRowCosts($row);

            if (
                ($costs['costUsd'] !== null && $costs['costUsd'] > 0)
                || ($costs['costRub'] !== null && $costs['costRub'] > 0)
                || $costs['genTotal'] > 0
            ) {
                $hasCost = true;
            }

            $pointKey = $dateKey . '|' . $provider . '|' . $generationType;
            if (!isset($points[$pointKey])) {
                $points[$pointKey] = [
                    'date' => $dateKey,
                    'provider' => $provider,
                    'generationType' => $generationType,
                    'products' => 0,
                    'tokens' => 0,
                    'gen' => 0.0,
                    'costUsd' => 0.0,
                    'costRub' => 0.0,
                    'cost' => 0.0,
                ];
            }

            if ((string)($row['STATUS'] ?? '') === 'ok') {
                $points[$pointKey]['products']++;
            }

            if ($provider !== 'seo_pro') {
                $points[$pointKey]['tokens'] += $costs['tokens'];
            }
            if ($costs['genTotal'] > 0) {
                $points[$pointKey]['gen'] += $costs['genTotal'];
            }
            if ($costs['costUsd'] !== null && $costs['costUsd'] > 0) {
                $points[$pointKey]['costUsd'] += $costs['costUsd'];
            }
            if ($costs['costRub'] !== null && $costs['costRub'] > 0) {
                $points[$pointKey]['costRub'] += $costs['costRub'];
            }
            $points[$pointKey]['cost'] += (float)($costs['genCharged'] ?? 0);

            $providerSet[$provider] = true;
            if ($generationType !== '') {
                $typeSet[$generationType] = HistoryService::formatTypeLabel($generationType);
            }
        }

        $providers = self::buildProviderMeta(array_keys($providerSet));
        $generationTypes = [];
        foreach ($typeSet as $id => $label) {
            $generationTypes[] = ['id' => $id, 'label' => $label];
        }
        usort($generationTypes, static fn($a, $b) => strcmp($a['label'], $b['label']));

        return [
            'days' => $days,
            'dates' => $dates,
            'hasCost' => $hasCost,
            'providers' => $providers,
            'generationTypes' => $generationTypes,
            'points' => array_values($points),
        ];
    }



    /**

     * @param array<string, mixed> $row

     */

    private static function resolveHistoryProvider(array $row): string

    {

        $provider = trim((string)($row['PROVIDER'] ?? ''));

        if ($provider === '') {

            $provider = trim((string)($row['JOB_PROVIDER'] ?? ''));

        }

        if (($row['JOB_SEO_MODE'] ?? 'N') === 'Y' || (string)($row['MODEL'] ?? '') === 'SEO PRO') {

            return 'seo_pro';

        }

        if ($provider !== '') {

            return $provider;

        }



        return 'openrouter';

    }



    /**

     * @param array<string, mixed> $row

     */

    private static function extractHistoryCost(array $row): float

    {

        $billing = SeoBillingService::decodeBillingJson(isset($row['ITEM_SEO_BILLING']) ? (string)$row['ITEM_SEO_BILLING'] : null);

        if ($billing === null) {

            return 0.0;

        }



        $normalized = SeoBillingService::normalizeBillingSnapshot($billing);

        if ($normalized === null) {

            return 0.0;

        }



        $charged = (float)($normalized['gen_charged'] ?? 0);

        if ($charged > 0) {

            return $charged;

        }



        return (float)($normalized['gen_cost'] ?? 0);

    }



    /**

     * @param list<string> $providerIds

     * @return list<array{id: string, label: string, kind: string}>

     */

    private static function buildProviderMeta(array $providerIds): array

    {

        $knownOrder = array_merge(AiProviderRegistry::ids(), ['seo_pro']);

        $providerIds = array_values(array_unique(array_filter(array_map('trim', $providerIds))));

        usort($providerIds, static function (string $a, string $b) use ($knownOrder): int {

            $posA = array_search($a, $knownOrder, true);

            $posB = array_search($b, $knownOrder, true);

            $posA = $posA === false ? 999 : $posA;

            $posB = $posB === false ? 999 : $posB;

            if ($posA === $posB) {

                return strcmp($a, $b);

            }



            return $posA <=> $posB;

        });



        $result = [];

        foreach ($providerIds as $providerId) {

            $result[] = [

                'id' => $providerId,

                'label' => self::providerLabel($providerId),

                'kind' => $providerId === 'seo_pro' ? 'seo_pro' : 'ai',

            ];

        }



        return $result;

    }



    private static function providerLabel(string $providerId): string

    {

        if ($providerId === 'seo_pro') {

            return 'SEO PRO';

        }

        if (AiProviderRegistry::has($providerId)) {

            return AiProviderRegistry::get($providerId)->getLabel();

        }



        return $providerId;

    }



    /**

     * @return list<string>

     */

    private static function buildDateRange(int $days): array

    {

        $dates = [];

        $today = new \DateTimeImmutable('today');

        for ($offset = $days - 1; $offset >= 0; $offset--) {

            $dates[] = $today->modify('-' . $offset . ' days')->format('Y-m-d');

        }



        return $dates;

    }



    private static function normalizeChartDateKey(mixed $raw): string

    {

        if ($raw instanceof \Bitrix\Main\Type\Date) {

            return $raw->format('Y-m-d');

        }

        if ($raw instanceof \DateTimeInterface) {

            return $raw->format('Y-m-d');

        }



        $value = trim((string)$raw);

        if ($value === '') {

            return '';

        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {

            return substr($value, 0, 10);

        }

        if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})/', $value, $matches)) {

            return $matches[3] . '-' . $matches[2] . '-' . $matches[1];

        }



        $timestamp = strtotime($value);



        return $timestamp ? date('Y-m-d', $timestamp) : '';

    }

}



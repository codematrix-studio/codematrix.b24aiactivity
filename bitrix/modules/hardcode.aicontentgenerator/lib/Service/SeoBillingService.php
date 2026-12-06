<?php

namespace Hardcode\AiContentGenerator\Service;

use Hardcode\AiContentGenerator\Config\Options;
use Hardcode\AiContentGenerator\License\ModuleLicense;

class SeoBillingService
{
    public const BONUS_REASON_BITRIX_PURCHASE = 'bitrix_module_basic_purchase';
    /**
     * Нормализует ответ GET /generation-products.
     * API может вернуть каталог как data[] на верхнем уровне или как объект { data, meta, our_generation_balances }.
     *
     * @param array<string, mixed> $response
     * @return array{
     *   data: list<array<string, mixed>>,
     *   our_generation_balances: list<array<string, mixed>>,
     *   gen_balance: array<string, mixed>|null,
     *   bonus_balance: array<string, mixed>|null,
     *   offers: list<array<string, mixed>>,
     *   meta: array<string, mixed>
     * }
     */
    public static function normalizeGenerationProductsResponse(array $response): array
    {
        $payload = $response['data'] ?? $response;

        if (is_array($payload) && self::isPipelineList($payload)) {
            return self::buildNormalizedCatalog(
                array_values($payload),
                (array)($response['our_generation_balances'] ?? []),
                is_array($response['meta'] ?? null) ? $response['meta'] : [],
                $response
            );
        }

        if (!is_array($payload)) {
            return self::buildNormalizedCatalog([], [], [], $response);
        }

        $rawLines = $payload['data']
            ?? $payload['pipelines']
            ?? $payload['generation_products']
            ?? $payload['products']
            ?? [];

        $lines = self::normalizePipelineLines(is_array($rawLines) ? $rawLines : []);
        $topTariffs = $payload['tariffs'] ?? $response['tariffs'] ?? null;
        if ($lines === [] && is_array($topTariffs) && $topTariffs !== []) {
            $lines = [['code' => SeoExternalService::PIPELINE, 'tariffs' => $topTariffs]];
        }

        return self::buildNormalizedCatalog(
            $lines,
            array_values((array)($payload['our_generation_balances'] ?? $response['our_generation_balances'] ?? [])),
            is_array($payload['meta'] ?? null)
                ? $payload['meta']
                : (is_array($response['meta'] ?? null) ? $response['meta'] : []),
            array_merge($response, $payload)
        );
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @param list<array<string, mixed>> $legacyBalances
     * @param array<string, mixed> $meta
     * @param array<string, mixed> $source
     * @return array{
     *   data: list<array<string, mixed>>,
     *   our_generation_balances: list<array<string, mixed>>,
     *   gen_balance: array<string, mixed>|null,
     *   bonus_balance: array<string, mixed>|null,
     *   offers: list<array<string, mixed>>,
     *   meta: array<string, mixed>
     * }
     */
    private static function buildNormalizedCatalog(
        array $lines,
        array $legacyBalances,
        array $meta,
        array $source
    ): array {
        $offers = self::extractOfferRows($source);
        if ($offers === []) {
            $offers = self::collectOffersFromLines($lines);
        }

        return [
            'data' => self::normalizePipelineLines($lines),
            'our_generation_balances' => $legacyBalances,
            'gen_balance' => is_array($source['gen_balance'] ?? null) ? $source['gen_balance'] : null,
            'bonus_balance' => is_array($source['bonus_balance'] ?? null) ? $source['bonus_balance'] : null,
            'offers' => array_values($offers),
            'meta' => $meta,
        ];
    }

    public static function parseAmount(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        return (float)str_replace(',', '.', preg_replace('/[^\d.\-]/', '', (string)$value));
    }

    /**
     * @param array<string, mixed>|null $genBalance
     * @param array<string, mixed>|null $bonusBalance
     * @return array<string, mixed>
     */
    public static function normalizeWallet(?array $genBalance, ?array $bonusBalance): array
    {
        $genAvailable = self::parseAmount($genBalance['available'] ?? 0);
        $genHeld = self::parseAmount($genBalance['held'] ?? 0);
        $bonusAvailable = self::parseAmount($bonusBalance['available'] ?? 0);
        $bonusHeld = self::parseAmount($bonusBalance['held'] ?? 0);

        return [
            'gen' => [
                'available' => $genAvailable,
                'held' => $genHeld,
            ],
            'bonus' => [
                'available' => $bonusAvailable,
                'held' => $bonusHeld,
            ],
            'total_available' => $genAvailable + $bonusAvailable,
        ];
    }

    /**
     * @param array<string, mixed> $catalog
     * @return array<string, mixed>
     */
    public static function extractWallet(array $catalog): array
    {
        if (is_array($catalog['gen_balance'] ?? null) || is_array($catalog['bonus_balance'] ?? null)) {
            return self::normalizeWallet(
                is_array($catalog['gen_balance'] ?? null) ? $catalog['gen_balance'] : null,
                is_array($catalog['bonus_balance'] ?? null) ? $catalog['bonus_balance'] : null
            );
        }

        return [
            'gen' => ['available' => 0.0, 'held' => 0.0],
            'bonus' => ['available' => 0.0, 'held' => 0.0],
            'total_available' => 0.0,
            'legacy_balances' => self::extractBalances($catalog),
        ];
    }

    public static function getWalletBalances(): array
    {
        try {
            $response = SeoExternalService::requestApi('GET', '/api/external/billing/balances');

            return self::normalizeWallet(
                is_array($response['gen_balance'] ?? null) ? $response['gen_balance'] : null,
                is_array($response['bonus_balance'] ?? null) ? $response['bonus_balance'] : null
            );
        } catch (\Throwable) {
            return self::extractWallet(self::getGenerationProducts());
        }
    }

    /**
     * @param array<string, mixed> $catalog
     * @return list<array<string, mixed>>
     */
    public static function getPipelinesList(array $catalog): array
    {
        $pipelines = [];

        foreach (self::normalizePipelineLines((array)($catalog['data'] ?? [])) as $line) {
            $line = (array)$line;
            $code = (string)($line['code'] ?? $line['pipeline_code'] ?? '');
            if ($code === '') {
                continue;
            }

            $versions = [];
            foreach ((array)($line['versions'] ?? []) as $versionRow) {
                $versionRow = (array)$versionRow;
                $versionNumber = (int)($versionRow['version'] ?? 0);
                if ($versionNumber <= 0) {
                    continue;
                }

                $versions[] = [
                    'version' => $versionNumber,
                    'gen_cost' => self::parseAmount($versionRow['gen_cost'] ?? 0),
                    'is_active' => !empty($versionRow['is_active']),
                    'purchasable' => !empty($versionRow['purchasable']),
                    'label' => 'v' . $versionNumber,
                    'description' => trim((string)($versionRow['description'] ?? '')),
                    'short_description' => self::nullableHtmlString($versionRow['short_description'] ?? null),
                    'long_description' => self::nullableHtmlString($versionRow['long_description'] ?? null),
                ];
            }

            usort($versions, static fn(array $a, array $b): int => $a['version'] <=> $b['version']);

            $pipelines[] = [
                'code' => $code,
                'name' => (string)($line['name'] ?? $line['title'] ?? $code),
                'description' => trim((string)($line['description'] ?? '')),
                'versions' => $versions,
            ];
        }

        return $pipelines;
    }

    public static function getDefaultPipelineCode(array $catalog): string
    {
        return (string)($catalog['meta']['default_pipeline_code'] ?? SeoExternalService::PIPELINE);
    }

    public static function resolveActiveVersion(array $catalog, ?string $pipelineCode = null): int
    {
        $pipelineCode = $pipelineCode ?? self::getDefaultPipelineCode($catalog);

        foreach (self::getPipelinesList($catalog) as $pipeline) {
            if ($pipeline['code'] !== $pipelineCode) {
                continue;
            }

            foreach ($pipeline['versions'] as $version) {
                if (!empty($version['is_active'])) {
                    return (int)$version['version'];
                }
            }

            if ($pipeline['versions'] !== []) {
                return (int)$pipeline['versions'][array_key_last($pipeline['versions'])]['version'];
            }
        }

        return SeoExternalService::PIPELINE_VERSION;
    }

    public static function getGenCost(array $catalog, string $pipelineCode, int $pipelineVersion): float
    {
        foreach (self::getPipelinesList($catalog) as $pipeline) {
            if ($pipeline['code'] !== $pipelineCode) {
                continue;
            }

            foreach ($pipeline['versions'] as $version) {
                if ((int)$version['version'] === $pipelineVersion) {
                    return (float)$version['gen_cost'];
                }
            }
        }

        return 0.0;
    }

    /**
     * @return array<string, mixed>
     */
    public static function estimateGenRequired(int $productCount, float $genCostPerRun): array
    {
        $productCount = max(0, $productCount);
        $genCostPerRun = max(0.0, $genCostPerRun);
        $needed = $productCount * $genCostPerRun;

        return [
            'product_count' => $productCount,
            'gen_cost_per_run' => $genCostPerRun,
            'needed_gen' => $needed,
        ];
    }

    /**
     * @param array<string, mixed> $catalog
     * @return array<string, mixed>
     */
    public static function buildSeoEstimate(
        array $catalog,
        string $pipelineCode,
        int $pipelineVersion,
        int $productCount,
        ?array $wallet = null
    ): array {
        $wallet = $wallet ?? self::extractWallet($catalog);
        $genCost = self::getGenCost($catalog, $pipelineCode, $pipelineVersion);
        $estimate = self::estimateGenRequired($productCount, $genCost);
        $needed = (float)$estimate['needed_gen'];
        $available = (float)($wallet['total_available'] ?? 0);
        $deficit = max(0.0, $needed - $available);

        return [
            'pipeline_code' => $pipelineCode,
            'pipeline_version' => $pipelineVersion,
            'gen_cost_per_run' => $genCost,
            'product_count' => $productCount,
            'needed_gen' => $needed,
            'wallet' => $wallet,
            'available_total' => $available,
            'deficit_gen' => $deficit,
            'sufficient' => $deficit <= 0.00001,
            'suggested_offer' => $deficit > 0
                ? self::suggestOffer(self::getCatalogTariffs($catalog), $deficit)
                : null,
        ];
    }

    /**
     * @param list<array<string, mixed>> $offers
     * @return array<string, mixed>|null
     */
    public static function suggestOffer(array $offers, float $neededGen): ?array
    {
        $neededGen = max(0.0, $neededGen);
        if ($neededGen <= 0 || $offers === []) {
            return null;
        }

        $sorted = $offers;
        usort($sorted, static fn(array $a, array $b): int => (int)($a['min_quantity'] ?? 0) <=> (int)($b['min_quantity'] ?? 0));

        foreach ($sorted as $offer) {
            if ((int)($offer['min_quantity'] ?? 0) >= (int)ceil($neededGen)) {
                return $offer;
            }
        }

        return $sorted[array_key_last($sorted)] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function getSeoCatalogContext(): array
    {
        $catalog = self::getGenerationProducts();
        $defaultPipeline = self::getDefaultPipelineCode($catalog);

        try {
            $wallet = self::getWalletBalances();
        } catch (\Throwable) {
            $wallet = self::extractWallet($catalog);
        }

        return [
            'catalog' => $catalog,
            'wallet' => $wallet,
            'pipelines' => self::getPipelinesList($catalog),
            'default_pipeline_code' => $defaultPipeline,
            'default_pipeline_version' => self::resolveActiveVersion($catalog, $defaultPipeline),
            'offers' => self::getCatalogTariffs($catalog),
        ];
    }

    /**
     * @param array<mixed> $lines
     * @return list<array<string, mixed>>
     */
    private static function normalizePipelineLines(array $lines): array
    {
        if ($lines === []) {
            return [];
        }

        if (self::isPipelineList($lines)) {
            return array_values(array_map(static function ($line): array {
                $line = (array)$line;
                if (empty($line['code']) && !empty($line['pipeline_code'])) {
                    $line['code'] = (string)$line['pipeline_code'];
                }

                return $line;
            }, $lines));
        }

        $normalized = [];
        foreach ($lines as $key => $line) {
            if (!is_array($line)) {
                continue;
            }
            $line = (array)$line;
            if ($line === []) {
                continue;
            }
            if (empty($line['code']) && is_string($key) && $key !== '') {
                $line['code'] = $key;
            }
            $normalized[] = $line;
        }

        return $normalized;
    }

    /**
     * @param array<mixed> $data
     */
    private static function isPipelineList(array $data): bool
    {
        if ($data === []) {
            return true;
        }

        if (!array_is_list($data)) {
            return false;
        }

        $first = reset($data);

        return is_array($first) && (
            isset($first['code'])
            || isset($first['pipeline_code'])
            || isset($first['versions'])
            || isset($first['offers'])
            || isset($first['tariffs'])
        );
    }

    /**
     * Тарифы покупки ГЕН могут быть на верхнем уровне, у pipeline или внутри versions[].
     *
     * @param list<array<string, mixed>> $lines
     * @return list<array<string, mixed>>
     */
    private static function collectOffersFromLines(array $lines): array
    {
        $offers = [];

        foreach (self::normalizePipelineLines($lines) as $line) {
            foreach (self::extractOfferRows($line) as $offer) {
                $offers[] = (array)$offer;
            }

            foreach ((array)($line['versions'] ?? []) as $version) {
                foreach (self::extractOfferRows((array)$version) as $offer) {
                    $offers[] = (array)$offer;
                }
            }
        }

        return $offers;
    }

    /**
     * @param array<string, mixed> $node
     * @return list<array<string, mixed>>
     */
    private static function extractOfferRows(array $node): array
    {
        foreach (['offers', 'tariffs', 'pricing_tiers', 'packages', 'generation_tariffs'] as $key) {
            $rows = $node[$key] ?? null;
            if (is_array($rows) && $rows !== []) {
                return array_values(array_map(static fn($row) => (array)$row, $rows));
            }
        }

        return [];
    }

    /**
     * @param array<string, mixed> $offer
     * @param array{pipeline_code: string, pipeline_version: int} $context
     * @return array<string, mixed>|null
     */
    private static function normalizeOfferRow(array $offer, array $context): ?array
    {
        $tier = trim((string)(
            $offer['tier']
            ?? $offer['code']
            ?? $offer['slug']
            ?? $offer['key']
            ?? $offer['id']
            ?? ''
        ));
        $name = trim((string)(
            $offer['name']
            ?? $offer['title']
            ?? $offer['label']
            ?? $offer['tier_name']
            ?? $offer['display_name']
            ?? $tier
        ));

        if ($name === '' && $tier === '') {
            return null;
        }

        if ($tier === '') {
            $tier = $name;
        }

        $minQuantity = (int)(
            $offer['min_quantity']
            ?? $offer['quantity_min']
            ?? $offer['min_qty']
            ?? $offer['from_quantity']
            ?? $offer['quantity']
            ?? 0
        );
        $minOrderRub = self::parseAmount(
            $offer['min_order_rub']
            ?? $offer['minimum_order_rub']
            ?? $offer['min_amount_rub']
            ?? $offer['min_quantity']
            ?? $offer['quantity_min']
            ?? 0
        );

        $shortDescription = self::nullableHtmlString($offer['short_description'] ?? null);
        $longDescription = self::nullableHtmlString($offer['long_description'] ?? null);
        if ($shortDescription === null && $longDescription === null) {
            $shortDescription = self::nullableHtmlString($offer['description'] ?? $offer['summary'] ?? null);
        }

        return [
            'pipeline_code' => $context['pipeline_code'],
            'pipeline_version' => $context['pipeline_version'],
            'tier' => $tier,
            'name' => $name,
            'min_quantity' => $minQuantity,
            'min_order_rub' => $minOrderRub > 0 ? $minOrderRub : null,
            'max_quantity' => isset($offer['max_quantity'])
                ? (int)$offer['max_quantity']
                : (isset($offer['quantity_max']) ? (int)$offer['quantity_max'] : null),
            'price_per_gen_rub' => $offer['price_per_gen_rub']
                ?? $offer['price_per_unit_rub']
                ?? $offer['price_rub']
                ?? $offer['price']
                ?? $offer['unit_price']
                ?? $offer['unit_price_rub']
                ?? null,
            'price_per_unit_rub' => $offer['price_per_gen_rub']
                ?? $offer['price_per_unit_rub']
                ?? $offer['price_rub']
                ?? $offer['price']
                ?? $offer['unit_price']
                ?? $offer['unit_price_rub']
                ?? null,
            'bonus_percent' => isset($offer['bonus_percent']) ? (int)$offer['bonus_percent'] : null,
            'bonus_fixed' => isset($offer['bonus_fixed'])
                ? self::parseAmount($offer['bonus_fixed'])
                : null,
            'short_description' => $shortDescription,
            'long_description' => $longDescription,
            'description' => trim((string)(
                $offer['description']
                ?? $offer['summary']
                ?? ''
            )),
        ];
    }

    /**
     * @param array<string, mixed> $billing
     * @param array<string, mixed> $source
     * @return array<string, mixed>|null
     */
    public static function normalizeBillingSnapshot(array $billing, array $source = []): ?array
    {
        if ($billing === []) {
            return null;
        }

        $gen = is_array($billing['gen'] ?? null) ? $billing['gen'] : [];
        $bonus = is_array($billing['bonus'] ?? null) ? $billing['bonus'] : [];

        return [
            'gen_cost' => self::parseAmount($billing['gen_cost'] ?? 0),
            'gen' => [
                'held' => self::parseAmount($gen['held'] ?? 0),
                'charged' => self::parseAmount($gen['charged'] ?? 0),
            ],
            'bonus' => [
                'held' => self::parseAmount($bonus['held'] ?? 0),
                'charged' => self::parseAmount($bonus['charged'] ?? 0),
            ],
            'gen_charged' => isset($source['gen_charged'])
                ? self::parseAmount($source['gen_charged'])
                : self::parseAmount($gen['charged'] ?? 0),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function decodeBillingJson(?string $json): ?array
    {
        if ($json === null || trim($json) === '') {
            return null;
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : null;
    }

    private static function nullableHtmlString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = trim((string)$value);

        return $text !== '' ? $text : null;
    }

    /**
     * @param array<string, mixed> $offer
     * @return array<string, mixed>|null
     */
    private static function normalizeGlobalOfferRow(array $offer): ?array
    {
        $normalized = self::normalizeOfferRow($offer, [
            'pipeline_code' => '',
            'pipeline_version' => 0,
        ]);

        if ($normalized === null) {
            return null;
        }

        unset($normalized['pipeline_code'], $normalized['pipeline_version']);

        return $normalized;
    }

    public static function getGenerationProducts(): array
    {
        $response = SeoExternalService::requestApi('GET', '/api/external/billing/generation-products');

        return self::normalizeGenerationProductsResponse($response);
    }

    /**
     * @param array<string, mixed> $catalog
     * @return list<array<string, mixed>>
     */
    public static function extractBalances(array $catalog): array
    {
        $balances = $catalog['our_generation_balances'] ?? [];

        return is_array($balances) ? array_values($balances) : [];
    }

    /**
     * @param array<string, mixed> $catalog
     * @return list<array<string, mixed>>
     */
    public static function getCatalogTariffs(
        array $catalog,
        ?string $pipelineCode = null,
        ?int $pipelineVersion = null
    ): array {
        unset($pipelineCode, $pipelineVersion);

        $offers = [];
        foreach ((array)($catalog['offers'] ?? []) as $offer) {
            $normalized = self::normalizeGlobalOfferRow((array)$offer);
            if ($normalized !== null) {
                $offers[] = $normalized;
            }
        }

        if ($offers === []) {
            foreach (self::collectOffersFromLines((array)($catalog['data'] ?? [])) as $offer) {
                $normalized = self::normalizeGlobalOfferRow((array)$offer);
                if ($normalized !== null) {
                    $offers[] = $normalized;
                }
            }
        }

        if ($offers === []) {
            foreach (self::extractOfferRows($catalog) as $offer) {
                $normalized = self::normalizeGlobalOfferRow((array)$offer);
                if ($normalized !== null) {
                    $offers[] = $normalized;
                }
            }
        }

        return self::dedupeTariffs($offers);
    }

    /**
     * @param list<string>|null $pipelineCodes
     * @return list<array<string, mixed>>
     */
    private static function collectCatalogTariffs(
        array $catalog,
        ?array $pipelineCodes,
        ?int $pipelineVersion
    ): array {
        $tariffs = [];

        foreach (self::normalizePipelineLines((array)($catalog['data'] ?? [])) as $line) {
            $line = (array)$line;
            if (empty($line['code']) && !empty($line['pipeline_code'])) {
                $line['code'] = (string)$line['pipeline_code'];
            }

            $lineCode = (string)($line['code'] ?? '');
            if ($pipelineCodes !== null && $lineCode !== '' && !in_array($lineCode, $pipelineCodes, true)) {
                continue;
            }

            $contextBase = [
                'pipeline_code' => $lineCode !== '' ? $lineCode : ($pipelineCodes[0] ?? SeoExternalService::PIPELINE),
            ];

            if (self::looksLikeTariffRow($line) && empty($line['versions'])) {
                $rowVersion = (int)($line['pipeline_version'] ?? $line['version'] ?? 0);
                if ($pipelineVersion !== null && $rowVersion !== $pipelineVersion) {
                    continue;
                }

                $normalized = self::normalizeOfferRow($line, $contextBase + [
                    'pipeline_version' => $rowVersion > 0 ? $rowVersion : (int)$pipelineVersion,
                ]);
                if ($normalized !== null) {
                    $tariffs[] = $normalized;
                }
                continue;
            }

            $versions = (array)($line['versions'] ?? []);
            if ($versions !== []) {
                foreach ($versions as $version) {
                    $version = (array)$version;
                    $versionNumber = (int)($version['version'] ?? 0);
                    if ($pipelineVersion !== null && $versionNumber !== $pipelineVersion) {
                        continue;
                    }

                    $context = $contextBase + ['pipeline_version' => $versionNumber];
                    foreach (self::extractOfferRows($version) as $offer) {
                        $normalized = self::normalizeOfferRow($offer, $context);
                        if ($normalized !== null) {
                            $tariffs[] = $normalized;
                        }
                    }
                }
                continue;
            }

            if ($pipelineVersion === null) {
                continue;
            }

            $context = $contextBase + ['pipeline_version' => $pipelineVersion];
            foreach (self::extractOfferRows($line) as $offer) {
                $normalized = self::normalizeOfferRow($offer, $context);
                if ($normalized !== null) {
                    $tariffs[] = $normalized;
                }
            }
        }

        return $tariffs;
    }

    /**
     * @param array<string, mixed> $line
     */
    private static function looksLikeTariffRow(array $line): bool
    {
        if (self::extractOfferRows($line) !== []) {
            return false;
        }

        return isset($line['name'])
            || isset($line['tier'])
            || isset($line['price'])
            || isset($line['price_rub'])
            || isset($line['price_per_unit_rub'])
            || isset($line['unit_price']);
    }

    /**
     * @param list<array<string, mixed>> $tariffs
     * @return list<array<string, mixed>>
     */
    private static function dedupeTariffs(array $tariffs): array
    {
        $unique = [];
        foreach ($tariffs as $tariff) {
            $key = implode('|', [
                (string)($tariff['tier'] ?? ''),
                (string)($tariff['min_quantity'] ?? ''),
            ]);
            $unique[$key] = $tariff;
        }

        $tariffs = array_values($unique);
        usort($tariffs, static function (array $a, array $b): int {
            return (int)($a['min_quantity'] ?? 0) <=> (int)($b['min_quantity'] ?? 0);
        });

        return $tariffs;
    }

    /**
     * @return array<string, array{rub?: float|int, usd?: float|int}>
     */
    public static function getMinimumDeposit(): array
    {
        $catalog = self::getGenerationProducts();

        return (array)($catalog['meta']['minimum_deposit'] ?? []);
    }

    /**
     * @param array<string, mixed> $order
     */
    public static function validateOrderMinimumDeposit(array $order): void
    {
        $quantity = (int)($order['quantity'] ?? 0);
        if ($quantity <= 0) {
            return;
        }

        self::validateOrderCatalogLimits($order);

        $payerType = (string)($order['payer_type'] ?? 'legal_entity');
        $minimums = self::getMinimumDeposit();
        $minRub = self::parseAmount($minimums[$payerType]['rub'] ?? null);
        if ($minRub <= 0) {
            $minRub = $payerType === 'individual' ? 300.0 : 1000.0;
        }

        $tariff = self::resolveTariffForQuantity(
            $quantity,
            trim((string)($order['tier'] ?? ''))
        );
        if ($tariff === null) {
            return;
        }

        $unitPrice = self::parseAmount($tariff['price_per_gen_rub'] ?? $tariff['price_per_unit_rub'] ?? null);
        if ($unitPrice <= 0) {
            return;
        }

        $totalRub = $quantity * $unitPrice;

        $tierMinRub = self::parseAmount($tariff['min_order_rub'] ?? $tariff['min_quantity'] ?? null);
        if ($tierMinRub > 0 && $totalRub + 0.0001 < $tierMinRub) {
            throw new \RuntimeException(
                sprintf(
                    'Сумма счёта %s ₽ ниже минимума тарифа %s ₽. Увеличьте количество ГЕН.',
                    rtrim(rtrim(number_format($totalRub, 2, '.', ''), '0'), '.'),
                    rtrim(rtrim(number_format($tierMinRub, 2, '.', ''), '0'), '.')
                )
            );
        }

        if ($totalRub + 0.0001 < $minRub) {
            throw new \RuntimeException(
                sprintf(
                    'Сумма счёта %s ₽ ниже минимального порога %s ₽. Увеличьте количество ГЕН.',
                    rtrim(rtrim(number_format($totalRub, 2, '.', ''), '0'), '.'),
                    rtrim(rtrim(number_format($minRub, 2, '.', ''), '0'), '.')
                )
            );
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function resolveTariffForQuantity(int $quantity, string $tierValue = ''): ?array
    {
        if ($quantity <= 0) {
            return null;
        }

        $tariffs = self::getCatalogTariffs(self::getGenerationProducts());
        if ($tariffs === []) {
            return null;
        }

        if ($tierValue !== '') {
            foreach ($tariffs as $tariff) {
                $tier = (string)($tariff['tier'] ?? $tariff['code'] ?? '');
                if ($tier === $tierValue) {
                    return $tariff;
                }
            }

            return null;
        }

        usort($tariffs, static function (array $a, array $b): int {
            $aMin = self::parseAmount($a['min_order_rub'] ?? $a['min_quantity'] ?? 0);
            $bMin = self::parseAmount($b['min_order_rub'] ?? $b['min_quantity'] ?? 0);

            return $bMin <=> $aMin;
        });

        foreach ($tariffs as $tariff) {
            $unitPrice = self::parseAmount($tariff['price_per_gen_rub'] ?? $tariff['price_per_unit_rub'] ?? null);
            if ($unitPrice <= 0) {
                continue;
            }
            $totalRub = $quantity * $unitPrice;
            $tierMinRub = self::parseAmount($tariff['min_order_rub'] ?? $tariff['min_quantity'] ?? 0);
            if ($tierMinRub <= 0 || $totalRub + 0.0001 >= $tierMinRub) {
                return $tariff;
            }
        }

        return $tariffs[array_key_last($tariffs)] ?? null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listPaymentProfiles(): array
    {
        $response = SeoExternalService::requestApi('GET', '/api/external/billing/payment-profiles');
        $items = $response['data'] ?? $response;

        return is_array($items) ? array_values($items) : [];
    }

    public static function getPaymentProfile(string $profileId): array
    {
        $response = SeoExternalService::requestApi(
            'GET',
            '/api/external/billing/payment-profiles/' . rawurlencode($profileId)
        );

        return (array)($response['data'] ?? $response);
    }

    /**
     * @param array<string, mixed> $fields
     */
    public static function createPaymentProfile(array $fields): array
    {
        $response = SeoExternalService::requestApi('POST', '/api/external/billing/payment-profiles', $fields);

        return (array)($response['data'] ?? $response);
    }

    /**
     * @param array<string, mixed> $fields
     */
    public static function updatePaymentProfile(string $profileId, array $fields): array
    {
        $response = SeoExternalService::requestApi(
            'PATCH',
            '/api/external/billing/payment-profiles/' . rawurlencode($profileId),
            $fields
        );

        return (array)($response['data'] ?? $response);
    }

    public static function archivePaymentProfile(string $profileId): array
    {
        $response = SeoExternalService::requestApi(
            'POST',
            '/api/external/billing/payment-profiles/' . rawurlencode($profileId) . '/archive'
        );

        return (array)($response['data'] ?? $response);
    }

    public static function makeDefaultPaymentProfile(string $profileId): array
    {
        $response = SeoExternalService::requestApi(
            'POST',
            '/api/external/billing/payment-profiles/' . rawurlencode($profileId) . '/make-default'
        );

        return (array)($response['data'] ?? $response);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function requestBitrixModulePurchaseBonusIfEligible(): ?array
    {
        if (!ModuleLicense::isLicensed()) {
            return null;
        }

        if (!SeoModuleVerificationService::isPurchaseBonusEligible()) {
            return null;
        }

        if (!SeoRegistrationService::isSeoProActive()) {
            return null;
        }

        $status = Options::get('seo_bonus_bitrix_purchase_status');
        if (in_array($status, ['granted', 'already_granted'], true)) {
            return [
                'status' => $status,
                'cached' => true,
                'bonus_amount' => Options::get('seo_bonus_bitrix_purchase_amount'),
            ];
        }

        try {
            $result = self::requestBitrixModulePurchaseBonus();
            Options::set('seo_bonus_bitrix_purchase_status', 'granted');
            Options::set('seo_bonus_bitrix_purchase_amount', (string)($result['bonus_amount'] ?? ''));

            return $result;
        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), 'bonus_already_granted')) {
                Options::set('seo_bonus_bitrix_purchase_status', 'already_granted');

                return ['status' => 'already_granted', 'message' => $e->getMessage()];
            }

            Options::set('seo_bonus_bitrix_purchase_status', 'error');

            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function requestBitrixModulePurchaseBonus(): array
    {
        $response = SeoExternalService::requestApi('POST', '/api/external/billing/bonus-requests', [
            'reason' => self::BONUS_REASON_BITRIX_PURCHASE,
        ]);

        return (array)($response['data'] ?? $response);
    }

    public static function formatPaymentProfileLabel(array $profile): string
    {
        $type = (string)($profile['type'] ?? '');
        $label = trim((string)($profile['label'] ?? ''));
        $details = (array)($profile['details'] ?? $profile);

        $name = match ($type) {
            'individual' => trim((string)($details['full_name'] ?? '')),
            'individual_entrepreneur', 'legal_entity' => trim((string)($details['legal_name'] ?? $profile['legal_name'] ?? '')),
            default => '',
        };

        $typeLabel = match ($type) {
            'legal_entity' => 'ЮЛ',
            'individual_entrepreneur' => 'ИП',
            'individual' => 'ФЛ',
            default => $type,
        };

        $parts = array_filter([$name, $label !== '' && $label !== $name ? $label : '']);
        $title = $parts !== [] ? implode(' · ', $parts) : ('Профиль ' . ($profile['id'] ?? ''));

        return $title . ' (' . $typeLabel . ')';
    }

    /**
     * @param array<string, mixed> $order
     */
    public static function createGenerationOrder(array $order): array
    {
        unset($order['pipeline_code'], $order['pipeline_version']);

        $response = SeoExternalService::requestApi('POST', '/api/external/billing/generation-orders', $order);

        return (array)($response['data'] ?? $response);
    }

    public static function listGenerationOrders(array $query = []): array
    {
        $path = '/api/external/billing/generation-orders';
        if ($query !== []) {
            $path .= '?' . http_build_query($query);
        }
        $response = SeoExternalService::requestApi('GET', $path);

        return (array)($response['data'] ?? $response);
    }

    public static function getGenerationOrder(string $orderId): array
    {
        $response = SeoExternalService::requestApi(
            'GET',
            '/api/external/billing/generation-orders/' . rawurlencode($orderId)
        );

        return (array)($response['data'] ?? $response);
    }

    public static function getOrderDocuments(string $orderId): array
    {
        $response = SeoExternalService::requestApi(
            'GET',
            '/api/external/billing/generation-orders/' . rawurlencode($orderId) . '/documents'
        );

        return (array)($response['data'] ?? $response);
    }

    public static function cancelGenerationOrder(string $orderId, string $reason = ''): array
    {
        $payload = $reason !== '' ? ['reason' => $reason] : [];

        $response = SeoExternalService::requestApi(
            'POST',
            '/api/external/billing/generation-orders/' . rawurlencode($orderId) . '/cancel',
            $payload
        );

        return (array)($response['data'] ?? $response);
    }

    /**
     * @return array<string, mixed>
     */
    public static function getCatalogMeta(): array
    {
        $catalog = self::getGenerationProducts();
        $meta = $catalog['meta'] ?? [];

        return is_array($meta) ? $meta : [];
    }

    /**
     * @param array<string, mixed> $order
     */
    public static function validateOrderCatalogLimits(array $order): void
    {
        $quantity = (int)($order['quantity'] ?? 0);
        if ($quantity <= 0) {
            return;
        }

        $payerType = (string)($order['payer_type'] ?? 'legal_entity');
        $meta = self::getCatalogMeta();
        $tariff = self::resolveTariffForQuantity($quantity, trim((string)($order['tier'] ?? '')));
        $unitPrice = $tariff !== null
            ? self::parseAmount($tariff['price_per_gen_rub'] ?? $tariff['price_per_unit_rub'] ?? null)
            : 0.0;
        $totalRub = $unitPrice > 0 ? $quantity * $unitPrice : 0.0;

        $maximumOrder = (array)($meta['maximum_order'] ?? []);
        $payerMax = (array)($maximumOrder[$payerType] ?? $maximumOrder['legal_entity'] ?? []);
        $maxRub = self::parseAmount($payerMax['rub'] ?? null);
        if ($maxRub > 0 && $totalRub > 0 && $totalRub > $maxRub + 0.0001) {
            throw new \RuntimeException(
                sprintf(
                    'Сумма заказа %.2f ₽ превышает максимум %.2f ₽ для выбранного типа плательщика.',
                    $totalRub,
                    $maxRub
                )
            );
        }

        if ($payerType === 'individual' && $totalRub > 0) {
            $dailyLimit = (array)($meta['individual_daily_payment_limit'] ?? []);
            $limitRub = self::parseAmount($dailyLimit['rub'] ?? null);
            if ($limitRub > 0) {
                $paidRub = self::parseAmount($dailyLimit['paid_rub'] ?? 0);
                $pendingRub = self::parseAmount($dailyLimit['pending_rub'] ?? 0);
                if ($paidRub + $pendingRub + $totalRub > $limitRub + 0.0001) {
                    throw new \RuntimeException(
                        sprintf(
                            'Превышен дневной лимит оплат для физлица: доступно %.2f ₽, заказ %.2f ₽.',
                            max(0, $limitRub - $paidRub - $pendingRub),
                            $totalRub
                        )
                    );
                }
            }

            $paymentMethods = (array)($meta['payment_methods'] ?? []);
            $individualMethods = (array)($paymentMethods['individual'] ?? []);
            $paymentMethod = (string)($order['payment_method'] ?? '');
            if (
                $paymentMethod === 'tbank_acquiring'
                && $individualMethods !== []
                && !in_array('tbank_acquiring', $individualMethods, true)
            ) {
                throw new \RuntimeException('Онлайн-оплата T-Bank временно недоступна для физлиц.');
            }
        }
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public static function getDocumentFlowSnapshot(array $query = []): array
    {
        $path = '/api/external/billing/document-flow/snapshot';
        if ($query !== []) {
            $path .= '?' . http_build_query($query);
        }

        $response = SeoExternalService::requestApi('GET', $path);
        $snapshot = (array)($response['data'] ?? $response);

        return self::enrichDocumentFlowSnapshot($snapshot, $query);
    }

    /**
     * Snapshot иногда неполный (особенно для заказов, созданных вручную в SEO PRO).
     * Дополняем актуальными списками из read-only billing API той же org.
     *
     * @param array<string, mixed> $snapshot
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    private static function enrichDocumentFlowSnapshot(array $snapshot, array $query = []): array
    {
        $listQuery = [];
        if (isset($query['payment_profile_id']) && (string)$query['payment_profile_id'] !== '') {
            $listQuery['payment_profile_id'] = (string)$query['payment_profile_id'];
        }

        $snapshot['orders'] = self::mergeEntityListsById(
            self::asEntityList($snapshot['orders'] ?? []),
            self::safeList(static fn (): array => self::normalizeExternalList(
                self::listGenerationOrders(array_merge($listQuery, [
                    'page' => 1,
                    'per_page' => 100,
                ]))
            ))
        );

        $snapshot['upd_documents'] = self::mergeEntityListsById(
            self::asEntityList($snapshot['upd_documents'] ?? []),
            self::safeList(static fn (): array => self::listUpdDocuments($listQuery))
        );

        $snapshot['return_requests'] = self::mergeEntityListsById(
            self::asEntityList($snapshot['return_requests'] ?? []),
            self::safeList(static fn (): array => self::listReturnRequests($listQuery))
        );

        $snapshot['monthly_reports'] = self::mergeEntityListsById(
            self::asEntityList($snapshot['monthly_reports'] ?? []),
            self::safeList(static fn (): array => self::listMonthlyReports($listQuery))
        );

        $snapshot['advance_invoice_sf'] = self::mergeEntityListsById(
            self::asEntityList($snapshot['advance_invoice_sf'] ?? []),
            self::safeList(static fn (): array => self::listAdvanceInvoiceSf($listQuery))
        );

        $snapshot['corrective_invoice_sf'] = self::mergeEntityListsById(
            self::asEntityList($snapshot['corrective_invoice_sf'] ?? []),
            self::safeList(static fn (): array => self::listCorrectiveInvoiceSf($listQuery))
        );

        return $snapshot;
    }

    /**
     * @param callable(): list<array<string, mixed>> $loader
     * @return list<array<string, mixed>>
     */
    private static function safeList(callable $loader): array
    {
        try {
            $items = $loader();

            return is_array($items) ? array_values($items) : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param mixed $value
     * @return list<array<string, mixed>>
     */
    private static function asEntityList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        return self::normalizeExternalList($value);
    }

    /**
     * @param mixed $payload
     * @return list<array<string, mixed>>
     */
    private static function normalizeExternalList(mixed $payload): array
    {
        if (!is_array($payload)) {
            return [];
        }
        if ($payload === []) {
            return [];
        }
        $keys = array_keys($payload);
        $isList = $keys === range(0, count($payload) - 1);
        if ($isList) {
            return array_values(array_filter($payload, 'is_array'));
        }
        foreach (['data', 'items', 'orders', 'documents'] as $key) {
            if (isset($payload[$key]) && is_array($payload[$key])) {
                return self::normalizeExternalList($payload[$key]);
            }
        }

        return [];
    }

    /**
     * @param list<array<string, mixed>> $primary
     * @param list<array<string, mixed>> $extra
     * @return list<array<string, mixed>>
     */
    private static function mergeEntityListsById(array $primary, array $extra): array
    {
        $map = [];
        $anonymous = [];

        $remember = static function (array $item) use (&$map, &$anonymous): void {
            $id = (string)($item['id'] ?? $item['document_id'] ?? '');
            if ($id === '') {
                $anonymous[] = $item;

                return;
            }
            if (!isset($map[$id])) {
                $map[$id] = $item;

                return;
            }
            $merged = array_merge($map[$id], $item);
            // Не затираем вложенные documents из snapshot пустым списком из list API.
            if (
                !empty($map[$id]['documents'])
                && is_array($map[$id]['documents'])
                && (empty($item['documents']) || !is_array($item['documents']))
            ) {
                $merged['documents'] = $map[$id]['documents'];
            }
            $map[$id] = $merged;
        };

        foreach ($primary as $item) {
            if (is_array($item)) {
                $remember($item);
            }
        }
        foreach ($extra as $item) {
            if (is_array($item)) {
                $remember($item);
            }
        }

        return array_values(array_merge(array_values($map), $anonymous));
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public static function getDocumentFlowStatement(string $from, string $to, array $query = []): array
    {
        $query = array_merge(['from' => $from, 'to' => $to], $query);
        $path = '/api/external/billing/document-flow/statement?' . http_build_query($query);

        $response = SeoExternalService::requestApi('GET', $path);

        return (array)($response['data'] ?? $response);
    }

    /**
     * @param array<string, mixed> $query
     * @return list<array<string, mixed>>
     */
    public static function listPayments(array $query = []): array
    {
        $path = '/api/external/billing/payments';
        if ($query !== []) {
            $path .= '?' . http_build_query($query);
        }

        $response = SeoExternalService::requestApi('GET', $path);
        $items = $response['data'] ?? $response;

        return is_array($items) ? array_values($items) : [];
    }

    /**
     * @param array<string, mixed> $query
     * @return list<array<string, mixed>>
     */
    public static function listAdvanceInvoiceSf(array $query = []): array
    {
        $path = '/api/external/billing/advance-invoice-sf';
        if ($query !== []) {
            $path .= '?' . http_build_query($query);
        }

        $response = SeoExternalService::requestApi('GET', $path);
        $items = $response['data'] ?? $response;

        return is_array($items) ? array_values($items) : [];
    }

    /**
     * @param array<string, mixed> $query
     * @return list<array<string, mixed>>
     */
    public static function listCorrectiveInvoiceSf(array $query = []): array
    {
        $path = '/api/external/billing/corrective-invoice-sf';
        if ($query !== []) {
            $path .= '?' . http_build_query($query);
        }

        $response = SeoExternalService::requestApi('GET', $path);
        $items = $response['data'] ?? $response;

        return is_array($items) ? array_values($items) : [];
    }

    /**
     * @return array<string, mixed>
     */
    public static function getPayment(string $paymentId): array
    {
        $response = SeoExternalService::requestApi(
            'GET',
            '/api/external/billing/payments/' . rawurlencode($paymentId)
        );

        return (array)($response['data'] ?? $response);
    }

    /**
     * @param array<string, mixed> $query
     * @return list<array<string, mixed>>
     */
    public static function listReturnRequests(array $query = []): array
    {
        $path = '/api/external/billing/return-requests';
        if ($query !== []) {
            $path .= '?' . http_build_query($query);
        }

        $response = SeoExternalService::requestApi('GET', $path);
        $items = $response['data'] ?? $response;

        return is_array($items) ? array_values($items) : [];
    }

    /**
     * @param array<string, mixed> $query
     * @return list<array<string, mixed>>
     */
    public static function listMonthlyReports(array $query = []): array
    {
        $path = '/api/external/billing/monthly-reports';
        if ($query !== []) {
            $path .= '?' . http_build_query($query);
        }

        $response = SeoExternalService::requestApi('GET', $path);
        $items = $response['data'] ?? $response;

        return is_array($items) ? array_values($items) : [];
    }

    /**
     * @param array<string, mixed> $query
     * @return list<array<string, mixed>>
     */
    public static function listUpdDocuments(array $query = []): array
    {
        $path = '/api/external/billing/upd-documents';
        if ($query !== []) {
            $path .= '?' . http_build_query($query);
        }

        $response = SeoExternalService::requestApi('GET', $path);
        $items = $response['data'] ?? $response;

        return is_array($items) ? array_values($items) : [];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public static function createAcquiringPayment(string $orderId, array $payload = []): array
    {
        $response = SeoExternalService::requestApi(
            'POST',
            '/api/external/billing/generation-orders/' . rawurlencode($orderId) . '/acquiring-payment',
            $payload
        );

        return (array)($response['data'] ?? $response);
    }

    /**
     * @return array<string, mixed>
     */
    public static function syncAcquiringPayment(string $orderId): array
    {
        $response = SeoExternalService::requestApi(
            'POST',
            '/api/external/billing/generation-orders/' . rawurlencode($orderId) . '/sync-acquiring-payment'
        );

        return (array)($response['data'] ?? $response);
    }

    /**
     * @return array{body: string, contentType: string, filename: string}
     */
    public static function downloadAccountingDocument(string $documentId): array
    {
        return SeoExternalService::requestApiBinary(
            'GET',
            '/api/external/billing/accounting-documents/' . rawurlencode($documentId)
        );
    }

    /**
     * @return array{body: string, contentType: string, filename: string}
     */
    public static function downloadUpdDocument(string $documentId): array
    {
        return SeoExternalService::requestApiBinary(
            'GET',
            '/api/external/billing/upd-documents/' . rawurlencode($documentId)
        );
    }

    /**
     * @return array{body: string, contentType: string, filename: string}
     */
    public static function downloadMonthlyReport(string $reportId, string $format): array
    {
        $format = $format === 'csv' ? 'csv' : 'pdf';

        return SeoExternalService::requestApiBinary(
            'GET',
            '/api/external/billing/monthly-reports/' . rawurlencode($reportId) . '/download/' . $format
        );
    }

    /**
     * @return array{body: string, contentType: string, filename: string}
     */
    public static function downloadDocument(string $orderId, string $documentId): array
    {
        return SeoExternalService::requestApiBinary(
            'GET',
            '/api/external/billing/generation-orders/' . rawurlencode($orderId)
            . '/documents/' . rawurlencode($documentId)
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function getGenerationBalances(): array
    {
        try {
            return self::getWalletBalances();
        } catch (\Throwable) {
            return self::extractWallet(['gen_balance' => null, 'bonus_balance' => null]);
        }
    }
}

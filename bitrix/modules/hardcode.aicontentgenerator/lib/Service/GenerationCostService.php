<?php

namespace Hardcode\AiContentGenerator\Service;

class GenerationCostService
{
    private const DEFAULT_SEO_PRO_RUB_PER_GEN = 1.0;

    /** @var float|null */
    private static ?float $seoProRubPerGen = null;

    /**
     * @param array<string, mixed> $result generateText() result
     * @return array{
     *   tokens: int,
     *   genCharged: float,
     *   costUsd: float|null,
     *   costRub: float|null,
     *   promptTokens: int,
     *   completionTokens: int
     * }
     */
    public static function resolveFromProviderResult(string $providerId, string $model, array $result): array
    {
        $providerId = trim($providerId) !== '' ? trim($providerId) : 'openrouter';
        $raw = is_array($result['raw'] ?? null) ? $result['raw'] : [];
        $usage = self::extractUsage($providerId, $raw);
        $tokens = (int)($result['tokens'] ?? $usage['totalTokens'] ?? 0);
        $promptTokens = (int)($usage['promptTokens'] ?? 0);
        $completionTokens = (int)($usage['completionTokens'] ?? 0);

        if ($promptTokens <= 0 && $completionTokens <= 0 && $tokens > 0) {
            $promptTokens = (int)round($tokens * 0.7);
            $completionTokens = max(0, $tokens - $promptTokens);
        }

        $costUsd = isset($result['costUsd']) ? (float)$result['costUsd'] : null;
        if (($costUsd === null || $costUsd <= 0) && isset($usage['costUsd']) && (float)$usage['costUsd'] > 0) {
            $costUsd = (float)$usage['costUsd'];
        }
        if (($costUsd === null || $costUsd <= 0) && $providerId !== 'seo_pro' && $providerId !== 'gigachat') {
            $costUsd = self::calculateUsdCost($providerId, $model, $promptTokens, $completionTokens);
        }
        if ($costUsd !== null && $costUsd <= 0) {
            $costUsd = null;
        }

        $costRub = isset($result['costRub']) ? (float)$result['costRub'] : null;
        if (($costRub === null || $costRub <= 0) && $providerId === 'gigachat' && $tokens > 0) {
            $costRub = self::calculateGigaChatRubCost($model, $promptTokens, $completionTokens, $tokens);
        }

        return [
            'tokens' => max(0, $tokens),
            'genCharged' => 0.0,
            'costUsd' => $costUsd,
            'costRub' => $costRub,
            'promptTokens' => $promptTokens,
            'completionTokens' => $completionTokens,
        ];
    }

    /**
     * @param array<string, mixed> $billing
     * @param array<string, mixed> $source
     * @return array{
     *   tokens: int,
     *   genCharged: float,
     *   genBonus: float,
     *   genTotal: float,
     *   costUsd: float|null,
     *   costRub: float|null
     * }
     */
    public static function resolveFromSeoBilling(?array $billing, array $source = []): array
    {
        $empty = [
            'tokens' => 0,
            'genCharged' => 0.0,
            'genBonus' => 0.0,
            'genTotal' => 0.0,
            'costUsd' => null,
            'costRub' => null,
        ];

        if (!is_array($billing) || $billing === []) {
            return $empty;
        }

        $snapshot = SeoBillingService::normalizeBillingSnapshot($billing, $source);
        if ($snapshot === null) {
            return $empty;
        }

        $genPaid = (float)($snapshot['gen']['charged'] ?? $snapshot['gen_charged'] ?? 0);
        $genBonus = (float)($snapshot['bonus']['charged'] ?? 0);
        $genTotal = $genPaid + $genBonus;

        $costRub = null;
        if ($genPaid > 0) {
            $costRub = round($genPaid * self::getSeoProRubPerGen(), 2);
        } elseif ($genBonus > 0) {
            $costRub = 0.0;
        }

        return [
            'tokens' => 0,
            'genCharged' => $genPaid,
            'genBonus' => $genBonus,
            'genTotal' => $genTotal,
            'costUsd' => null,
            'costRub' => $costRub,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{
     *   tokens: int,
     *   genCharged: float,
     *   genBonus: float,
     *   genTotal: float,
     *   costUsd: float|null,
     *   costRub: float|null,
     *   costLabel: string,
     *   isSeoPro: bool
     * }
     */
    public static function resolveHistoryRowCosts(array $row): array
    {
        $provider = self::resolveHistoryProvider($row);
        $isSeoPro = $provider === 'seo_pro';
        $status = strtolower((string)($row['STATUS'] ?? ''));

        $tokens = (int)($row['TOKENS'] ?? 0);
        $genPaid = self::parseNullableFloat($row['GEN_CHARGED'] ?? null);
        $genBonus = 0.0;
        $costUsd = self::parseNullableFloat($row['COST_USD'] ?? null);
        $costRub = self::parseNullableFloat($row['COST_RUB'] ?? null);

        if ($isSeoPro) {
            $billingJson = (string)($row['ITEM_SEO_BILLING'] ?? '');
            $billing = SeoBillingService::decodeBillingJson($billingJson !== '' ? $billingJson : null);
            if (is_array($billing) && $billing !== []) {
                $resolved = self::resolveFromSeoBilling($billing, $billing);
                $genPaid = $resolved['genCharged'];
                $genBonus = $resolved['genBonus'];
                if ($costRub === null) {
                    $costRub = $resolved['costRub'];
                }
            } elseif ($genPaid === null && $tokens > 0 && $status === 'ok') {
                // Legacy: в TOKENS могли сохранить суммарные ГЕН до исправления.
                $genPaid = (float)$tokens;
                $tokens = 0;
            }

            $genPaid = max(0.0, (float)($genPaid ?? 0));
            $genTotal = $genPaid + $genBonus;
            $tokens = 0;

            if ($genPaid <= 0 && $costRub !== null && $costRub > 0) {
                $rubPerGen = self::getSeoProRubPerGen();
                if ($rubPerGen > 0) {
                    $genPaid = round($costRub / $rubPerGen, 4);
                    $genTotal = $genPaid + $genBonus;
                }
            }

            if ($costRub === null) {
                if ($genPaid > 0) {
                    $costRub = round($genPaid * self::getSeoProRubPerGen(), 2);
                } elseif ($genBonus > 0) {
                    $costRub = 0.0;
                }
            }
        } else {
            $genPaid = 0.0;
            $genBonus = 0.0;
            $genTotal = 0.0;
            if ($costUsd === null && $tokens > 0) {
                $costUsd = self::calculateUsdCost(
                    $provider,
                    (string)($row['MODEL'] ?? ''),
                    (int)round($tokens * 0.7),
                    max(0, $tokens - (int)round($tokens * 0.7))
                );
            }
            if ($provider === 'gigachat' && ($costRub === null || $costRub <= 0) && $tokens > 0) {
                $costRub = self::calculateGigaChatRubCost(
                    (string)($row['MODEL'] ?? ''),
                    (int)round($tokens * 0.7),
                    max(0, $tokens - (int)round($tokens * 0.7)),
                    $tokens
                );
                $costUsd = null;
            }
        }

        $genTotal = $genPaid + $genBonus;

        $displayCostLabel = $isSeoPro
            ? '—'
            : self::formatCostLabel($provider, $costUsd, $costRub, $genBonus);

        return [
            'tokens' => max(0, $tokens),
            'genCharged' => $genPaid,
            'genBonus' => $genBonus,
            'genTotal' => $genTotal,
            'costUsd' => $isSeoPro ? null : ($costUsd !== null && $costUsd > 0 ? $costUsd : null),
            'costRub' => $isSeoPro ? null : $costRub,
            'costLabel' => $displayCostLabel,
            'isSeoPro' => $isSeoPro,
        ];
    }

    public static function formatCostLabel(
        string $provider,
        ?float $costUsd,
        ?float $costRub,
        float $genBonus = 0.0
    ): string {
        if ($provider === 'seo_pro') {
            return '—';
        }

        if (in_array($provider, ['gigachat'], true)) {
            if ($costRub !== null) {
                if ($costRub <= 0 && $genBonus > 0) {
                    return 'бесплатно';
                }

                return self::formatRub(max(0.0, $costRub));
            }

            return '—';
        }

        if ($costUsd !== null && $costUsd > 0) {
            return self::formatUsd($costUsd);
        }

        return '—';
    }

    public static function formatUsd(float $value): string
    {
        if ($value >= 1) {
            return '$' . number_format($value, 2, '.', ' ');
        }

        return '$' . rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }

    public static function formatRub(float $value): string
    {
        return number_format($value, 2, '.', ' ') . ' ₽';
    }

    /**
     * @param array<string, mixed> $raw
     * @return array{promptTokens: int, completionTokens: int, totalTokens: int, costUsd: float|null}
     */
    public static function extractUsage(string $providerId, array $raw): array
    {
        if ($raw === []) {
            return [
                'promptTokens' => 0,
                'completionTokens' => 0,
                'totalTokens' => 0,
                'costUsd' => null,
            ];
        }

        if ($providerId === 'anthropic') {
            $usage = (array)($raw['usage'] ?? []);
            $promptTokens = (int)($usage['input_tokens'] ?? 0);
            $completionTokens = (int)($usage['output_tokens'] ?? 0);

            return [
                'promptTokens' => $promptTokens,
                'completionTokens' => $completionTokens,
                'totalTokens' => $promptTokens + $completionTokens,
                'costUsd' => null,
            ];
        }

        if ($providerId === 'gemini') {
            $usage = (array)($raw['usageMetadata'] ?? []);
            $totalTokens = (int)($usage['totalTokenCount'] ?? 0);

            return [
                'promptTokens' => (int)($usage['promptTokenCount'] ?? 0),
                'completionTokens' => (int)($usage['candidatesTokenCount'] ?? 0),
                'totalTokens' => $totalTokens,
                'costUsd' => null,
            ];
        }

        $usage = (array)($raw['usage'] ?? []);
        $promptTokens = (int)($usage['prompt_tokens'] ?? 0);
        $completionTokens = (int)($usage['completion_tokens'] ?? 0);
        $totalTokens = (int)($usage['total_tokens'] ?? ($promptTokens + $completionTokens));
        $costUsd = isset($usage['cost']) ? (float)$usage['cost'] : null;

        return [
            'promptTokens' => $promptTokens,
            'completionTokens' => $completionTokens,
            'totalTokens' => $totalTokens,
            'costUsd' => $costUsd,
        ];
    }

    public static function calculateUsdCost(
        string $providerId,
        string $model,
        int $promptTokens,
        int $completionTokens
    ): ?float {
        if ($promptTokens <= 0 && $completionTokens <= 0) {
            return null;
        }

        foreach (self::buildModelCandidates($providerId, $model) as $candidate) {
            $pricing = OpenRouterService::getModelPricing($candidate);
            $cost = ($promptTokens * (float)($pricing['prompt'] ?? 0))
                + ($completionTokens * (float)($pricing['completion'] ?? 0))
                + (float)($pricing['request'] ?? 0);
            if ($cost > 0) {
                return round($cost, 6);
            }
        }

        return null;
    }

    public static function calculateGigaChatRubCost(
        string $model,
        int $promptTokens,
        int $completionTokens,
        int $totalTokens = 0
    ): ?float {
        if ($promptTokens <= 0 && $completionTokens <= 0 && $totalTokens <= 0) {
            return null;
        }

        if ($promptTokens <= 0 && $completionTokens <= 0) {
            $promptTokens = (int)round($totalTokens * 0.7);
            $completionTokens = max(0, $totalTokens - $promptTokens);
        }

        $rates = self::resolveGigaChatRubRates($model);
        $cost = ($promptTokens / 1000) * $rates['prompt']
            + ($completionTokens / 1000) * $rates['completion'];

        return $cost > 0 ? round($cost, 2) : null;
    }

    public static function getSeoProRubPerGen(): float
    {
        if (self::$seoProRubPerGen !== null && self::$seoProRubPerGen > 0) {
            return self::$seoProRubPerGen;
        }

        try {
            if (SeoExternalService::isConfigured()) {
                $response = SeoExternalService::getGenerationProducts();
                $catalog = SeoBillingService::normalizeGenerationProductsResponse($response);
                foreach (SeoBillingService::getCatalogTariffs($catalog) as $tariff) {
                    $price = SeoBillingService::parseAmount(
                        $tariff['price_per_gen_rub']
                            ?? $tariff['price_per_unit_rub']
                            ?? $tariff['price_rub']
                            ?? 0
                    );
                    if ($price > 0) {
                        self::$seoProRubPerGen = $price;

                        return $price;
                    }
                }
            }
        } catch (\Throwable) {
            // fallback ниже
        }

        self::$seoProRubPerGen = self::DEFAULT_SEO_PRO_RUB_PER_GEN;

        return self::$seoProRubPerGen;
    }

    /**
     * @return list<string>
     */
    private static function buildModelCandidates(string $providerId, string $model): array
    {
        $model = trim($model);
        $candidates = [];
        if ($model !== '') {
            $candidates[] = $model;
            if (!str_contains($model, '/')) {
                $candidates[] = $providerId . '/' . $model;
            }
        }

        return array_values(array_unique($candidates));
    }

    /**
     * @return array{prompt: float, completion: float}
     */
    private static function resolveGigaChatRubRates(string $model): array
    {
        $model = strtolower($model);
        if (str_contains($model, 'max')) {
            return ['prompt' => 1.95, 'completion' => 1.95];
        }
        if (str_contains($model, 'pro')) {
            return ['prompt' => 1.50, 'completion' => 1.50];
        }

        return ['prompt' => 0.65, 'completion' => 0.65];
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function resolveHistoryProvider(array $row): string
    {
        $provider = trim((string)($row['PROVIDER'] ?? ''));
        if ($provider === 'seo_pro' || (string)($row['MODEL'] ?? '') === 'SEO PRO') {
            return 'seo_pro';
        }
        if (($row['JOB_SEO_MODE'] ?? 'N') === 'Y') {
            return 'seo_pro';
        }
        if ($provider !== '') {
            return $provider;
        }

        return 'openrouter';
    }

    private static function parseNullableFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (float)$value;
    }
}

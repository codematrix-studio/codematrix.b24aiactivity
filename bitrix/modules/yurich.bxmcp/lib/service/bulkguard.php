<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\SystemException;

/**
 * Shared rules of the guarded bulk changes (orders, properties, prices, price table).
 *
 * Every such action answers a preview with four lists (to_change, unchanged, cannot_change,
 * suspicious) and a hash of the exact plan it would apply. Applying needs that hash back
 * (`expected_plan`, put there by the gateway from the user's confirm token): when the data has
 * changed in between and the plan is different, nothing is written.
 *
 * Refusals and per-item reasons are machine codes with data: the gateway turns them into
 * sentences for the user, so nothing here depends on the site's charset.
 */
class BulkGuard
{
    /** Default share a price may move by before it is shown apart (the owner can change it: PriceGuard). */
    public const PRICE_JUMP = 0.5;

    /**
     * @param array<string, mixed> $data Numbers and names the sentence needs
     * @throws SystemException always
     */
    public static function refuse(string $code, string $english, array $data = []): void
    {
        $json = json_encode(CharsetService::toService($data)) ?: '{}';
        throw new SystemException("[[{$code}|{$json}]] {$english}");
    }

    /** Hash of what would be written: ids with their old and new values, in order. */
    public static function planHash(array $plan): string
    {
        return substr(sha1(serialize($plan)), 0, 16);
    }

    /**
     * Before the first write: the plan must be the one that was previewed.
     *
     * @param bool $required Guarded actions never apply without a previewed plan
     */
    public static function checkPlan(?string $expected, string $actual, bool $required = true): void
    {
        if ($expected === null || $expected === '') {
            if ($required) {
                self::refuse('plan_required', 'This change is applied only after a preview: expected_plan is missing.');
            }
            return;
        }
        if (!hash_equals($actual, $expected)) {
            self::refuse('plan_changed', 'The data changed since the preview: nothing was applied. Preview again.');
        }
    }

    /**
     * Why a new price deserves a second look, or [] when it does not (the rules live in PriceGuard).
     *
     * @return string[] Codes: zero_price, big_change, times_ten, below_purchase, low_margin
     */
    public static function priceWarnings(?float $old, float $new, ?float $purchase): array
    {
        return PriceGuard::warnings($old, $new, $purchase);
    }

    /**
     * The common answer of a guarded bulk action.
     *
     * @param array<string, array> $lists to_change, unchanged, cannot_change, suspicious
     * @param array $apply Items that this call applies (to_change, plus suspicious when included)
     */
    public static function response(bool $dryRun, array $lists, array $apply, bool $includeSuspicious, int $selected, int $leftOut): array
    {
        $lists += ['to_change' => [], 'unchanged' => [], 'cannot_change' => [], 'suspicious' => []];

        return [
            'dry_run' => $dryRun,
            'totals' => [
                'selected' => $selected,
                'to_change' => count($lists['to_change']),
                'unchanged' => count($lists['unchanged']),
                'cannot_change' => count($lists['cannot_change']),
                'suspicious' => count($lists['suspicious']),
                'will_apply' => count($apply),
                'left_out' => $leftOut,
            ],
            'include_suspicious' => $includeSuspicious,
            'to_change' => array_values($lists['to_change']),
            'unchanged' => array_values($lists['unchanged']),
            'cannot_change' => array_values($lists['cannot_change']),
            'suspicious' => array_values($lists['suspicious']),
        ];
    }
}

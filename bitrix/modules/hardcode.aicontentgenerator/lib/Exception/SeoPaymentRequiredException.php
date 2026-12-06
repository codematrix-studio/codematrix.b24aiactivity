<?php

namespace Hardcode\AiContentGenerator\Exception;

use Hardcode\AiContentGenerator\Helper\BillingPageUrl;

class SeoPaymentRequiredException extends \RuntimeException
{
    /**
     * @param array<string, mixed>|null $wallet
     * @param array<string, mixed>|null $suggestedOffer
     */
    public function __construct(
        string $message = 'Недостаточно ГЕН на балансе SEO PRO. Пополните кошелёк в разделе «Биллинг SEO PRO».',
        private readonly string $billingUrl = '',
        private readonly ?array $wallet = null,
        private readonly float $deficitGen = 0.0,
        private readonly ?array $suggestedOffer = null,
        private readonly float $neededGen = 0.0,
        private readonly float $availableTotal = 0.0
    ) {
        parent::__construct($message);
    }

    public function getBillingUrl(): string
    {
        return $this->billingUrl;
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiPayload(): array
    {
        return array_filter([
            'paymentRequired' => true,
            'billingUrl' => $this->billingUrl,
            'wallet' => $this->wallet,
            'deficitGen' => $this->deficitGen > 0 ? $this->deficitGen : null,
            'neededGen' => $this->neededGen > 0 ? $this->neededGen : null,
            'availableTotal' => $this->availableTotal > 0 || $this->wallet !== null ? $this->availableTotal : null,
            'suggestedOffer' => $this->suggestedOffer,
        ], static fn($value) => $value !== null);
    }

    public static function create(?string $apiMessage = null): self
    {
        return new self(self::buildMessage($apiMessage), self::buildBillingUrl());
    }

    /**
     * @param array<string, mixed> $estimate
     */
    public static function fromEstimate(array $estimate, ?string $details = null): self
    {
        $deficit = (float)($estimate['deficit_gen'] ?? 0);
        $needed = (float)($estimate['needed_gen'] ?? 0);
        $available = (float)($estimate['available_total'] ?? 0);
        $message = $details
            ?? sprintf(
                'Недостаточно ГЕН для генерации: нужно %s, доступно %s, не хватает %s.',
                self::formatGen($needed),
                self::formatGen($available),
                self::formatGen($deficit)
            );

        return new self(
            $message . ' Пополните баланс или уменьшите количество товаров на шаге 1.',
            self::buildBillingUrl(),
            is_array($estimate['wallet'] ?? null) ? $estimate['wallet'] : null,
            $deficit,
            is_array($estimate['suggested_offer'] ?? null) ? $estimate['suggested_offer'] : null,
            $needed,
            $available
        );
    }

    /**
     * @param array<string, mixed> $response
     */
    public static function fromApiResponse(array $response): self
    {
        $wallet = null;
        if (is_array($response['gen_balance'] ?? null) || is_array($response['bonus_balance'] ?? null)) {
            $wallet = \Hardcode\AiContentGenerator\Service\SeoBillingService::normalizeWallet(
                is_array($response['gen_balance'] ?? null) ? $response['gen_balance'] : null,
                is_array($response['bonus_balance'] ?? null) ? $response['bonus_balance'] : null
            );
        }

        $available = (float)($wallet['total_available'] ?? 0);

        return new self(
            self::buildMessage((string)($response['message'] ?? '')),
            self::buildBillingUrl(),
            $wallet,
            0.0,
            null,
            0.0,
            $available
        );
    }

    private static function buildMessage(?string $apiMessage): string
    {
        $apiMessage = trim((string)$apiMessage);

        return $apiMessage !== ''
            ? $apiMessage . ' Пополните баланс ГЕН в разделе «Биллинг SEO PRO».'
            : 'Недостаточно ГЕН на балансе SEO PRO. Пополните кошелёк в разделе «Биллинг SEO PRO».';
    }

    private static function buildBillingUrl(): string
    {
        return BillingPageUrl::app();
    }

    private static function formatGen(float $value): string
    {
        if (abs($value - round($value)) < 0.00001) {
            return (string)(int)round($value);
        }

        return rtrim(rtrim(number_format($value, 4, '.', ' '), '0'), '.');
    }
}

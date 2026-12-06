<?php


namespace Despi\Aiconnector\Main\Queue\Deferred;

final class DeferredCollectStats
{
    











    public function __construct(
        public readonly int $polled = 0,
        public readonly int $ready = 0,
        public readonly int $pending = 0,
        public readonly int $transient = 0,
        public readonly int $failed = 0,
        public readonly int $expired = 0,
        public readonly int $cancelled = 0,
        public readonly int $cancelSent = 0,
        public readonly bool $lockBusy = false,
        public readonly bool $limitReached = false,
    ) {
    }

    
    public static function lockBusy(): self
    {
        return new self(lockBusy: true);
    }

    
    public function hasWork(): bool
    {
        return $this->polled > 0
            || $this->ready > 0
            || $this->pending > 0
            || $this->transient > 0
            || $this->failed > 0
            || $this->expired > 0
            || $this->cancelled > 0
            || $this->cancelSent > 0;
    }

    
    public function hasTerminalOutcomes(): bool
    {
        return $this->ready > 0
            || $this->failed > 0
            || $this->expired > 0
            || $this->cancelled > 0
            || $this->cancelSent > 0;
    }

    


    public function toArray(): array
    {
        return [
            'polled' => $this->polled,
            'ready' => $this->ready,
            'pending' => $this->pending,
            'transient' => $this->transient,
            'failed' => $this->failed,
            'expired' => $this->expired,
            'cancelled' => $this->cancelled,
            'cancel_sent' => $this->cancelSent,
            'lock_busy' => $this->lockBusy,
            'limit_reached' => $this->limitReached,
        ];
    }
}

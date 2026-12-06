<?php


namespace Despi\Aiconnector\Main\Enum;

enum StepRunStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Received = 'received';
    case Completed = 'completed';
    case Skipped = 'skipped';
    case ItemSkipped = 'item_skipped';
    case Failed = 'failed';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    
    public function isTerminal(): bool
    {
        return in_array($this, self::terminal(), true);
    }

    




    public static function terminal(): array
    {
        return [
            self::Completed,
            self::Skipped,
            self::ItemSkipped,
            self::Failed,
            self::Expired,
            self::Cancelled,
        ];
    }

    




    public static function active(): array
    {
        return [
            self::Pending,
            self::Sent,
            self::Received,
        ];
    }

    
    public function satisfiesDependency(): bool
    {
        return $this === self::Completed || $this === self::Skipped;
    }
}

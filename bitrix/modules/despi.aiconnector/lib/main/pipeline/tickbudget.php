<?php


namespace Despi\Aiconnector\Main\Pipeline;

final class TickBudget
{
    private readonly int $limit;

    private int $spent = 0;

    public function __construct(int $limit)
    {
        $this->limit = max(0, $limit);
    }

    


    public function tryConsume(): bool
    {
        if ($this->remaining() <= 0) {
            return false;
        }
        $this->spent++;

        return true;
    }

    public function remaining(): int
    {
        return max(0, $this->limit - $this->spent);
    }

    public function spent(): int
    {
        return $this->spent;
    }

    public function limit(): int
    {
        return $this->limit;
    }

    public function isExhausted(): bool
    {
        return $this->remaining() === 0;
    }
}

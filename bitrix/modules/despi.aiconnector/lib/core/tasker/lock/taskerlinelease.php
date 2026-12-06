<?php


namespace Despi\Aiconnector\Core\Tasker\Lock;








final class TaskerLineLease
{
    private bool $released = false;

    public function __construct(private readonly string $lineId) {}

    public function getLineId(): string
    {
        return $this->lineId;
    }

    




    public function isHeld(): bool
    {
        return !$this->released;
    }

    
    public function release(): void
    {
        if ($this->released) {
            return;
        }

        $this->released = true;

        TaskerLineLock::releaseLine($this->lineId);
    }

    public function __destruct()
    {
        try {
            $this->release();
        } catch (\Throwable $e) {
            unset($e);
        }
    }
}

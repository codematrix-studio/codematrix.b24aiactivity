<?php


namespace Despi\Aiconnector\Core\Tasker\Storage\Transition;

use Bitrix\Main\Type\DateTime;

use Despi\Aiconnector\Core\Tasker\Entity\TaskerItem;
use Despi\Aiconnector\Core\Tasker\Storage\TaskerTable;

final class TaskTransition
{
    



    private function __construct(
        public readonly string $status,
        public readonly string $journalEvent,
        public readonly int $journalAttempt,
        public readonly ?int $journalMs,
        public readonly ?string $journalError,
        private readonly array $extraFields,
    ) {}

    





    public static function completed(?array $resultData, int $attempt, ?int $durationMs): self
    {
        return new self(
            TaskerItem::STATUS_COMPLETED,
            'complete',
            $attempt,
            $durationMs,
            null,
            ['RESULT' => $resultData],
        );
    }

    




    public static function failOutcome(int $nextAttempt, int $maxAttempts, string $errorMessage, ?int $retryDelaySeconds = null): self
    {
        $status = self::resolveFailStatus($nextAttempt, $maxAttempts);

        $extra = [
            'ATTEMPT' => $nextAttempt,
            'LAST_ERROR' => self::truncateError($errorMessage),
        ];

        if ($status === TaskerItem::STATUS_PENDING && $retryDelaySeconds !== null && $retryDelaySeconds > 0) {
            $extra['NEXT_RETRY_AT'] = DateTime::createFromTimestamp(time() + $retryDelaySeconds);
        }

        return new self($status, 'fail', $nextAttempt, null, $errorMessage, $extra);
    }

    



    public static function fatal(int $nextAttempt, string $errorMessage): self
    {
        return new self(
            TaskerItem::STATUS_FAILED,
            'fatal',
            $nextAttempt,
            null,
            $errorMessage,
            [
                'ATTEMPT' => $nextAttempt,
                'LAST_ERROR' => self::truncateError($errorMessage),
            ],
        );
    }

    




    public static function deferred(int $newDeferCount, int $attempt, int $retryAfterSeconds = 0): self
    {
        $extra = ['DEFER_COUNT' => $newDeferCount];

        if ($retryAfterSeconds > 0) {
            $extra['NEXT_RETRY_AT'] = DateTime::createFromTimestamp(time() + $retryAfterSeconds);
        }

        return new self(
            TaskerItem::STATUS_PENDING,
            'defer',
            $attempt,
            null,
            $retryAfterSeconds > 0 ? 'retry_after=' . $retryAfterSeconds : null,
            $extra,
        );
    }

    




    public static function cancelled(string $reason, string $journalEvent, int $attempt): self
    {
        return new self(
            TaskerItem::STATUS_CANCELLED,
            $journalEvent,
            $attempt,
            null,
            $reason !== '' ? $reason : null,
            ['LAST_ERROR' => self::truncateError($reason)],
        );
    }

    




    public static function requeued(): self
    {
        return new self(
            TaskerItem::STATUS_PENDING,
            'requeue',
            0,
            null,
            null,
            [
                'ATTEMPT' => 0,
                'DEFER_COUNT' => 0,
                'RESULT' => null,
            ],
        );
    }

    



    public static function released(int $newReclaimCount, int $attempt): self
    {
        return new self(
            TaskerItem::STATUS_PENDING,
            'release',
            $attempt,
            null,
            null,
            ['RECLAIM_COUNT' => $newReclaimCount],
        );
    }

    




    public static function reclaimOutcome(int $nextAttempt, int $maxAttempts, string $message, int $newReclaimCount): self
    {
        $status = self::resolveFailStatus($nextAttempt, $maxAttempts);

        return new self(
            $status,
            'reclaim',
            $nextAttempt,
            null,
            $message,
            [
                'ATTEMPT' => $nextAttempt,
                'LAST_ERROR' => self::truncateError($message),
                'RECLAIM_COUNT' => $newReclaimCount,
            ],
        );
    }

    









    public function fields(DateTime $finishedAt): array
    {
        $fields = [
            'STATUS' => $this->status,
            'IS_LOCKED' => false,
            'NEXT_RETRY_AT' => null,
        ];

        if ($this->status === TaskerItem::STATUS_PENDING) {
            $fields['STARTED_AT'] = null;
            $fields['FINISHED_AT'] = null;
        } else {
            $fields['FINISHED_AT'] = $finishedAt;
        }

        return array_merge($fields, $this->extraFields);
    }

    
    private static function resolveFailStatus(int $nextAttempt, int $maxAttempts): string
    {
        return $nextAttempt >= $maxAttempts ? TaskerItem::STATUS_FAILED : TaskerItem::STATUS_PENDING;
    }

    
    private static function truncateError(string $message): string
    {
        return mb_substr($message, 0, TaskerTable::LAST_ERROR_MAX_LENGTH);
    }
}

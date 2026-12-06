<?php


namespace Despi\Aiconnector\Core\Tasker\Storage;

use Bitrix\Main\Application;
use Bitrix\Main\ArgumentException;
use Bitrix\Main\ArgumentNullException;
use Bitrix\Main\DB\Connection as DbConnection;
use Bitrix\Main\NotSupportedException;
use Bitrix\Main\ObjectException;
use Bitrix\Main\Type\DateTime;

use Despi\Aiconnector\Core\Tasker\Entity\TaskerItem;
use Despi\Aiconnector\Core\Tasker\Support\AttemptsLog;

final class TaskEnqueuer
{
    
    private const DEDUPE_LOCK_TIMEOUT_SECONDS = 5;

    public function __construct(private readonly string $lineId) {}

    public function getLineId(): string
    {
        return $this->lineId;
    }

    






    public function addTask(array $data, int $maxAttempts, int $timeoutSeconds, string $tag = '', int $delaySeconds = 0, int $ttlSeconds = 0): TaskerItem
    {
        if (empty($data)) {
            throw new ArgumentNullException('data');
        }

        if ($maxAttempts < 1) {
            throw new ArgumentException('maxAttempts must be greater than 0', 'maxAttempts');
        }

        if ($timeoutSeconds < 1) {
            throw new ArgumentException('timeoutSeconds must be greater than 0', 'timeoutSeconds');
        }

        if ($delaySeconds < 0) {
            throw new ArgumentException('delaySeconds must be greater than or equal to 0', 'delaySeconds');
        }

        if ($ttlSeconds < 0) {
            throw new ArgumentException('ttlSeconds must be greater than or equal to 0', 'ttlSeconds');
        }

        $fields = [
            'LINE_ID' => $this->lineId,
            'TAG' => $tag,
            'DATA' => $data,
            'STATUS' => TaskerItem::STATUS_PENDING,
            'IS_LOCKED' => false,
            'ATTEMPT' => 0,
            'MAX_ATTEMPTS' => $maxAttempts,
            'TIMEOUT_SECONDS' => $timeoutSeconds,
            'LAST_ERROR' => '',
            'STARTED_AT' => null,
            'FINISHED_AT' => null,
            'ATTEMPTS_LOG' => AttemptsLog::encode([]),
            'RECLAIM_COUNT' => 0,
            'DEFER_COUNT' => 0,
            'EXPIRES_AT' => $ttlSeconds > 0 ? DateTime::createFromTimestamp(time() + $ttlSeconds) : null,
            'NEXT_RETRY_AT' => $delaySeconds > 0 ? DateTime::createFromTimestamp(time() + $delaySeconds) : null,
            'CREATED_AT' => new DateTime(),
            'UPDATED_AT' => new DateTime(),
        ];

        $result = TaskerTable::add($fields);

        if (!$result->isSuccess()) {
            throw new ObjectException('Failed to add task: ' . implode(', ', $result->getErrorMessages()));
        }

        $fields['ID'] = (int)$result->getId();
        $fields['RESULT'] = null;

        return new TaskerItem($fields);
    }

    






    public function addTaskDeduped(array $data, int $maxAttempts, int $timeoutSeconds, string $tag, int $delaySeconds = 0, int $ttlSeconds = 0): ?TaskerItem
    {
        if ($tag === '') {
            throw new ArgumentException('tag is required as a dedupe key', 'tag');
        }

        $lockName = 'despi_tasker_enq_' . md5($this->lineId . ':' . $tag);
        $connection = self::connection();
        $locked = $connection->lock($lockName, self::DEDUPE_LOCK_TIMEOUT_SECONDS);

        try {
            if ($this->hasPendingWithTag($tag)) {
                return null;
            }

            return $this->addTask($data, $maxAttempts, $timeoutSeconds, $tag, $delaySeconds, $ttlSeconds);
        } finally {
            if ($locked) {
                $connection->unlock($lockName);
            }
        }
    }

    
    private function hasPendingWithTag(string $tag): bool
    {
        return (new TaskerReader($this->lineId))->getCount([
            '=TAG' => $tag,
            '=STATUS' => TaskerItem::STATUS_PENDING,
        ]) > 0;
    }

    
    private static function connection(): DbConnection
    {
        $connection = Application::getConnection();
        if (!$connection instanceof DbConnection) {
            throw new NotSupportedException('Application::getConnection() did not return Bitrix\\Main\\DB\\Connection');
        }

        return $connection;
    }
}

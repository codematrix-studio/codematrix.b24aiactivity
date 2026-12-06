<?php


namespace Despi\Aiconnector\Core\Tasker\Entity;

use Bitrix\Main\Result;
use Bitrix\Main\Error;

use Despi\Aiconnector\Core\Tasker\Support\Dictionary;
use Despi\Aiconnector\Core\Tasker\Storage\TaskEnqueuer;
use Despi\Aiconnector\Core\Tasker\Storage\TaskerTable;


class TaskerItem extends Dictionary
{
    public const STATUS_PENDING = 'PENDING';
    public const STATUS_PROCESSING = 'PROCESSING';
    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_FAILED = 'FAILED';

    
    public const STATUS_CANCELLED = 'CANCELLED';

    
    public function __construct(?array $values = null)
    {
        parent::__construct($values);
    }

    






    public static function create(
        string $lineId,
        array $data,
        int $maxAttempts,
        int $timeoutSeconds,
        string $tag = '',
        int $delaySeconds = 0,
        int $ttlSeconds = 0
    ): Result {
        $result = new Result();

        if (empty($lineId)) {
            $result->addError(new Error('LINE_ID cannot be empty'));
            return $result;
        }

        try {
            $task = (new TaskEnqueuer($lineId))
                ->addTask($data, $maxAttempts, $timeoutSeconds, $tag, $delaySeconds, $ttlSeconds);

            $result->setData(['task' => $task]);

        } catch (\Throwable $e) {
            $result->addError(Error::createFromThrowable($e));
        }

        return $result;
    }

    public static function createFromDatabase(int $taskId): Result
    {
        $result = new Result();

        if ($taskId <= 0) {
            $result->addError(new Error('Invalid task ID'));
            return $result;
        }

        try {
            $dbResult = TaskerTable::getByPrimary($taskId);
            $taskData = $dbResult->fetch();

            if (!$taskData) {
                $result->addError(new Error("Task with ID {$taskId} not found"));
                return $result;
            }

            $task = new self($taskData);
            $result->setData(['task' => $task]);

        } catch (\Throwable $e) {
            $result->addError(Error::createFromThrowable($e));
        }

        return $result;
    }

    public function isFinalized(): bool
    {
        $status = $this->get('STATUS');
        return $status === self::STATUS_COMPLETED
            || $status === self::STATUS_FAILED
            || $status === self::STATUS_CANCELLED;
    }


    public function isLocked(): bool
    {
        return self::isLockedValue($this->get('IS_LOCKED'));
    }

    



    public static function isLockedValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_string($value)) {
            return $value === 'Y' || $value === '1';
        }
        return (bool) $value;
    }


    public function getId(): ?int
    {
        $id = $this->get('ID');
        if ($id === null) {
            return null;
        }
        if (is_int($id)) {
            return $id;
        }
        return is_string($id) || is_float($id) ? (int)$id : 0;
    }

    
    public function getTag(): string
    {
        $tag = $this->get('TAG');
        return is_string($tag) ? $tag : '';
    }

    





    public function getData(): array
    {
        $data = $this->get('DATA');
        if (!is_array($data)) {
            return [];
        }

        $out = [];
        foreach ($data as $key => $value) {
            $out[(string)$key] = $value;
        }
        return $out;
    }
}

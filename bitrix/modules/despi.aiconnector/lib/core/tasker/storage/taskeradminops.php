<?php


namespace Despi\Aiconnector\Core\Tasker\Storage;

use Bitrix\Main\ArgumentException;
use Bitrix\Main\InvalidOperationException;
use Bitrix\Main\ObjectException;
use Bitrix\Main\ObjectNotFoundException;
use Bitrix\Main\Type\DateTime;

use Despi\Aiconnector\Core\Tasker\Entity\TaskerItem;
use Despi\Aiconnector\Core\Tasker\Storage\Transition\TaskTransition;
use Despi\Aiconnector\Core\Tasker\Storage\Transition\TransitionApplier;
use Despi\Aiconnector\Core\Tasker\Support\Cast;

final class TaskerAdminOps
{
    
    private const UPDATABLE_FIELDS = ['DATA', 'TAG'];

    
    private const FINALIZED_STATUSES = [
        TaskerItem::STATUS_COMPLETED,
        TaskerItem::STATUS_FAILED,
        TaskerItem::STATUS_CANCELLED,
    ];

    private readonly TaskerReader $reader;

    public function __construct(private readonly string $lineId)
    {
        $this->reader = new TaskerReader($lineId);
    }

    public function getLineId(): string
    {
        return $this->lineId;
    }

    





    public function cancel(int $taskId, string $reason = ''): bool
    {
        $row = $this->loadOwnRow($taskId, ['ID', 'STATUS', 'IS_LOCKED', 'ATTEMPT', 'ATTEMPTS_LOG']);
        if ($row === null) {
            return false;
        }

        if (TaskerItem::isLockedValue($row['IS_LOCKED'] ?? null)) {
            return false;
        }

        if (($row['STATUS'] ?? '') !== TaskerItem::STATUS_PENDING) {
            return false;
        }

        
        
        return TransitionApplier::apply(
            $taskId,
            $row['ATTEMPTS_LOG'] ?? null,
            TaskTransition::cancelled($reason, 'cancel', Cast::toInt($row['ATTEMPT'] ?? null))
        );
    }

    





    public function requeue(int $taskId): bool
    {
        $row = $this->loadOwnRow($taskId, ['ID', 'STATUS', 'ATTEMPTS_LOG']);
        if ($row === null) {
            return false;
        }

        $status = $row['STATUS'] ?? '';
        if ($status !== TaskerItem::STATUS_FAILED && $status !== TaskerItem::STATUS_CANCELLED) {
            return false;
        }

        return TransitionApplier::apply($taskId, $row['ATTEMPTS_LOG'] ?? null, TaskTransition::requeued());
    }

    






    public function updateTask(int $taskId, array $fields): bool
    {
        $forbidden = array_values(array_diff(array_keys($fields), self::UPDATABLE_FIELDS));
        if ($forbidden !== []) {
            throw new InvalidOperationException(
                'updateTask cannot set lifecycle fields [' . implode(', ', $forbidden) . ']; '
                . 'allowed: [' . implode(', ', self::UPDATABLE_FIELDS) . ']. '
                . 'Use lifecycle methods (complete/fail/defer/cancel/requeue) for status transitions.'
            );
        }

        $taskData = TaskerTable::getByPrimary($taskId)->fetch();
        if (!$taskData) {
            throw new ObjectNotFoundException("Task with ID {$taskId} not found");
        }

        if (($taskData['LINE_ID'] ?? '') !== $this->lineId) {
            throw new InvalidOperationException('Task does not belong to this line');
        }

        $result = TaskerTable::update($taskId, $fields);

        if (!$result->isSuccess()) {
            throw new ObjectException('Failed to update task: ' . implode(', ', $result->getErrorMessages()));
        }

        return true;
    }

    



    public function deleteTask(int $taskId): bool
    {
        $row = $this->loadOwnRow($taskId, ['ID', 'IS_LOCKED']);
        if ($row === null) {
            return false;
        }

        if (TaskerItem::isLockedValue($row['IS_LOCKED'] ?? null)) {
            return false;
        }

        return TaskerTable::delete($taskId)->isSuccess();
    }

    






    public function deleteByIds(array $taskIds): int
    {
        $ids = Cast::positiveInts($taskIds);

        if ($ids === []) {
            return 0;
        }

        $deleted = 0;
        foreach ($this->reader->getIds(['@ID' => $ids, 'IS_LOCKED' => false]) as $id) {
            if (TaskerTable::delete($id)->isSuccess()) {
                $deleted++;
            }
        }

        return $deleted;
    }

    










    public function clearLine(bool $keepProcessing = true, int $batch = 500): int
    {
        if ($batch < 1) {
            throw new ArgumentException('batch must be greater than 0', 'batch');
        }

        $maxIds = $this->reader->getIds([], 1, ['ID' => 'DESC']);
        if ($maxIds === []) {
            return 0;
        }

        $filter = ['<=ID' => $maxIds[0], 'IS_LOCKED' => false];
        if ($keepProcessing) {
            $filter['!=STATUS'] = TaskerItem::STATUS_PROCESSING;
        }

        $deleted = 0;
        while (true) {
            $ids = $this->reader->getIds($filter, $batch);
            if ($ids === []) {
                break;
            }

            $removed = $this->deleteByIds($ids);
            $deleted += $removed;

            if ($removed === 0 || count($ids) < $batch) {
                break;
            }
        }

        return $deleted;
    }

    






    public function deleteFinalizedOlderThan(string $status, int $olderThanSeconds, int $limit): int
    {
        if (!in_array($status, self::FINALIZED_STATUSES, true)) {
            throw new InvalidOperationException(
                'deleteFinalizedOlderThan accepts finalized statuses only ['
                . implode(', ', self::FINALIZED_STATUSES) . '], got [' . $status . ']'
            );
        }

        if ($olderThanSeconds < 0) {
            throw new ArgumentException('olderThanSeconds must be greater than or equal to 0', 'olderThanSeconds');
        }

        if ($limit < 1) {
            throw new ArgumentException('limit must be greater than 0', 'limit');
        }

        $ids = $this->reader->getIds(
            [
                '=STATUS' => $status,
                
                
                '<=UPDATED_AT' => DateTime::createFromTimestamp(time() - $olderThanSeconds),
            ],
            $limit
        );

        return $this->deleteByIds($ids);
    }

    







    private function loadOwnRow(int $taskId, array $select): ?array
    {
        if ($taskId <= 0) {
            return null;
        }

        if (!in_array('LINE_ID', $select, true)) {
            $select[] = 'LINE_ID';
        }

        $row = TaskerTable::getList([
            'select' => $select,
            'filter' => ['=ID' => $taskId],
        ])->fetch();

        if (!is_array($row)) {
            return null;
        }

        if (($row['LINE_ID'] ?? '') !== $this->lineId) {
            return null;
        }

        return $row;
    }
}

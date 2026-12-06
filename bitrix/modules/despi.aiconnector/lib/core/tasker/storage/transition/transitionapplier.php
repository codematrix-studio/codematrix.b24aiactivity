<?php


namespace Despi\Aiconnector\Core\Tasker\Storage\Transition;

use Bitrix\Main\Type\DateTime;

use Despi\Aiconnector\Core\Tasker\Storage\TaskerTable;
use Despi\Aiconnector\Core\Tasker\Support\AttemptsLog;

final class TransitionApplier
{
    private function __construct() {}

    





    public static function apply(int $taskId, mixed $rawLog, TaskTransition $transition): bool
    {
        $log = AttemptsLog::append(
            AttemptsLog::decode($rawLog),
            $transition->journalEvent,
            $transition->journalAttempt,
            $transition->journalMs,
            $transition->journalError
        );

        $fields = $transition->fields(new DateTime());
        $fields['ATTEMPTS_LOG'] = AttemptsLog::encode($log);

        return TaskerTable::update($taskId, $fields)->isSuccess();
    }
}

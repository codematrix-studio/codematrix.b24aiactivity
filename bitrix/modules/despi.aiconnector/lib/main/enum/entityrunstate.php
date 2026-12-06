<?php


namespace Despi\Aiconnector\Main\Enum;

enum EntityRunState: string
{
    case AwaitingGeneration = 'awaiting_generation';
    case InProgress = 'in_progress';
    case Finished = 'finished';

    






    public static function fromActiveStatuses(array $statuses): ?self
    {
        $hasActive = false;
        foreach ($statuses as $status) {
            if ($status === StepRunStatus::Sent) {
                return self::AwaitingGeneration;
            }
            if (!$status->isTerminal()) {
                $hasActive = true;
            }
        }

        return $hasActive ? self::InProgress : null;
    }
}

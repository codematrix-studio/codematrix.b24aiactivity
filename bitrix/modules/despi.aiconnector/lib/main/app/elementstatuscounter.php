<?php



namespace Despi\Aiconnector\Main\App;

use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Core\Tasker\Entity\TaskerItem;
use Despi\Aiconnector\Main\Enum\EntityRunState;
use Despi\Aiconnector\Main\Iblock\DataSourceService;
use Despi\Aiconnector\Main\Storage\EntityOverviewStorage;
use Despi\Aiconnector\Main\Storage\EntityRunStateReader;



























class ElementStatusCounter
{
    public const FILTER_ALL = '';
    public const FILTER_PENDING_REVIEW = 'pending_review';
    public const FILTER_NO_STATUS = 'no_status';
    public const FILTER_AWAITING_GENERATION = 'awaiting_generation';
    public const FILTER_IN_PROGRESS = 'in_progress';

    
    private const QUEUE_TO_TASK_STATUS = [
        'pending' => TaskerItem::STATUS_PENDING,
        'processing' => TaskerItem::STATUS_PROCESSING,
        'completed' => TaskerItem::STATUS_COMPLETED,
        'failed' => TaskerItem::STATUS_FAILED,
        'cancelled' => TaskerItem::STATUS_CANCELLED,
    ];

    








    public static function resolveAllowedTaskStatuses(string $queueStatus): ?array
    {
        if (isset(self::QUEUE_TO_TASK_STATUS[$queueStatus])) {
            return [self::QUEUE_TO_TASK_STATUS[$queueStatus]];
        }
        if (
            $queueStatus === self::FILTER_ALL
            || $queueStatus === self::FILTER_PENDING_REVIEW
            || $queueStatus === self::FILTER_NO_STATUS
            || $queueStatus === self::FILTER_AWAITING_GENERATION
            || $queueStatus === self::FILTER_IN_PROGRESS
        ) {
            return null;
        }
        throw new \InvalidArgumentException("Unknown queueStatus: {$queueStatus}");
    }

    


    public static function mapTaskStatusToQueueStatus(string $taskStatus): string
    {
        $queueStatus = array_search($taskStatus, self::QUEUE_TO_TASK_STATUS, true);
        return is_string($queueStatus) ? $queueStatus : '';
    }

    



    public static function resolveQueueStatus(string $lastTaskStatus, ?EntityRunState $runState): string
    {
        $runState = self::activeState($runState);

        return $runState !== null ? $runState->value : self::mapTaskStatusToQueueStatus($lastTaskStatus);
    }

    











    public function filterIds(array $allIds, array $aggregates, string $queueStatus, array $runStates = []): array
    {
        $allowed = self::resolveAllowedTaskStatuses($queueStatus);
        if ($queueStatus === self::FILTER_ALL) {
            return $allIds;
        }

        $out = [];
        foreach ($allIds as $id) {
            if ($this->matches($aggregates[$id] ?? null, $runStates[$id] ?? null, $queueStatus, $allowed ?? [])) {
                $out[] = $id;
            }
        }
        return $out;
    }

    








    public function count(array $allIds, array $aggregates, array $runStates = []): array
    {
        $counts = self::emptyCounts();
        $counts['total'] = count($allIds);

        foreach ($allIds as $id) {
            $aggregate = $aggregates[$id] ?? null;
            $runState = $runStates[$id] ?? null;
            if ($this->matches($aggregate, $runState, self::FILTER_NO_STATUS, [])) {
                $counts['byStatus']['no_status']++;
            }
            if ($this->matches($aggregate, $runState, self::FILTER_PENDING_REVIEW, [])) {
                $counts['pendingReview']++;
            }
            $queueStatus = self::resolveQueueStatus($aggregate['lastTaskStatus'] ?? '', $runState);
            switch ($queueStatus) {
                case 'pending':
                    $counts['byStatus']['pending']++;
                    break;
                case 'processing':
                    $counts['byStatus']['processing']++;
                    break;
                case 'completed':
                    $counts['byStatus']['completed']++;
                    break;
                case 'failed':
                    $counts['byStatus']['failed']++;
                    break;
                case 'cancelled':
                    $counts['byStatus']['cancelled']++;
                    break;
                case self::FILTER_AWAITING_GENERATION:
                    $counts['byStatus']['awaiting_generation']++;
                    break;
                case self::FILTER_IN_PROGRESS:
                    $counts['byStatus']['in_progress']++;
                    break;
            }
        }

        return $counts;
    }

    





    public function countForActiveProfile(
        ?DataSourceService $dataSource = null,
        ?EntityRunStateReader $runStateReader = null,
    ): array {
        $dataSource ??= new DataSourceService();
        $allIds = $dataSource->getMatchingIds();
        if ($allIds === []) {
            return self::emptyCounts();
        }

        $profileId = ProfileManager::getInstance()->getProfileId();
        $entityType = $dataSource->resolveEntityType();
        $aggregates = (new EntityOverviewStorage())->aggregateForEntities($profileId, $entityType, $allIds);
        $runStates = ($runStateReader ?? new EntityRunStateReader())->statesByEntities(
            $profileId,
            $entityType,
            $dataSource->resolveEntitySourceId(),
            $allIds,
        );

        return $this->count($allIds, $aggregates, $runStates);
    }

    


    public static function emptyCounts(): array
    {
        return [
            'total' => 0,
            'byStatus' => [
                'pending' => 0,
                'processing' => 0,
                'completed' => 0,
                'failed' => 0,
                'cancelled' => 0,
                'awaiting_generation' => 0,
                'in_progress' => 0,
                'no_status' => 0,
            ],
            'pendingReview' => 0,
        ];
    }

    



    private function matches(
        ?array $aggregate,
        ?EntityRunState $runState,
        string $queueStatus,
        array $allowedTaskStatuses,
    ): bool {
        $runState = self::activeState($runState);

        return match ($queueStatus) {
            self::FILTER_NO_STATUS => ($aggregate['taskCount'] ?? 0) === 0 && $runState === null,
            self::FILTER_PENDING_REVIEW => ($aggregate['pendingReviewCount'] ?? 0) > 0,
            self::FILTER_AWAITING_GENERATION, self::FILTER_IN_PROGRESS => $runState !== null
                && $runState->value === $queueStatus,
            default => $runState === null
                && in_array($aggregate['lastTaskStatus'] ?? '', $allowedTaskStatuses, true),
        };
    }

    



    private static function activeState(?EntityRunState $runState): ?EntityRunState
    {
        return $runState === EntityRunState::Finished ? null : $runState;
    }
}

<?php



namespace Despi\Aiconnector\Main\Services;

use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Core\Tasker\Entity\TaskerItem;
use Despi\Aiconnector\Main\Storage\EntityOverviewStorage;

























class ElementStatusCounter
{
    public const FILTER_ALL = '';
    public const FILTER_PENDING_REVIEW = 'pending_review';
    public const FILTER_NO_STATUS = 'no_status';

    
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

    







    public function filterIds(array $allIds, array $aggregates, string $queueStatus): array
    {
        $allowed = self::resolveAllowedTaskStatuses($queueStatus);
        if ($queueStatus === self::FILTER_ALL) {
            return $allIds;
        }

        $out = [];
        foreach ($allIds as $id) {
            if ($this->matches($aggregates[$id] ?? null, $queueStatus, $allowed ?? [])) {
                $out[] = $id;
            }
        }
        return $out;
    }

    







    public function count(array $allIds, array $aggregates): array
    {
        $counts = self::emptyCounts();
        $counts['total'] = count($allIds);

        foreach ($allIds as $id) {
            $aggregate = $aggregates[$id] ?? null;
            if ($this->matches($aggregate, self::FILTER_NO_STATUS, [])) {
                $counts['byStatus']['no_status']++;
            }
            if ($this->matches($aggregate, self::FILTER_PENDING_REVIEW, [])) {
                $counts['pendingReview']++;
            }
            $queueStatus = self::mapTaskStatusToQueueStatus($aggregate['lastTaskStatus'] ?? '');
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
            }
        }

        return $counts;
    }

    





    public function countForActiveProfile(?DataSourceService $dataSource = null): array
    {
        $dataSource ??= new DataSourceService();
        $allIds = $dataSource->getMatchingIds();
        if ($allIds === []) {
            return self::emptyCounts();
        }

        $aggregates = (new EntityOverviewStorage())->aggregateForEntities(
            ProfileManager::getInstance()->getProfileId(),
            $dataSource->resolveEntityType(),
            $allIds,
        );

        return $this->count($allIds, $aggregates);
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
                'no_status' => 0,
            ],
            'pendingReview' => 0,
        ];
    }

    



    private function matches(?array $aggregate, string $queueStatus, array $allowedTaskStatuses): bool
    {
        return match ($queueStatus) {
            self::FILTER_NO_STATUS => ($aggregate['taskCount'] ?? 0) === 0,
            self::FILTER_PENDING_REVIEW => ($aggregate['pendingReviewCount'] ?? 0) > 0,
            default => in_array($aggregate['lastTaskStatus'] ?? '', $allowedTaskStatuses, true),
        };
    }
}

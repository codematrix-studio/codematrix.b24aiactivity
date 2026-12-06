<?php



namespace Despi\Aiconnector\AdminApp\Actions;

use Despi\Aiconnector\Core\Journal\JournalManager;
use Despi\Aiconnector\Core\Journal\Core\JournalAction;
use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Core\Tasker\Entity\TaskerItem;
use Despi\Aiconnector\Core\Tasker\Storage\TaskerAdminOps;
use Despi\Aiconnector\Core\Tasker\Storage\TaskerReader;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Queue\GenerationTasker;
use Despi\Aiconnector\Main\Iblock\DataSourceService;
use Despi\Aiconnector\Main\Queue\Deferred\ReceivedRowDiscarder;
use Despi\Aiconnector\Main\Storage\GenerationQueueReader;

class EnqueueActions
{
    public const JOURNAL_ENTITY_TYPE = 'queue';
    public const JOURNAL_ENTITY_TYPE_LANG_ID = 'JOURNAL_ENTITY_TYPE_QUEUE_LABEL';
    public const JOURNAL_ACTION_ENQUEUE_FILTERED = 'enqueue_filtered';
    public const JOURNAL_ACTION_REQUEUE_ELEMENT = 'requeue_element';
    public const JOURNAL_ACTION_REQUEUE_BATCH = 'requeue_batch';
    public const JOURNAL_ACTION_DEQUEUE_ALL = 'dequeue_all';
    public const JOURNAL_ACTION_DEQUEUE_ELEMENT = 'dequeue_element';
    public const JOURNAL_ACTION_DEQUEUE_BATCH = 'dequeue_batch';

    public const ACTION_MAP = [
        'enqueueFilteredElements' => [
            'params' => [
                'profileId' => 'int',
            ],
        ],
        'requeueElement' => [
            'params' => [
                'profileId' => 'int',
                'entityId' => 'int',
            ],
        ],
        'requeueElementsBatch' => [
            'params' => [
                'profileId' => 'int',
                'entityIds' => 'array',
            ],
        ],
        'dequeueAllElements' => [
            'params' => [
                'profileId' => 'int',
            ],
        ],
        'dequeueElement' => [
            'params' => [
                'profileId' => 'int',
                'entityId' => 'int',
            ],
        ],
        'dequeueElementsBatch' => [
            'params' => [
                'profileId' => 'int',
                'entityIds' => 'array',
            ],
        ],
    ];

    

















    public function enqueueFilteredElements(): array
    {
        try {
            $profileId = ProfileManager::getInstance()->getProfileId();
            $dataSource = new DataSourceService();
            $entityType = $dataSource->resolveEntityType();
            $iblockId = $dataSource->resolveEntitySourceId();

            $ids = $dataSource->getMatchingIds();

            $tasker = GenerationTasker::getInstance($profileId);
            $adminOps = new TaskerAdminOps($tasker->getLineId());
            
            $latestByEntity = GenerationQueueReader::forProfile($profileId)->latestByEntities($ids);

            $added = 0;
            $reset = 0;
            $skipped = 0;
            
            $errors = [];
            
            $seen = [];

            foreach ($ids as $entityId) {
                
                if (isset($seen[$entityId])) {
                    $skipped++;
                    continue;
                }
                $seen[$entityId] = true;

                $existing = self::toExistingTask($latestByEntity[$entityId] ?? null);

                if ($existing === null) {
                    $addResult = $tasker->addTask($entityType, $iblockId, $entityId);
                    if ($addResult->isSuccess()) {
                        $added++;
                    } else {
                        $errors[] = $this->formatEntityError(
                            $entityId,
                            $addResult->getErrorMessages()[0] ?? '',
                        );
                    }
                    continue;
                }

                if (
                    $existing['status'] === TaskerItem::STATUS_PENDING
                    || $existing['status'] === TaskerItem::STATUS_PROCESSING
                ) {
                    $skipped++;
                    continue;
                }

                $resetError = $this->resetExistingTask($tasker, $adminOps, $existing, $entityType, $iblockId, $entityId);
                if ($resetError === null) {
                    $reset++;
                } else {
                    $errors[] = $this->formatEntityError($entityId, $resetError);
                }
            }

            JournalManager::getInstance()->log(
                profileId: $profileId,
                entityType: self::resolveEntityTypeLabel(),
                entityId: null,
                action: JournalAction::OTHER,
                payload: [
                    'action' => self::JOURNAL_ACTION_ENQUEUE_FILTERED,
                    'iblock_id' => $iblockId,
                    'total' => count($ids),
                    'added' => $added,
                    'reset' => $reset,
                    'skipped' => $skipped,
                    'errors_count' => count($errors),
                ],
            );

            return [
                'success' => true,
                'total' => count($ids),
                'added' => $added,
                'reset' => $reset,
                'skipped' => $skipped,
                'errors' => $errors,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'total' => 0,
                'added' => 0,
                'reset' => 0,
                'skipped' => 0,
                'errors' => [],
                'error' => LangMsg::get('ENQUEUE_ACTIONS_FATAL_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }
    }

    






    private function findExistingTask(GenerationQueueReader $queue, int $entityId): ?array
    {
        return self::toExistingTask($queue->latestForEntity($entityId));
    }

    



    private static function toExistingTask(?array $latest): ?array
    {
        if ($latest === null || $latest['id'] <= 0 || $latest['status'] === '') {
            return null;
        }

        return [
            'id' => $latest['id'],
            'status' => $latest['status'],
            'isLocked' => $latest['isLocked'],
        ];
    }

    






    private function resetExistingTask(
        GenerationTasker $tasker,
        TaskerAdminOps $adminOps,
        array $existing,
        EntityType $entityType,
        int $iblockId,
        int $entityId,
    ): ?string {
        if ($existing['status'] === TaskerItem::STATUS_COMPLETED) {
            $addResult = $tasker->addTask($entityType, $iblockId, $entityId);
            return $addResult->isSuccess() ? null : ($addResult->getErrorMessages()[0] ?? '');
        }

        if ($adminOps->requeue($existing['id'])) {
            return null;
        }

        return LangMsg::get('ENQUEUE_ACTIONS_REQUEUE_FAILED');
    }

    private function formatEntityError(int $entityId, string $message): string
    {
        return LangMsg::get('ENQUEUE_ACTIONS_ENTITY_ERROR', [
            '#ENTITY_ID#' => (string)$entityId,
            '#MESSAGE#' => $message,
        ]);
    }

    
















    public function requeueElement(int $entityId): array
    {
        try {
            if ($entityId <= 0) {
                return [
                    'success' => false,
                    'status' => 'error',
                    'entityId' => $entityId,
                    'error' => LangMsg::get('ENQUEUE_ACTIONS_INVALID_ENTITY'),
                ];
            }

            $profileId = ProfileManager::getInstance()->getProfileId();
            $dataSource = new DataSourceService();
            $entityType = $dataSource->resolveEntityType();
            $iblockId = $dataSource->resolveEntitySourceId();

            if (!$dataSource->matches($entityId)) {
                return [
                    'success' => false,
                    'status' => 'error',
                    'entityId' => $entityId,
                    'error' => LangMsg::get('ENQUEUE_ACTIONS_NOT_IN_FILTER'),
                ];
            }

            $tasker = GenerationTasker::getInstance($profileId);
            $queue = GenerationQueueReader::forProfile($profileId);
            $adminOps = new TaskerAdminOps($tasker->getLineId());

            $outcome = $this->requeueOne($tasker, $queue, $adminOps, $entityType, $iblockId, $entityId);

            JournalManager::getInstance()->log(
                profileId: $profileId,
                entityType: self::resolveEntityTypeLabel(),
                entityId: $entityId,
                action: JournalAction::OTHER,
                payload: [
                    'action' => self::JOURNAL_ACTION_REQUEUE_ELEMENT,
                    'iblock_id' => $iblockId,
                    'status' => $outcome['status'],
                    'error' => $outcome['error'] ?? '',
                ],
            );

            $response = [
                'success' => $outcome['status'] !== 'error',
                'status' => $outcome['status'],
                'entityId' => $entityId,
            ];
            if (isset($outcome['error'])) {
                $response['error'] = $outcome['error'];
            }
            return $response;
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'status' => 'error',
                'entityId' => $entityId,
                'error' => LangMsg::get('ENQUEUE_ACTIONS_FATAL_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }
    }

    














    public function requeueElementsBatch(array $entityIds): array
    {
        try {
            $profileId = ProfileManager::getInstance()->getProfileId();
            $dataSource = new DataSourceService();
            $entityType = $dataSource->resolveEntityType();
            $iblockId = $dataSource->resolveEntitySourceId();

            $ids = $this->normalizeEntityIds($entityIds);
            if ($ids === []) {
                return [
                    'success' => true,
                    'total' => 0,
                    'added' => 0,
                    'reset' => 0,
                    'skipped' => 0,
                    'errors' => [],
                ];
            }

            $allowed = $this->indexInts($dataSource->getMatchingIds());

            $tasker = GenerationTasker::getInstance($profileId);
            $queue = GenerationQueueReader::forProfile($profileId);
            $adminOps = new TaskerAdminOps($tasker->getLineId());

            $added = 0;
            $reset = 0;
            $skipped = 0;
            
            $errors = [];

            foreach ($ids as $entityId) {
                if (!isset($allowed[$entityId])) {
                    $errors[] = $this->formatEntityError(
                        $entityId,
                        LangMsg::get('ENQUEUE_ACTIONS_NOT_IN_FILTER'),
                    );
                    continue;
                }

                $outcome = $this->requeueOne($tasker, $queue, $adminOps, $entityType, $iblockId, $entityId);

                switch ($outcome['status']) {
                    case 'added':
                        $added++;
                        break;
                    case 'reset':
                        $reset++;
                        break;
                    case 'skipped':
                        $skipped++;
                        break;
                    case 'error':
                    default:
                        $errors[] = $this->formatEntityError($entityId, $outcome['error'] ?? '');
                        break;
                }
            }

            JournalManager::getInstance()->log(
                profileId: $profileId,
                entityType: self::resolveEntityTypeLabel(),
                entityId: null,
                action: JournalAction::OTHER,
                payload: [
                    'action' => self::JOURNAL_ACTION_REQUEUE_BATCH,
                    'iblock_id' => $iblockId,
                    'total' => count($ids),
                    'added' => $added,
                    'reset' => $reset,
                    'skipped' => $skipped,
                    'errors_count' => count($errors),
                ],
            );

            return [
                'success' => true,
                'total' => count($ids),
                'added' => $added,
                'reset' => $reset,
                'skipped' => $skipped,
                'errors' => $errors,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'total' => 0,
                'added' => 0,
                'reset' => 0,
                'skipped' => 0,
                'errors' => [],
                'error' => LangMsg::get('ENQUEUE_ACTIONS_FATAL_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }
    }

    





    private function requeueOne(
        GenerationTasker $tasker,
        GenerationQueueReader $queue,
        TaskerAdminOps $adminOps,
        EntityType $entityType,
        int $iblockId,
        int $entityId,
    ): array {
        $existing = $this->findExistingTask($queue, $entityId);

        if ($existing === null) {
            $addResult = $tasker->addTask($entityType, $iblockId, $entityId);
            if ($addResult->isSuccess()) {
                return ['status' => 'added'];
            }
            return [
                'status' => 'error',
                'error' => $addResult->getErrorMessages()[0] ?? '',
            ];
        }

        if (
            $existing['status'] === TaskerItem::STATUS_PENDING
            || $existing['status'] === TaskerItem::STATUS_PROCESSING
        ) {
            return ['status' => 'skipped'];
        }

        $resetError = $this->resetExistingTask($tasker, $adminOps, $existing, $entityType, $iblockId, $entityId);
        if ($resetError === null) {
            return ['status' => 'reset'];
        }

        return [
            'status' => 'error',
            'error' => $resetError,
        ];
    }

    



    private function normalizeEntityIds(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            if (is_numeric($id) && (int)$id > 0) {
                $out[] = (int)$id;
            }
        }
        return array_values(array_unique($out));
    }

    



    private function indexInts(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = true;
        }
        return $out;
    }

    
















    public function dequeueAllElements(): array
    {
        try {
            $profileId = ProfileManager::getInstance()->getProfileId();
            $iblockId = (new DataSourceService())->resolveEntitySourceId();

            $tasker = GenerationTasker::getInstance($profileId);
            $reader = new TaskerReader($tasker->getLineId());
            $adminOps = new TaskerAdminOps($tasker->getLineId());

            $rows = $reader->getList(order: ['ID' => 'ASC']);

            $deleted = 0;
            $skipped = 0;
            
            $errors = [];

            foreach ($rows as $row) {
                $idRaw = $row['ID'] ?? null;
                if (!is_numeric($idRaw)) {
                    continue;
                }
                $taskId = (int)$idRaw;
                if ($taskId <= 0) {
                    continue;
                }

                $status = $row['STATUS'] ?? null;
                $isLocked = TaskerItem::isLockedValue($row['IS_LOCKED'] ?? null)
                    || ($status === TaskerItem::STATUS_PROCESSING);
                $entityIdForError = GenerationTasker::entityIdFromTag(
                    is_string($row['TAG'] ?? null) ? (string)$row['TAG'] : '',
                ) ?? 0;

                if ($isLocked || $status === TaskerItem::STATUS_COMPLETED) {
                    $skipped++;
                    continue;
                }

                try {
                    
                    if ($adminOps->deleteTask($taskId)) {
                        $deleted++;
                        $this->cancelStepRuns($taskId);
                    } else {
                        $skipped++;
                    }
                } catch (\Throwable $e) {
                    $errors[] = $entityIdForError > 0
                        ? $this->formatEntityError($entityIdForError, $e->getMessage())
                        : $e->getMessage();
                }
            }

            JournalManager::getInstance()->log(
                profileId: $profileId,
                entityType: self::resolveEntityTypeLabel(),
                entityId: null,
                action: JournalAction::OTHER,
                payload: [
                    'action' => self::JOURNAL_ACTION_DEQUEUE_ALL,
                    'iblock_id' => $iblockId,
                    'total' => count($rows),
                    'deleted' => $deleted,
                    'skipped' => $skipped,
                    'errors_count' => count($errors),
                ],
            );

            return [
                'success' => true,
                'total' => count($rows),
                'deleted' => $deleted,
                'skipped' => $skipped,
                'errors' => $errors,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'total' => 0,
                'deleted' => 0,
                'skipped' => 0,
                'errors' => [],
                'error' => LangMsg::get('ENQUEUE_ACTIONS_DEQUEUE_FATAL_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }
    }

    


















    public function dequeueElement(int $entityId): array
    {
        try {
            if ($entityId <= 0) {
                return [
                    'success' => false,
                    'status' => 'error',
                    'entityId' => $entityId,
                    'error' => LangMsg::get('ENQUEUE_ACTIONS_INVALID_ENTITY'),
                ];
            }

            $profileId = ProfileManager::getInstance()->getProfileId();
            $dataSource = new DataSourceService();
            $entityType = $dataSource->resolveEntityType();
            $iblockId = $dataSource->resolveEntitySourceId();

            $tasker = GenerationTasker::getInstance($profileId);
            $queue = GenerationQueueReader::forProfile($profileId);
            $adminOps = new TaskerAdminOps($tasker->getLineId());

            $outcome = $this->dequeueOne($queue, $adminOps, $entityId);

            JournalManager::getInstance()->log(
                profileId: $profileId,
                entityType: self::resolveEntityTypeLabel(),
                entityId: $entityId,
                action: JournalAction::OTHER,
                payload: [
                    'action' => self::JOURNAL_ACTION_DEQUEUE_ELEMENT,
                    'iblock_id' => $iblockId,
                    'status' => $outcome['status'],
                    'error' => $outcome['error'] ?? '',
                ],
            );

            $response = [
                'success' => $outcome['status'] !== 'error',
                'status' => $outcome['status'],
                'entityId' => $entityId,
            ];
            if (isset($outcome['error'])) {
                $response['error'] = $outcome['error'];
            }
            return $response;
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'status' => 'error',
                'entityId' => $entityId,
                'error' => LangMsg::get('ENQUEUE_ACTIONS_DEQUEUE_FATAL_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }
    }

    














    public function dequeueElementsBatch(array $entityIds): array
    {
        try {
            $profileId = ProfileManager::getInstance()->getProfileId();
            $dataSource = new DataSourceService();
            $entityType = $dataSource->resolveEntityType();
            $iblockId = $dataSource->resolveEntitySourceId();

            $ids = $this->normalizeEntityIds($entityIds);
            if ($ids === []) {
                return [
                    'success' => true,
                    'total' => 0,
                    'deleted' => 0,
                    'skipped' => 0,
                    'notFound' => 0,
                    'errors' => [],
                ];
            }

            $tasker = GenerationTasker::getInstance($profileId);
            $queue = GenerationQueueReader::forProfile($profileId);
            $adminOps = new TaskerAdminOps($tasker->getLineId());

            $deleted = 0;
            $skipped = 0;
            $notFound = 0;
            
            $errors = [];

            foreach ($ids as $entityId) {
                $outcome = $this->dequeueOne($queue, $adminOps, $entityId);

                switch ($outcome['status']) {
                    case 'deleted':
                        $deleted++;
                        break;
                    case 'skipped':
                        $skipped++;
                        break;
                    case 'not_found':
                        $notFound++;
                        break;
                    case 'error':
                    default:
                        $errors[] = $this->formatEntityError($entityId, $outcome['error'] ?? '');
                        break;
                }
            }

            JournalManager::getInstance()->log(
                profileId: $profileId,
                entityType: self::resolveEntityTypeLabel(),
                entityId: null,
                action: JournalAction::OTHER,
                payload: [
                    'action' => self::JOURNAL_ACTION_DEQUEUE_BATCH,
                    'iblock_id' => $iblockId,
                    'total' => count($ids),
                    'deleted' => $deleted,
                    'skipped' => $skipped,
                    'not_found' => $notFound,
                    'errors_count' => count($errors),
                ],
            );

            return [
                'success' => true,
                'total' => count($ids),
                'deleted' => $deleted,
                'skipped' => $skipped,
                'notFound' => $notFound,
                'errors' => $errors,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'total' => 0,
                'deleted' => 0,
                'skipped' => 0,
                'notFound' => 0,
                'errors' => [],
                'error' => LangMsg::get('ENQUEUE_ACTIONS_DEQUEUE_FATAL_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }
    }

    





    private function dequeueOne(
        GenerationQueueReader $queue,
        TaskerAdminOps $adminOps,
        int $entityId,
    ): array {
        $existing = $this->findExistingTask($queue, $entityId);

        if ($existing === null) {
            return [
                'status' => 'not_found',
                'error' => LangMsg::get('ENQUEUE_ACTIONS_TASK_NOT_FOUND'),
            ];
        }

        if ($existing['isLocked'] || $existing['status'] === TaskerItem::STATUS_PROCESSING) {
            return [
                'status' => 'skipped',
                'error' => LangMsg::get('ENQUEUE_ACTIONS_TASK_LOCKED'),
            ];
        }

        if ($existing['status'] === TaskerItem::STATUS_COMPLETED) {
            return [
                'status' => 'skipped',
                'error' => LangMsg::get('ENQUEUE_ACTIONS_TASK_COMPLETED'),
            ];
        }

        try {
            if ($adminOps->deleteTask($existing['id'])) {
                $this->cancelStepRuns($existing['id']);
                return ['status' => 'deleted'];
            }
            return [
                'status' => 'skipped',
                'error' => LangMsg::get('ENQUEUE_ACTIONS_DELETE_SKIPPED'),
            ];
        } catch (\Throwable $e) {
            return [
                'status' => 'error',
                'error' => $e->getMessage(),
            ];
        }
    }

    





    private function cancelStepRuns(int $taskId): void
    {
        try {
            (new ReceivedRowDiscarder())->cancelTask($taskId, LangMsg::get('ENQUEUE_ACTIONS_STEP_RUNS_DEQUEUED'));
        } catch (\Throwable $e) {
            unset($e);
        }
    }

    private static function resolveEntityTypeLabel(): string
    {
        $label = LangMsg::get(self::JOURNAL_ENTITY_TYPE_LANG_ID);
        return $label !== '' ? $label : self::JOURNAL_ENTITY_TYPE;
    }
}

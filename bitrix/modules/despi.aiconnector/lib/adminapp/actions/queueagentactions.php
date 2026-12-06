<?php



namespace Despi\Aiconnector\AdminApp\Actions;

use Despi\Aiconnector\Core\Journal\Core\JournalAction;
use Despi\Aiconnector\Core\Journal\JournalManager;
use Despi\Aiconnector\Core\Profiles\Core\ProfileTable;
use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Main\Iblock\DataSourceService;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Pipeline\Validator\PipelineValidator;
use Despi\Aiconnector\Main\Queue\Agent;
use Despi\Aiconnector\Main\Queue\GenerationWorker;
use Despi\Aiconnector\Main\Queue\QueueAgentManager;
use Despi\Aiconnector\Main\Queue\QueueConfig;
use Despi\Aiconnector\Main\Storage\EntityOverviewStorage;
use Despi\Aiconnector\Main\Storage\GenerationQueueReader;

class QueueAgentActions
{
    public const ACTION_MAP = [
        'installAgent' => [
            'params' => [
                'profileId' => 'int',
            ],
        ],
        'removeAgent' => [
            'params' => [
                'profileId' => 'int',
            ],
        ],
        'getAgentStatus' => [
            'params' => [
                'profileId' => 'int',
            ],
        ],
        'getQueueStatsFiltered' => [
            'params' => [
                'profileId' => 'int',
            ],
        ],
        'triggerAgent' => [
            'params' => [
                'profileId' => 'int',
            ],
        ],
        'validatePipeline' => [
            'params' => [
                'profileId' => 'int',
            ],
        ],
        'ensureAgent' => [
            'params' => [
                'profileId' => 'int',
                'targetProfileId' => 'int',
            ],
        ],
    ];

    










    public function installAgent(): array
    {
        $profileId = ProfileManager::getInstance()->getProfileId();

        $installResult = QueueAgentManager::install($profileId);
        if (!$installResult->isSuccess()) {
            return [
                'success' => false,
                'error' => LangMsg::get('QUEUE_AGENT_ACTIONS_INSTALL_ERROR', [
                    '#MESSAGE#' => $installResult->getErrorMessages()[0] ?? '',
                ]),
            ];
        }

        $data = $installResult->getData();
        $updated = (bool)($data['updated'] ?? false);
        $interval = isset($data['interval']) && is_int($data['interval']) ? $data['interval'] : 0;

        $info = QueueAgentManager::getInfo($profileId);
        $agentId = $info['id'];

        JournalManager::getInstance()->log(
            profileId: $profileId,
            entityType: GenerationWorker::resolveEntityTypeLabel(),
            entityId: $agentId > 0 ? $agentId : null,
            action: $updated ? JournalAction::UPDATE : JournalAction::CREATE,
            payload: [
                'interval' => $interval,
            ],
        );

        return [
            'success' => true,
            'agent' => $info,
            'updated' => $updated,
            'interval' => $interval,
        ];
    }

    







    public function ensureAgent(int $targetProfileId): array
    {
        if (!self::profileExists($targetProfileId)) {
            return [
                'success' => false,
                'error' => LangMsg::get('QUEUE_AGENT_ACTIONS_PROFILE_NOT_FOUND', [
                    '#PROFILE_ID#' => $targetProfileId,
                ]),
            ];
        }

        $ensureResult = QueueAgentManager::ensure($targetProfileId);
        if (!$ensureResult->isSuccess()) {
            return [
                'success' => false,
                'error' => LangMsg::get('QUEUE_AGENT_ACTIONS_INSTALL_ERROR', [
                    '#MESSAGE#' => $ensureResult->getErrorMessages()[0] ?? '',
                ]),
            ];
        }

        $data = $ensureResult->getData();
        if (($data['changed'] ?? false) !== true) {
            
            $agent = is_array($data['agent'] ?? null) ? $data['agent'] : QueueAgentManager::getInfo($targetProfileId);
            return [
                'success' => true,
                'changed' => false,
                'agent' => $agent,
            ];
        }

        QueueAgentManager::journalEnsured($targetProfileId, $ensureResult);

        return [
            'success' => true,
            'changed' => true,
            'agent' => QueueAgentManager::getInfo($targetProfileId),
        ];
    }

    




    public function removeAgent(): array
    {
        $profileId = ProfileManager::getInstance()->getProfileId();

        $infoBefore = QueueAgentManager::getInfo($profileId);
        $agentId = $infoBefore['id'];

        $removeResult = QueueAgentManager::remove($profileId);
        if (!$removeResult->isSuccess()) {
            return [
                'success' => false,
                'deleted' => 0,
                'error' => LangMsg::get('QUEUE_AGENT_ACTIONS_REMOVE_ERROR', [
                    '#MESSAGE#' => $removeResult->getErrorMessages()[0] ?? '',
                ]),
            ];
        }

        $data = $removeResult->getData();
        $deleted = isset($data['deleted']) && is_int($data['deleted']) ? $data['deleted'] : 0;

        JournalManager::getInstance()->log(
            profileId: $profileId,
            entityType: GenerationWorker::resolveEntityTypeLabel(),
            entityId: $agentId > 0 ? $agentId : null,
            action: JournalAction::DELETE,
            payload: [
                'deleted' => $deleted,
            ],
        );

        return [
            'success' => true,
            'deleted' => $deleted,
        ];
    }

    




    public function getAgentStatus(): array
    {
        $profileId = ProfileManager::getInstance()->getProfileId();
        return [
            'success' => true,
            'agent' => QueueAgentManager::getInfo($profileId),
        ];
    }


    
























    public function getQueueStatsFiltered(): array
    {
        $profileId = ProfileManager::getInstance()->getProfileId();

        try {
            $queue = GenerationQueueReader::forProfile($profileId);
            $lineId = $queue->getLineId();

            $dataSource = new DataSourceService();
            $matchingIds = $dataSource->getMatchingIds();

            $byStatus = [
                'PENDING' => 0,
                'PROCESSING' => 0,
                'COMPLETED' => 0,
                'FAILED' => 0,
                'CANCELLED' => 0,
            ];
            $locked = 0;

            
            
            $statuses = (new EntityOverviewStorage())->lastStatusByEntities(
                $profileId,
                $dataSource->resolveEntityType(),
                $matchingIds
            );
            foreach ($statuses as $status) {
                $byStatus[$status['status']] = ($byStatus[$status['status']] ?? 0) + 1;
                if ($status['isLocked']) {
                    $locked++;
                }
            }

            $total = array_sum($byStatus);

            return [
                'success' => true,
                'lineId' => $lineId,
                'total' => $total,
                'byStatus' => $byStatus,
                'locked' => $locked,
                'batchLimit' => QueueConfig::getBatchLimit(),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => LangMsg::get('QUEUE_AGENT_ACTIONS_STATS_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }
    }

    



















    public function triggerAgent(): array
    {
        $profileId = ProfileManager::getInstance()->getProfileId();

        $agentInfo = QueueAgentManager::getInfo($profileId);
        if ($agentInfo['installed'] && $agentInfo['active']) {
            return [
                'success' => false,
                'error' => LangMsg::get('QUEUE_AGENT_ACTIONS_TRIGGER_AGENT_ACTIVE'),
            ];
        }

        try {
            $result = Agent::executeTasksManually($profileId);
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => LangMsg::get('QUEUE_AGENT_ACTIONS_TRIGGER_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }

        $data = $result->getData();
        $skipped = isset($data['skipped']) && $data['skipped'] === true;
        $reason = isset($data['reason']) && is_string($data['reason']) ? $data['reason'] : '';

        if ($skipped && $reason === Agent::SKIP_REASON_PROFILE_INACTIVE) {
            return [
                'success' => false,
                'skipped' => true,
                'reason' => $reason,
                'error' => LangMsg::get('QUEUE_AGENT_ACTIONS_TRIGGER_PROFILE_INACTIVE'),
            ];
        }

        if (!$result->isSuccess()) {
            return [
                'success' => false,
                'skipped' => $skipped,
                'reason' => $reason,
                'errors' => $result->getErrorMessages(),
                'error' => LangMsg::get('QUEUE_AGENT_ACTIONS_TRIGGER_ERROR', [
                    '#MESSAGE#' => $result->getErrorMessages()[0] ?? '',
                ]),
            ];
        }

        $response = [
            'success' => true,
            'skipped' => $skipped,
            'reason' => $reason,
            'batch' => $data,
        ];

        
        
        if ($skipped && $reason === GenerationWorker::REASON_LINE_BUSY) {
            $response['processed_count'] = 0;
        }

        return $response;
    }

    














    public function validatePipeline(): array
    {
        $report = PipelineValidator::validateProfile();
        $data = $report->toArray();

        return [
            'success' => true,
            'valid' => $data['valid'],
            'issues' => $data['issues'],
        ];
    }

    private static function profileExists(int $profileId): bool
    {
        if ($profileId <= 0) {
            return false;
        }

        return ProfileTable::getRow([
            'select' => ['ID'],
            'filter' => ['=ID' => $profileId],
        ]) !== null;
    }
}

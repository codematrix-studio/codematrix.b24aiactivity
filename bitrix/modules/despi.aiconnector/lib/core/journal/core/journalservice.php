<?php


namespace Despi\Aiconnector\Core\Journal\Core;

use Bitrix\Main\ArgumentException;
use Bitrix\Main\Type\DateTime;

use Despi\Aiconnector\Core\Services\Module\LangMsg;

class JournalService
{
    



    private const SELF_ENTITY_TYPE = 'journal';
    private const SELF_ENTITY_TYPE_LANG_ID = 'ORM_TABLE_JOURNAL_LABEL';

    private JournalRepo $repository;

    public function __construct(?JournalRepo $repository = null)
    {
        $this->repository = $repository ?? new JournalRepo();
    }

    


    public function log(
        int $profileId,
        string $entityType,
        ?int $entityId,
        string|JournalAction $action,
        array $payload = [],
        ?int $userId = null
    ): int {
        if ($entityType === '') {
            throw new ArgumentException('Journal entry cannot be written with an empty entity type');
        }

        $rawAction = $action instanceof JournalAction ? $action->value : $action;
        if ($rawAction === '') {
            throw new ArgumentException('Journal entry cannot be written with an empty action');
        }

        
        
        
        
        $allowed = JournalAction::values();
        if (in_array($rawAction, $allowed, true)) {
            $actionValue = $rawAction;
        } else {
            $actionValue = JournalAction::OTHER->value;
            $payload['raw_action'] = $rawAction;
        }

        return $this->repository->add([
            'PROFILE_ID' => $profileId,
            'ENTITY_TYPE' => $entityType,
            
            
            'ENTITY_ID' => $entityId ?? 0,
            'ACTION' => $actionValue,
            'PAYLOAD' => $payload,
            'CREATED_AT' => new DateTime(),
            'USER_ID' => $userId ?? $this->getCurrentUserId(),
        ]);
    }

    



    public function query(array $filter, int $limit = 50, int $offset = 0): array
    {
        return $this->repository->getListWithTotal($filter, $limit, $offset);
    }

    public function clearForProfile(int $profileId): bool
    {
        $clearedCount = $this->repository->getCount(['=PROFILE_ID' => $profileId]);
        $result = $this->repository->clearByProfileId($profileId);

        
        
        
        $this->log(
            profileId: $profileId,
            entityType: self::SELF_ENTITY_TYPE,
            entityId: null,
            action: 'clear',
            payload: [
                'entity_type_label' => $this->resolveSelfEntityTypeLabel(),
                'message' => LangMsg::get('JOURNAL_SERVICE_CLEAR_MESSAGE', [
                    '#PROFILE_ID#' => (string)$profileId,
                    '#COUNT#' => (string)$clearedCount,
                ]),
                'cleared_count' => $clearedCount,
            ],
        );

        return $result;
    }

    public function deleteForEntity(string $entityType, int $entityId): bool
    {
        $deletedCount = $this->repository->getCount([
            '=ENTITY_TYPE' => $entityType,
            '=ENTITY_ID' => $entityId,
        ]);
        $result = $this->repository->deleteByEntity($entityType, $entityId);

        if ($deletedCount > 0) {
            
            
            
            $this->log(
                profileId: 0,
                entityType: self::SELF_ENTITY_TYPE,
                entityId: null,
                action: JournalAction::DELETE,
                payload: [
                    'entity_type_label' => $this->resolveSelfEntityTypeLabel(),
                    'message' => LangMsg::get('JOURNAL_SERVICE_DELETE_ENTITY_MESSAGE', [
                        '#ENTITY_TYPE#' => $entityType,
                        '#ENTITY_ID#' => (string)$entityId,
                        '#COUNT#' => (string)$deletedCount,
                    ]),
                    'cleared_count' => $deletedCount,
                    'target_entity_type' => $entityType,
                    'target_entity_id' => $entityId,
                ],
            );
        }

        return $result;
    }

    private function resolveSelfEntityTypeLabel(): string
    {
        $label = LangMsg::get(self::SELF_ENTITY_TYPE_LANG_ID);
        return $label !== '' ? $label : self::SELF_ENTITY_TYPE;
    }

    



    private function getCurrentUserId(): int
    {
        global $USER;
        if ($USER instanceof \CUser) {
            $userId = (int)$USER->GetID();
            if ($userId > 0) {
                return $userId;
            }
        }
        return 0;
    }
}

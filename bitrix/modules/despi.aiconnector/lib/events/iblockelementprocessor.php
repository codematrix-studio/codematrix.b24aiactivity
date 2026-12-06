<?php


namespace Despi\Aiconnector\Events;

use Bitrix\Main\ObjectNotFoundException;
use Despi\Aiconnector\Core\Debug\Loger;
use Despi\Aiconnector\Core\Profiles\Core\ProfileTable;
use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Main\Filter\FilterConfig;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Filter\EntityFilterInterface;
use Despi\Aiconnector\Main\Filter\FilterFactory;
use Despi\Aiconnector\Main\Image\ImageSnapshotService;
use Despi\Aiconnector\Main\Queue\GenerationTasker;
use Despi\Aiconnector\Main\Iblock\DataSourceService;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Storage\EntityStateStorage;
use Despi\Aiconnector\Main\Queue\Deferred\ReceivedRowDiscarder;
use Despi\Aiconnector\Main\Storage\PipelineStorage;

class IblockElementProcessor
{
    




    public static function handleAdd(array $fields): void
    {
        $elementId = self::extractInt($fields, 'ID');
        $iblockId = self::extractInt($fields, 'IBLOCK_ID');

        if ($elementId <= 0 || $iblockId <= 0) {
            return;
        }

        self::processEntity(EntityType::IblockElement, $iblockId, $elementId, false);
    }

    




    public static function handleUpdate(array $fields): void
    {
        $elementId = self::extractInt($fields, 'ID');
        $iblockId = self::extractInt($fields, 'IBLOCK_ID');

        if ($elementId <= 0 || $iblockId <= 0) {
            return;
        }

        self::processEntity(EntityType::IblockElement, $iblockId, $elementId, true);
    }

    








    public static function handleDelete(array $fields): void
    {
        $elementId = self::extractInt($fields, 'ID');
        $iblockId = self::extractInt($fields, 'IBLOCK_ID');

        if ($elementId <= 0 || $iblockId <= 0 || self::extractInt($fields, 'WF_PARENT_ELEMENT_ID') > 0) {
            return;
        }

        self::cancelPendingForDeletedEntity(EntityType::IblockElement, $iblockId, $elementId);

        
        try {
            (new ImageSnapshotService())->deleteForEntity(EntityType::IblockElement, $elementId);
        } catch (\Throwable $e) {
            self::logFailure('IBLOCK_PROCESSOR_DELETE_SNAPSHOTS_FAILED', [
                '#ENTITY_TYPE#' => EntityType::IblockElement->value,
                '#ENTITY_ID#' => $elementId,
            ], $e);
        }
    }

    










    public static function cancelPendingForDeletedEntity(EntityType $entityType, int $entityTypeId, int $entityId): int
    {
        $cancelled = 0;

        try {
            foreach (self::getProfileIdsForSource($entityType, $entityTypeId) as $profileId) {
                $cancelled += GenerationTasker::getInstance($profileId)
                    ->cancelPendingForEntity($entityType, $entityTypeId, $entityId);
            }
        } catch (\Throwable $e) {
            self::logFailure('IBLOCK_PROCESSOR_DELETE_FAILED', [
                '#ENTITY_TYPE#' => $entityType->value,
                '#ENTITY_ID#' => $entityId,
            ], $e);
        }

        try {
            (new EntityStateStorage())->deleteForEntity($entityType, $entityTypeId, $entityId);
        } catch (\Throwable $e) {
            self::logFailure('IBLOCK_PROCESSOR_DELETE_STATE_FAILED', [
                '#ENTITY_TYPE#' => $entityType->value,
                '#ENTITY_ID#' => $entityId,
            ], $e);
        }

        try {
            
            $discarder = new ReceivedRowDiscarder();
            $reason = LangMsg::get('IBLOCK_PROCESSOR_STEP_RUNS_ENTITY_DELETED');
            foreach (self::getProfileIdsForSource($entityType, $entityTypeId) as $profileId) {
                $discarder->cancelEntity($profileId, $entityType, $entityTypeId, $entityId, $reason);
            }
        } catch (\Throwable $e) {
            self::logFailure('IBLOCK_PROCESSOR_DELETE_STEP_RUNS_FAILED', [
                '#ENTITY_TYPE#' => $entityType->value,
                '#ENTITY_ID#' => $entityId,
            ], $e);
        }

        return $cancelled;
    }

    




    private static function logFailure(string $langId, array $replace, \Throwable $e): void
    {
        try {
            $message = LangMsg::get($langId, $replace + ['#MESSAGE#' => $e->getMessage()]);
            $logger = new Loger();
            $logger->addErrorMessage($message);
            $logger->exportLog($message);
        } catch (\Throwable $logError) {
            unset($logError);
        }
    }

    





    public static function getProfileIdsForSource(EntityType $entityType, int $entityTypeId): array
    {
        $manager = ProfileManager::getInstance();

        $rows = ProfileTable::getList([
            'select' => ['ID'],
            'order' => ['ID' => 'ASC'],
        ])->fetchAll();

        try {
            $originalProfileId = $manager->getProfileId();
        } catch (ObjectNotFoundException) {
            $originalProfileId = null;
        }

        $result = [];

        try {
            foreach ($rows as $row) {
                $profileId = isset($row['ID']) && is_numeric($row['ID']) ? (int)$row['ID'] : 0;
                if ($profileId <= 0) {
                    continue;
                }

                $manager->setProfileId($profileId);
                $service = new DataSourceService();

                if ($service->resolveEntityType() !== $entityType) {
                    continue;
                }
                if ($service->resolveEntitySourceId() !== $entityTypeId) {
                    continue;
                }

                $result[] = $profileId;
            }
        } finally {
            if ($originalProfileId !== null) {
                $manager->setProfileId($originalProfileId);
            }
        }

        return $result;
    }

    




    private static function processEntity(
        EntityType $entityType,
        int $entityTypeId,
        int $entityId,
        bool $isUpdate,
    ): void {
        try {
            $profiles = self::getActiveProfiles($entityType, $entityTypeId);

            if ($profiles === []) {
                return;
            }

            $filter = FilterFactory::create($entityType);
            $storage = new PipelineStorage();

            foreach ($profiles as $profile) {
                try {
                    self::processProfile($profile, $filter, $storage, $entityType, $entityTypeId, $entityId, $isUpdate);
                } catch (\Throwable $e) {
                    self::logFailure('IBLOCK_PROCESSOR_PROFILE_FAILED', [
                        '#ENTITY_TYPE#' => $entityType->value,
                        '#ENTITY_ID#' => $entityId,
                        '#PROFILE_ID#' => $profile['id'],
                    ], $e);
                }
            }
        } catch (\Throwable $e) {
            self::logFailure('IBLOCK_PROCESSOR_ENTITY_FAILED', [
                '#ENTITY_TYPE#' => $entityType->value,
                '#ENTITY_ID#' => $entityId,
            ], $e);
        }
    }

    




    private static function processProfile(
        array $profile,
        EntityFilterInterface $filter,
        PipelineStorage $storage,
        EntityType $entityType,
        int $entityTypeId,
        int $entityId,
        bool $isUpdate,
    ): void {
        if ($isUpdate && !$profile['catch_update']) {
            return;
        }

        if (!$isUpdate && !$profile['catch_create']) {
            return;
        }

        if (!$filter->matches($profile['filter_config'], $entityId)) {
            return;
        }

        if (self::isDuplicate($storage, $profile['id'], $entityType, $entityId, $isUpdate)) {
            return;
        }

        self::enqueue($profile['id'], $entityType, $entityTypeId, $entityId);
    }

    





    private static function isDuplicate(
        PipelineStorage $storage,
        int $profileId,
        EntityType $entityType,
        int $entityId,
        bool $isUpdate,
    ): bool {
        if (!$isUpdate) {
            return false;
        }

        return self::hasCompletedGeneration($storage, $profileId, $entityType, $entityId);
    }

    








    public static function hasCompletedGeneration(
        PipelineStorage $storage,
        int $profileId,
        EntityType $entityType,
        int $entityId,
    ): bool {
        $state = (new EntityStateStorage())->byEntities($profileId, $entityType, [$entityId])[$entityId] ?? null;
        if ($state !== null) {
            return self::resolveCompletedGeneration($state['status'], []);
        }

        return self::resolveCompletedGeneration(null, $storage->getByEntity($entityType, $entityId, $profileId));
    }

    







    public static function resolveCompletedGeneration(?string $stateStatus, array $stepRows): bool
    {
        if ($stateStatus !== null) {
            return $stateStatus === EntityStateStorage::STATUS_COMPLETED;
        }

        foreach ($stepRows as $record) {
            $error = isset($record['ERROR']) && is_string($record['ERROR']) ? $record['ERROR'] : '';
            if ($error === '') {
                return true;
            }
        }
        return false;
    }

    


    private static function enqueue(int $profileId, EntityType $entityType, int $entityTypeId, int $entityId): void
    {
        $tasker = GenerationTasker::getInstance($profileId);
        $tasker->addTask($entityType, $entityTypeId, $entityId);
    }

    












    public static function getActiveProfiles(EntityType $entityType, int $entityTypeId): array
    {
        $manager = ProfileManager::getInstance();

        try {
            $profiles = $manager->getActiveProfileList();
        } catch (ObjectNotFoundException) {
            return [];
        }

        try {
            $originalProfileId = $manager->getProfileId();
        } catch (ObjectNotFoundException) {
            $originalProfileId = null;
        }

        $result = [];

        try {
            foreach ($profiles as $profile) {
                $profileId = isset($profile['ID']) && is_numeric($profile['ID']) ? (int)$profile['ID'] : 0;
                if ($profileId <= 0) {
                    continue;
                }

                try {
                    $manager->setProfileId($profileId);
                    $service = new DataSourceService();

                    if ($service->resolveEntityType() !== $entityType) {
                        continue;
                    }

                    if ($service->resolveEntitySourceId() !== $entityTypeId) {
                        continue;
                    }

                    $result[] = [
                        'id' => $profileId,
                        'filter_config' => $service->buildFilterConfig(),
                        'catch_create' => $service->isCatchCreate(),
                        'catch_update' => $service->isCatchUpdate(),
                    ];
                } catch (\Throwable $e) {
                    
                    
                    self::logFailure('IBLOCK_PROCESSOR_PROFILE_CONFIG_FAILED', [
                        '#ENTITY_TYPE#' => $entityType->value,
                        '#IBLOCK_ID#' => $entityTypeId,
                        '#PROFILE_ID#' => $profileId,
                    ], $e);
                }
            }
        } finally {
            if ($originalProfileId !== null) {
                $manager->setProfileId($originalProfileId);
            }
        }

        return $result;
    }

    




    private static function extractInt(array $fields, string $key): int
    {
        $value = $fields[$key] ?? 0;
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }
        return 0;
    }
}

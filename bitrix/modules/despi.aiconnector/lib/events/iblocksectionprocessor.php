<?php


namespace Despi\Aiconnector\Events;

use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Filter\FilterFactory;
use Despi\Aiconnector\Main\Queue\GenerationTasker;
use Despi\Aiconnector\Main\Storage\PipelineStorage;

class IblockSectionProcessor
{
    




    public static function handleAdd(array $fields): void
    {
        $sectionId = self::extractInt($fields, 'ID');
        $iblockId = self::extractInt($fields, 'IBLOCK_ID');

        if ($sectionId <= 0 || $iblockId <= 0) {
            return;
        }

        self::processEntity($iblockId, $sectionId, false);
    }

    




    public static function handleUpdate(array $fields): void
    {
        $sectionId = self::extractInt($fields, 'ID');
        $iblockId = self::extractInt($fields, 'IBLOCK_ID');

        if ($sectionId <= 0 || $iblockId <= 0) {
            return;
        }

        self::processEntity($iblockId, $sectionId, true);
    }

    






    public static function handleDelete(array $fields): void
    {
        $sectionId = self::extractInt($fields, 'ID');
        $iblockId = self::extractInt($fields, 'IBLOCK_ID');

        if ($sectionId <= 0 || $iblockId <= 0) {
            return;
        }

        IblockElementProcessor::cancelPendingForDeletedEntity(EntityType::IblockSection, $iblockId, $sectionId);
    }

    


    private static function processEntity(int $entityTypeId, int $entityId, bool $isUpdate): void
    {
        $profiles = IblockElementProcessor::getActiveProfiles(EntityType::IblockSection, $entityTypeId);
        if ($profiles === []) {
            return;
        }

        $filter = FilterFactory::create(EntityType::IblockSection);
        $storage = new PipelineStorage();

        foreach ($profiles as $profile) {
            if ($isUpdate && !$profile['catch_update']) {
                continue;
            }
            if (!$isUpdate && !$profile['catch_create']) {
                continue;
            }
            if (!$filter->matches($profile['filter_config'], $entityId)) {
                continue;
            }
            if ($isUpdate && self::isDuplicate($storage, $profile['id'], $entityId)) {
                continue;
            }

            $tasker = GenerationTasker::getInstance($profile['id']);
            $tasker->addTask(EntityType::IblockSection, $entityTypeId, $entityId);
        }
    }

    





    private static function isDuplicate(PipelineStorage $storage, int $profileId, int $entityId): bool
    {
        return IblockElementProcessor::hasCompletedGeneration($storage, $profileId, EntityType::IblockSection, $entityId);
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

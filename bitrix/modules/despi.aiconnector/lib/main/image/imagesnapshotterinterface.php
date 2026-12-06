<?php


namespace Despi\Aiconnector\Main\Image;

use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\WriteMode;

interface ImageSnapshotterInterface
{
    






    public function captureBefore(
        EntityType $entityType,
        int $entityTypeId,
        int $entityId,
        string $targetField,
        WriteMode $mode,
        array $currentFileIds,
    ): int;

    




    public function filesOf(int $snapshotId): ?array;

    



    public function discard(int $snapshotId): void;
}

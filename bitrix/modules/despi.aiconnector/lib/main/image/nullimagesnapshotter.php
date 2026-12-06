<?php


namespace Despi\Aiconnector\Main\Image;

use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\WriteMode;

final class NullImageSnapshotter implements ImageSnapshotterInterface
{
    public function captureBefore(
        EntityType $entityType,
        int $entityTypeId,
        int $entityId,
        string $targetField,
        WriteMode $mode,
        array $currentFileIds,
    ): int {
        return 0;
    }

    public function filesOf(int $snapshotId): ?array
    {
        return null;
    }

    public function discard(int $snapshotId): void
    {
    }
}

<?php


namespace Despi\Aiconnector\Main\Iblock;

use Despi\Aiconnector\Main\Enum\TargetTextType;
use Despi\Aiconnector\Main\Enum\WriteMode;

interface EntityGatewayInterface
{
    




    public function getFields(int $entityTypeId): array;

    public function getSnapshot(int $entityTypeId, int $itemId): ?EntitySnapshotInterface;

    



    public function getSnapshotsBatch(int $entityTypeId, array $itemIds): array;

    












    public function setEntityValue(
        int $entityTypeId,
        int $itemId,
        string $targetField,
        mixed $value,
        WriteMode $mode,
        TargetTextType $textType = TargetTextType::Auto,
        bool $sanitizeHtml = true,
    ): WriteResult;

    




    public function getLinkedValues(int $entityTypeId, string $fieldIdent, int $limit, int $offset): array;

    public function resolveLinkedValue(int $entityTypeId, string $fieldIdent, int|string $value): ?string;
}

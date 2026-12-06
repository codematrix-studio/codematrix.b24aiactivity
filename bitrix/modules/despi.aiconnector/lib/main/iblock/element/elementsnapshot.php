<?php


namespace Despi\Aiconnector\Main\Iblock\Element;

use Despi\Aiconnector\Main\Iblock\EntitySnapshotInterface;

final class ElementSnapshot implements EntitySnapshotInterface
{
    






    public function __construct(
        public readonly int $iblockId,
        public readonly int $elementId,
        public readonly array $flatData,
        public readonly array $rawFields,
        public readonly array $rawProperties,
        public readonly array $sectionData,
        public readonly array $rawSeo = [],
    ) {
    }

    






    public function toFlatArray(): array
    {
        return $this->flatData;
    }

    public function getIblockId(): int
    {
        return $this->iblockId;
    }

    public function getItemId(): int
    {
        return $this->elementId;
    }
}

<?php


namespace Despi\Aiconnector\Main\Iblock\Section;

use Despi\Aiconnector\Main\Iblock\EntitySnapshotInterface;

final class SectionSnapshot implements EntitySnapshotInterface
{
    





    public function __construct(
        public readonly int $iblockId,
        public readonly int $sectionId,
        public readonly array $flatData,
        public readonly array $rawFields,
        public readonly array $rawUserFields,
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
        return $this->sectionId;
    }
}

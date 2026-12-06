<?php


namespace Despi\Aiconnector\Main\Iblock;

interface EntitySnapshotInterface
{
    public function getIblockId(): int;

    public function getItemId(): int;

    





    public function toFlatArray(): array;
}

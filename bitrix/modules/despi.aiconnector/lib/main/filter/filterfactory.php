<?php


namespace Despi\Aiconnector\Main\Filter;

use Despi\Aiconnector\Main\Enum\EntityType;

final class FilterFactory
{
    public static function create(EntityType $entityType): EntityFilterInterface
    {
        return match ($entityType) {
            EntityType::IblockElement => new IblockElementFilter(),
            EntityType::IblockSection => new IblockSectionFilter(),
            EntityType::HlblockElement => throw new \LogicException(
                "Filter for entity type '{$entityType->value}' is not implemented yet"
            ),
        };
    }
}

<?php


namespace Despi\Aiconnector\Main\Enum;

enum EntityType: string
{
    case IblockElement = 'iblock_element';
    case IblockSection = 'iblock_section';
    case HlblockElement = 'hlblock_element';

    



    public static function fromSettingsValue(string $value): self
    {
        return match ($value) {
            'iblock' => self::IblockElement,    
            'iblock_section' => self::IblockSection,
            'hlblock_element' => self::HlblockElement,
            default => throw new \InvalidArgumentException("Unknown entity type setting: {$value}"),
        };
    }
}

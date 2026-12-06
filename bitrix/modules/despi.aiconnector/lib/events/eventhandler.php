<?php


namespace Despi\Aiconnector\Events;

class EventHandler
{
    




    public static function onAfterIBlockElementAdd(array &$fields): void
    {
        \Despi\Aiconnector\Events\IblockElementProcessor::handleAdd($fields);
    }

    




    public static function onAfterIBlockElementUpdate(array &$fields): void
    {
        \Despi\Aiconnector\Events\IblockElementProcessor::handleUpdate($fields);
    }

    




    public static function onAfterIBlockSectionAdd(array &$fields): void
    {
        \Despi\Aiconnector\Events\IblockSectionProcessor::handleAdd($fields);
    }

    




    public static function onAfterIBlockSectionUpdate(array &$fields): void
    {
        \Despi\Aiconnector\Events\IblockSectionProcessor::handleUpdate($fields);
    }

    




    public static function onAfterIBlockElementDelete(array $fields): void
    {
        \Despi\Aiconnector\Events\IblockElementProcessor::handleDelete($fields);
    }

    




    public static function onAfterIBlockSectionDelete(array $fields): void
    {
        \Despi\Aiconnector\Events\IblockSectionProcessor::handleDelete($fields);
    }
}

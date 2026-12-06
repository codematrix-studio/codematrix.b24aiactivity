<?php


namespace Despi\Aiconnector\Main\Storage\Orm;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\EnumField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\TextField;





class EntityStateTable extends DataManager
{
    
    public const UNIQUE_INDEX = 'ux_es_profile_entity';

    public static function getTableName(): string
    {
        return 'despi_aiconnector_entity_state';
    }

    
    public static function getMap(): array
    {
        return [
            
            (new IntegerField('ID'))
                ->configurePrimary(true)
                ->configureAutocomplete(true),

            
            (new IntegerField('PROFILE_ID'))
                ->configureRequired(true),

            












            (new EnumField('ENTITY_TYPE'))
                ->configureRequired(true)
                ->configureValues(['iblock_element', 'iblock_section', 'hlblock_element'])
                ->configureDefaultValue('iblock_element'),

            




            (new IntegerField('ENTITY_TYPE_ID'))
                ->configureRequired(true)
                ->configureDefaultValue(0),

            




            (new IntegerField('ENTITY_ID'))
                ->configureRequired(true),

            






            (new EnumField('LAST_STATUS'))
                ->configureRequired(true)
                ->configureValues(['completed', 'failed'])
                ->configureDefaultValue('completed'),

            




            (new IntegerField('LAST_TASK_ID'))
                ->configureRequired(true)
                ->configureDefaultValue(0),

            




            (new IntegerField('LAST_ATTEMPT'))
                ->configureDefaultValue(0),

            
            (new TextField('LAST_ERROR'))
                ->configureDefaultValue(''),

            




            (new IntegerField('RUN_COUNT'))
                ->configureDefaultValue(0),

            




            (new DatetimeField('FINISHED_AT'))
                ->configureRequired(true),
        ];
    }

    
    public static function getIndexes(): array
    {
        return [
            
            'idx_es_entity' => ['ENTITY_TYPE', 'ENTITY_ID'],
        ];
    }

    
    public static function getPostCreateSql(): array
    {
        return [
            'CREATE UNIQUE INDEX ' . self::UNIQUE_INDEX . ' ON ' . self::getTableName()
            . ' (PROFILE_ID, ENTITY_TYPE, ENTITY_ID)',
        ];
    }
}

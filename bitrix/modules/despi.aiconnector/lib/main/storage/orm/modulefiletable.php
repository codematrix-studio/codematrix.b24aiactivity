<?php


namespace Despi\Aiconnector\Main\Storage\Orm;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\EnumField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;










class ModuleFileTable extends DataManager
{
    
    public const UNIQUE_INDEX = 'ux_mf_file';

    public static function getTableName(): string
    {
        return 'despi_aiconnector_module_files';
    }

    
    public static function getMap(): array
    {
        return [
            
            (new IntegerField('ID'))
                ->configurePrimary(true)
                ->configureAutocomplete(true),

            
            (new IntegerField('PROFILE_ID'))
                ->configureRequired(true)
                ->configureDefaultValue(0),

            
            (new IntegerField('FILE_ID'))
                ->configureRequired(true),

            












            (new EnumField('OWNER_TYPE'))
                ->configureRequired(true)
                ->configureValues(['result', 'snapshot', 'static', 'test', 'pending']),

            
            (new IntegerField('OWNER_ID'))
                ->configureDefaultValue(0),

            






            (new StringField('ENTITY_TYPE'))
                ->configureSize(32)
                ->configureDefaultValue(''),

            
            (new IntegerField('ENTITY_TYPE_ID'))
                ->configureDefaultValue(0),

            
            (new IntegerField('ENTITY_ID'))
                ->configureDefaultValue(0),

            




            (new StringField('PIPELINE_RUN_ID'))
                ->configureSize(36)
                ->configureDefaultValue(''),

            
            (new IntegerField('STEP_ORDER'))
                ->configureDefaultValue(0),

            
            (new DatetimeField('EXPIRES_AT'))
                ->configureNullable(),

            
            (new DatetimeField('CREATED_AT')),
        ];
    }

    
    public static function getIndexes(): array
    {
        return [
            'idx_mf_owner' => ['OWNER_TYPE', 'OWNER_ID'],
            'idx_mf_profile_owner_created' => ['PROFILE_ID', 'OWNER_TYPE', 'CREATED_AT'],
            'idx_mf_expires' => ['EXPIRES_AT'],
        ];
    }

    




    public static function getPostCreateSql(): array
    {
        return [
            'CREATE UNIQUE INDEX ' . self::UNIQUE_INDEX . ' ON ' . self::getTableName() . ' (FILE_ID)',
        ];
    }
}

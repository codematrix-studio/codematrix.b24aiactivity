<?php


namespace Despi\Aiconnector\Main\Storage\Orm;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\EnumField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;










class ImageSnapshotTable extends DataManager
{
    public static function getTableName(): string
    {
        return 'despi_aiconnector_image_snapshots';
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

            






            (new StringField('TARGET_FIELD'))
                ->configureRequired(true)
                ->configureSize(100),

            






            (new EnumField('KIND'))
                ->configureRequired(true)
                ->configureValues(['original', 'generation', 'replace']),

            





            (new TextField('FILE_IDS'))
                ->configureDefaultValue('[]'),

            
            (new DatetimeField('CREATED_AT')),

            





            (new StringField('CREATED_BY'))
                ->configureSize(50)
                ->configureDefaultValue('agent'),
        ];
    }

    
    public static function getIndexes(): array
    {
        return [
            'idx_is_entity_field' => ['ENTITY_TYPE', 'ENTITY_ID', 'TARGET_FIELD', 'KIND', 'CREATED_AT'],
            'idx_is_profile' => ['PROFILE_ID'],
        ];
    }
}

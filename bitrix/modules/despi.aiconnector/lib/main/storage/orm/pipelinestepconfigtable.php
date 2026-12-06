<?php


namespace Despi\Aiconnector\Main\Storage\Orm;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;





class PipelineStepConfigTable extends DataManager
{
    public static function getTableName(): string
    {
        return 'despi_aiconnector_pipeline_step_configs';
    }

    
    public static function getMap(): array
    {
        return [
            
            (new IntegerField('ID'))
                ->configurePrimary(true)
                ->configureAutocomplete(true),

            
            (new IntegerField('PROFILE_ID'))
                ->configureRequired(true),

            




            (new StringField('HASH'))
                ->configureRequired(true)
                ->configureSize(64),

            




            (new StringField('NAME'))
                ->configureSize(255)
                ->configureDefaultValue(''),

            
            (new TextField('SYSTEM_PROMPT'))
                ->configureDefaultValue(''),

            
            (new TextField('USER_PROMPT'))
                ->configureDefaultValue(''),

            
            (new TextField('WEB_SEARCH_PROMPT'))
                ->configureDefaultValue(''),

            




            (new StringField('PROVIDER'))
                ->configureSize(50)
                ->configureDefaultValue(''),

            




            (new StringField('MODEL'))
                ->configureSize(100)
                ->configureDefaultValue(''),

            
            (new TextField('DATA'))
                ->configureDefaultValue(''),

            





            (new DatetimeField('CREATED_AT')),

            





            (new DatetimeField('UPDATED_AT')),
        ];
    }

    
    public static function getIndexes(): array
    {
        return [
            'idx_psc_profile_hash' => ['PROFILE_ID', 'HASH'],
            'idx_psc_profile_created' => ['PROFILE_ID', 'CREATED_AT'],
        ];
    }
}

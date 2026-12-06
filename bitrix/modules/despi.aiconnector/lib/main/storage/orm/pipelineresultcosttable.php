<?php


namespace Despi\Aiconnector\Main\Storage\Orm;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\FloatField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;





class PipelineResultCostTable extends DataManager
{
    public static function getTableName(): string
    {
        return 'despi_aiconnector_pipeline_result_costs';
    }

    
    public static function getMap(): array
    {
        return [
            
            (new IntegerField('ID'))
                ->configurePrimary(true)
                ->configureAutocomplete(true),

            
            (new IntegerField('PROFILE_ID'))
                ->configureRequired(true),

            




            (new IntegerField('PIPELINE_RESULT_ID'))
                ->configureRequired(true),

            




            (new IntegerField('INPUT_TOKENS'))
                ->configureDefaultValue(0),

            




            (new IntegerField('OUTPUT_TOKENS'))
                ->configureDefaultValue(0),

            




            (new IntegerField('TOTAL_TOKENS'))
                ->configureDefaultValue(0),

            




            (new IntegerField('CACHED_TOKENS'))
                ->configureDefaultValue(0),

            




            (new IntegerField('REASONING_TOKENS'))
                ->configureDefaultValue(0),

            




            (new StringField('COST'))
                ->configureSize(24)
                ->configureDefaultValue(''),

            




            (new StringField('CURRENCY'))
                ->configureSize(8)
                ->configureDefaultValue(''),

            
            (new TextField('COST_DETAILS'))
                ->configureDefaultValue(''),

            
            (new TextField('WEB_USAGE'))
                ->configureDefaultValue(''),

            




            (new FloatField('GEN_TIME_SECONDS'))
                ->configureDefaultValue(0),

            





            (new DatetimeField('CREATED_AT')),
        ];
    }

    
    public static function getIndexes(): array
    {
        return [
            'idx_prc_result' => ['PIPELINE_RESULT_ID'],
            'idx_prc_profile' => ['PROFILE_ID'],
            'idx_prc_profile_created' => ['PROFILE_ID', 'CREATED_AT'],
        ];
    }
}

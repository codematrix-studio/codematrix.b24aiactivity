<?php


namespace Despi\Aiconnector\Main\Storage\Orm;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\EnumField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;





class PipelineResultTable extends DataManager
{
    public static function getTableName(): string
    {
        return 'despi_aiconnector_pipeline_results';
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

            




            (new StringField('PIPELINE_RUN_ID'))
                ->configureSize(36)
                ->configureDefaultValue(''),

            








            (new IntegerField('TASKER_TASK_ID'))
                ->configureDefaultValue(0),

            




            (new IntegerField('PIPELINE_STEP_CONFIG_ID'))
                ->configureRequired(true)
                ->configureDefaultValue(0),

            






            (new StringField('CONFIG_HASH'))
                ->configureSize(64)
                ->configureDefaultValue(''),

            




            (new IntegerField('STEP_INDEX'))
                ->configureRequired(true),

            




            (new IntegerField('ATTEMPT'))
                ->configureDefaultValue(0),

            













            (new EnumField('STEP_TYPE'))
                ->configureValues(['text', 'image', 'video', 'audio'])
                ->configureDefaultValue('text'),

            
            (new TextField('INPUT_TEMPLATE'))
                ->configureDefaultValue(''),

            
            (new TextField('RAW_RESPONSE'))
                ->configureDefaultValue(''),

            
            (new TextField('OUTPUT_TEXT'))
                ->configureDefaultValue(''),

            




            (new TextField('OUTPUT_MEDIA'))
                ->configureDefaultValue(''),

            




            (new StringField('GENERATION_ID'))
                ->configureSize(64)
                ->configureDefaultValue(''),

            
            (new TextField('ERROR'))
                ->configureDefaultValue(''),

            





            (new DatetimeField('CREATED_AT')),

            





            (new DatetimeField('UPDATED_AT')),
        ];
    }

    
    public static function getIndexes(): array
    {
        return [
            'idx_pr_profile_entity' => ['PROFILE_ID', 'ENTITY_TYPE', 'ENTITY_ID'],
            'idx_pr_run' => ['PIPELINE_RUN_ID'],
            'idx_pr_profile_created' => ['PROFILE_ID', 'CREATED_AT'],
            'idx_pr_step_config' => ['PIPELINE_STEP_CONFIG_ID'],
            'idx_pr_profile_step_type' => ['PROFILE_ID', 'STEP_TYPE', 'CREATED_AT'],
            'idx_pr_tasker_task' => ['TASKER_TASK_ID'],
        ];
    }
}

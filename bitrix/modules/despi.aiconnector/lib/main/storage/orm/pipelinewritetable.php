<?php


namespace Despi\Aiconnector\Main\Storage\Orm;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\EnumField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;





class PipelineWriteTable extends DataManager
{
    public static function getTableName(): string
    {
        return 'despi_aiconnector_pipeline_writes';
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

            




            (new StringField('PIPELINE_RUN_ID'))
                ->configureSize(36)
                ->configureDefaultValue(''),

            









            (new IntegerField('SOURCE_PIPELINE_RESULT_ID'))
                ->configureRequired(true),

            




            (new StringField('SOURCE_STEP_CODE'))
                ->configureSize(100)
                ->configureDefaultValue(''),

            








            (new EnumField('EFFECTIVE_WRITE_MODE'))
                ->configureRequired(true)
                ->configureValues(['overwrite', 'append', 'only_if_empty'])
                ->configureDefaultValue('overwrite'),

            












            (new EnumField('EFFECTIVE_TEXT_TYPE'))
                ->configureRequired(true)
                ->configureValues(['auto', 'text', 'html'])
                ->configureDefaultValue('auto'),

            



            (new TextField('PROPOSED_VALUE'))
                ->configureDefaultValue(''),

            



            (new TextField('APPLIED_VALUE'))
                ->configureDefaultValue(''),

            



            (new TextField('PREVIOUS_VALUE'))
                ->configureDefaultValue(''),

            









            (new StringField('PREVIOUS_TEXT_TYPE'))
                ->configureSize(10)
                ->configureNullable(),

            









            (new EnumField('STATUS'))
                ->configureRequired(true)
                ->configureValues(['pending_review', 'applied', 'rejected', 'rolled_back'])
                ->configureDefaultValue('pending_review'),

            



            (new TextField('REJECT_REASON'))
                ->configureDefaultValue(''),

            





            (new DatetimeField('CREATED_AT')),

            




            (new DatetimeField('APPLIED_AT')),

            




            (new StringField('APPLIED_BY'))
                ->configureSize(100)
                ->configureDefaultValue(''),

            








            new TextField('HISTORY', [
                'serialized' => true,
                'default_value' => [],
            ]),

            





            (new DatetimeField('UPDATED_AT')),
        ];
    }

    
    public static function getIndexes(): array
    {
        return [
            'idx_pw_profile_entity_field_status' => ['PROFILE_ID', 'ENTITY_TYPE', 'ENTITY_ID', 'TARGET_FIELD', 'STATUS'],
            'idx_pw_profile_status_id' => ['PROFILE_ID', 'STATUS', 'ID'],
            'idx_pw_run' => ['PIPELINE_RUN_ID'],
            'idx_pw_src_pipeline' => ['SOURCE_PIPELINE_RESULT_ID'],
            'idx_pw_profile_applied' => ['PROFILE_ID', 'APPLIED_AT'],
        ];
    }
}

<?php


namespace Despi\Aiconnector\Main\Storage\Orm;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\EnumField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;









class PipelineStepRunTable extends DataManager
{
    
    public const UNIQUE_INDEX = 'ux_psr_run_step';

    
    public const RESPONSE_DATA_COLUMN_TYPE = 'LONGTEXT NULL';

    public static function getTableName(): string
    {
        return 'despi_aiconnector_pipeline_step_runs';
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
                ->configureValues(['iblock_element', 'iblock_section', 'hlblock_element']),

            
            (new IntegerField('ENTITY_TYPE_ID'))
                ->configureRequired(true)
                ->configureDefaultValue(0),

            
            (new IntegerField('ENTITY_ID'))
                ->configureRequired(true),

            
            (new IntegerField('TASK_ID'))
                ->configureRequired(true)
                ->configureDefaultValue(0),

            





            (new StringField('PIPELINE_RUN_ID'))
                ->configureRequired(true)
                ->configureSize(36),

            
            (new IntegerField('STEP_ORDER'))
                ->configureRequired(true),

            
            (new IntegerField('PIPELINE_STEP_CONFIG_ID'))
                ->configureDefaultValue(0),

            
            (new StringField('CONFIG_HASH'))
                ->configureSize(64)
                ->configureDefaultValue(''),

            














            (new EnumField('STATUS'))
                ->configureRequired(true)
                ->configureValues([
                    'pending',
                    'sent',
                    'received',
                    'completed',
                    'skipped',
                    'item_skipped',
                    'failed',
                    'expired',
                    'cancelled',
                ])
                ->configureDefaultValue('pending'),

            
            (new IntegerField('ATTEMPT'))
                ->configureDefaultValue(1),

            
            (new StringField('PROVIDER'))
                ->configureSize(100)
                ->configureDefaultValue(''),

            
            (new StringField('MODEL'))
                ->configureSize(255)
                ->configureDefaultValue(''),

            
            (new StringField('OPERATION_ID'))
                ->configureSize(255)
                ->configureDefaultValue(''),

            
            (new TextField('OPERATION_DATA'))
                ->configureNullable(),

            
            (new DatetimeField('SENT_AT'))
                ->configureNullable(),

            
            (new DatetimeField('NEXT_POLL_AT'))
                ->configureNullable(),

            
            (new DatetimeField('DEADLINE_AT'))
                ->configureNullable(),

            
            (new IntegerField('POLL_COUNT'))
                ->configureDefaultValue(0),

            





            (new TextField('RESPONSE_DATA'))
                ->configureNullable(),

            
            (new DatetimeField('CANCEL_SENT_AT'))
                ->configureNullable(),

            
            (new IntegerField('PIPELINE_RESULT_ID'))
                ->configureNullable(),

            
            (new TextField('ERROR'))
                ->configureDefaultValue(''),

            






            (new StringField('ERROR_SCOPE'))
                ->configureSize(16)
                ->configureDefaultValue(''),

            



            (new DatetimeField('CREATED_AT')),

            



            (new DatetimeField('UPDATED_AT')),
        ];
    }

    
    public static function getIndexes(): array
    {
        return [
            'idx_psr_profile_status_poll' => ['PROFILE_ID', 'STATUS', 'NEXT_POLL_AT'],
            'idx_psr_task' => ['TASK_ID'],
            'idx_psr_profile_entity_status' => ['PROFILE_ID', 'ENTITY_TYPE', 'ENTITY_ID', 'STATUS'],
        ];
    }

    




    public static function getPostCreateSql(): array
    {
        return [
            'ALTER TABLE `' . self::getTableName() . '` MODIFY `RESPONSE_DATA` ' . self::RESPONSE_DATA_COLUMN_TYPE,
            'CREATE UNIQUE INDEX ' . self::UNIQUE_INDEX . ' ON ' . self::getTableName()
            . ' (PIPELINE_RUN_ID, STEP_ORDER)',
        ];
    }
}

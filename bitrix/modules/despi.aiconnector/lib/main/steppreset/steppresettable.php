<?php


namespace Despi\Aiconnector\Main\StepPreset;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;






class StepPresetTable extends DataManager
{
    public static function getTableName(): string
    {
        return 'despi_aiconnector_step_preset';
    }

    
    public static function getMap(): array
    {
        return [
            
            (new IntegerField('ID'))
                ->configurePrimary(true)
                ->configureAutocomplete(true),

            
            (new StringField('NAME'))
                ->configureRequired(true)
                ->configureSize(255),

            
            (new TextField('DESCRIPTION'))
                ->configureDefaultValue(''),

            
            (new TextField('TEMPLATE'))
                ->configureRequired(true),

            
            (new StringField('TARGET_FIELD'))
                ->configureSize(255)
                ->configureDefaultValue(''),

            



            (new DatetimeField('CREATED_AT')),

            



            (new DatetimeField('UPDATED_AT')),
        ];
    }
}

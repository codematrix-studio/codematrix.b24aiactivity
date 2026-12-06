<?php


namespace Despi\Aiconnector\Main\PromptCollection;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\ArrayField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;
use Bitrix\Main\ORM\Fields\DatetimeField;






class PromptCollectionTable extends DataManager
{
    public static function getTableName(): string
    {
        return 'despi_aiconnector_prompt_collection';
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

            
            (new TextField('PURPOSE'))
                ->configureDefaultValue(''),

            
            (new TextField('PROMPT'))
                ->configureRequired(true),

            
            (new ArrayField('TAGS'))
                ->configureSerializationJson(),

            



            (new DatetimeField('CREATED_AT')),

            



            (new DatetimeField('UPDATED_AT')),
        ];
    }

    
    public static function getIndexes(): array
    {
        return [
            'idx_pc_updated' => ['UPDATED_AT', 'ID'],
        ];
    }
}

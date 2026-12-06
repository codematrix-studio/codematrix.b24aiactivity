<?php

namespace Bestrank\BusinessAiHelper\Model;

use Bestrank\BusinessAiHelper\Connector\Connector;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\SystemException;

use Bitrix\Main\Entity;

class ModelProfileTable extends Entity\DataManager {
    /**
     * Returns DB table name for entity.
     *
     * @return string
     */
    public static function getTableName()
    {
        return 'b_br_business_ai_helper_model_profile';
    }

    /**
     * Returns entity map definition.
     *
     * @return array
     * @throws SystemException
     */
    public static function getMap()
    {
        return [
            (new Entity\IntegerField('ID'))
                ->configurePrimary()
                ->configureAutocomplete(),

            (new Entity\StringField('TITLE'))
                ->configureTitle(Loc::getMessage('BR_BUH_MODEL_PROFILE_TABLE_TITLE')),

            (new Entity\EnumField('PROVIDER'))
                ->configureTitle(Loc::getMessage('BR_BUH_MODEL_PROFILE_TABLE_PROVIDER'))
                ->configureValues(array_flip(Connector::getAllProviders()))
                ->addValidator(new \Bitrix\Main\ORM\Fields\Validators\EnumValidator())
                ->configureRequired(),

            (new Entity\StringField('MODEL'))
                ->configureTitle(Loc::getMessage('BR_BUH_MODEL_PROFILE_TABLE_MODEL'))
                ->configureNullable(),

            (new \Bitrix\Main\ORM\Fields\ArrayField('SETTINGS'))
                ->configureTitle(Loc::getMessage('BR_BUH_MODEL_PROFILE_TABLE_SETTINGS'))
                ->configureDefaultValue('')
                ->configureSerializationJson(),

            (new Entity\EnumField('API_PROTOCOL'))
                ->configureValues(['responses', 'chat_completion', 'custom'])
                ->configureDefaultValue('responses')
                ->configureNullable(false),

        ];
    }
}
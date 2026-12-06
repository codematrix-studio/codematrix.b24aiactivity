<?php

namespace Bestrank\BusinessAiHelper\Model;

use Bitrix\Main\Entity\DataManager;
use Bitrix\Main\ORM\Fields;
use Bitrix\Main\SystemException;
use Bitrix\Main\Localization\Loc;


class PromptTable extends DataManager
{
    /**
     * Returns DB table name for entity.
     *
     * @return string
     */
    public static function getTableName()
    {
        return 'b_br_business_ai_helper_prompt';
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
            (new Fields\IntegerField('ID'))
                ->configurePrimary()
                ->configureAutocomplete(),

            (new Fields\StringField('TITLE'))
                ->configureTitle(Loc::getMessage('BR_BUH_PROMPT_TABLE_TITLE'))
                ->configureNullable(),

            (new Fields\StringField('DESCRIPTION'))
                ->configureTitle(Loc::getMessage('BR_BUH_PROMPT_TABLE_DESCRIPTION'))
                ->configureNullable(),

            (new Fields\IntegerField('MODEL_ID'))
                ->configureTitle(Loc::getMessage('BR_BUH_PROMPT_TABLE_MODEL_ID'))
                ->configureNullable(),

            (new \Bitrix\Main\ORM\Fields\ArrayField('SETTINGS'))
                ->configureTitle(Loc::getMessage('BR_BUH_PROMPT_TABLE_SETTINGS'))
                ->configureDefaultValue('')
                ->configureSerializationPhp(),

            (new \Bitrix\Main\ORM\Fields\ArrayField('ADD_SETTINGS'))
                ->configureTitle(Loc::getMessage('BR_BUH_PROMPT_TABLE_ADD_SETTINGS'))
                ->configureDefaultValue('')
                ->configureSerializationPhp(),

            (new \Bitrix\Main\ORM\Fields\ArrayField('RESULT_SETTINGS'))
                ->configureTitle(Loc::getMessage('BR_BUH_PROMPT_TABLE_RESULT_SETTINGS'))
                ->configureDefaultValue('')
                ->configureSerializationPhp(),
        ];
    }
}
<?php

namespace Bestrank\BusinessAiHelper\Model;

use Bitrix\Main\Entity;
use Bitrix\Main\ORM\Fields\Relations\Reference;
use Bitrix\Main\ORM\Query\Join;
use Bitrix\Main\SystemException;
use Bitrix\Main\Type\DateTime;
use Bitrix\Main\UserTable;
use Bitrix\Main\Localization\Loc;

class HistoryTable extends Entity\DataManager
{

    /**
     * Returns DB table name for entity.
     * @return string
     */
    public static function getTableName(): string
    {
        return 'b_br_business_ai_helper_history';
    }

    /**
     * @throws SystemException
     */
    public static function getMap(): array
    {
        return [
            (new Entity\IntegerField('ID'))
                ->configurePrimary()
                ->configureAutocomplete(),

            (new Entity\IntegerField('MODEL_ID'))
                ->configureTitle(Loc::getMessage('BR_BUH_HISTORY_TABLE_MODEL_ID')),

            (new Entity\IntegerField('PROMPT_ID'))
                ->configureTitle(Loc::getMessage('BR_BUH_HISTORY_TABLE_PROMPT_ID')),

            (new Entity\IntegerField('CREATED_BY_ID'))
                ->configureTitle(Loc::getMessage('BR_BUH_HISTORY_TABLE_CREATED_BY_ID'))
                ->configureRequired(),

            (new Entity\DatetimeField('DATE_CREATE'))
                ->configureTitle(Loc::getMessage('BR_BUH_HISTORY_TABLE_DATE_CREATE'))
                ->configureDefaultValue(static fn(): DateTime => new DateTime()),

            (new Entity\TextField('REQUEST_TEXT', [
                'save_data_modification' => ['\Bitrix\Main\Text\Emoji', 'getSaveModificator'],
                'fetch_data_modification' => ['\Bitrix\Main\Text\Emoji', 'getFetchModificator'],
            ]))
                ->configureLong()
                ->configureRequired()
                ->configureTitle(Loc::getMessage('BR_BUH_HISTORY_TABLE_REQUEST_TEXT')),

            (new Entity\TextField('RESULT_TEXT', [
                'save_data_modification' => ['\Bitrix\Main\Text\Emoji', 'getSaveModificator'],
                'fetch_data_modification' => ['\Bitrix\Main\Text\Emoji', 'getFetchModificator'],
            ]))
                ->configureLong()
                ->configureNullable()
                ->configureTitle(Loc::getMessage('BR_BUH_HISTORY_TABLE_RESULT_TEXT')),

            (new Entity\TextField('ADDITIONAL_RESULT_TEXT', [
                'save_data_modification' => ['\Bitrix\Main\Text\Emoji', 'getSaveModificator'],
                'fetch_data_modification' => ['\Bitrix\Main\Text\Emoji', 'getFetchModificator'],
            ]))
                ->configureLong()
                ->configureNullable()
                ->configureTitle(Loc::getMessage('BR_BUH_HISTORY_TABLE_ADDITIONAL_RESULT_TEXT')),

//            (new Entity\BooleanField('IS_CORRECT'))
//                ->configureTitle(Loc::getMessage('BR_BUH_HISTORY_TABLE_IS_CORRECT'))
//                ->configureNullable()
//                ->configureValues("N", "Y"),

            (new Entity\IntegerField('PROMPT_TOKENS'))
                ->configureTitle(Loc::getMessage('BR_BUH_HISTORY_TABLE_PROMPT_TOKENS'))
                ->configureNullable(),

            (new Entity\IntegerField('COMPLETION_TOKENS'))
                ->configureTitle(Loc::getMessage('BR_BUH_HISTORY_TABLE_COMPLETION_TOKENS'))
                ->configureNullable(),

            (new Entity\IntegerField('TOTAL_TOKENS'))
                ->configureTitle(Loc::getMessage('BR_BUH_HISTORY_TABLE_TOTAL_TOKENS'))
                ->configureNullable(),

            (new Entity\IntegerField('EXECUTION_TIME'))
                ->configureTitle(Loc::getMessage('BR_BUH_HISTORY_TABLE_EXECUTION_TIME'))
                ->configureNullable(),

            (new Entity\StringField('ENDPOINT'))
                ->configureTitle(Loc::getMessage('BR_BUH_HISTORY_TABLE_ENDPOINT'))
                ->configureNullable(),

            (new Reference(
                'CREATED_BY_USER',
                UserTable::class,
                Join::on('this.CREATED_BY_ID', 'ref.ID')
            )),

            (new Reference(
                'MODEL_PROFILE',
                ModelProfileTable::class,
                Join::on('this.MODEL_ID', 'ref.ID')
            )),

            (new Reference(
                'PROMPT',
                PromptTable::class,
                Join::on('this.PROMPT_ID', 'ref.ID')
            ))
        ];
    }
}
<?php

namespace Bestrank\BusinessAiHelper\Model;

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields;
use Bitrix\Main\SystemException;

class JobParamsTable extends DataManager
{

    /**
     * Returns DB table name for entity.
     * @return string
     */
    public static function getTableName(): string
    {
        return 'b_br_business_ai_helper_job_params';
    }

    /**
     * @throws SystemException
     */
    public static function getMap(): array
    {
        return [
            (new Fields\IntegerField('ID'))
                ->configurePrimary()
                ->configureAutocomplete(),

            (new Fields\TextField('PARAMS', [
                'save_data_modification' => ['\Bitrix\Main\Text\Emoji', 'getSaveModificator'],
                'fetch_data_modification' => ['\Bitrix\Main\Text\Emoji', 'getFetchModificator'],
            ]))
                ->configureLong()
                ->configureRequired()
                ->configureTitle(Loc::getMessage('BR_BUH_JOB_PARAMS_TABLE_PARAMS')),
        ];
    }
}
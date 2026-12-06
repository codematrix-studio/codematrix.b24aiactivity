<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\Type\DateTime;

/**
 * Страницы, созданные агентом черновиками. Пока человек не опубликовал, это черновик агента.
 */
class DraftTable extends DataManager
{
    public static function getTableName()
    {
        return 'op_ag_draft';
    }

    public static function getMap()
    {
        return [
            (new IntegerField('ID'))->configurePrimary()->configureAutocomplete(),
            (new IntegerField('ELEMENT_ID'))->configureRequired(),
            (new IntegerField('IBLOCK_ID'))->configureRequired(),
            (new IntegerField('KEY_ID'))->configureDefaultValue(0),
            (new DatetimeField('CREATED_AT'))->configureDefaultValue(static fn() => new DateTime()),
        ];
    }
}

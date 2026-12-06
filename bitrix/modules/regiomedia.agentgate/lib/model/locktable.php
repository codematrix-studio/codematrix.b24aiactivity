<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\Type\DateTime;

/**
 * Адреса, заблокированные после серии неудачных попыток входа.
 */
class LockTable extends DataManager
{
    public static function getTableName()
    {
        return 'op_ag_lock';
    }

    public static function getMap()
    {
        return [
            (new IntegerField('ID'))->configurePrimary()->configureAutocomplete(),
            (new StringField('IP'))->configureRequired()->configureSize(45),
            (new DatetimeField('UNTIL'))->configureRequired(),
            (new IntegerField('FAILS'))->configureDefaultValue(0),
            (new DatetimeField('CREATED_AT'))->configureDefaultValue(static fn() => new DateTime()),
        ];
    }
}

<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;

/**
 * Счётчики лимитов: запросы за минуту и записи за сутки по каждому ключу.
 */
class CounterTable extends DataManager
{
    public static function getTableName()
    {
        return 'op_ag_counter';
    }

    public static function getMap()
    {
        return [
            (new IntegerField('ID'))->configurePrimary()->configureAutocomplete(),
            (new IntegerField('KEY_ID'))->configureRequired(),
            (new StringField('BUCKET'))->configureRequired()->configureSize(20),
            (new IntegerField('HITS'))->configureDefaultValue(0),
        ];
    }
}

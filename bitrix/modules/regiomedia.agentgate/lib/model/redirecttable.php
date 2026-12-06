<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\Type\DateTime;

/**
 * Переадресации 301, которые шлюз ставит сам, когда агент меняет адрес раздела
 * (код или место в дереве). Адрес — начало: всё, что лежало внутри старого
 * раздела, переезжает вместе с ним.
 */
class RedirectTable extends DataManager
{
    public static function getTableName()
    {
        return 'op_ag_redirect';
    }

    public static function getMap()
    {
        return [
            (new IntegerField('ID'))->configurePrimary()->configureAutocomplete(),
            (new StringField('SITE_ID'))->configureRequired()->configureSize(2),
            (new StringField('FROM_PATH'))->configureRequired()->configureSize(255),
            (new StringField('TO_PATH'))->configureRequired()->configureSize(255),
            (new IntegerField('SECTION_ID'))->configureDefaultValue(0),
            (new IntegerField('KEY_ID'))->configureDefaultValue(0),
            (new DatetimeField('CREATED_AT'))->configureDefaultValue(static fn() => new DateTime()),
        ];
    }
}

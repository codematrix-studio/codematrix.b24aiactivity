<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\Type\DateTime;

/**
 * Журнал: каждый вызов инструмента с ключом, адресом и итогом.
 */
class LogTable extends DataManager
{
    public const OK = 'ok';
    public const ERROR = 'error';   // агент ошибся, шлюз объяснил, что исправить
    public const DENIED = 'denied'; // запрос отклонён правами или лимитами

    public static function getTableName()
    {
        return 'op_ag_log';
    }

    public static function getMap()
    {
        return [
            (new IntegerField('ID'))->configurePrimary()->configureAutocomplete(),
            (new DatetimeField('CREATED_AT'))->configureDefaultValue(static fn() => new DateTime()),
            (new IntegerField('KEY_ID'))->configureDefaultValue(0),
            (new StringField('TOOL'))->configureSize(50),
            (new StringField('STATUS'))->configureSize(10),
            (new IntegerField('IBLOCK_ID'))->configureDefaultValue(0),
            (new IntegerField('ELEMENT_ID'))->configureDefaultValue(0),
            (new IntegerField('BACKUP_ID'))->configureDefaultValue(0),
            (new StringField('WRITE'))->configureSize(1)->configureDefaultValue('N'), // вызов что-то изменил на сайте
            (new StringField('SUMMARY'))->configureSize(500),
            (new StringField('IP'))->configureSize(45),
            (new IntegerField('MS'))->configureDefaultValue(0),
        ];
    }
}

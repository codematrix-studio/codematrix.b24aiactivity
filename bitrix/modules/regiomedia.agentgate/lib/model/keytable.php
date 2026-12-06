<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;
use Bitrix\Main\Type\DateTime;

/**
 * Ключи доступа агентов. Сам ключ не хранится — только его хэш.
 */
class KeyTable extends DataManager
{
    public static function getTableName()
    {
        return 'op_ag_key';
    }

    public static function getMap()
    {
        return [
            (new IntegerField('ID'))->configurePrimary()->configureAutocomplete(),
            (new StringField('NAME'))->configureRequired()->configureSize(100),
            (new StringField('KEY_HASH'))->configureRequired()->configureSize(64),
            (new StringField('KEY_PREFIX'))->configureSize(12), // начало ключа, чтобы отличать ключи в списке
            (new TextField('RULES')),                           // что разрешено: JSON
            (new StringField('ACTIVE'))->configureSize(1)->configureDefaultValue('Y'),
            (new DatetimeField('CREATED_AT'))->configureDefaultValue(static fn() => new DateTime()),
            (new DatetimeField('LAST_USED_AT'))->configureNullable(),
            (new StringField('LAST_IP'))->configureSize(45)->configureNullable(),
            (new DatetimeField('EXPIRES_AT'))->configureNullable(), // после этого срока ключ не принимается; пусто — без срока
            (new TextField('KNOWN_IPS'))->configureNullable(),      // адреса, с которых ключ уже использовался: JSON
            (new IntegerField('CLIENT_REF'))->configureNullable(),  // программа, если это подключение через окно согласия
        ];
    }
}

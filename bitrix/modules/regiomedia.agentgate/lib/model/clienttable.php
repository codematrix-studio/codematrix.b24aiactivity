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
 * Программы, которые подключаются через окно согласия (OAuth).
 */
class ClientTable extends DataManager
{
    public const REGISTERED = 'dcr'; // программа зарегистрировалась сама (RFC 7591)
    public const DOCUMENT = 'cimd';  // программа опознаётся документом по адресу

    public static function getTableName()
    {
        return 'op_ag_client';
    }

    public static function getMap()
    {
        return [
            (new IntegerField('ID'))->configurePrimary()->configureAutocomplete(),
            (new StringField('CLIENT_ID'))->configureRequired()->configureSize(255),
            (new StringField('KIND'))->configureSize(10),
            (new StringField('NAME'))->configureSize(255),
            (new TextField('REDIRECT_URIS')), // JSON
            (new DatetimeField('CREATED_AT'))->configureDefaultValue(static fn() => new DateTime()),
            (new DatetimeField('FETCHED_AT'))->configureNullable(),
        ];
    }
}

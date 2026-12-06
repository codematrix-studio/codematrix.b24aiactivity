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
 * Временные пропуска OAuth: коды согласия, пропуска доступа и продления.
 * Хранятся только хэши.
 */
class TokenTable extends DataManager
{
    public const CODE = 'code';
    public const ACCESS = 'access';
    public const REFRESH = 'refresh';

    public static function getTableName()
    {
        return 'op_ag_token';
    }

    public static function getMap()
    {
        return [
            (new IntegerField('ID'))->configurePrimary()->configureAutocomplete(),
            (new StringField('KIND'))->configureRequired()->configureSize(10),
            (new StringField('HASH'))->configureRequired()->configureSize(64),
            (new IntegerField('KEY_ID'))->configureRequired(),     // подключение (строка таблицы ключей) с правами
            (new IntegerField('CLIENT_REF'))->configureRequired(), // программа
            (new DatetimeField('EXPIRES_AT'))->configureRequired(),
            (new StringField('USED'))->configureSize(1)->configureDefaultValue('N'),
            (new TextField('DATA'))->configureNullable(),          // для кода: адрес возврата, проверочная строка, ресурс
            (new DatetimeField('CREATED_AT'))->configureDefaultValue(static fn() => new DateTime()),
        ];
    }
}

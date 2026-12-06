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
 * Поля поиска для страниц, которые не являются элементами инфоблока:
 * главная, списки разделов, отдельные страницы сайта. Ключ — адрес страницы.
 */
class SeoTable extends DataManager
{
    public static function getTableName()
    {
        return 'op_ag_seo';
    }

    public static function getMap()
    {
        return [
            (new IntegerField('ID'))->configurePrimary()->configureAutocomplete(),
            (new StringField('SITE_ID'))->configureRequired()->configureSize(2),
            (new StringField('PATH_HASH'))->configureRequired()->configureSize(32),
            (new StringField('PATH'))->configureRequired()->configureSize(255),
            (new TextField('TITLE'))->configureNullable(),
            (new TextField('DESCRIPTION'))->configureNullable(),
            (new TextField('H1'))->configureNullable(),
            (new StringField('CANONICAL'))->configureSize(255)->configureNullable(),
            (new IntegerField('KEY_ID'))->configureDefaultValue(0),
            (new DatetimeField('UPDATED_AT'))->configureDefaultValue(static fn() => new DateTime()),
        ];
    }
}

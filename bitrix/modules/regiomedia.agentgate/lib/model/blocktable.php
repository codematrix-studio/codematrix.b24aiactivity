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
 * Библиотека блоков темы: готовые куски разметки (аккордеон, врезка, список с
 * иконками…), которые агенту можно вставлять в тексты. Найдены на страницах
 * оформления темы, в текстах сайта или взяты из готового набора модуля.
 * Разрешает их агенту владелец.
 */
class BlockTable extends DataManager
{
    public const SOURCE_PAGE = 'page';     // страница оформления на сайте
    public const SOURCE_BUNDLE = 'bundle'; // готовый набор модуля для известной темы
    public const SOURCE_TEXTS = 'texts';   // повторяется в текстах сайта

    public static function getTableName()
    {
        return 'op_ag_block';
    }

    public static function getMap()
    {
        return [
            (new IntegerField('ID'))->configurePrimary()->configureAutocomplete(),
            (new StringField('CODE'))->configureRequired()->configureSize(80),
            (new StringField('NAME'))->configureRequired()->configureSize(255),
            (new StringField('SOURCE'))->configureRequired()->configureSize(10),
            (new StringField('FROM_URL'))->configureSize(255)->configureDefaultValue(''),
            (new TextField('HTML'))->configureRequired(),
            (new TextField('CLASSES'))->configureNullable(),
            (new StringField('ALLOWED'))->configureSize(1)->configureDefaultValue('N'),
            (new StringField('SCRIPTS'))->configureSize(1)->configureDefaultValue('N'),
            (new TextField('NOTE'))->configureNullable(),
            (new IntegerField('SORT'))->configureDefaultValue(500),
            (new DatetimeField('UPDATED_AT'))->configureDefaultValue(static fn() => new DateTime()),
        ];
    }
}

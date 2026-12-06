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
 * Копии страниц, снятые перед правкой. По копии страница возвращается как была.
 */
class BackupTable extends DataManager
{
    public const UPDATE = 'update';     // перед правкой полей
    public const ACTIVE = 'active';     // перед включением или выключением
    public const ROLLBACK = 'rollback'; // перед откатом: откат тоже можно откатить

    // чья это копия
    public const ELEMENT = 'element'; // страница (элемент инфоблока)
    public const SECTION = 'section'; // раздел
    public const SEO = 'seo';         // поля поиска страницы по адресу
    public const REDIRECT = 'redirect'; // точная переадресация с адреса
    public const INCLUDE = 'include';   // включаемая область (файл)
    public const PRICE = 'price';       // цены товара или предложения
    public const DISCOUNT = 'discount'; // правило корзины
    public const MAIL = 'mail';         // почтовый шаблон
    public const COUPON = 'coupon';     // выданные купоны: откат их выключает
    public const FORM = 'form';         // надписи веб-формы

    public static function getTableName()
    {
        return 'op_ag_backup';
    }

    public static function getMap()
    {
        return [
            (new IntegerField('ID'))->configurePrimary()->configureAutocomplete(),
            (new DatetimeField('CREATED_AT'))->configureDefaultValue(static fn() => new DateTime()),
            (new IntegerField('KEY_ID'))->configureDefaultValue(0),
            (new IntegerField('IBLOCK_ID'))->configureRequired(),
            (new IntegerField('ELEMENT_ID'))->configureRequired(),
            (new StringField('KIND'))->configureSize(10),
            (new StringField('TARGET'))->configureSize(10)->configureNullable(), // пусто у копий прежних версий — это страница
            (new StringField('BATCH'))->configureSize(20)->configureNullable(),  // пакет, в составе которого снята копия
            (new TextField('DATA'))->configureLong(), // состояние страницы: JSON
        ];
    }
}

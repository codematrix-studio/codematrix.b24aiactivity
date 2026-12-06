<?
/**
 * Created by @just_kiryushka
 * mitup.ru
 */

namespace Mitup\Ai\Orm;

use Bitrix\Main\Entity;

class ModalUniquenessTable extends Entity\DataManager
{
    public static function getTableName()
    {
        return 'mitup_ai_modal_uniqueness';
    }

    public static function getUfId()
    {
        return 'MITUP_AI_MODAL_UNIQUENESS';
    }

    public static function getMap()
    {
        return [
            new Entity\IntegerField('ID', [
                'primary' => true,
                'autocomplete' => true,
            ]),
            new Entity\IntegerField('ID_IBLOCK', [
                'required' => true,
            ]),
            new Entity\IntegerField('ID_ELEMENT', [
                'required' => true,
            ]),
            new Entity\StringField('TYPE', [
                'required' => true,
                'size' => 16,
            ]),
            new Entity\TextField('TEXT', [
                'required' => true,
            ]),
            new Entity\StringField('API_UUID', [
                'required' => false,
                'size' => 255,
            ]),
            new Entity\FloatField('UNIQUE_PERCENT', [
                'required' => false,
            ]),
            new Entity\TextField('JSON_DATA', [
                'required' => false,
            ]),
            new Entity\IntegerField('STATUS_ID', [
                'required' => false,
            ]),
            new Entity\TextField('ERROR', [
                'required' => false,
            ]),
            (new Entity\DatetimeField('DATE_CREATED', [
                'required' => true,
                'default_value' => new \Bitrix\Main\Type\Datetime,
            ]))->configureNullable(),
            new Entity\IntegerField('USER_CREATED', [
                'required' => false,
            ]),
            new Entity\StringField('ID_TASK', [
                'required' => false,
                'size' => 50,
            ]),
        ];
    }

    public static function createTable()
    {
        $connection = \Bitrix\Main\Application::getInstance()->getConnection();

        if (!$connection->isTableExists(static::getTableName())) {
            static::getEntity()->createDbTable();
            return true;
        } else {
            return false;
        }
    }

    public static function dropTable()
    {
        $connection = \Bitrix\Main\Application::getInstance()->getConnection();

        $connection->dropTable(static::getTableName());
        return true;
    }
}


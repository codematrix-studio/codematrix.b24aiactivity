<?php
/**
 * Created by @just_kiryushka
 * mitup.ru
 */

namespace Mitup\Ai\Orm;

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;
use Bitrix\Main\Type\DateTime;

Loc::loadMessages(__FILE__);

/**
 * Class CustomQueryTable
 * 
 * Table for storing arbitrary requests to AI
 *
 * @package Mitup\Ai\Orm
 */
class CustomQueryTable extends DataManager
{
    /**
     * Returns DB table name for entity.
     */
    public static function getTableName(): string
    {
        return 'mitup_ai_custom_query';
    }

    /**
     * Returns entity map definition.
     */
    public static function getMap(): array
    {
        return [
            new IntegerField(
                'ID',
                [
                    'primary' => true,
                    'autocomplete' => true,
                ]
            ),
            new StringField(
                'MODEL',
                [
                    'validation' => [__CLASS__, 'validateModel'],
                    'size' => 100
                ]
            ),
            new TextField(
                'QUERY_TEXT',
                [
                    'validation' => [__CLASS__, 'validateQueryText'],
                ]
            ),
            new TextField(
                'RESULT_TEXT',
                [
                    'required' => false
                ]
            ),
            new IntegerField(
                'STATUS_ID',
                [
                    'default' => 0
                ]
            ),
            new DatetimeField(
                'DATE_CREATED',
                [
                    'default' => function() {
                        return new DateTime();
                    }
                ]
            ),
            new DatetimeField(
                'DATE_UPDATED',
                [
                    'required' => false
                ]
            ),
            new IntegerField(
                'USER_CREATED',
                [
                    'default' => 0,
                ]
            ),
            (new StringField(
                'THINKING',
                [
                    'required' => false,
                    'size' => 1,
                ]
            ))->configureNullable(),
            (new StringField(
                'WEB_SEARCH',
                [
                    'required' => false,
                    'size' => 1,
                ]
            ))->configureNullable(),
        ];
    }

    /**
     * Returns validators for MODEL field.
     */
    public static function validateModel(): array
    {
        return [
            function($value) {
                if (empty($value)) {
                    return Loc::getMessage('MITUP_AI_CUSTOM_QUERY_ENTITY_MODEL_EMPTY_ERROR');
                }
                return true;
            }
        ];
    }

    /**
     * Returns validators for QUERY_TEXT field.
     */
    public static function validateQueryText(): array
    {
        return [
            function($value) {
                if (empty(trim($value))) {
                    return Loc::getMessage('MITUP_AI_CUSTOM_QUERY_ENTITY_QUERY_TEXT_EMPTY_ERROR');
                }
                if (strlen($value) > 10000) {
                    return Loc::getMessage('MITUP_AI_CUSTOM_QUERY_ENTITY_QUERY_TEXT_LENGTH_ERROR');
                }
                return true;
            }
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

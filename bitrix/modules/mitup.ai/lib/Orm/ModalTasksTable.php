<?
/**
 * Created by @just_kiryushka
 * mitup.ru
 */

namespace Mitup\Ai\Orm;

use \Bitrix\Main\Localization\Loc;
use \Bitrix\Main\Loader;
use \Bitrix\Main\Entity;

class ModalTasksTable extends Entity\DataManager
{
    public static function getTableName()
    {
        return 'mitup_ai_modal_tasks';
    }

    public static function getUfId()
    {
        return 'MITUP_AI_MODAL_TASKS';
    }

    public static function getMap()
    {
        return [
            new Entity\IntegerField('ID', [
                'primary' => true,
                'autocomplete' => true,
            ]),
            new Entity\StringField('MODEL', [
                'required' => false,
                'size' => 255,
            ]),
            new Entity\TextField('SOURCE', [
                'required' => false,
            ]),
            new Entity\TextField('PROMPT', [
                'required' => false,
            ]),
            new Entity\TextField('HTML', [
                'required' => false,
            ]),
            new Entity\BooleanField('AUTO_SET', [
                'values' => ['0', '1'],
                'default_value' => '0',
            ]),
            new Entity\StringField('AUTO_SET_FIELD', [
                'required' => false,
                'size' => 255,
            ]),
            new Entity\BooleanField('GENERATE_EMPTY_ONLY', [
                'values' => ['0', '1'],
                'default_value' => '0',
            ]),
            new Entity\BooleanField('FILL_ALT_TITLE', [
                'values' => ['0', '1'],
                'default_value' => '0',
            ]),
            (new Entity\StringField('THINKING', [
                'required' => false,
                'size' => 1,
            ]))->configureNullable(),
            (new Entity\StringField('WEB_SEARCH', [
                'required' => false,
                'size' => 1,
            ]))->configureNullable(),
            new Entity\IntegerField('STATUS_ID', [
                'required' => false,
            ]),
            (new Entity\DatetimeField('DATE_CREATED', [
                'required' => true,
                'default_value' => new \Bitrix\Main\Type\Datetime,
            ]))->configureNullable(),
            new Entity\IntegerField('USER_CREATED', [
                'required' => false,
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

    /**
     * Удаляет задание и все связанные записи mitup_ai_modal_tasks_element.
     * @param int $taskId ID задания
     * @return \Bitrix\Main\ORM\Data\DeleteResult
     */
    public static function deleteWithElements(int $taskId)
    {
        $elementErrors = ModalTasksElementTable::deleteAllByTaskId($taskId);
        $taskDeleteResult = static::delete($taskId);

        if (!empty($elementErrors)) {
            foreach ($elementErrors as $message) {
                $taskDeleteResult->addError(new Entity\EntityError($message));
            }
        }

        return $taskDeleteResult;
    }
}
?>
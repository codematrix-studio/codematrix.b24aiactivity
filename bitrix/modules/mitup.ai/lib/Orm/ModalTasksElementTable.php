<?
/**
 * Created by @just_kiryushka
 * mitup.ru
 */

namespace Mitup\Ai\Orm;

use Bitrix\Main\Entity;

class ModalTasksElementTable extends Entity\DataManager
{
    public static function getTableName()
    {
        return 'mitup_ai_modal_tasks_element';
    }

    public static function getUfId()
    {
        return 'MITUP_AI_MODAL_TASKS_ELEMENT';
    }

    public static function getMap()
    {
        return [
            new Entity\IntegerField('ID', [
                'primary' => true,
                'autocomplete' => true,
            ]),
            new Entity\IntegerField('ID_TASK', [
                'required' => true,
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
            new Entity\TextField('RESULT', [
                'required' => false,
            ]),
            new Entity\StringField('RESULT_TYPE', [
                'required' => false,
                'size' => 16,
            ]),
            new Entity\TextField('ERROR', [
                'required' => false,
            ]),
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
            new Entity\StringField('API_TASK_ID', [
                'required' => false,
                'size' => 255,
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
     * Удаляет файлы из RESULT (изображения в uploads модуля).
     * @param array $element Строка таблицы с ключом RESULT
     */
    public static function deleteResultFilesFromRow(array $element): void
    {
        $resultStr = (string)($element['RESULT'] ?? '');
        if ($resultStr === '') {
            return;
        }

        $paths = array_values(array_filter(array_map('trim', explode(',', $resultStr))));
        foreach ($paths as $rel) {
            if ($rel === '') {
                continue;
            }
            if ($rel[0] !== '/') {
                $rel = '/' . $rel;
            }
            if (!preg_match('#^/bitrix/modules/mitup\.ai/uploads/#', $rel)) {
                continue;
            }
            $abs = $_SERVER['DOCUMENT_ROOT'] . $rel;
            if (file_exists($abs)) {
                @unlink($abs);
            }
        }
    }

    /**
     * Удаляет все элементы задания по ID_TASK.
     * @param int $taskId ID задания в mitup_ai_modal_tasks
     * @return array Сообщения об ошибках удаления строк
     */
    public static function deleteAllByTaskId(int $taskId): array
    {
        $errors = [];
        $rows = static::getList([
            'filter' => ['ID_TASK' => $taskId],
            'select' => ['ID', 'RESULT'],
        ]);

        while ($row = $rows->fetch()) {
            static::deleteResultFilesFromRow($row);
            $deleteResult = static::delete($row['ID']);
            if (!$deleteResult->isSuccess()) {
                $errors = array_merge($errors, $deleteResult->getErrorMessages());
            }
        }

        return $errors;
    }
}
<?
/**
 * Created by @just_kiryushka
 * mitup.ru
 */

namespace Mitup\Ai\Orm;

use \Bitrix\Main\Localization\Loc;
use \Bitrix\Main\Entity;

class PromptTemplatesTable extends Entity\DataManager
{
    public static function getTableName()
    {
        return 'mitup_ai_prompt_templates';
    }

    public static function getUfId()
    {
        return 'MITUP_AI_PROMPT_TEMPLATES';
    }

    public static function getMap()
    {
        return [
            new Entity\IntegerField('ID', [
                'primary' => true,
                'autocomplete' => true,
            ]),
            new Entity\StringField('NAME', [
                'required' => true,
                'size' => 255,
                'title' => Loc::getMessage('MITUP_AI_TEMPLATE_NAME'),
            ]),
            new Entity\TextField('DESCRIPTION', [
                'required' => false, // Опциональное поле
                'title' => Loc::getMessage('MITUP_AI_TEMPLATE_DESCRIPTION'),
            ]),
            new Entity\StringField('MODEL', [
                'required' => false,
                'size' => 255,
                'title' => 'MODEL',
            ]),
            new Entity\TextField('TEMPLATE', [
                'required' => true,
                'title' => Loc::getMessage('MITUP_AI_TEMPLATE_CONTENT'),
            ]),
            new Entity\DatetimeField('DATE_CREATED', [
                'required' => true,
                'default_value' => new \Bitrix\Main\Type\Datetime,
            ]),
            new Entity\IntegerField('USER_CREATED', [
                'required' => true,
                'title' => Loc::getMessage('MITUP_AI_USER_CREATED'),
            ]),
            new Entity\StringField('ACTIVE', [
                'required' => true,
                'size' => 1,
                'default_value' => 'Y',
                'values' => ['Y', 'N'],
                'title' => Loc::getMessage('MITUP_AI_ACTIVE'),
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

    public static function installDefaultTemplates()
    {
        $existingTemplatesCount = static::getCount();
        
        if ($existingTemplatesCount > 0) {
            return true;
        }

        self::ensureModelColumn();

        $templates = [
            [
                'NAME' => 'Генерация Title',
                'MODEL' => 'deepseek-flash',
                'DESCRIPTION' => 'Используется для генерации мета-заголовка.',
                'TEMPLATE' => 'Сгенерируй один мета-заголовок для страницы с названием «{{NAME}}» длиной до 500 символов.'
            ],
            [
                'NAME' => 'Генерация Description',
                'MODEL' => 'deepseek-flash',
                'DESCRIPTION' => 'Используется для генерации мета-описания.',
                'TEMPLATE' => 'Сгенерируй одно мета-описание для страницы с названием «{{NAME}}» длиной до 160 символов.'
            ],
            [
                'NAME' => 'Генерация Описания',
                'MODEL' => 'deepseek-flash',
                'DESCRIPTION' => '',
                'TEMPLATE' => 'Сгенерируй одно описание для страницы с названием «{{NAME}}» длиной до 1000 символов.'
            ],
            [
                'NAME' => 'Генерация Анонса',
                'MODEL' => 'deepseek-flash',
                'DESCRIPTION' => '',
                'TEMPLATE' => 'Сгенерируй один анонс для статьи с названием «{{NAME}}» длиной до 500 символов.'
            ],
            [
                'NAME' => 'Генерация Отзыва',
                'MODEL' => 'deepseek-flash',
                'DESCRIPTION' => '',
                'TEMPLATE' => 'Сгенерируй один отзыв о продукте или услуге с названием «{{NAME}}» длиной до 300 символов.'
            ],
            [
                'NAME' => 'Генерация Изображения',
                'MODEL' => 'deepseek-flash',
                'DESCRIPTION' => '',
                'TEMPLATE' => 'Нарисуй изображение товара по его названию {{NAME}}'
            ]
        ];

        global $USER;
        $userId = $USER && $USER->GetID() ? $USER->GetID() : 1;

        foreach ($templates as $template) {
            try {
                static::add([
                    'NAME' => $template['NAME'],
                    'DESCRIPTION' => $template['DESCRIPTION'],
                    'MODEL' => $template['MODEL'],
                    'TEMPLATE' => $template['TEMPLATE'],
                    'DATE_CREATED' => new \Bitrix\Main\Type\DateTime(),
                    'USER_CREATED' => $userId,
                    'ACTIVE' => 'Y'
                ]);
            } catch (\Exception $e) {
                error_log("Mitup.AI: Ошибка создания шаблона '{$template['NAME']}': " . $e->getMessage());
                return false;
            }
        }

        return true;
    }

    public static function ensureModelColumn(): void
    {
        $connection = \Bitrix\Main\Application::getInstance()->getConnection();
        $tableName = static::getTableName();
        if (!$connection->isTableExists($tableName)) {
            return;
        }
        $fields = $connection->getTableFields($tableName);
        if (!isset($fields['MODEL'])) {
            $connection->queryExecute("ALTER TABLE `{$tableName}` ADD `MODEL` varchar(255) NULL");
        }
    }
}
?>
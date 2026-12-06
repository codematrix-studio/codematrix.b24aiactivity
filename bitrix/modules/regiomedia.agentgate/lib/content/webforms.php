<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Regiomedia\AgentGate\Access\Key;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\ToolError;

/**
 * Тексты веб-форм сайта шлюза: название, описание, надпись на кнопке, вопросы
 * и варианты ответов в списках.
 *
 * Заявки посетителей (результаты форм) шлюз не читает и не отдаёт: это персональные
 * данные. Строение формы — поля, обязательность, проверки, почтовые шаблоны, права —
 * агент не меняет, только видимые посетителю надписи. Пишем прямо в таблицы модуля:
 * CForm::Set пересобирает почтовые события и права формы, а нам нужны только тексты.
 */
final class WebForms
{
    /** Типы ответов, у которых подпись видна посетителю как вариант выбора. */
    private const CHOICE = ['radio', 'checkbox', 'dropdown', 'multiselect'];

    public static function available(): bool
    {
        return Loader::includeModule('form') && Application::getConnection()->isTableExists('b_form');
    }

    /** Формы, привязанные к сайту шлюза. */
    public static function list(): array
    {
        self::requireModule();
        $connection = Application::getConnection();
        $site = "'" . $connection->getSqlHelper()->forSql(Config::siteId()) . "'";
        $rows = $connection->query(
            'SELECT f.ID, f.NAME, f.SID, f.BUTTON, (SELECT COUNT(*) FROM b_form_field q WHERE q.FORM_ID = f.ID AND q.ADDITIONAL = \'N\') AS QUESTIONS'
            . ' FROM b_form f INNER JOIN b_form_2_site s ON s.FORM_ID = f.ID'
            . " WHERE s.SITE_ID = {$site} ORDER BY f.C_SORT, f.ID"
        );
        $list = [];
        while ($row = $rows->fetch()) {
            $list[] = ['id' => (int) $row['ID'], 'code' => (string) $row['SID'], 'name' => (string) $row['NAME'], 'button' => (string) $row['BUTTON'], 'questions' => (int) $row['QUESTIONS']];
        }
        return $list;
    }

    /** Форма с текстами; только формы сайта шлюза. */
    public static function get(int $id): array
    {
        self::requireModule();
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $row = $connection->query('SELECT ID, SID, NAME, BUTTON, DESCRIPTION, DESCRIPTION_TYPE FROM b_form WHERE ID = ' . $id)->fetch();
        $onSite = $row && $connection->query('SELECT FORM_ID FROM b_form_2_site WHERE FORM_ID = ' . $id . " AND SITE_ID = '" . $helper->forSql(Config::siteId()) . "'")->fetch();
        if (!$onSite) {
            throw new ToolError('Веб-формы № ' . $id . ' у сайта шлюза нет. Список — forms_list.');
        }
        $questions = [];
        foreach ($connection->query('SELECT ID, SID, TITLE, TITLE_TYPE, REQUIRED, ACTIVE FROM b_form_field WHERE FORM_ID = ' . $id . " AND ADDITIONAL = 'N' ORDER BY C_SORT, ID")->fetchAll() as $field) {
            $questions[(int) $field['ID']] = [
                'id' => (int) $field['ID'],
                'code' => (string) $field['SID'],
                'title' => (string) $field['TITLE'],
                'html' => $field['TITLE_TYPE'] === 'html',
                'required' => $field['REQUIRED'] === 'Y',
                'active' => $field['ACTIVE'] === 'Y',
                'type' => '',
                'options' => [],
            ];
        }
        if ($questions) {
            $answers = $connection->query('SELECT ID, FIELD_ID, MESSAGE, FIELD_TYPE, ACTIVE FROM b_form_answer WHERE FIELD_ID IN (' . implode(',', array_keys($questions)) . ') ORDER BY C_SORT, ID');
            while ($answer = $answers->fetch()) {
                $fieldId = (int) $answer['FIELD_ID'];
                $type = (string) $answer['FIELD_TYPE'];
                if ($questions[$fieldId]['type'] === '') {
                    $questions[$fieldId]['type'] = $type;
                }
                if (in_array($type, self::CHOICE, true)) {
                    $questions[$fieldId]['options'][(int) $answer['ID']] = ['id' => (int) $answer['ID'], 'text' => (string) $answer['MESSAGE'], 'active' => $answer['ACTIVE'] === 'Y'];
                }
            }
        }
        $form = [
            'id' => $id,
            'code' => (string) $row['SID'],
            'name' => (string) $row['NAME'],
            'button' => (string) $row['BUTTON'],
            'description' => (string) $row['DESCRIPTION'],
            'description_html' => $row['DESCRIPTION_TYPE'] === 'html',
            'questions' => $questions,
        ];
        $form['version'] = substr(sha1(json_encode(self::texts($form), JSON_UNESCAPED_UNICODE)), 0, 16);
        return $form;
    }

    public static function view(array $form): array
    {
        $questions = [];
        foreach ($form['questions'] as $question) {
            $item = ['id' => $question['id'], 'code' => $question['code'], 'title' => $question['title'], 'title_is_html' => $question['html'], 'type' => $question['type'], 'required' => $question['required']];
            if (!$question['active']) {
                $item['active'] = false;
            }
            if ($question['options']) {
                $item['options'] = array_values(array_map(static fn($o) => ['id' => $o['id'], 'text' => $o['text']] + ($o['active'] ? [] : ['active' => false]), $question['options']));
            }
            $questions[] = $item;
        }
        return [
            'id' => $form['id'],
            'code' => $form['code'],
            'name' => $form['name'],
            'button' => $form['button'],
            'description' => $form['description'],
            'description_is_html' => $form['description_html'],
            'questions' => $questions,
            'version' => $form['version'],
            'how' => 'Меняются только надписи: name, button, description, questions ({"номер вопроса": "текст вопроса"}) и options ({"номер варианта": "подпись"}, только у списков, флажков и переключателей). Поля, обязательность, проверки и письма формы шлюз не меняет. Заявки посетителей не показываются.',
        ];
    }

    /** Проверка правки. Ничего не меняет. */
    public static function plan(Key $key, array $form, array $input): array
    {
        $plan = ['errors' => [], 'warnings' => [], 'changes' => [], 'write' => ['form' => [], 'fields' => [], 'answers' => []]];
        $line = static function ($value, string $what, int $max) use (&$plan): ?string {
            if (!is_string($value)) {
                $plan['errors'][] = $what . ': ожидается строка.';
                return null;
            }
            if (trim($value) === '') {
                $plan['errors'][] = $what . ': пустым быть не может.';
            } elseif (preg_match('/[\r\n]/', $value)) {
                $plan['errors'][] = $what . ': без переносов строк.';
            } elseif (preg_match('/[<>]/', $value)) {
                $plan['errors'][] = $what . ': без HTML и знаков «<», «>».';
            } elseif (mb_strlen($value) > $max) {
                $plan['errors'][] = $what . ': длиннее ' . $max . ' знаков.';
            } else {
                return $value;
            }
            return null;
        };
        $rich = static function ($value, bool $html, string $what, string $current, bool $allowEmpty) use (&$plan, $key): ?string {
            if (!is_string($value)) {
                $plan['errors'][] = $what . ': ожидается строка.';
                return null;
            }
            if (!$allowEmpty && trim($value) === '') {
                $plan['errors'][] = $what . ': пустым быть не может.';
                return null;
            }
            if (strpos($value, '<?') !== false || strpos($value, '?>') !== false || stripos($value, '<%') !== false) {
                $plan['errors'][] = $what . ': «<?», «?>» и «<%» недопустимы.';
                return null;
            }
            if (mb_strlen($value) > 5000) {
                $plan['errors'][] = $what . ': длиннее 5000 знаков.';
                return null;
            }
            if ($html) {
                $problems = Sanitizer::problems($value, $key, $current);
                foreach ($problems as $problem) {
                    $plan['errors'][] = $what . ': ' . $problem;
                }
                return $problems ? null : $value;
            }
            if ($value !== strip_tags($value)) {
                $plan['errors'][] = $what . ': здесь текст без HTML — теги посетитель увидит как есть.';
                return null;
            }
            return $value;
        };
        $change = static function (string $field, string $before, string $after) use (&$plan): void {
            $plan['changes'][] = ['field' => $field, 'before' => mb_substr($before, 0, 300), 'after' => mb_substr($after, 0, 300)];
        };

        foreach (['name' => ['NAME', 'название формы', 'Название формы'], 'button' => ['BUTTON', 'надпись на кнопке', 'Надпись на кнопке']] as $arg => [$column, $title, $label]) {
            if (array_key_exists($arg, $input)) {
                $value = $line($input[$arg], $label, 255);
                if ($value !== null && $value !== $form[$arg]) {
                    $plan['write']['form'][$column] = $value;
                    $change($title, $form[$arg], $value);
                }
            }
        }
        if (array_key_exists('description', $input)) {
            $value = $rich($input['description'], $form['description_html'], 'Описание формы', $form['description'], true);
            if ($value !== null && $value !== $form['description']) {
                $plan['write']['form']['DESCRIPTION'] = $value;
                $change('описание формы', $form['description'], $value);
                if (trim($value) === '' && trim($form['description']) !== '') {
                    $plan['warnings'][] = 'Описание формы станет пустым.';
                }
            }
        }
        foreach ((array) ($input['questions'] ?? []) as $fieldId => $title) {
            $fieldId = (int) $fieldId;
            $question = $form['questions'][$fieldId] ?? null;
            if (!$question) {
                $plan['errors'][] = 'Вопроса № ' . $fieldId . ' в этой форме нет.';
                continue;
            }
            $value = $rich($title, $question['html'], 'Вопрос № ' . $fieldId, $question['title'], false);
            if ($value !== null && $value !== $question['title']) {
                $plan['write']['fields'][$fieldId] = $value;
                $change('вопрос № ' . $fieldId . ($question['code'] !== '' ? ' (' . $question['code'] . ')' : ''), $question['title'], $value);
            }
        }
        $options = [];
        foreach ($form['questions'] as $question) {
            foreach ($question['options'] as $answerId => $option) {
                $options[$answerId] = $option + ['question' => $question['id']];
            }
        }
        foreach ((array) ($input['options'] ?? []) as $answerId => $text) {
            $answerId = (int) $answerId;
            if (!isset($options[$answerId])) {
                $plan['errors'][] = 'Варианта № ' . $answerId . ' в этой форме нет (менять можно подписи вариантов в списках, флажках и переключателях).';
                continue;
            }
            $value = $line($text, 'Вариант № ' . $answerId, 255);
            if ($value !== null && $value !== $options[$answerId]['text']) {
                $plan['write']['answers'][$answerId] = $value;
                $change('вариант № ' . $answerId . ' вопроса № ' . $options[$answerId]['question'], $options[$answerId]['text'], $value);
            }
        }
        if (!array_intersect(['name', 'button', 'description', 'questions', 'options'], array_keys($input))) {
            $plan['errors'][] = 'Передайте name, button, description, questions или options.';
        }
        if (array_key_exists('name', $input) || $plan['write']['answers']) {
            $plan['warnings'][] = 'Если на форму настроены письма или выгрузка в CRM, проверьте их: подписи вариантов попадают в письма как есть.';
        }
        return $plan;
    }

    public static function hasWrite(array $plan): bool
    {
        return (bool) ($plan['write']['form'] || $plan['write']['fields'] || $plan['write']['answers']);
    }

    public static function save(int $formId, array $write): void
    {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $now = $helper->getCurrentDateTimeFunction();
        $set = static function (array $columns) use ($helper): string {
            return implode(', ', array_map(static fn($column, $value) => $helper->quote($column) . " = '" . $helper->forSql((string) $value) . "'", array_keys($columns), $columns));
        };
        if ($write['form'] ?? []) {
            $connection->queryExecute('UPDATE b_form SET ' . $set($write['form']) . ", TIMESTAMP_X = {$now} WHERE ID = " . $formId);
        }
        foreach ((array) ($write['fields'] ?? []) as $fieldId => $title) {
            $connection->queryExecute('UPDATE b_form_field SET ' . $set(['TITLE' => $title]) . ", TIMESTAMP_X = {$now} WHERE ID = " . (int) $fieldId . ' AND FORM_ID = ' . $formId);
        }
        foreach ((array) ($write['answers'] ?? []) as $answerId => $text) {
            $connection->queryExecute(
                'UPDATE b_form_answer SET ' . $set(['MESSAGE' => $text]) . ", TIMESTAMP_X = {$now} WHERE ID = " . (int) $answerId
                . ' AND FIELD_ID IN (SELECT ID FROM (SELECT ID FROM b_form_field WHERE FORM_ID = ' . $formId . ') f)'
            );
        }
        // компонент формы кэширует её по тегу
        if (defined('BX_COMP_MANAGED_CACHE')) {
            Application::getInstance()->getTaggedCache()->clearByTag('form_' . $formId);
        }
    }

    public static function snapshot(array $form): array
    {
        return ['ID' => $form['id'], 'SITE_ID' => Config::siteId()] + self::texts($form);
    }

    public static function restore(array $snapshot): void
    {
        $form = self::get((int) ($snapshot['ID'] ?? 0));
        $write = ['form' => [], 'fields' => [], 'answers' => []];
        foreach (['NAME', 'BUTTON', 'DESCRIPTION'] as $column) {
            if (isset($snapshot['FORM'][$column])) {
                $write['form'][$column] = (string) $snapshot['FORM'][$column];
            }
        }
        foreach ((array) ($snapshot['FIELDS'] ?? []) as $fieldId => $title) {
            if (isset($form['questions'][(int) $fieldId])) {
                $write['fields'][(int) $fieldId] = (string) $title;
            }
        }
        $answers = [];
        foreach ($form['questions'] as $question) {
            $answers += $question['options'];
        }
        foreach ((array) ($snapshot['ANSWERS'] ?? []) as $answerId => $text) {
            if (isset($answers[(int) $answerId])) {
                $write['answers'][(int) $answerId] = (string) $text;
            }
        }
        self::save($form['id'], $write);
    }

    /** Все надписи формы, которые шлюз может поменять. */
    private static function texts(array $form): array
    {
        $fields = [];
        $answers = [];
        foreach ($form['questions'] as $question) {
            $fields[$question['id']] = $question['title'];
            foreach ($question['options'] as $option) {
                $answers[$option['id']] = $option['text'];
            }
        }
        return ['FORM' => ['NAME' => $form['name'], 'BUTTON' => $form['button'], 'DESCRIPTION' => $form['description']], 'FIELDS' => $fields, 'ANSWERS' => $answers];
    }

    private static function requireModule(): void
    {
        if (!self::available()) {
            throw new ToolError('На сайте нет модуля «Веб-формы».');
        }
    }
}

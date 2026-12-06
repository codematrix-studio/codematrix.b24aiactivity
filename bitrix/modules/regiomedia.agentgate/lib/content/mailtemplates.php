<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Application;
use Regiomedia\AgentGate\Access\Key;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\ToolError;

/**
 * Почтовые шаблоны сайта шлюза: тема и текст писем покупателям и менеджерам.
 *
 * Текст делится на куски так же, как включаемая область: агент меняет только
 * текст, PHP-код в шаблоне остаётся байт в байт. Отправитель, получатели и копии
 * шлюз не меняет: письмо нельзя перенаправить. Запись — через API ядра, оно само
 * пересобирает шаблон.
 */
final class MailTemplates
{
    /** Шаблоны, привязанные к сайту шлюза. */
    public static function list(string $query): array
    {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $site = "'" . $helper->forSql(Config::siteId()) . "'";
        $types = [];
        foreach ($connection->query("SELECT EVENT_NAME, NAME FROM b_event_type WHERE LID = 'ru'")->fetchAll() as $row) {
            $types[(string) $row['EVENT_NAME']] = (string) $row['NAME'];
        }
        $rows = $connection->query(
            'SELECT DISTINCT m.ID, m.EVENT_NAME, m.ACTIVE, m.SUBJECT, m.BODY_TYPE, LENGTH(m.MESSAGE) AS SIZE FROM b_event_message m'
            . ' LEFT JOIN b_event_message_site s ON s.EVENT_MESSAGE_ID = m.ID'
            . " WHERE s.SITE_ID = {$site} OR m.LID = {$site} ORDER BY m.EVENT_NAME, m.ID"
        );
        $list = [];
        while ($row = $rows->fetch()) {
            $type = $types[(string) $row['EVENT_NAME']] ?? '';
            if ($query !== '' && mb_stripos($row['EVENT_NAME'] . ' ' . $type . ' ' . $row['SUBJECT'], $query) === false) {
                continue;
            }
            $list[] = ['id' => (int) $row['ID'], 'event' => (string) $row['EVENT_NAME'], 'event_name' => $type, 'subject' => (string) $row['SUBJECT'], 'active' => $row['ACTIVE'] === 'Y', 'html' => $row['BODY_TYPE'] === 'html', 'size' => (int) $row['SIZE']];
        }
        return $list;
    }

    /** Шаблон с проверкой, что он принадлежит сайту шлюза. */
    public static function get(int $id): array
    {
        $connection = Application::getConnection();
        $row = $connection->query('SELECT ID, EVENT_NAME, LID, ACTIVE, SUBJECT, MESSAGE, BODY_TYPE FROM b_event_message WHERE ID = ' . $id)->fetch();
        $sites = array_column($connection->query('SELECT SITE_ID FROM b_event_message_site WHERE EVENT_MESSAGE_ID = ' . $id)->fetchAll(), 'SITE_ID');
        if (!$row || (!in_array(Config::siteId(), $sites, true) && $row['LID'] !== Config::siteId())) {
            throw new ToolError('Почтового шаблона № ' . $id . ' у сайта шлюза нет. Список — mail_templates_list.');
        }
        $fields = (string) ($connection->query("SELECT DESCRIPTION FROM b_event_type WHERE EVENT_NAME = '" . $connection->getSqlHelper()->forSql((string) $row['EVENT_NAME']) . "' AND LID = 'ru'")->fetch()['DESCRIPTION'] ?? '');
        $message = (string) $row['MESSAGE'];
        return [
            'id' => $id,
            'event' => (string) $row['EVENT_NAME'],
            'subject' => (string) $row['SUBJECT'],
            'html' => $row['BODY_TYPE'] === 'html',
            'content' => $message,
            'parts' => Includes::parse($message),
            'version' => substr(sha1($row['SUBJECT'] . "\0" . $message), 0, 16),
            'fields_help' => mb_substr($fields, 0, 2000),
        ];
    }

    public static function view(array $template): array
    {
        $parts = [];
        foreach ($template['parts'] as $n => $part) {
            $parts[] = $part['kind'] === 'text'
                ? ['n' => $n, 'kind' => 'text', 'text' => $part['text']]
                : ['n' => $n, 'kind' => 'php', 'note' => 'PHP-код шаблона: шлюз его не меняет', 'starts_with' => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $part['text'])), 0, 160)];
        }
        return [
            'id' => $template['id'],
            'event' => $template['event'],
            'subject' => $template['subject'],
            'html' => $template['html'],
            'version' => $template['version'],
            'parts' => $parts,
            'fields' => $template['fields_help'],
            'how' => 'Меняются тема (subject) и текстовые куски (parts — {"номер": "новый текст"}). Поля вида #ORDER_ID# подставляет сайт — сохраняйте их. Отправителя и получателей шлюз не меняет.',
        ];
    }

    /** Проверка правки. Ничего не меняет. */
    public static function plan(Key $key, array $template, ?string $subject, array $parts): array
    {
        $plan = ['errors' => [], 'warnings' => [], 'changes' => [], 'write' => [], 'content' => ''];
        if ($subject !== null) {
            if (preg_match('/<\?|\?>|[\r\n]/', $subject)) {
                $plan['errors'][] = 'Тема: без «<?», «?>» и переносов строк.';
            } elseif (mb_strlen($subject) > 255) {
                $plan['errors'][] = 'Тема длиннее 255 знаков.';
            } elseif ($subject !== $template['subject']) {
                $plan['write']['SUBJECT'] = $subject;
                $plan['changes'][] = ['field' => 'тема', 'before' => $template['subject'], 'after' => $subject];
                self::lostMacros($template['subject'], $subject, 'Тема', $plan);
            }
        }
        if ($parts) {
            $sub = Includes::plan($key, ['content' => $template['content'], 'parts' => $template['parts']], $parts);
            $plan['errors'] = array_merge($plan['errors'], $sub['errors']);
            $plan['warnings'] = array_merge($plan['warnings'], $sub['warnings']);
            if ($sub['write'] && !$sub['errors']) {
                $plan['write']['MESSAGE'] = $sub['content'];
                foreach ($sub['changes'] as $change) {
                    $plan['changes'][] = ['field' => 'текст, кусок ' . $change['part'], 'before' => $change['before'], 'after' => $change['after']];
                }
                self::lostMacros($template['content'], $sub['content'], 'Текст', $plan);
            }
        }
        if ($subject === null && !$parts) {
            $plan['errors'][] = 'Передайте subject или parts.';
        }
        return $plan;
    }

    /** Предупреждение, если из шаблона пропали поля #…#. */
    private static function lostMacros(string $before, string $after, string $what, array &$plan): void
    {
        preg_match_all('/#[A-Z0-9_]+#/', $before, $a);
        preg_match_all('/#[A-Z0-9_]+#/', $after, $b);
        $lost = array_diff(array_unique($a[0]), $b[0]);
        if ($lost) {
            $plan['warnings'][] = $what . ': пропадут поля ' . implode(', ', $lost) . ' — сайт перестанет их подставлять.';
        }
    }

    public static function save(int $id, array $fields): void
    {
        global $APPLICATION;
        $message = new \CEventMessage();
        if (!$message->Update($id, $fields)) {
            throw new ToolError('Сайт не принял правку шаблона № ' . $id . ': ' . strip_tags((string) $message->LAST_ERROR ?: ($APPLICATION->GetException() ? $APPLICATION->GetException()->GetString() : '')));
        }
    }

    public static function snapshot(array $template): array
    {
        return ['ID' => $template['id'], 'SITE_ID' => Config::siteId(), 'SUBJECT' => $template['subject'], 'MESSAGE' => $template['content']];
    }

    public static function restore(array $snapshot): void
    {
        $id = (int) ($snapshot['ID'] ?? 0);
        self::get($id);
        self::save($id, ['SUBJECT' => (string) $snapshot['SUBJECT'], 'MESSAGE' => (string) $snapshot['MESSAGE']]);
    }
}

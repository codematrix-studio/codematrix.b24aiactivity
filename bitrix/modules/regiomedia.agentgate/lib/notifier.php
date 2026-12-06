<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate;

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\DB\SqlExpression;
use Bitrix\Main\Mail\Event;
use Bitrix\Main\Type\DateTime;
use Regiomedia\AgentGate\Model\CounterTable;
use Regiomedia\AgentGate\Model\DraftTable;
use Regiomedia\AgentGate\Model\KeyTable;
use Regiomedia\AgentGate\Model\LogTable;
use Regiomedia\AgentGate\Shared\Log;
use Regiomedia\AgentGate\Shared\Notify\Telegram;

/**
 * Уведомления владельцу сайта: срочные — о подозрительном, и сводка раз в сутки.
 * Уходят на почту и, если задан бот, в Telegram. Сбой отправки шлюзу не мешает.
 */
final class Notifier
{
    public const EVENT_ALERT = 'OVERPLAN_AG_ALERT';
    public const EVENT_DAILY = 'OVERPLAN_AG_DAILY';

    /** Агент суточной сводки: запускается раз в час, отправляет один раз в день. */
    public const AGENT = '\\Regiomedia\\AgentGate\\Notifier::dailyAgent();';

    /** С какого часа отправлять сводку за вчера. */
    private const SUMMARY_HOUR = 8;

    /**
     * Срочное уведомление. Об одном и том же (вид + предмет) — не чаще раза в час.
     *
     * @param string $kind вид события: lock, foreign_ip, off_key, new_ip, rate, writes
     * @param string $subject к чему относится: адрес или номер ключа
     */
    public static function alert(string $kind, string $subject, string $text): void
    {
        try {
            if (!Config::alertsEnabled() || !self::firstThisHour($kind . '|' . $subject)) {
                return;
            }
            self::deliver(self::EVENT_ALERT, 'Агентский шлюз: ' . self::title($kind), $text);
        } catch (\Throwable $e) {
            Log::error(Config::MODULE_ID, $e, 'Notifier::alert');
        }
    }

    public static function dailyAgent(): string
    {
        try {
            $today = date('Y-m-d');
            if (Config::dailySummary() && (int) date('G') >= self::SUMMARY_HOUR && Config::get('summary_sent_for') !== $today) {
                Option::set(Config::MODULE_ID, 'summary_sent_for', $today);
                $summary = self::summary(time() - 86400);
                if ($summary['worth']) {
                    self::deliver(self::EVENT_DAILY, 'Агентский шлюз: сводка за ' . date('d.m.Y', time() - 86400), $summary['text']);
                }
            }
        } catch (\Throwable $e) {
            Log::error(Config::MODULE_ID, $e, 'Notifier::dailyAgent');
        }
        return self::AGENT;
    }

    /**
     * Сводка за сутки, в которые попадает момент $moment.
     *
     * @return array{worth:bool, text:string} worth — есть ли о чём писать
     */
    public static function summary(int $moment): array
    {
        $from = DateTime::createFromTimestamp(strtotime('today', $moment));
        $to = DateTime::createFromTimestamp(strtotime('today', $moment) + 86399);
        $names = [];
        $expiring = [];
        foreach (KeyTable::getList(['select' => ['ID', 'NAME', 'ACTIVE', 'EXPIRES_AT']])->fetchAll() as $row) {
            $names[(int) $row['ID']] = (string) $row['NAME'];
            if ($row['ACTIVE'] === 'Y' && $row['EXPIRES_AT'] instanceof DateTime) {
                $left = $row['EXPIRES_AT']->getTimestamp() - time();
                if ($left < 0 && $left > -2 * 86400) {
                    $expiring[] = '«' . $row['NAME'] . '» — срок истёк ' . $row['EXPIRES_AT']->format('d.m.Y') . ', ключ больше не принимается';
                } elseif ($left >= 0 && $left < 7 * 86400) {
                    $expiring[] = '«' . $row['NAME'] . '» — действует до ' . $row['EXPIRES_AT']->format('d.m.Y');
                }
            }
        }

        $perKey = [];
        $failed = 0;
        $locked = 0;
        $rows = LogTable::getList([
            'select' => ['KEY_ID', 'TOOL', 'STATUS', 'WRITE'],
            'filter' => ['>=CREATED_AT' => $from, '<=CREATED_AT' => $to],
        ]);
        while ($row = $rows->fetch()) {
            if ($row['TOOL'] === 'auth') {
                $failed++;
                continue;
            }
            if ($row['TOOL'] === 'lock') {
                $locked++;
                continue;
            }
            $keyId = (int) $row['KEY_ID'];
            $perKey[$keyId] ??= ['calls' => 0, 'drafts' => 0, 'updates' => 0, 'rollbacks' => 0, 'active' => 0, 'errors' => 0, 'denied' => 0];
            $stat = &$perKey[$keyId];
            $stat['calls']++;
            if ($row['STATUS'] === LogTable::ERROR) {
                $stat['errors']++;
            } elseif ($row['STATUS'] === LogTable::DENIED) {
                $stat['denied']++;
            } elseif ($row['WRITE'] === 'Y') {
                $kind = ['content_create_draft' => 'drafts', 'content_update' => 'updates', 'content_set_active' => 'active', 'admin_publish' => 'active'][$row['TOOL']] ?? 'rollbacks';
                $stat[$kind]++;
            }
            unset($stat);
        }

        $lines = ['Сайт ' . (Config::siteUrl() ?: Config::host()) . ', ' . date('d.m.Y', $moment) . '.', ''];
        if ($perKey) {
            $lines[] = 'Что делали агенты:';
            foreach ($perKey as $keyId => $stat) {
                $who = $keyId > 0 ? '«' . ($names[$keyId] ?? '№ ' . $keyId) . '»' : 'Человек в админке';
                $changes = $stat['drafts'] + $stat['updates'] + $stat['rollbacks'] + $stat['active'];
                $lines[] = '— ' . $who . ': вызовов ' . $stat['calls'] . ', изменений на сайте ' . $changes
                    . ($changes ? ' (новых черновиков ' . $stat['drafts'] . ', правок ' . $stat['updates'] . ', откатов ' . $stat['rollbacks'] . ', включений и выключений показа ' . $stat['active'] . ')' : '')
                    . ', ошибок ' . $stat['errors'] . ', отказов ' . $stat['denied'];
            }
        } else {
            $lines[] = 'Агенты за сутки к сайту не обращались.';
        }
        if ($failed || $locked) {
            $lines[] = '';
            $lines[] = 'Неудачных попыток входа: ' . $failed . '. Блокировок адресов: ' . $locked . '.';
        }
        $drafts = DraftTable::getCount();
        if ($drafts > 0) {
            $lines[] = '';
            $lines[] = 'Черновиков агентов ждёт публикации: ' . $drafts . '.';
        }
        if ($expiring) {
            $lines[] = '';
            $lines[] = 'Сроки ключей:';
            foreach ($expiring as $line) {
                $lines[] = '— ' . $line;
            }
        }

        return ['worth' => $perKey || $failed || $locked || $expiring, 'text' => implode("\n", $lines)];
    }

    // ---------- служебное ----------

    private static function title(string $kind): string
    {
        return [
            'lock' => 'адрес заблокирован после неудачных попыток входа',
            'foreign_ip' => 'ключ пришёл с неразрешённого адреса',
            'off_key' => 'запрос с недействующим ключом',
            'new_ip' => 'ключ использован с нового адреса',
            'rate' => 'ключ превысил лимит запросов',
            'writes' => 'ключ исчерпал суточный лимит записей',
        ][$kind] ?? 'уведомление';
    }

    private static function deliver(string $event, string $title, string $text): void
    {
        $adminUrl = Config::siteUrl() . '/bitrix/admin/regiomedia_agentgate_log.php?lang=ru';
        $to = Config::notifyEmail();
        if ($to !== '') {
            Event::send([
                'EVENT_NAME' => $event,
                'LID' => self::siteId(),
                'C_FIELDS' => ['EMAIL_TO' => $to, 'TITLE' => $title, 'TEXT' => $text, 'ADMIN_URL' => $adminUrl],
            ]);
        }
        $token = Config::get('telegram_token');
        $chat = Config::get('telegram_chat');
        if ($token !== '' && $chat !== '') {
            Telegram::send($token, $chat, $title . "\n\n" . $text . "\n\nЖурнал: " . $adminUrl);
        }
    }

    /** Первое ли это событие такого рода за текущий час. */
    private static function firstThisHour(string $what): bool
    {
        $bucket = 'a' . substr(md5($what), 0, 10) . date('ymdH');
        $connection = Application::getConnection();
        $queries = $connection->getSqlHelper()->prepareMerge(
            CounterTable::getTableName(),
            ['KEY_ID', 'BUCKET'],
            ['KEY_ID' => 0, 'BUCKET' => $bucket, 'HITS' => 1],
            ['HITS' => new SqlExpression('?# + 1', 'HITS')]
        );
        foreach ($queries as $query) {
            $connection->queryExecute($query);
        }
        $row = CounterTable::getList(['select' => ['HITS'], 'filter' => ['=KEY_ID' => 0, '=BUCKET' => $bucket], 'limit' => 1])->fetch();
        return !$row || (int) $row['HITS'] <= 1;
    }

    private static function siteId(): string
    {
        return Config::siteId();
    }
}

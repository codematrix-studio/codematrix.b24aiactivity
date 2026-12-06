<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Access;

use Bitrix\Main\Application;
use Bitrix\Main\DB\SqlExpression;
use Regiomedia\AgentGate\Model\CounterTable;

/**
 * Лимиты ключа: запросов в минуту и записей в сутки.
 */
final class Limiter
{
    /** Засчитывает запрос; false — минутный лимит исчерпан. */
    public static function request(Key $key): bool
    {
        return self::increment($key->id, 'm' . date('YmdHi')) <= $key->requestsPerMinute();
    }

    /** Сколько записей ключ ещё может сделать сегодня. */
    public static function writesLeft(Key $key): int
    {
        return max(0, $key->writesPerDay() - self::count($key->id, 'w' . date('Ymd')));
    }

    /** Засчитывает запись на сайт. */
    public static function write(Key $key): void
    {
        self::increment($key->id, 'w' . date('Ymd'));
    }

    private static function count(int $keyId, string $bucket): int
    {
        $row = CounterTable::getList(['select' => ['HITS'], 'filter' => ['=KEY_ID' => $keyId, '=BUCKET' => $bucket], 'limit' => 1])->fetch();
        return $row ? (int) $row['HITS'] : 0;
    }

    private static function increment(int $keyId, string $bucket): int
    {
        $connection = Application::getConnection();
        $queries = $connection->getSqlHelper()->prepareMerge(
            CounterTable::getTableName(),
            ['KEY_ID', 'BUCKET'],
            ['KEY_ID' => $keyId, 'BUCKET' => $bucket, 'HITS' => 1],
            ['HITS' => new SqlExpression('?# + 1', 'HITS')]
        );
        foreach ($queries as $query) {
            $connection->queryExecute($query);
        }
        // старые счётчики убираем изредка, попутно
        if (random_int(1, 200) === 1) {
            $helper = $connection->getSqlHelper();
            $connection->queryExecute(
                'DELETE FROM ' . $helper->quote(CounterTable::getTableName())
                . " WHERE BUCKET < '" . $helper->forSql('m' . date('YmdHi', time() - 3600)) . "'"
                . " AND BUCKET LIKE 'm%'"
            );
            $connection->queryExecute(
                'DELETE FROM ' . $helper->quote(CounterTable::getTableName())
                . " WHERE BUCKET < '" . $helper->forSql('w' . date('Ymd', time() - 3 * 86400)) . "'"
                . " AND BUCKET LIKE 'w%'"
            );
        }
        return self::count($keyId, $bucket);
    }
}

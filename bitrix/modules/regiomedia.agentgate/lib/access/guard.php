<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Access;

use Bitrix\Main\Application;
use Bitrix\Main\DB\SqlExpression;
use Bitrix\Main\Type\DateTime;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\Model\CounterTable;
use Regiomedia\AgentGate\Model\LockTable;

/**
 * Защита входа: адрес, с которого раз за разом приходят запросы без годного
 * ключа, на время блокируется целиком. Заблокированному шлюз отвечает отказом,
 * не проверяя ключ.
 */
final class Guard
{
    /** За какое окно считаются неудачные попытки, минут. */
    private const WINDOW = 10;

    /** Сколько секунд адресу ещё ждать; 0 — адрес не заблокирован. */
    public static function lockedFor(string $ip): int
    {
        if ($ip === '') {
            return 0;
        }
        $row = LockTable::getList(['select' => ['UNTIL'], 'filter' => ['=IP' => $ip], 'limit' => 1])->fetch();
        return $row ? max(0, $row['UNTIL']->getTimestamp() - time()) : 0;
    }

    /**
     * Засчитывает неудачную попытку входа.
     *
     * @return array{count:int, locked:bool} locked — адрес заблокирован этой попыткой
     */
    public static function fail(string $ip): array
    {
        if ($ip === '') {
            return ['count' => 0, 'locked' => false];
        }
        // счётчик неудач ведём по отпечатку адреса, а не по самому адресу
        // окно — десять минут: год, месяц, день, час и десяток минут
        $bucket = 'f' . substr(md5($ip), 0, 10) . date('ymdH') . intdiv((int) date('i'), self::WINDOW);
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
        $count = $row ? (int) $row['HITS'] : 1;

        if ($count < Config::failLimit()) {
            return ['count' => $count, 'locked' => false];
        }
        $until = DateTime::createFromTimestamp(time() + Config::failLockMinutes() * 60);
        $existing = LockTable::getList(['select' => ['ID'], 'filter' => ['=IP' => $ip], 'limit' => 1])->fetch();
        if ($existing) {
            LockTable::update($existing['ID'], ['UNTIL' => $until, 'FAILS' => $count]);
        } else {
            LockTable::add(['IP' => $ip, 'UNTIL' => $until, 'FAILS' => $count]);
        }
        return ['count' => $count, 'locked' => true];
    }

    /** Действующие блокировки — для админки. */
    public static function locks(): array
    {
        return LockTable::getList(['filter' => ['>UNTIL' => new DateTime()], 'order' => ['UNTIL' => 'DESC'], 'limit' => 100])->fetchAll();
    }

    /** Снимает блокировку вручную. */
    public static function unlock(int $id): void
    {
        LockTable::delete($id);
    }

    /** Убирает истёкшие блокировки. */
    public static function cleanup(): void
    {
        foreach (LockTable::getList(['select' => ['ID'], 'filter' => ['<UNTIL' => new DateTime()], 'limit' => 500])->fetchAll() as $row) {
            LockTable::delete($row['ID']);
        }
    }
}

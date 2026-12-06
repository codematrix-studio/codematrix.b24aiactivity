<?php



namespace Despi\Aiconnector\Migration\Tasker;

use Bitrix\Main\DB\MysqlCommonConnection;









final class SchemaMigration
{
    public const TABLE_NAME = 'despi_aiconnector_tasker_table';

    public const DEFAULT_MAX_ATTEMPTS = 3;
    public const DEFAULT_TIMEOUT_SECONDS = 300;

    
    public const RECODE_KEEP = 'keep';
    public const RECODE_WRITE = 'write';
    public const RECODE_CORRUPTED = 'corrupted';

    private const PAYLOAD_TYPE = 'MEDIUMTEXT NOT NULL';
    private const PAYLOAD_WIDE_TYPES = ['mediumtext', 'longtext'];

    



    private const NEW_COLUMNS = [
        'MAX_ATTEMPTS' => ['int NOT NULL', 'RESULT'],
        'TIMEOUT_SECONDS' => ['int NOT NULL', 'MAX_ATTEMPTS'],
        'NEXT_RETRY_AT' => ['datetime NULL', 'LAST_ERROR'],
        'STARTED_AT' => ['datetime NULL', 'NEXT_RETRY_AT'],
        'RECLAIM_COUNT' => ['int NOT NULL', 'STARTED_AT'],
        'DEFER_COUNT' => ['int NOT NULL', 'RECLAIM_COUNT'],
        'EXPIRES_AT' => ['datetime NULL', 'DEFER_COUNT'],
        'FINISHED_AT' => ['datetime NULL', 'EXPIRES_AT'],
        'ATTEMPTS_LOG' => ['text NULL', 'FINISHED_AT'],
    ];

    
    private const INDEXES = [
        'idx_tasker_line_tag' => ['LINE_ID', 'TAG'],
        'idx_tasker_line_status' => ['LINE_ID', 'STATUS', 'IS_LOCKED', 'ATTEMPT'],
    ];

    public function __construct(private readonly MysqlCommonConnection $connection)
    {
    }

    public function isTableExists(): bool
    {
        return $this->connection->isTableExists(self::TABLE_NAME);
    }

    
    public function isMigrated(): bool
    {
        $columns = $this->readColumns();
        if (isset($columns['CONFIG'])) {
            return false;
        }
        foreach (array_keys(self::NEW_COLUMNS) as $name) {
            if (!isset($columns[$name])) {
                return false;
            }
        }
        foreach (['DATA', 'RESULT'] as $name) {
            if (!$this->isWidePayload($columns[$name] ?? null)) {
                return false;
            }
        }
        foreach (self::INDEXES as $name => $indexColumns) {
            if (!$this->isIndexPresent($name, $indexColumns)) {
                return false;
            }
        }

        return true;
    }

    



    public function prepareSchema(): void
    {
        $columns = $this->readColumns();
        $alter = [];

        foreach (['DATA', 'RESULT'] as $name) {
            if (!isset($columns[$name]) || $this->isWidePayload($columns[$name])) {
                continue;
            }
            if ($columns[$name]['nullable']) {
                $this->connection->queryExecute(
                    'UPDATE `' . self::TABLE_NAME . '` SET `' . $name . "` = '' WHERE `" . $name . '` IS NULL'
                );
            }
            $alter[] = 'MODIFY `' . $name . '` ' . self::PAYLOAD_TYPE;
        }

        foreach (self::NEW_COLUMNS as $name => [$ddl, $after]) {
            if (isset($columns[$name])) {
                continue;
            }
            $default = str_ends_with($ddl, 'NOT NULL') ? ' DEFAULT 0' : '';
            $alter[] = 'ADD COLUMN `' . $name . '` ' . $ddl . $default . ' AFTER `' . $after . '`';
        }

        if ($alter !== []) {
            $this->connection->queryExecute('ALTER TABLE `' . self::TABLE_NAME . '` ' . implode(', ', $alter));
        }
    }

    
    public function countPending(): int
    {
        $row = $this->connection->query(
            'SELECT COUNT(*) AS `CNT` FROM `' . self::TABLE_NAME . '` WHERE `MAX_ATTEMPTS` <= 0 OR `TIMEOUT_SECONDS` <= 0'
        )->fetch();

        return is_array($row) && is_numeric($row['CNT'] ?? null) ? (int)$row['CNT'] : 0;
    }

    





    public function migrateBatch(int $limit): int
    {
        $table = '`' . self::TABLE_NAME . '`';
        $hasConfig = isset($this->readColumns()['CONFIG']);
        $helper = $this->connection->getSqlHelper();

        $rows = $this->connection->query(
            'SELECT `ID`, `DATA`, `RESULT`' . ($hasConfig ? ', `CONFIG`' : '') . ' FROM ' . $table
            . ' WHERE `MAX_ATTEMPTS` <= 0 OR `TIMEOUT_SECONDS` <= 0'
            . ' ORDER BY `ID` ASC LIMIT ' . max(1, $limit)
        )->fetchAll();

        foreach ($rows as $row) {
            $id = is_numeric($row['ID'] ?? null) ? (int)$row['ID'] : 0;
            if ($id <= 0) {
                continue;
            }

            $config = $row['CONFIG'] ?? null;
            [$maxAttempts, $timeout] = self::limitsFromConfig(is_string($config) ? $config : null);
            $set = [
                '`MAX_ATTEMPTS` = ' . $maxAttempts,
                '`TIMEOUT_SECONDS` = ' . $timeout,
            ];
            foreach (['DATA' => false, 'RESULT' => true] as $column => $isResult) {
                $raw = $row[$column] ?? null;
                [$action, $value] = self::recodeValue(is_string($raw) ? $raw : null, $isResult);
                if ($action === self::RECODE_WRITE) {
                    $set[] = '`' . $column . "` = '" . $helper->forSql($value) . "'";
                }
            }

            $this->connection->queryExecute('UPDATE ' . $table . ' SET ' . implode(', ', $set) . ' WHERE `ID` = ' . $id);
        }

        return count($rows);
    }

    



    public function finalize(): void
    {
        $table = '`' . self::TABLE_NAME . '`';

        $this->connection->queryExecute(
            'UPDATE ' . $table . ' SET `STARTED_AT` = `UPDATED_AT`'
            . " WHERE `STATUS` = 'PROCESSING' AND `STARTED_AT` IS NULL"
        );

        $alter = [];
        foreach (self::NEW_COLUMNS as $name => [$ddl]) {
            if (str_ends_with($ddl, 'NOT NULL')) {
                $alter[] = 'ALTER COLUMN `' . $name . '` DROP DEFAULT';
            }
        }
        if (isset($this->readColumns()['CONFIG'])) {
            $alter[] = 'DROP COLUMN `CONFIG`';
        }
        $this->connection->queryExecute('ALTER TABLE ' . $table . ' ' . implode(', ', $alter));

        foreach (self::INDEXES as $name => $columns) {
            if (!$this->isIndexPresent($name, $columns)) {
                $this->connection->createIndex(self::TABLE_NAME, $name, $columns);
            }
        }
    }

    








    public static function recodeValue(?string $raw, bool $isResult): array
    {
        if ($raw === null || $raw === '') {
            return $isResult ? [self::RECODE_KEEP, ''] : [self::RECODE_CORRUPTED, ''];
        }

        json_decode($raw, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return [self::RECODE_KEEP, $raw];
        }

        $value = self::safeUnserialize($raw);
        if ($value === false && $raw !== 'b:0;') {
            return [self::RECODE_CORRUPTED, $raw];
        }

        if ($value === null && $isResult) {
            return [self::RECODE_WRITE, ''];
        }

        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_string($json)) {
            return [self::RECODE_CORRUPTED, $raw];
        }

        return [self::RECODE_WRITE, $json];
    }

    





    public static function limitsFromConfig(?string $config): array
    {
        $value = $config === null || $config === '' ? null : self::safeUnserialize($config);
        if (!is_array($value)) {
            return [self::DEFAULT_MAX_ATTEMPTS, self::DEFAULT_TIMEOUT_SECONDS];
        }

        $rawMax = $value['max_attempts'] ?? null;
        $rawTimeout = $value['timeout'] ?? null;

        return [
            is_numeric($rawMax) && (int)$rawMax >= 1 ? (int)$rawMax : self::DEFAULT_MAX_ATTEMPTS,
            is_numeric($rawTimeout) && (int)$rawTimeout >= 1 ? (int)$rawTimeout : self::DEFAULT_TIMEOUT_SECONDS,
        ];
    }

    




    private function readColumns(): array
    {
        $rows = $this->connection->query(
            'SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE FROM information_schema.COLUMNS'
            . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . self::TABLE_NAME . "'"
        );

        $columns = [];
        while ($row = $rows->fetch()) {
            $name = is_string($row['COLUMN_NAME'] ?? null) ? strtoupper($row['COLUMN_NAME']) : '';
            if ($name === '') {
                continue;
            }
            $columns[$name] = [
                'type' => is_string($row['DATA_TYPE'] ?? null) ? strtolower($row['DATA_TYPE']) : '',
                'nullable' => ($row['IS_NULLABLE'] ?? '') === 'YES',
            ];
        }

        return $columns;
    }

    
    private function isWidePayload(?array $column): bool
    {
        return $column !== null && !$column['nullable'] && in_array($column['type'], self::PAYLOAD_WIDE_TYPES, true);
    }

    




    private function isIndexPresent(string $name, array $columns): bool
    {
        $byName = $this->connection->query(
            'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()'
            . " AND TABLE_NAME = '" . self::TABLE_NAME . "' AND INDEX_NAME = '" . $name . "' LIMIT 1"
        )->fetch();

        return is_array($byName) || $this->connection->isIndexExists(self::TABLE_NAME, $columns);
    }

    
    private static function safeUnserialize(string $raw): mixed
    {
        set_error_handler(static fn (): bool => true);
        try {
            return unserialize($raw, ['allowed_classes' => false]);
        } finally {
            restore_error_handler();
        }
    }
}

<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate;

use Bitrix\Main\Application;
use Bitrix\Main\Type\DateTime;
use Regiomedia\AgentGate\Access\Auth;
use Regiomedia\AgentGate\Access\Key;
use Regiomedia\AgentGate\Content\Writer;
use Regiomedia\AgentGate\Model\BackupTable;
use Regiomedia\AgentGate\Model\LogTable;

/**
 * Журнал вызовов и копии страниц перед правкой.
 */
final class Journal
{
    /** Пакет, в составе которого сейчас снимаются копии; пусто — одиночная правка. */
    public static string $batch = '';

    /** Агент чистки старых записей. */
    public const AGENT = '\\Regiomedia\\AgentGate\\Journal::cleanup();';

    /**
     * @param array{iblock?:int, element?:int, backup?:int, write?:bool, ms?:int, key_id?:int} $extra
     */
    public static function log(?Key $key, string $tool, string $status, string $summary, array $extra = []): void
    {
        try {
            LogTable::add([
                'KEY_ID' => $key ? $key->id : (int) ($extra['key_id'] ?? 0),
                'TOOL' => mb_substr($tool, 0, 50),
                'STATUS' => $status,
                'IBLOCK_ID' => (int) ($extra['iblock'] ?? 0),
                'ELEMENT_ID' => (int) ($extra['element'] ?? 0),
                'BACKUP_ID' => (int) ($extra['backup'] ?? 0),
                'WRITE' => !empty($extra['write']) ? 'Y' : 'N',
                'SUMMARY' => mb_substr($summary, 0, 500),
                'IP' => Auth::ip(),
                'MS' => (int) ($extra['ms'] ?? 0),
            ]);
        } catch (\Throwable $e) {
            \Regiomedia\AgentGate\Shared\Log::error(Config::MODULE_ID, $e, 'Journal::log');
        }
    }

    /** Снимает копию страницы перед изменением. Возвращает номер копии. */
    public static function backup(?Key $key, array $element, string $kind, array $touched = []): int
    {
        return self::store($key, BackupTable::ELEMENT, (int) $element['IBLOCK_ID'], (int) $element['ID'], $kind, Writer::snapshot($element, $touched));
    }

    /** Сохраняет копию чего угодно: страницы, раздела, полей поиска по адресу. */
    public static function store(?Key $key, string $target, int $iblockId, int $targetId, string $kind, array $snapshot): int
    {
        $result = BackupTable::add([
            'KEY_ID' => $key ? $key->id : 0,
            'IBLOCK_ID' => $iblockId,
            'ELEMENT_ID' => $targetId,
            'KIND' => $kind,
            'TARGET' => $target,
            'BATCH' => self::$batch !== '' ? self::$batch : null,
            'DATA' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        if (!$result->isSuccess()) {
            throw new \RuntimeException('Не удалось снять копию страницы: ' . implode('; ', $result->getErrorMessages()));
        }
        return (int) $result->getId();
    }

    /** Новая метка пакета. */
    public static function newBatch(): string
    {
        return 'b' . date('ymdHis') . bin2hex(random_bytes(3));
    }

    /** Удаляет журнал и копии старше сроков из настроек. Запускается агентом раз в сутки. */
    public static function cleanup(): string
    {
        try {
            $connection = Application::getConnection();
            $helper = $connection->getSqlHelper();
            foreach ([LogTable::getTableName() => Config::logDays(), BackupTable::getTableName() => Config::backupDays()] as $table => $days) {
                $before = DateTime::createFromTimestamp(time() - $days * 86400);
                $connection->queryExecute('DELETE FROM ' . $helper->quote($table) . ' WHERE CREATED_AT < ' . $helper->convertToDbDateTime($before));
            }
            \Regiomedia\AgentGate\Access\Guard::cleanup();
            \Regiomedia\AgentGate\OAuth\Provider::cleanup();
        } catch (\Throwable $e) {
            \Regiomedia\AgentGate\Shared\Log::error(Config::MODULE_ID, $e, 'Journal::cleanup');
        }
        return self::AGENT;
    }
}

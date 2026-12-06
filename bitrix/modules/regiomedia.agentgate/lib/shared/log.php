<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Shared;

/**
 * Запись сбоев модуля в журнал событий Битрикса («Настройки» → «Журнал событий»).
 *
 * Модуль не должен ронять страницу магазина, поэтому ошибки в обработчиках
 * гасятся. Но гасить молча нельзя: без записи их не найти.
 */
final class Log
{
    public static function error(string $moduleId, \Throwable $e, string $where = ''): void
    {
        try {
            if (!class_exists('\CEventLog')) {
                return;
            }
            \CEventLog::Add([
                'SEVERITY' => 'ERROR',
                'AUDIT_TYPE_ID' => 'OVERPLAN_MODULE_ERROR',
                'MODULE_ID' => $moduleId,
                'ITEM_ID' => mb_substr($where !== '' ? $where : get_class($e), 0, 255),
                'DESCRIPTION' => get_class($e) . ': ' . $e->getMessage()
                    . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')',
            ]);
        } catch (\Throwable $ignored) {
            // журнал недоступен — здесь уже ничего не сделать
        }
    }
}

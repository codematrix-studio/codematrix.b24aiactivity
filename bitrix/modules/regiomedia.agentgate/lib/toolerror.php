<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate;

/**
 * Ошибка выполнения инструмента: агент получает её текстом и может исправиться сам.
 */
final class ToolError extends \RuntimeException
{
    /** Отказ по правам или лимитам, а не ошибка в запросе. */
    public bool $denied;

    public function __construct(string $message, bool $denied = false)
    {
        parent::__construct($message);
        $this->denied = $denied;
    }
}

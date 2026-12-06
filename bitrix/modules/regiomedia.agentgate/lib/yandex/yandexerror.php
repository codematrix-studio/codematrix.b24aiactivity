<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Yandex;

/** Ошибка обращения к Яндексу, с понятным текстом для агента и владельца. */
final class YandexError extends \RuntimeException
{
    /** Код ошибки Яндекса или свой: not_connected, network, no_host, ... */
    public string $reason;

    public function __construct(string $message, string $reason = '')
    {
        parent::__construct($message);
        $this->reason = $reason;
    }
}

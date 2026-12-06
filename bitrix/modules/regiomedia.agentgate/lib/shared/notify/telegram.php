<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Shared\Notify;

use Bitrix\Main\Web\HttpClient;

/**
 * Отправка сообщения в Telegram через бота клиента.
 * Токен и чат задаёт клиент в настройках модуля; запрос идёт с его сервера.
 */
final class Telegram
{
    public static function send(string $token, string $chatId, string $text): bool
    {
        $token = trim($token);
        $chatId = trim($chatId);
        if ($token === '' || $chatId === '' || $text === '') {
            return false;
        }

        $http = new HttpClient(['socketTimeout' => 5, 'streamTimeout' => 5]);
        $response = $http->post('https://api.telegram.org/bot' . $token . '/sendMessage', [
            'chat_id' => $chatId,
            'text' => mb_substr($text, 0, 4000),
            'disable_web_page_preview' => 'true',
        ]);

        return $response !== false && $http->getStatus() === 200;
    }
}

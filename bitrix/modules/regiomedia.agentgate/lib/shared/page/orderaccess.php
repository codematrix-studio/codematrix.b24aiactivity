<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Shared\Page;

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Sale\Internals\OrderTable;
use Bitrix\Sale\Order;

/**
 * Заказ и его владелец.
 *
 * Страница «спасибо за заказ» узнаётся не по адресу, а по событию
 * sale:OnSaleComponentOrderOneStepFinal — штатное оформление вызывает его только
 * тогда, когда подтверждение видит владелец заказа. Этот класс повторяет ту же
 * проверку владельца для действий, которые приходят уже отдельным запросом.
 */
final class OrderAccess
{
    public static function load(int $orderId): ?Order
    {
        if ($orderId <= 0 || !Loader::includeModule('sale')) {
            return null;
        }

        return Order::load($orderId) ?: null;
    }

    /** Заказ принадлежит текущему посетителю: вошедшему покупателю или гостю, только что его оформившему. */
    public static function isOwner(Order $order): bool
    {
        global $USER;
        $userId = (isset($USER) && $USER instanceof \CUser) ? (int) $USER->GetID() : 0;
        if ($userId > 0 && (int) $order->getUserId() === $userId) {
            return true;
        }

        $session = Application::getInstance()->getSession();
        if ($session->isAccessible()) {
            $ids = $session['SALE_ORDER_ID'] ?? [];
            return is_array($ids) && in_array((int) $order->getId(), array_map('intval', $ids), true);
        }

        return false;
    }

    /** Первый ли это неотменённый заказ покупателя. */
    public static function isFirstOrder(Order $order): bool
    {
        $earlier = OrderTable::getCount([
            '=USER_ID' => (int) $order->getUserId(),
            '=CANCELED' => 'N',
            '<ID' => (int) $order->getId(),
        ]);

        return $earlier === 0;
    }
}

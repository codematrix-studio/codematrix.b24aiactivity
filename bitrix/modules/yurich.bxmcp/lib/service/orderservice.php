<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use Bitrix\Main\Type\DateTime;
use Bitrix\Sale\Order;

/**
 * Online store orders (module sale): reading, the status, and what a manager does with an order
 * day to day (updateOrder): the comment, the paid mark, the tracking number, permission to ship,
 * the shipped mark and cancelling. No deletion and no editing of what was ordered.
 */
class OrderService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const MAX_LIMIT = 50;
    private const BASKET_LIMIT = 100;
    private const EXPORT_MAX_LIMIT = 200;
    public const BULK_STATUS_LIMIT = 50;

    private static function checkAccess(): void
    {
        if (Option::get(self::MODULE_ID, 'allow_orders', 'N') !== 'Y') {
            throw new SystemException(
                'Access to orders is disabled. The site administrator can enable it in the settings of the yurich.bxmcp module.'
            );
        }
        if (!Loader::includeModule('sale')) {
            throw new SystemException('Module sale (online store) is not installed.');
        }
    }

    /**
     * Order statuses as [statusId => name].
     *
     * @return array<string, string>
     */
    public static function getStatuses(): array
    {
        $result = [];
        if (method_exists('\\Bitrix\\Sale\\OrderStatus', 'getAllStatusesNames')) {
            foreach (\Bitrix\Sale\OrderStatus::getAllStatusesNames(LANGUAGE_ID) as $id => $name) {
                $result[(string)$id] = (string)$name;
            }
        } else {
            $res = \CSaleStatus::GetList(['SORT' => 'ASC'], ['LID' => LANGUAGE_ID, 'TYPE' => 'O'], false, false, ['ID', 'NAME']);
            while ($row = $res->Fetch()) {
                $result[(string)$row['ID']] = (string)$row['NAME'];
            }
        }

        return $result;
    }

    private static function formatDate($value): ?string
    {
        return $value instanceof DateTime ? $value->format('Y-m-d H:i:s') : null;
    }

    private static function parseDate(?string $value, string $name, string $time): ?DateTime
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            throw new SystemException("Parameter '{$name}' must be a date in YYYY-MM-DD format.");
        }

        return new DateTime($value . ' ' . $time, 'Y-m-d H:i:s');
    }

    /**
     * List orders (newest first) with optional status and date filters.
     */
    public static function listOrders(
        ?string $statusId,
        ?string $dateFrom,
        ?string $dateTo,
        int $limit = 20,
        int $page = 1
    ): array {
        self::checkAccess();

        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $page = max(1, $page);
        $statuses = self::getStatuses();

        $filter = [];
        if ($statusId !== null && $statusId !== '') {
            if (!isset($statuses[$statusId])) {
                throw new SystemException("Unknown order status '{$statusId}'. Available: " . self::describeStatuses($statuses) . '.');
            }
            $filter['=STATUS_ID'] = $statusId;
        }
        $from = self::parseDate($dateFrom, 'date_from', '00:00:00');
        $to = self::parseDate($dateTo, 'date_to', '23:59:59');
        if ($from) {
            $filter['>=DATE_INSERT'] = $from;
        }
        if ($to) {
            $filter['<=DATE_INSERT'] = $to;
        }

        $res = Order::getList([
            'select' => ['ID', 'ACCOUNT_NUMBER', 'DATE_INSERT', 'STATUS_ID', 'PRICE', 'CURRENCY', 'PAYED', 'CANCELED', 'USER_ID', 'LID'],
            'filter' => $filter,
            'order' => ['ID' => 'DESC'],
            'limit' => $limit,
            'offset' => ($page - 1) * $limit,
            'count_total' => true,
        ]);
        $total = (int)$res->getCount();

        $orders = [];
        while ($row = $res->fetch()) {
            $orders[] = [
                'order_id' => (int)$row['ID'],
                'account_number' => (string)$row['ACCOUNT_NUMBER'],
                'date_insert' => self::formatDate($row['DATE_INSERT']),
                'status_id' => (string)$row['STATUS_ID'],
                'status_name' => $statuses[(string)$row['STATUS_ID']] ?? null,
                'price' => (float)$row['PRICE'],
                'currency' => (string)$row['CURRENCY'],
                'paid' => ($row['PAYED'] === 'Y'),
                'canceled' => ($row['CANCELED'] === 'Y'),
                'user_id' => (int)$row['USER_ID'],
                'site_id' => (string)$row['LID'],
            ];
        }

        $statusList = [];
        foreach ($statuses as $id => $name) {
            $statusList[] = ['id' => $id, 'name' => $name];
        }

        return [
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'orders' => $orders,
            'statuses' => $statusList,
        ];
    }

    /**
     * Orders of a period as a flat table: number, date, status, sum, currency, paid, canceled.
     * No buyer data: the table is meant to be shown or saved as a file.
     */
    public static function exportOrders(
        ?string $dateFrom,
        ?string $dateTo,
        ?string $statusId = null,
        int $limit = 100,
        int $page = 1
    ): array {
        self::checkAccess();

        $limit = max(1, min(self::EXPORT_MAX_LIMIT, $limit));
        $page = max(1, $page);
        $statuses = self::getStatuses();

        $from = self::parseDate($dateFrom, 'date_from', '00:00:00');
        $to = self::parseDate($dateTo, 'date_to', '23:59:59');
        if (!$from) {
            throw new SystemException("Parameter 'date_from' is required: orders are exported for a period.");
        }
        $filter = ['>=DATE_INSERT' => $from];
        if ($to) {
            $filter['<=DATE_INSERT'] = $to;
        }
        if ($statusId !== null && $statusId !== '') {
            if (!isset($statuses[$statusId])) {
                throw new SystemException("Unknown order status '{$statusId}'. Available: " . self::describeStatuses($statuses) . '.');
            }
            $filter['=STATUS_ID'] = $statusId;
        }

        $res = Order::getList([
            'select' => ['ID', 'ACCOUNT_NUMBER', 'DATE_INSERT', 'STATUS_ID', 'PRICE', 'CURRENCY', 'PAYED', 'CANCELED'],
            'filter' => $filter,
            'order' => ['ID' => 'ASC'],
            'limit' => $limit,
            'offset' => ($page - 1) * $limit,
            'count_total' => true,
        ]);
        $total = (int)$res->getCount();

        $rows = [];
        while ($row = $res->fetch()) {
            $rows[] = [
                (string)$row['ACCOUNT_NUMBER'],
                self::formatDate($row['DATE_INSERT']),
                $statuses[(string)$row['STATUS_ID']] ?? (string)$row['STATUS_ID'],
                (float)$row['PRICE'],
                (string)$row['CURRENCY'],
                $row['PAYED'] === 'Y' ? 'Y' : 'N',
                $row['CANCELED'] === 'Y' ? 'Y' : 'N',
            ];
        }

        return [
            'kind' => 'orders',
            'columns' => ['number', 'date', 'status', 'sum', 'currency', 'paid', 'canceled'],
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'pages' => (int)ceil($total / $limit),
        ];
    }

    /**
     * Full information about one order: totals, status, basket and buyer contacts.
     */
    public static function getOrder(int $orderId): array
    {
        self::checkAccess();

        $order = Order::load($orderId);
        if (!$order) {
            throw new SystemException("Order #{$orderId} not found.");
        }

        $statuses = self::getStatuses();
        $statusId = (string)$order->getField('STATUS_ID');

        $items = [];
        $basket = $order->getBasket();
        if ($basket) {
            foreach ($basket as $item) {
                if (count($items) >= self::BASKET_LIMIT) {
                    break;
                }
                $items[] = [
                    'product_id' => (int)$item->getProductId(),
                    'name' => (string)$item->getField('NAME'),
                    'quantity' => (float)$item->getQuantity(),
                    'price' => (float)$item->getPrice(),
                    'sum' => (float)$item->getFinalPrice(),
                ];
            }
        }

        // contacts as in the lists of buyers and form answers: masked unless the owner shows them in full
        $mask = CustomerService::maskContacts();
        $hide = static fn(string $v): string => ($mask && $v !== '') ? FormService::maskText($v) : $v;
        $buyer = ['name' => null, 'email' => null, 'phone' => null];
        $props = $order->getPropertyCollection();
        if ($props) {
            $payerName = $props->getPayerName();
            $email = $props->getUserEmail();
            $phone = $props->getPhone();
            $buyer['name'] = $payerName ? (string)$payerName->getValue() : null;
            $buyer['email'] = $email ? $hide((string)$email->getValue()) : null;
            $buyer['phone'] = $phone ? $hide((string)$phone->getValue()) : null;
        }

        return [
            'order_id' => (int)$order->getId(),
            'account_number' => (string)$order->getField('ACCOUNT_NUMBER'),
            'date_insert' => self::formatDate($order->getField('DATE_INSERT')),
            'date_update' => self::formatDate($order->getField('DATE_UPDATE')),
            'status_id' => $statusId,
            'status_name' => $statuses[$statusId] ?? null,
            'price' => (float)$order->getPrice(),
            'currency' => (string)$order->getCurrency(),
            'delivery_price' => (float)$order->getDeliveryPrice(),
            'paid' => (bool)$order->isPaid(),
            'canceled' => (bool)$order->isCanceled(),
            'site_id' => (string)$order->getSiteId(),
            'user_id' => (int)$order->getUserId(),
            'customer_comment' => $hide((string)$order->getField('USER_DESCRIPTION')),
            'manager_comment' => $hide((string)$order->getField('COMMENTS')),
            'buyer' => $buyer,
            'contacts_masked' => $mask,
            'items' => $items,
            'items_count' => count($items),
            'payments' => self::payments($order),
            'shipments' => self::shipments($order),
            'cancel_reason' => (string)$order->getField('REASON_CANCELED'),
        ];
    }

    public static function payments(Order $order): array
    {
        $out = [];
        foreach ($order->getPaymentCollection() as $payment) {
            $out[] = [
                'payment_id' => (int)$payment->getId(),
                'pay_system' => (string)$payment->getPaymentSystemName(),
                'sum' => (float)$payment->getSum(),
                'paid' => (bool)$payment->isPaid(),
                'date_paid' => self::formatDate($payment->getField('DATE_PAID')),
            ];
        }
        return $out;
    }

    public static function shipments(Order $order): array
    {
        $out = [];
        foreach ($order->getShipmentCollection() as $shipment) {
            if ($shipment->isSystem()) {
                continue;
            }
            $out[] = [
                'shipment_id' => (int)$shipment->getId(),
                'delivery' => (string)$shipment->getDeliveryName(),
                'price' => (float)$shipment->getPrice(),
                'tracking_number' => (string)$shipment->getField('TRACKING_NUMBER'),
                'allow_delivery' => $shipment->getField('ALLOW_DELIVERY') === 'Y',
                'shipped' => $shipment->getField('DEDUCTED') === 'Y',
            ];
        }
        return $out;
    }

    /** Whether the site has an active letter for this mail event (the buyer may get an e-mail). */
    public static function hasMail(string $event, string $siteId): bool
    {
        $by = 'id';
        $dir = 'asc';
        return (bool)\CEventMessage::GetList($by, $dir, ['TYPE_ID' => $event, 'ACTIVE' => 'Y', 'SITE_ID' => $siteId])->Fetch();
    }

    private static function plainText($value, string $name, int $max): string
    {
        if (!is_scalar($value) || is_bool($value)) {
            throw new SystemException("'{$name}' must be text.");
        }
        $value = trim((string)$value);
        if (mb_strlen($value) > $max) {
            throw new SystemException("'{$name}' is longer than {$max} characters.");
        }
        if (preg_match('/[<>]/', $value) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) {
            throw new SystemException("'{$name}': no HTML or control characters, plain text only.");
        }
        return $value;
    }

    private static function flag(array $params, string $name): ?bool
    {
        if (!array_key_exists($name, $params) || $params[$name] === null) {
            return null;
        }
        if (!is_bool($params[$name])) {
            throw new SystemException("'{$name}' must be true or false.");
        }
        return $params[$name];
    }

    /** The payment or shipment the call is about: the given id, or the only one the order has. */
    private static function pick(array $items, ?int $id, string $what, string $idName)
    {
        if ($id !== null) {
            foreach ($items as $item) {
                if ((int)$item->getId() === $id) {
                    return $item;
                }
            }
            throw new SystemException("The order has no {$what} #{$id}.");
        }
        if (count($items) === 1) {
            return $items[0];
        }
        if (!$items) {
            throw new SystemException("The order has no {$what}.");
        }
        throw new SystemException("The order has several {$what}s: give '{$idName}' (see bitrix_get_order).");
    }

    /**
     * What a manager changes in an order besides the status: manager_comment, paid, tracking_number,
     * allow_delivery, shipped, canceled (+ cancel_reason). A preview unless dry_run=false.
     * The contents of the order, its prices and the buyer are never changed here.
     */
    public static function updateOrder(array $params): array
    {
        self::checkAccess();
        if (Option::get(self::MODULE_ID, 'allow_order_manage', 'N') !== 'Y') {
            throw new SystemException(
                'Changing orders (paid mark, tracking number, shipping, cancelling) is disabled. The site administrator can enable it in the settings of the yurich.bxmcp module.'
            );
        }
        $orderId = (int)($params['order_id'] ?? 0);
        $order = $orderId > 0 ? Order::load($orderId) : null;
        if (!$order) {
            throw new SystemException("Order #{$orderId} not found.");
        }
        $dry = !array_key_exists('dry_run', $params) || $params['dry_run'] !== false;
        $siteId = (string)$order->getSiteId();

        $changes = [];
        $restore = ['order_id' => $orderId];
        $warnings = [];
        $apply = [];

        $sealComment = null;
        if (array_key_exists('manager_comment_box', $params) && $params['manager_comment_box'] !== null) {
            // the undo step of an earlier change: the comment it puts back is sealed by this site, and it
            // is written only over the comment that change wrote
            if (array_key_exists('manager_comment', $params) && $params['manager_comment'] !== null) {
                throw new SystemException("Give 'manager_comment' or 'manager_comment_box', not both.");
            }
            $expected = $params['manager_comment_expected'] ?? null;
            if (!is_string($expected) || !preg_match('~^[0-9a-f]{64}$~', $expected)) {
                throw new SystemException("'manager_comment_expected' of the undo step is required.");
            }
            $newComment = UndoService::open($params['manager_comment_box']);
            UndoService::assertTag('restore_manager_comment', [$orderId, UndoService::secretHash($newComment), $expected], $params['manager_comment_tag'] ?? null);
            $oldComment = (string)$order->getField('COMMENTS');
            if ($newComment !== $oldComment && !hash_equals($expected, UndoService::secretHash($oldComment))) {
                throw new SystemException('The manager comment of this order was changed after that change: it is not put back, edit it in the order card.');
            }
        } elseif (array_key_exists('manager_comment', $params) && $params['manager_comment'] !== null) {
            $newComment = self::plainText($params['manager_comment'], 'manager_comment', 2000);
            $oldComment = (string)$order->getField('COMMENTS');
        }
        if (isset($newComment, $oldComment) && $newComment !== $oldComment) {
            // contacts masked as in get_order; the full earlier text travels only sealed in the undo step
            $mask = CustomerService::maskContacts();
            $show = static fn(string $v): string => ($mask && $v !== '') ? FormService::maskText($v) : $v;
            $changes[] = ['what' => 'manager_comment', 'was' => $show($oldComment), 'will' => $show($newComment)];
            $sealComment = [$oldComment, $newComment];
            $apply[] = static fn() => $order->setField('COMMENTS', $newComment);
        }

        $paid = self::flag($params, 'paid');
        if ($paid !== null) {
            $payments = [];
            foreach ($order->getPaymentCollection() as $p) {
                $payments[] = $p;
            }
            $payment = self::pick($payments, isset($params['payment_id']) ? (int)$params['payment_id'] : null, 'payment', 'payment_id');
            if ((bool)$payment->isPaid() !== $paid && $payment->isInner()) {
                throw new SystemException(
                    'This payment goes through the internal account of the buyer: marking it moves real money on that account, so it is done only by a person.'
                );
            }
            if ((bool)$payment->isPaid() !== $paid) {
                $changes[] = ['what' => 'paid', 'payment_id' => (int)$payment->getId(), 'pay_system' => (string)$payment->getPaymentSystemName(), 'sum' => (float)$payment->getSum(), 'was' => !$paid, 'will' => $paid];
                $restore['paid'] = !$paid;
                $restore['payment_id'] = (int)$payment->getId();
                $apply[] = static fn() => $payment->setPaid($paid ? 'Y' : 'N');
                $warnings[] = 'This only marks the payment in the shop: no money is charged or returned.';
                if ($paid && self::hasMail('SALE_ORDER_PAID', $siteId)) {
                    $warnings[] = 'The buyer gets the "order paid" e-mail.';
                }
            }
        }

        $tracking = array_key_exists('tracking_number', $params) && $params['tracking_number'] !== null;
        $allow = self::flag($params, 'allow_delivery');
        $shipped = self::flag($params, 'shipped');
        if ($tracking || $allow !== null || $shipped !== null) {
            $shipments = [];
            foreach ($order->getShipmentCollection() as $s) {
                if (!$s->isSystem()) {
                    $shipments[] = $s;
                }
            }
            $shipment = self::pick($shipments, isset($params['shipment_id']) ? (int)$params['shipment_id'] : null, 'shipment', 'shipment_id');
            $sid = (int)$shipment->getId();
            if ($tracking) {
                $new = self::plainText($params['tracking_number'], 'tracking_number', 100);
                $old = (string)$shipment->getField('TRACKING_NUMBER');
                if ($new !== $old) {
                    $changes[] = ['what' => 'tracking_number', 'shipment_id' => $sid, 'was' => $old, 'will' => $new];
                    $restore['tracking_number'] = $old;
                    $restore['shipment_id'] = $sid;
                    $apply[] = static fn() => $shipment->setField('TRACKING_NUMBER', $new);
                    if ($new !== '' && self::hasMail('SALE_ORDER_TRACKING_NUMBER', $siteId)) {
                        $warnings[] = 'The buyer gets the e-mail with the tracking number.';
                    }
                }
            }
            if ($allow !== null && ($shipment->getField('ALLOW_DELIVERY') === 'Y') !== $allow) {
                $changes[] = ['what' => 'allow_delivery', 'shipment_id' => $sid, 'was' => !$allow, 'will' => $allow];
                $restore['allow_delivery'] = !$allow;
                $restore['shipment_id'] = $sid;
                $apply[] = static fn() => $allow ? $shipment->allowDelivery() : $shipment->disallowDelivery();
                if ($allow && self::hasMail('SALE_ORDER_DELIVERY', $siteId)) {
                    $warnings[] = 'The buyer gets the "delivery allowed" e-mail.';
                }
            }
            if ($shipped !== null && ($shipment->getField('DEDUCTED') === 'Y') !== $shipped) {
                $changes[] = ['what' => 'shipped', 'shipment_id' => $sid, 'was' => !$shipped, 'will' => $shipped];
                $restore['shipped'] = !$shipped;
                $restore['shipment_id'] = $sid;
                $apply[] = static fn() => $shipment->setField('DEDUCTED', $shipped ? 'Y' : 'N');
                $warnings[] = $shipped
                    ? 'The goods of this shipment are written off the stock.'
                    : 'The goods of this shipment go back to the stock.';
            }
        }

        $canceled = self::flag($params, 'canceled');
        if ($canceled !== null && (bool)$order->isCanceled() !== $canceled) {
            $reason = $canceled ? self::plainText($params['cancel_reason'] ?? '', 'cancel_reason', 500) : '';
            $changes[] = ['what' => 'canceled', 'was' => !$canceled, 'will' => $canceled] + ($reason !== '' ? ['reason' => $reason] : []);
            $restore['canceled'] = !$canceled;
            $apply[] = static function () use ($order, $canceled, $reason) {
                $r = $order->setField('CANCELED', $canceled ? 'Y' : 'N');
                if ($r->isSuccess() && $canceled && $reason !== '') {
                    $r = $order->setField('REASON_CANCELED', $reason);
                }
                return $r;
            };
            if ($canceled) {
                $warnings[] = 'A cancelled order frees its reserved goods.';
                if (self::hasMail('SALE_ORDER_CANCEL', $siteId)) {
                    $warnings[] = 'The buyer gets the "order cancelled" e-mail.';
                }
            }
        }

        $result = [
            'order_id' => $orderId,
            'account_number' => (string)$order->getField('ACCOUNT_NUMBER'),
            'changes' => $changes,
            'warnings' => array_values(array_unique($warnings)),
        ];
        if (!$changes) {
            $given = array_intersect(array_keys($params), ['manager_comment', 'manager_comment_box', 'paid', 'tracking_number', 'allow_delivery', 'shipped', 'canceled']);
            if (!$given) {
                throw new SystemException("Nothing to change: give manager_comment, paid, tracking_number, allow_delivery, shipped or canceled.");
            }
            return $result + ['dry_run' => $dry, 'message' => "Nothing to change: order #{$orderId} already is so."];
        }
        if ($dry) {
            return $result + ['dry_run' => true];
        }
        if ($sealComment !== null) {
            // sealed before anything is saved: a site that cannot seal changes nothing
            [$was, $will] = $sealComment;
            $restore['manager_comment_box'] = UndoService::seal($was);
            $restore['manager_comment_expected'] = UndoService::secretHash($will);
            $restore['manager_comment_tag'] = UndoService::tag('restore_manager_comment', [$orderId, UndoService::secretHash($was), UndoService::secretHash($will)]);
        }

        foreach ($apply as $step) {
            $r = $step();
            if ($r instanceof \Bitrix\Main\Result && !$r->isSuccess()) {
                throw new SystemException('Bitrix refused the change, nothing is saved: ' . implode('; ', $r->getErrorMessages()));
            }
        }
        $saved = $order->save();
        if (!$saved->isSuccess()) {
            throw new SystemException('Failed to save the order: ' . implode('; ', $saved->getErrorMessages()));
        }

        return $result + [
            'dry_run' => false,
            'message' => "Order #{$orderId} changed: " . implode(', ', array_column($changes, 'what')),
            'undo' => UndoService::make(
                [['action' => 'update_order', 'params' => $restore + ['dry_run' => false]]],
                ["order:{$orderId}"]
            ),
        ];
    }

    /**
     * Change only the status of an order. Nothing else about the order is touched.
     */
    public static function changeOrderStatus(int $orderId, string $statusId): array
    {
        self::checkAccess();

        $statusId = trim($statusId);
        $statuses = self::getStatuses();
        if ($statusId === '' || !isset($statuses[$statusId])) {
            throw new SystemException("Unknown order status '{$statusId}'. Available: " . self::describeStatuses($statuses) . '.');
        }

        $order = Order::load($orderId);
        if (!$order) {
            throw new SystemException("Order #{$orderId} not found.");
        }

        $oldStatusId = (string)$order->getField('STATUS_ID');
        if ($oldStatusId === $statusId) {
            return [
                'order_id' => $orderId,
                'changed' => false,
                'status_id' => $statusId,
                'status_name' => $statuses[$statusId],
                'message' => "Order #{$orderId} already has status '{$statuses[$statusId]}'.",
            ];
        }

        $setResult = $order->setField('STATUS_ID', $statusId);
        if (!$setResult->isSuccess()) {
            throw new SystemException('Failed to set the status: ' . implode('; ', $setResult->getErrorMessages()));
        }
        $saveResult = $order->save();
        if (!$saveResult->isSuccess()) {
            throw new SystemException('Failed to save the order: ' . implode('; ', $saveResult->getErrorMessages()));
        }

        return [
            'order_id' => $orderId,
            'changed' => true,
            'old_status_id' => $oldStatusId,
            'old_status_name' => $statuses[$oldStatusId] ?? null,
            'status_id' => $statusId,
            'status_name' => $statuses[$statusId],
            'undo' => UndoService::make(
                [['action' => 'change_order_status', 'params' => ['order_id' => $orderId, 'status_id' => $oldStatusId]]],
                ["order:{$orderId}"]
            ),
            'message' => "Status of order #{$orderId} changed from '" . ($statuses[$oldStatusId] ?? $oldStatusId) . "' to '{$statuses[$statusId]}'.",
        ];
    }

    /**
     * Whether the shop would e-mail the buyer when an order of this site gets this status.
     * Mirrors \Bitrix\Sale\Notify::sendOrderStatusChange: the status must have the notify flag
     * and the site needs an active mail template of the event SALE_STATUS_CHANGED_<status>.
     *
     * @return array{status_notifies: bool, mail_template: bool}
     */
    private static function statusMail(string $statusId, string $siteId): array
    {
        static $cache = [];
        $key = $statusId . '|' . $siteId;
        if (!isset($cache[$key])) {
            $site = \CSite::GetByID($siteId)->Fetch();
            $status = \CSaleStatus::GetByID($statusId, $site ? (string)$site['LANGUAGE_ID'] : LANGUAGE_ID);
            $by = 'id';
            $order = 'asc';
            $template = \CEventMessage::GetList($by, $order, [
                'TYPE_ID' => 'SALE_STATUS_CHANGED_' . $statusId,
                'ACTIVE' => 'Y',
                'SITE_ID' => $siteId,
            ])->Fetch();
            $cache[$key] = [
                'status_notifies' => is_array($status) && ($status['NOTIFY'] ?? 'N') === 'Y',
                'mail_template' => (bool)$template,
            ];
        }

        return $cache[$key];
    }

    private static function buyerEmail(Order $order): string
    {
        $props = $order->getPropertyCollection();
        $prop = $props ? $props->getUserEmail() : null;
        $email = $prop ? trim((string)$prop->getValue()) : '';
        if ($email === '' && (int)$order->getUserId() > 0) {
            $user = \Bitrix\Main\UserTable::getList(['select' => ['EMAIL'], 'filter' => ['=ID' => (int)$order->getUserId()], 'limit' => 1])->fetch();
            $email = $user ? trim((string)$user['EMAIL']) : '';
        }

        return $email;
    }

    /**
     * Change the status of several orders: a preview with four lists first, then the same plan applied.
     *
     * Only STATUS_ID is written. Cancelled orders are never touched; payment, shipment and the
     * contents of an order are out of reach of this method.
     *
     * @param int[] $orderIds Explicit orders (at most BULK_STATUS_LIMIT), or [] to use the filter
     * @param array{status_id?: string, date_from?: string, date_to?: string, after_id?: int} $filter
     *        The current status is required in a filter
     */
    public static function bulkChangeStatus(
        array $orderIds,
        array $filter,
        string $targetStatus,
        bool $includeSuspicious = false,
        bool $dryRun = true,
        ?string $expectedPlan = null
    ): array {
        self::checkAccess();

        $statuses = self::getStatuses();
        $targetStatus = trim($targetStatus);
        if ($targetStatus === '' || !isset($statuses[$targetStatus])) {
            BulkGuard::refuse('unknown_status', "Unknown order status '{$targetStatus}'.", ['status' => $targetStatus, 'available' => self::statusList($statuses)]);
        }

        $orderIds = array_values(array_unique(array_filter(array_map('intval', $orderIds), static fn($id) => $id > 0)));
        $select = ['ID', 'ACCOUNT_NUMBER', 'DATE_INSERT', 'STATUS_ID', 'PRICE', 'CURRENCY', 'PAYED', 'CANCELED', 'LID'];
        $leftOut = 0;
        $nextAfterId = null;
        $rows = [];
        if ($orderIds) {
            if (count($orderIds) > self::BULK_STATUS_LIMIT) {
                BulkGuard::refuse('too_many', 'Too many orders in one call.', ['cap' => self::BULK_STATUS_LIMIT, 'given' => count($orderIds)]);
            }
            $res = Order::getList(['select' => $select, 'filter' => ['@ID' => $orderIds], 'order' => ['ID' => 'ASC']]);
            while ($row = $res->fetch()) {
                $rows[(int)$row['ID']] = $row;
            }
        } else {
            $current = trim((string)($filter['status_id'] ?? ''));
            if ($current === '') {
                BulkGuard::refuse('filter_needs_status', 'A filter must name the current status of the orders.', ['available' => self::statusList($statuses)]);
            }
            if (!isset($statuses[$current])) {
                BulkGuard::refuse('unknown_status', "Unknown order status '{$current}'.", ['status' => $current, 'available' => self::statusList($statuses)]);
            }
            if ($current === $targetStatus) {
                BulkGuard::refuse('same_status', 'The target status equals the current one: there is nothing to change.', ['status' => $current]);
            }
            $ormFilter = ['=STATUS_ID' => $current, '>ID' => max(0, (int)($filter['after_id'] ?? 0))];
            if ($from = self::parseDate(isset($filter['date_from']) ? (string)$filter['date_from'] : null, 'date_from', '00:00:00')) {
                $ormFilter['>=DATE_INSERT'] = $from;
            }
            if ($to = self::parseDate(isset($filter['date_to']) ? (string)$filter['date_to'] : null, 'date_to', '23:59:59')) {
                $ormFilter['<=DATE_INSERT'] = $to;
            }
            $res = Order::getList([
                'select' => $select,
                'filter' => $ormFilter,
                'order' => ['ID' => 'ASC'],
                'limit' => self::BULK_STATUS_LIMIT,
                'count_total' => true,
            ]);
            while ($row = $res->fetch()) {
                $rows[(int)$row['ID']] = $row;
            }
            $leftOut = max(0, (int)$res->getCount() - count($rows));
            if ($leftOut > 0 && $rows) {
                $nextAfterId = max(array_keys($rows));
            }
        }

        $lists = ['to_change' => [], 'unchanged' => [], 'cannot_change' => [], 'suspicious' => []];
        foreach (array_diff($orderIds, array_keys($rows)) as $missing) {
            $lists['cannot_change'][] = ['order_id' => $missing, 'reason' => 'not_found'];
        }
        foreach ($rows as $id => $row) {
            $item = [
                'order_id' => $id,
                'number' => (string)$row['ACCOUNT_NUMBER'],
                'date' => self::formatDate($row['DATE_INSERT']),
                'old_status' => (string)$row['STATUS_ID'],
                'new_status' => $targetStatus,
                'sum' => (float)$row['PRICE'],
                'currency' => (string)$row['CURRENCY'],
                'paid' => $row['PAYED'] === 'Y',
                'site_id' => (string)$row['LID'],
            ];
            if ($row['CANCELED'] === 'Y') {
                $lists['cannot_change'][] = $item + ['reason' => 'canceled'];
            } elseif ($item['old_status'] === $targetStatus) {
                $lists['unchanged'][] = $item;
            } elseif ($item['old_status'] === 'F') {
                $lists['suspicious'][] = $item + ['warnings' => ['reopens_completed']];
            } elseif ($targetStatus === 'F' && !$item['paid']) {
                $lists['suspicious'][] = $item + ['warnings' => ['unpaid_to_completed']];
            } else {
                $lists['to_change'][] = $item;
            }
        }

        $apply = $includeSuspicious ? array_merge($lists['to_change'], $lists['suspicious']) : $lists['to_change'];
        usort($apply, static fn($a, $b) => $a['order_id'] <=> $b['order_id']);
        $plan = BulkGuard::planHash(array_map(static fn($i) => [$i['order_id'], $i['old_status'], $i['new_status']], $apply));

        // How many buyers the shop itself would e-mail about the new status
        $emails = ['to_change' => 0, 'suspicious' => 0];
        $mail = ['status_notifies' => false, 'mail_template' => false];
        foreach (['to_change', 'suspicious'] as $list) {
            foreach ($lists[$list] as $item) {
                $one = self::statusMail($targetStatus, $item['site_id']);
                $mail['status_notifies'] = $mail['status_notifies'] || $one['status_notifies'];
                $mail['mail_template'] = $mail['mail_template'] || $one['mail_template'];
                if ($one['status_notifies'] && $one['mail_template']) {
                    $order = Order::load($item['order_id']);
                    if ($order && self::buyerEmail($order) !== '') {
                        $emails[$list]++;
                    }
                }
            }
        }

        $response = BulkGuard::response($dryRun, $lists, $apply, $includeSuspicious, count($rows) + count($lists['cannot_change']) - count(array_filter($lists['cannot_change'], static fn($i) => isset($i['number']))), $leftOut);
        $response['target_status'] = $targetStatus;
        $response['status_names'] = $statuses;
        $response['notifications'] = [
            // an estimate from the standard mail settings: custom handlers, SMS and other channels are not visible here
            'basis' => 'standard_mail_settings',
            'status_notifies' => $mail['status_notifies'],
            'mail_template' => $mail['mail_template'],
            'emails_to_change' => $emails['to_change'],
            'emails_suspicious' => $emails['suspicious'],
        ];
        $response['next_after_id'] = $nextAfterId;
        $response['plan_hash'] = $plan;
        if ($dryRun) {
            return $response;
        }

        BulkGuard::checkPlan($expectedPlan, $plan);

        $applied = [];
        $failed = [];
        foreach ($apply as $item) {
            try {
                $order = Order::load($item['order_id']);
                if (!$order || $order->isCanceled() || (string)$order->getField('STATUS_ID') !== $item['old_status']) {
                    throw new SystemException('changed_meanwhile');
                }
                $set = $order->setField('STATUS_ID', $targetStatus);
                if (!$set->isSuccess()) {
                    throw new SystemException(implode('; ', $set->getErrorMessages()));
                }
                $saved = $order->save();
                if (!$saved->isSuccess()) {
                    throw new SystemException(implode('; ', $saved->getErrorMessages()));
                }
                $applied[] = $item;
            } catch (\Throwable $e) {
                $failed[] = ['order_id' => $item['order_id'], 'number' => $item['number'], 'error' => SecurityService::publicError($e)];
            }
        }

        $response['applied'] = count($applied);
        $response['failed'] = $failed;
        if ($applied) {
            $response['undo'] = UndoService::make(
                [['action' => 'restore_order_statuses', 'params' => [
                    'items' => array_map(static fn($i) => ['order_id' => $i['order_id'], 'status_id' => $i['old_status']], $applied),
                ]]],
                array_map(static fn($i) => 'order:' . $i['order_id'], $applied)
            );
        }
        $response['message'] = 'Status changed for ' . count($applied) . ' of ' . count($apply) . " orders (new status: {$statuses[$targetStatus]}).";

        return $response;
    }

    /**
     * Put order statuses back (used by undo). Items: [{order_id, status_id}].
     */
    public static function restoreOrderStatuses(array $items): array
    {
        self::checkAccess();
        if (count($items) > self::BULK_STATUS_LIMIT) {
            throw new SystemException('Too many items to restore in one call.');
        }
        $statuses = self::getStatuses();
        $restored = 0;
        $failed = [];
        foreach ($items as $item) {
            $orderId = (int)($item['order_id'] ?? 0);
            $statusId = (string)($item['status_id'] ?? '');
            try {
                $order = $orderId > 0 && isset($statuses[$statusId]) ? Order::load($orderId) : null;
                if (!$order) {
                    throw new SystemException('order or status not found');
                }
                if ((string)$order->getField('STATUS_ID') !== $statusId) {
                    $set = $order->setField('STATUS_ID', $statusId);
                    $saved = $set->isSuccess() ? $order->save() : $set;
                    if (!$saved->isSuccess()) {
                        throw new SystemException(implode('; ', $saved->getErrorMessages()));
                    }
                }
                $restored++;
            } catch (\Throwable $e) {
                $failed[] = ['order_id' => $orderId, 'error' => SecurityService::publicError($e)];
            }
        }
        if ($failed && !$restored) {
            throw new SystemException('Failed to restore order statuses: ' . $failed[0]['error']);
        }

        return ['restored' => $restored, 'failed' => $failed, 'message' => "Statuses restored for {$restored} orders."];
    }

    /**
     * @param array<string, string> $statuses
     * @return array<int, array{id: string, name: string}>
     */
    private static function statusList(array $statuses): array
    {
        $list = [];
        foreach ($statuses as $id => $name) {
            $list[] = ['id' => (string)$id, 'name' => $name];
        }

        return $list;
    }

    /**
     * @param array<string, string> $statuses
     */
    private static function describeStatuses(array $statuses): string
    {
        $parts = [];
        foreach ($statuses as $id => $name) {
            $parts[] = "{$id} ({$name})";
        }

        return implode(', ', $parts);
    }
}

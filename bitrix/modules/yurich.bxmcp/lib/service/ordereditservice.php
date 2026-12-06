<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use Bitrix\Sale\Basket;
use Bitrix\Sale\Delivery\Services\EmptyDeliveryService;
use Bitrix\Sale\Delivery\Services\Manager as DeliveryManager;
use Bitrix\Sale\Order;
use Bitrix\Sale\PaySystem\Manager as PaySystemManager;

/**
 * What a manager does with the contents of orders: an order taken by phone, and the goods of an
 * order that is not paid or shipped yet. Both preview by default, both are undone by the gateway:
 * a created order is cancelled (never deleted), changed goods get their old quantities back.
 */
class OrderEditService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const MAX_ITEMS = 50;

    private static function checkAccess(): void
    {
        if (Option::get(self::MODULE_ID, 'allow_orders', 'N') !== 'Y') {
            throw new SystemException('Access to orders is disabled. The site administrator can enable it in the settings of the yurich.bxmcp module.');
        }
        if (Option::get(self::MODULE_ID, 'allow_order_manage', 'N') !== 'Y') {
            throw new SystemException('Changing orders (paid mark, tracking number, shipping, cancelling, new orders and their goods) is disabled. The site administrator can enable it in the settings of the yurich.bxmcp module.');
        }
        if (!Loader::includeModule('sale') || !Loader::includeModule('catalog')) {
            throw new SystemException('Modules sale (online store) and catalog are required.');
        }
    }

    private static function dryRun(array $params): bool
    {
        return !array_key_exists('dry_run', $params) || $params['dry_run'] !== false;
    }

    private static function money(float $v): float
    {
        return round($v, 2);
    }

    /**
     * Goods from the params: [{product, quantity, iblock_id?}], each product found by id, code,
     * article or exact name in an infoblock open to the assistant.
     *
     * @return array<int, array{id: int, name: string, iblock_id: int, quantity: float}>
     */
    private static function items($items, int $defaultIblock, bool $allowZero): array
    {
        if (!is_array($items) || !$items) {
            throw new SystemException("'items' is required: a list of {product, quantity}.");
        }
        if (count($items) > self::MAX_ITEMS) {
            throw new SystemException('At most ' . self::MAX_ITEMS . ' goods at once.');
        }
        $out = [];
        foreach (array_values($items) as $i => $item) {
            if (!is_array($item) || !isset($item['product']) || (!is_scalar($item['product']))) {
                throw new SystemException("items[{$i}] needs 'product' (id, code, article or exact name).");
            }
            $qty = $item['quantity'] ?? null;
            if (!is_numeric($qty) || !is_finite((float)$qty) || (float)$qty < 0 || (!$allowZero && (float)$qty <= 0) || (float)$qty > 100000) {
                throw new SystemException("items[{$i}].quantity must be a number " . ($allowZero ? 'from 0' : 'above 0') . ' up to 100000.');
            }
            $iblock = (int)($item['iblock_id'] ?? $defaultIblock);
            if ($iblock <= 0) {
                throw new SystemException("items[{$i}] needs 'iblock_id' (or give 'iblock_id' for all goods).");
            }
            $found = ProductResolver::resolve($iblock, $item['product']);
            self::assertBuyable($found);
            $out[$found['id']] = ['id' => $found['id'], 'name' => $found['name'], 'iblock_id' => $iblock, 'quantity' => (float)$qty + ($out[$found['id']]['quantity'] ?? 0)];
        }

        return $out;
    }

    /**
     * A product with offers (sizes, colours) is not sold as such: name its offers, so the
     * assistant can ask which one.
     */
    private static function assertBuyable(array $found): void
    {
        $row = \Bitrix\Catalog\ProductTable::getList(['select' => ['TYPE'], 'filter' => ['=ID' => $found['id']], 'limit' => 1])->fetch();
        if (!$row || (int)$row['TYPE'] !== \Bitrix\Catalog\ProductTable::TYPE_SKU) {
            return;
        }
        $offers = \CCatalogSku::getOffersList([$found['id']], 0, ['ACTIVE' => 'Y'], ['ID', 'NAME', 'IBLOCK_ID']);
        $list = [];
        $offersIblock = 0;
        foreach ($offers[$found['id']] ?? [] as $offer) {
            $offersIblock = (int)$offer['IBLOCK_ID'];
            if (count($list) < 15) {
                $list[] = $offer['ID'] . ' — ' . $offer['NAME'];
            }
        }
        throw new SystemException(
            "'{$found['name']}' is sold by its offers (size, colour): choose one and give its id"
            . ($offersIblock ? " with iblock_id {$offersIblock}" : '') . '. Offers: ' . ($list ? implode('; ', $list) : 'none active') . '.'
        );
    }

    private static function siteId($given): string
    {
        $sites = [];
        $res = \CSite::GetList('sort', 'asc', ['ACTIVE' => 'Y']);
        while ($row = $res->Fetch()) {
            $sites[] = (string)$row['LID'];
        }
        if ($given !== null && $given !== '') {
            if (!in_array((string)$given, $sites, true)) {
                throw new SystemException("Unknown site id '{$given}'. Sites: " . implode(', ', $sites) . '.');
            }
            return (string)$given;
        }
        if (!$sites) {
            throw new SystemException('The installation has no active site.');
        }

        return $sites[0];
    }

    /** @return array<int, string> id => name of active deliveries a manager can choose */
    public static function deliveries(): array
    {
        $out = [];
        foreach (DeliveryManager::getActiveList() as $row) {
            if ($row['CLASS_NAME'] !== '\\Bitrix\\Sale\\Delivery\\Services\\Group') {
                $out[(int)$row['ID']] = (string)$row['NAME'];
            }
        }

        return $out;
    }

    /** @return array<int, string> id => name of active pay systems (the inner account left out) */
    public static function paySystems(): array
    {
        $out = [];
        $res = PaySystemManager::getList(['select' => ['ID', 'NAME', 'ACTION_FILE'], 'filter' => ['=ACTIVE' => 'Y'], 'order' => ['SORT' => 'ASC']]);
        while ($row = $res->fetch()) {
            if ((string)$row['ACTION_FILE'] !== 'inner') {
                $out[(int)$row['ID']] = (string)$row['NAME'];
            }
        }

        return $out;
    }

    private static function personType(string $siteId, $given): int
    {
        $types = [];
        $res = \Bitrix\Sale\Internals\PersonTypeTable::getList(['select' => ['ID', 'NAME'], 'filter' => ['=ACTIVE' => 'Y'], 'order' => ['SORT' => 'ASC']]);
        while ($row = $res->fetch()) {
            $types[(int)$row['ID']] = (string)$row['NAME'];
        }
        if ($given !== null && $given !== '') {
            if (!isset($types[(int)$given])) {
                throw new SystemException("Unknown person type #{$given}.");
            }
            return (int)$given;
        }
        if (!$types) {
            throw new SystemException('The store has no active person type (физическое лицо / юридическое лицо).');
        }

        return (int)array_key_first($types);
    }

    private static function buyer(array $params, bool $dry): array
    {
        $buyer = is_array($params['buyer'] ?? null) ? $params['buyer'] : [];
        $clean = [];
        foreach (['name' => 200, 'phone' => 40, 'email' => 120] as $key => $max) {
            $v = $buyer[$key] ?? null;
            if ($v === null || $v === '') {
                continue;
            }
            if (!is_scalar($v) || mb_strlen(trim((string)$v)) > $max) {
                throw new SystemException("buyer.{$key} must be text up to {$max} characters.");
            }
            $clean[$key] = trim((string)$v);
        }
        if (isset($clean['email']) && !filter_var($clean['email'], FILTER_VALIDATE_EMAIL)) {
            throw new SystemException('buyer.email is not a valid e-mail.');
        }
        if (empty($clean['phone']) && empty($clean['email'])) {
            throw new SystemException('buyer needs a phone or an e-mail, so the store can reach the buyer.');
        }
        // an existing buyer is used by the e-mail; otherwise the order goes to the shared guest user
        $userId = 0;
        if (!empty($clean['email'])) {
            $u = \Bitrix\Main\UserTable::getList(['select' => ['ID'], 'filter' => ['=EMAIL' => $clean['email'], '=ACTIVE' => 'Y'], 'limit' => 1])->fetch();
            $userId = $u ? (int)$u['ID'] : 0;
        }
        $existing = $userId > 0;
        if (!$existing) {
            $userId = (int)Option::get('sale', 'anonymous_user_id', 0);
            if ($userId <= 0 && !$dry) {
                $userId = (int)\CSaleUser::GetAnonymousUserID();
            }
        }

        return [$clean, $userId, $existing];
    }

    private static function fillProps(Order $order, array $buyer): void
    {
        $props = $order->getPropertyCollection();
        $map = ['name' => $props->getPayerName(), 'phone' => $props->getPhone(), 'email' => $props->getUserEmail()];
        foreach ($map as $key => $prop) {
            if ($prop && isset($buyer[$key])) {
                $prop->setValue($buyer[$key]);
            }
        }
    }

    private static function basketRows(Order $order): array
    {
        $rows = [];
        foreach ($order->getBasket() as $item) {
            $rows[] = [
                'product_id' => (int)$item->getProductId(),
                'name' => (string)$item->getField('NAME'),
                'quantity' => (float)$item->getQuantity(),
                'price' => self::money((float)$item->getPrice()),
                'sum' => self::money((float)$item->getFinalPrice()),
                'can_buy' => $item->canBuy(),
            ];
        }

        return $rows;
    }

    /**
     * A new order for a buyer who called or wrote: goods, buyer, delivery and payment. The
     * preview shows prices with the store's discounts, the delivery price and the total.
     */
    public static function createOrder(array $params): array
    {
        self::checkAccess();
        $dry = self::dryRun($params);
        $siteId = self::siteId($params['site_id'] ?? null);
        $goods = self::items($params['items'] ?? null, (int)($params['iblock_id'] ?? 0), false);
        [$buyer, $userId, $existing] = self::buyer($params, $dry);
        $personType = self::personType($siteId, $params['person_type_id'] ?? null);

        $deliveries = self::deliveries();
        $payments = self::paySystems();
        $deliveryId = isset($params['delivery_id']) ? (int)$params['delivery_id'] : (int)EmptyDeliveryService::getEmptyDeliveryServiceId();
        if (isset($params['delivery_id']) && !isset($deliveries[$deliveryId])) {
            throw new SystemException("Unknown delivery #{$deliveryId}. Available: " . self::describe($deliveries) . '.');
        }
        $payId = isset($params['pay_system_id']) ? (int)$params['pay_system_id'] : (int)(array_key_first($payments) ?? 0);
        if ($payId <= 0 || !isset($payments[$payId])) {
            throw new SystemException(isset($params['pay_system_id']) ? "Unknown pay system #{$payId}. Available: " . self::describe($payments) . '.' : 'The store has no active pay system.');
        }
        $comment = isset($params['comment']) ? trim((string)$params['comment']) : '';
        if (mb_strlen($comment) > 2000) {
            throw new SystemException("'comment' must be at most 2000 characters.");
        }

        $currency = Loader::includeModule('currency') ? \Bitrix\Currency\CurrencyManager::getBaseCurrency() : 'RUB';
        $order = Order::create($siteId, $userId ?: null);
        $order->setPersonTypeId($personType);
        $basket = Basket::create($siteId);
        foreach ($goods as $g) {
            $item = $basket->createItem('catalog', $g['id']);
            $item->setFields([
                'QUANTITY' => $g['quantity'],
                'CURRENCY' => $currency,
                'LID' => $siteId,
                'PRODUCT_PROVIDER_CLASS' => '\\Bitrix\\Catalog\\Product\\CatalogProvider',
            ]);
        }
        $order->setBasket($basket);
        $shipment = $order->getShipmentCollection()->createItem(DeliveryManager::getObjectById($deliveryId));
        foreach ($basket as $bi) {
            $shipment->getShipmentItemCollection()->createItem($bi)->setQuantity($bi->getQuantity());
        }
        self::fillProps($order, $buyer);
        if ($comment !== '') {
            $order->setField('COMMENTS', $comment);
        }
        $order->doFinalAction(true);
        $payment = $order->getPaymentCollection()->createItem(PaySystemManager::getObjectById($payId));
        $payment->setField('SUM', $order->getPrice());
        $payment->setField('CURRENCY', $order->getCurrency());

        $rows = self::basketRows($order);
        $cannot = array_values(array_filter($rows, static fn($r) => !$r['can_buy']));
        $result = [
            'dry_run' => $dry,
            'site_id' => $siteId,
            'items' => $rows,
            'goods_total' => self::money((float)$order->getBasket()->getPrice()),
            'delivery' => ['id' => $deliveryId, 'name' => $deliveries[$deliveryId] ?? 'Без доставки', 'price' => self::money((float)$order->getDeliveryPrice())],
            'pay_system' => ['id' => $payId, 'name' => $payments[$payId]],
            'total' => self::money((float)$order->getPrice()),
            'currency' => $order->getCurrency(),
            'buyer' => ['name' => $buyer['name'] ?? null, 'phone' => $buyer['phone'] ?? null, 'email' => $buyer['email'] ?? null, 'registered_user' => $existing],
            'deliveries_available' => self::listOf($deliveries),
            'pay_systems_available' => self::listOf($payments),
            'buyer_gets_email' => !empty($buyer['email']) && OrderService::hasMail('SALE_NEW_ORDER', $siteId),
        ];
        if ($cannot) {
            $result['warning'] = 'Not available for sale now: ' . implode(', ', array_column($cannot, 'name')) . '. Remove them or check the stock before creating the order.';
        }
        if ($dry) {
            return $result;
        }
        if ($cannot) {
            throw new SystemException($result['warning']);
        }
        $saved = $order->save();
        if (!$saved->isSuccess()) {
            throw new SystemException('The store did not accept the order: ' . implode('; ', $saved->getErrorMessages()));
        }
        $id = (int)$order->getId();

        return $result + [
            'order_id' => $id,
            'account_number' => (string)$order->getField('ACCOUNT_NUMBER'),
            'message' => "Order #{$order->getField('ACCOUNT_NUMBER')} created: " . count($rows) . ' goods, total ' . $result['total'] . ' ' . $result['currency'] . '.',
            // undoing a new order cancels it: an order is never deleted
            'undo' => UndoService::make(
                [['action' => 'update_order', 'params' => ['order_id' => $id, 'canceled' => true, 'cancel_reason' => 'Отменён откатом в bxmcp', 'dry_run' => false]]],
                ["order:{$id}"]
            ),
        ];
    }

    /**
     * Set the quantities of goods in an order that is not paid, shipped or cancelled: a listed
     * product gets the given quantity (0 removes it), a new product is added.
     */
    public static function updateOrderItems(array $params): array
    {
        self::checkAccess();
        $dry = self::dryRun($params);
        $orderId = (int)($params['order_id'] ?? 0);
        $order = $orderId > 0 ? Order::load($orderId) : null;
        if (!$order) {
            throw new SystemException("Order #{$orderId} not found.");
        }
        if ($order->isCanceled()) {
            throw new SystemException("Order #{$orderId} is cancelled: its goods are not changed.");
        }
        if ($order->isPaid() || $order->getSumPaid() > 0) {
            throw new SystemException("Order #{$orderId} is paid already: changing its goods would leave the payment wrong. Take the payment mark off first (update_order paid=false) or make a new order.");
        }
        $shipments = array_values(array_filter(iterator_to_array($order->getShipmentCollection()), static fn($s) => !$s->isSystem()));
        foreach ($shipments as $s) {
            if ($s->getField('DEDUCTED') === 'Y' || $s->getField('ALLOW_DELIVERY') === 'Y') {
                throw new SystemException("Order #{$orderId} is allowed for delivery or shipped: its goods are not changed.");
            }
        }
        if (count($shipments) > 1) {
            throw new SystemException("Order #{$orderId} has several shipments: change its goods in the administrative part.");
        }
        $goods = self::items($params['items'] ?? null, (int)($params['iblock_id'] ?? 0), true);

        $basket = $order->getBasket();
        $before = [];
        foreach ($basket as $item) {
            $before[(int)$item->getProductId()] = ['quantity' => (float)$item->getQuantity(), 'name' => (string)$item->getField('NAME')];
        }
        $wasTotal = (float)$order->getPrice();
        $changes = [];
        $restore = [];
        $currency = $order->getCurrency();
        foreach ($goods as $pid => $g) {
            $old = $before[$pid]['quantity'] ?? 0.0;
            if (abs($old - $g['quantity']) < 0.0001) {
                continue;
            }
            $changes[] = ['product_id' => $pid, 'name' => $g['name'], 'was' => $old, 'will' => $g['quantity']];
            $restore[] = ['product' => $pid, 'quantity' => $old, 'iblock_id' => $g['iblock_id']];
            $existing = null;
            foreach ($basket as $item) {
                if ((int)$item->getProductId() === $pid) {
                    $existing = $item;
                    break;
                }
            }
            if ($existing && $g['quantity'] <= 0) {
                $r = $existing->delete();
            } elseif ($existing) {
                $r = $existing->setField('QUANTITY', $g['quantity']);
            } else {
                $new = $basket->createItem('catalog', $pid);
                $r = $new->setFields(['QUANTITY' => $g['quantity'], 'CURRENCY' => $currency, 'LID' => $order->getSiteId(), 'PRODUCT_PROVIDER_CLASS' => '\\Bitrix\\Catalog\\Product\\CatalogProvider']);
                if ($shipments && $r->isSuccess()) {
                    $shipments[0]->getShipmentItemCollection()->createItem($new)->setQuantity($g['quantity']);
                }
            }
            if ($r instanceof \Bitrix\Main\Result && !$r->isSuccess()) {
                throw new SystemException('The store refused: ' . implode('; ', $r->getErrorMessages()));
            }
        }
        if (!$changes) {
            return ['dry_run' => $dry, 'order_id' => $orderId, 'changes' => [], 'message' => "Nothing to change: order #{$orderId} already has these goods."];
        }
        if ($basket->count() === 0) {
            throw new SystemException('An order cannot be left without goods: cancel it instead (update_order canceled=true).');
        }
        $order->doFinalAction(true);
        $payments = iterator_to_array($order->getPaymentCollection());
        if (count($payments) === 1 && !$payments[0]->isPaid()) {
            $payments[0]->setField('SUM', $order->getPrice());
        }
        $result = [
            'dry_run' => $dry,
            'order_id' => $orderId,
            'account_number' => (string)$order->getField('ACCOUNT_NUMBER'),
            'changes' => $changes,
            'total_was' => self::money($wasTotal),
            'total_will' => self::money((float)$order->getPrice()),
            'currency' => $currency,
        ];
        if ($dry) {
            return $result;
        }
        $saved = $order->save();
        if (!$saved->isSuccess()) {
            throw new SystemException('Failed to save the order: ' . implode('; ', $saved->getErrorMessages()));
        }

        return $result + [
            'message' => "Order #{$result['account_number']}: goods changed, total {$result['total_was']} → {$result['total_will']} {$currency}.",
            'undo' => UndoService::make(
                [['action' => 'update_order_items', 'params' => ['order_id' => $orderId, 'items' => $restore, 'iblock_id' => (int)($params['iblock_id'] ?? 0), 'dry_run' => false]]],
                ["order:{$orderId}"]
            ),
        ];
    }

    private static function describe(array $list): string
    {
        $parts = [];
        foreach ($list as $id => $name) {
            $parts[] = "{$id} — {$name}";
        }

        return $parts ? implode('; ', $parts) : 'none';
    }

    private static function listOf(array $list): array
    {
        $out = [];
        foreach ($list as $id => $name) {
            $out[] = ['id' => $id, 'name' => $name];
        }

        return $out;
    }
}

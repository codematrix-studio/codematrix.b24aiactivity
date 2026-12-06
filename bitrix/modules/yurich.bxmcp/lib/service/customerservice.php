<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\ORM\Fields\ExpressionField;
use Bitrix\Main\SystemException;
use Bitrix\Main\Type\DateTime;
use Bitrix\Main\UserTable;
use Bitrix\Sale\Internals\BasketTable;
use Bitrix\Sale\Internals\OrderPropsValueTable;
use Bitrix\Sale\Order;

/**
 * Buyers of the online store, read only: finding a buyer by phone, e-mail or name, the buyer's
 * card with orders, segments by purchases, and "where is my order".
 *
 * Behind the same switch as orders (allow_orders). Phones and e-mails in lists are masked unless
 * the administrator chose to show contacts in full (option forms_contacts).
 */
class CustomerService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const MAX_LIMIT = 50;
    private const FIND_LIMIT = 20;
    // phones are stored formatted ("555-12-34"): candidates are found by their last two digits,
    // then compared digit by digit
    private const PROP_SCAN = 5000;
    private const SEGMENT_USERS = 20000;

    public const SEGMENTS = ['new', 'loyal', 'at_risk', 'lost', 'one_time'];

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

    public static function maskContacts(): bool
    {
        return Option::get(self::MODULE_ID, 'forms_contacts', 'mask') !== 'full';
    }

    private static function contact(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $value = trim($value);

        return self::maskContacts() ? FormService::maskText($value) : $value;
    }

    /** The shared user of guest orders; read from the option, never created here. */
    private static function anonymousUserId(): int
    {
        return (int)Option::get('sale', 'anonymous_user_id', 0);
    }

    private static function digits(string $value): string
    {
        return (string)preg_replace('/\D/', '', $value);
    }

    /** Phones are compared by their last 10 digits: +7 917…, 8 917… and 917… are the same. */
    private static function phoneKey(string $value): string
    {
        $d = self::digits($value);

        return strlen($d) > 10 ? substr($d, -10) : $d;
    }

    private static function format($value): ?string
    {
        return $value instanceof DateTime ? $value->format('Y-m-d H:i:s') : ($value ? (string)$value : null);
    }

    /**
     * Name and contacts of users as the assistant may see them.
     *
     * @param int[] $userIds
     * @return array<int, array{user_id: int, name: string, email: ?string, phone: ?string}>
     */
    public static function people(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn($id) => $id > 0)));
        if (!$userIds) {
            return [];
        }
        $out = [];
        $res = UserTable::getList([
            'select' => ['ID', 'NAME', 'LAST_NAME', 'SECOND_NAME', 'LOGIN', 'EMAIL', 'PERSONAL_PHONE', 'PERSONAL_MOBILE'],
            'filter' => ['@ID' => $userIds],
        ]);
        while ($row = $res->fetch()) {
            $name = trim(implode(' ', array_filter([(string)$row['NAME'], (string)$row['SECOND_NAME'], (string)$row['LAST_NAME']])));
            $out[(int)$row['ID']] = [
                'user_id' => (int)$row['ID'],
                'name' => $name !== '' ? $name : (self::maskContacts() ? 'покупатель #' . (int)$row['ID'] : (string)$row['LOGIN']),
                'email' => self::contact((string)$row['EMAIL']),
                'phone' => self::contact((string)($row['PERSONAL_MOBILE'] ?: $row['PERSONAL_PHONE'])),
            ];
        }

        return $out;
    }

    /**
     * Orders of users: count, revenue (canceled left out), first and last order.
     *
     * @param int[] $userIds
     * @return array<int, array{orders: int, revenue: float, first_order: ?string, last_order: ?string}>
     */
    private static function stats(array $userIds): array
    {
        if (!$userIds) {
            return [];
        }
        $out = [];
        $res = Order::getList([
            'select' => ['USER_ID', 'CNT', 'SUM_PRICE', 'FIRST_AT', 'LAST_AT'],
            'filter' => ['@USER_ID' => $userIds, '=CANCELED' => 'N'],
            'runtime' => [
                new ExpressionField('CNT', 'COUNT(%s)', ['ID']),
                new ExpressionField('SUM_PRICE', 'SUM(%s)', ['PRICE']),
                new ExpressionField('FIRST_AT', 'MIN(%s)', ['DATE_INSERT']),
                new ExpressionField('LAST_AT', 'MAX(%s)', ['DATE_INSERT']),
            ],
            'group' => ['USER_ID'],
        ]);
        while ($row = $res->fetch()) {
            $out[(int)$row['USER_ID']] = [
                'orders' => (int)$row['CNT'],
                'revenue' => round((float)$row['SUM_PRICE'], 2),
                'first_order' => self::format($row['FIRST_AT']),
                'last_order' => self::format($row['LAST_AT']),
            ];
        }

        return $out;
    }

    /**
     * Ids of orders whose buyer phone or e-mail (order properties) matches the query.
     *
     * @return int[]
     */
    private static function ordersByContact(string $query): array
    {
        $ids = [];
        if (str_contains($query, '@')) {
            $res = OrderPropsValueTable::getList([
                'select' => ['ORDER_ID'],
                'filter' => ['=CODE' => 'EMAIL', '=VALUE' => mb_strtolower($query)],
                'order' => ['ORDER_ID' => 'DESC'],
                'limit' => self::PROP_SCAN,
            ]);
            while ($row = $res->fetch()) {
                $ids[] = (int)$row['ORDER_ID'];
            }
            if (!$ids) {
                // e-mails are not always stored in lower case
                $res = OrderPropsValueTable::getList([
                    'select' => ['ORDER_ID', 'VALUE'],
                    'filter' => ['=CODE' => 'EMAIL', '%VALUE' => str_replace(['%', '_', '\\'], '', substr($query, 0, (int)strpos($query, '@')))],
                    'order' => ['ORDER_ID' => 'DESC'],
                    'limit' => self::PROP_SCAN,
                ]);
                while ($row = $res->fetch()) {
                    if (mb_strtolower(trim((string)$row['VALUE'])) === mb_strtolower($query)) {
                        $ids[] = (int)$row['ORDER_ID'];
                    }
                }
            }

            return $ids;
        }
        $key = self::phoneKey($query);
        if (strlen($key) < 6) {
            return [];
        }
        $res = OrderPropsValueTable::getList([
            'select' => ['ORDER_ID', 'VALUE'],
            'filter' => ['=CODE' => 'PHONE', '%VALUE' => substr($key, -2)],
            'order' => ['ORDER_ID' => 'DESC'],
            'limit' => self::PROP_SCAN,
        ]);
        while ($row = $res->fetch()) {
            if (self::phoneKey((string)$row['VALUE']) === $key) {
                $ids[] = (int)$row['ORDER_ID'];
            }
        }

        return $ids;
    }

    private static function query($value): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw new SystemException("'query' is required: a phone, an e-mail or a name.");
        }
        $value = trim($value);
        if (mb_strlen($value) > 100) {
            throw new SystemException("'query' must be at most 100 characters.");
        }
        if (!str_contains($value, '@') && strlen(self::digits($value)) < 6 && mb_strlen($value) < 2) {
            throw new SystemException("'query' is too short.");
        }

        return $value;
    }

    // ----- find -----------------------------------------------------------------------------

    /**
     * Buyers by phone, e-mail or name: in the order properties and among the site users.
     */
    public static function findCustomers(array $params): array
    {
        self::checkAccess();
        $query = self::query($params['query'] ?? null);
        $anonymous = self::anonymousUserId();

        $userIds = [];
        $orderIds = self::ordersByContact($query);
        if ($orderIds) {
            $res = Order::getList(['select' => ['USER_ID'], 'filter' => ['@ID' => array_slice($orderIds, 0, 500)], 'group' => ['USER_ID']]);
            while ($row = $res->fetch()) {
                $userIds[] = (int)$row['USER_ID'];
            }
        }

        $isPhone = !str_contains($query, '@') && strlen(self::digits($query)) >= 6;
        if (str_contains($query, '@')) {
            $res = UserTable::getList(['select' => ['ID'], 'filter' => ['=EMAIL' => $query], 'limit' => 50]);
            while ($row = $res->fetch()) {
                $userIds[] = (int)$row['ID'];
            }
        } elseif (!$isPhone) {
            // a name: every word must be in the first, middle or last name
            $words = array_values(array_filter(
                preg_split('/\s+/u', mb_strtolower(str_replace(['%', '_'], ' ', $query))) ?: [],
                static fn($w) => mb_strlen($w) >= 2
            ));
            if ($words) {
                $res = UserTable::getList([
                    'select' => ['ID', 'NAME', 'LAST_NAME', 'SECOND_NAME'],
                    'filter' => ['LOGIC' => 'OR', '%NAME' => $words[0], '%LAST_NAME' => $words[0], '%SECOND_NAME' => $words[0]],
                    'limit' => self::PROP_SCAN,
                ]);
                while ($row = $res->fetch()) {
                    $full = mb_strtolower($row['NAME'] . ' ' . $row['SECOND_NAME'] . ' ' . $row['LAST_NAME']);
                    $all = true;
                    foreach ($words as $w) {
                        $all = $all && str_contains($full, $w);
                    }
                    if ($all) {
                        $userIds[] = (int)$row['ID'];
                    }
                }
            }
        } else {
            $key = self::phoneKey($query);
            $res = UserTable::getList([
                'select' => ['ID', 'PERSONAL_PHONE', 'PERSONAL_MOBILE'],
                'filter' => ['LOGIC' => 'OR', '%PERSONAL_PHONE' => substr($key, -2), '%PERSONAL_MOBILE' => substr($key, -2)],
                'limit' => self::PROP_SCAN,
            ]);
            while ($row = $res->fetch()) {
                if (self::phoneKey((string)$row['PERSONAL_PHONE']) === $key || self::phoneKey((string)$row['PERSONAL_MOBILE']) === $key) {
                    $userIds[] = (int)$row['ID'];
                }
            }
        }

        $userIds = array_values(array_diff(array_unique($userIds), [$anonymous, 0]));
        $stats = self::stats($userIds);
        // only people who bought something: staff and other site users are not buyers
        $userIds = array_values(array_filter($userIds, static fn($id) => isset($stats[$id])));
        usort($userIds, static fn($a, $b) => $stats[$b]['revenue'] <=> $stats[$a]['revenue']);
        $userIds = array_slice($userIds, 0, self::FIND_LIMIT);
        $people = self::people($userIds);

        $customers = [];
        foreach ($userIds as $id) {
            if (!isset($people[$id])) {
                continue;
            }
            $customers[] = $people[$id] + $stats[$id];
        }

        return [
            'query' => self::maskContacts() ? FormService::maskText($query) : $query,
            'customers' => $customers,
            // guest orders hang on one shared anonymous user: they are found by find_order instead
            'guest_orders' => $anonymous > 0 && $orderIds
                ? (int)\Bitrix\Sale\Internals\OrderTable::getCount(['@ID' => array_slice($orderIds, 0, 500), '=USER_ID' => $anonymous])
                : 0,
            'contacts_masked' => self::maskContacts(),
        ];
    }

    /** One buyer: contacts, figures, the last orders and what they buy most. */
    public static function getCustomer(array $params): array
    {
        self::checkAccess();
        $userId = (int)($params['user_id'] ?? 0);
        if ($userId <= 0 || $userId === self::anonymousUserId()) {
            throw new SystemException("'user_id' must be the id of a buyer (from find_customers).");
        }
        $stats = self::stats([$userId])[$userId] ?? null;
        $people = $stats ? self::people([$userId]) : [];
        if (!isset($people[$userId])) {
            // a user without orders is not a buyer: staff and other site users are not shown here
            throw new SystemException("Buyer #{$userId} not found.");
        }

        $statuses = OrderService::getStatuses();
        $orders = [];
        $res = Order::getList([
            'select' => ['ID', 'ACCOUNT_NUMBER', 'DATE_INSERT', 'STATUS_ID', 'PRICE', 'CURRENCY', 'PAYED', 'CANCELED'],
            'filter' => ['=USER_ID' => $userId],
            'order' => ['ID' => 'DESC'],
            'limit' => 10,
        ]);
        while ($row = $res->fetch()) {
            $orders[] = [
                'order_id' => (int)$row['ID'],
                'account_number' => (string)$row['ACCOUNT_NUMBER'],
                'date_insert' => self::format($row['DATE_INSERT']),
                'status_name' => $statuses[(string)$row['STATUS_ID']] ?? (string)$row['STATUS_ID'],
                'price' => (float)$row['PRICE'],
                'currency' => (string)$row['CURRENCY'],
                'paid' => $row['PAYED'] === 'Y',
                'canceled' => $row['CANCELED'] === 'Y',
            ];
        }

        $top = [];
        $res = BasketTable::getList([
            'select' => ['PRODUCT_ID', 'ITEM_NAME', 'QTY'],
            'filter' => ['=ORDER.USER_ID' => $userId, '=ORDER.CANCELED' => 'N'],
            'runtime' => [
                new ExpressionField('QTY', 'SUM(%s)', ['QUANTITY']),
                new ExpressionField('ITEM_NAME', 'MAX(%s)', ['NAME']),
            ],
            'group' => ['PRODUCT_ID'],
            'order' => ['QTY' => 'DESC'],
            'limit' => 5,
        ]);
        while ($row = $res->fetch()) {
            $top[] = ['product_id' => (int)$row['PRODUCT_ID'], 'name' => (string)$row['ITEM_NAME'], 'quantity' => (float)$row['QTY']];
        }

        return $people[$userId] + $stats + [
            'average_check' => $stats['orders'] > 0 ? round($stats['revenue'] / $stats['orders'], 2) : 0.0,
            'segment' => self::segmentOf($stats['orders'], $stats['first_order'], $stats['last_order']),
            'recent_orders' => $orders,
            'top_products' => $top,
            'contacts_masked' => self::maskContacts(),
        ];
    }

    // ----- segments -------------------------------------------------------------------------

    private static function daysAgo(?string $date): ?int
    {
        if ($date === null) {
            return null;
        }

        return (int)floor((time() - strtotime($date)) / 86400);
    }

    /**
     * new: the first order within 30 days; loyal: 3+ orders, the last within 180 days;
     * at_risk: 2+ orders, the last 90 to 365 days ago; lost: the last order over a year ago;
     * one_time: one order, 30 to 365 days ago.
     */
    public static function segmentOf(int $orders, ?string $first, ?string $last): ?string
    {
        if ($orders <= 0) {
            return null;
        }
        $sinceFirst = self::daysAgo($first);
        $sinceLast = self::daysAgo($last);
        if ($sinceLast > 365) {
            return 'lost';
        }
        if ($sinceFirst !== null && $sinceFirst <= 30) {
            return 'new';
        }
        if ($orders >= 3 && $sinceLast <= 180) {
            return 'loyal';
        }
        if ($orders >= 2 && $sinceLast >= 90) {
            return 'at_risk';
        }
        if ($orders === 1) {
            return 'one_time';
        }

        return 'loyal';
    }

    /**
     * Buyers split into segments by their orders; with `segment`, the buyers of that segment,
     * the biggest first.
     */
    public static function customerSegments(array $params): array
    {
        self::checkAccess();
        $segment = isset($params['segment']) && $params['segment'] !== '' ? (string)$params['segment'] : null;
        if ($segment !== null && !in_array($segment, self::SEGMENTS, true)) {
            throw new SystemException("'segment' must be one of: " . implode(', ', self::SEGMENTS) . '.');
        }
        $limit = max(1, min(self::MAX_LIMIT, (int)($params['limit'] ?? 20)));
        $anonymous = self::anonymousUserId();

        $summary = [];
        foreach (self::SEGMENTS as $s) {
            $summary[$s] = ['segment' => $s, 'customers' => 0, 'revenue' => 0.0];
        }
        $members = [];
        $res = Order::getList([
            'select' => ['USER_ID', 'CNT', 'SUM_PRICE', 'FIRST_AT', 'LAST_AT'],
            'filter' => ['=CANCELED' => 'N', '!=USER_ID' => $anonymous ?: -1],
            'runtime' => [
                new ExpressionField('CNT', 'COUNT(%s)', ['ID']),
                new ExpressionField('SUM_PRICE', 'SUM(%s)', ['PRICE']),
                new ExpressionField('FIRST_AT', 'MIN(%s)', ['DATE_INSERT']),
                new ExpressionField('LAST_AT', 'MAX(%s)', ['DATE_INSERT']),
            ],
            'group' => ['USER_ID'],
            'order' => ['SUM_PRICE' => 'DESC'],
            'limit' => self::SEGMENT_USERS,
        ]);
        $counted = 0;
        while ($row = $res->fetch()) {
            $counted++;
            $s = self::segmentOf((int)$row['CNT'], self::format($row['FIRST_AT']), self::format($row['LAST_AT']));
            if ($s === null) {
                continue;
            }
            $summary[$s]['customers']++;
            $summary[$s]['revenue'] += (float)$row['SUM_PRICE'];
            if ($s === $segment && count($members) < $limit) {
                $members[(int)$row['USER_ID']] = [
                    'orders' => (int)$row['CNT'],
                    'revenue' => round((float)$row['SUM_PRICE'], 2),
                    'first_order' => self::format($row['FIRST_AT']),
                    'last_order' => self::format($row['LAST_AT']),
                ];
            }
        }
        foreach ($summary as &$row) {
            $row['revenue'] = round($row['revenue'], 2);
        }
        unset($row);

        $list = [];
        if ($members) {
            $people = self::people(array_keys($members));
            foreach ($members as $id => $figures) {
                if (isset($people[$id])) {
                    $list[] = $people[$id] + $figures;
                }
            }
        }

        return [
            'segments' => array_values($summary),
            'customers_counted' => $counted,
            'segment' => $segment,
            'customers' => $list,
            'contacts_masked' => self::maskContacts(),
        ];
    }

    // ----- where is my order ----------------------------------------------------------------

    /**
     * Orders by order number or id, or the last orders of a buyer by phone or e-mail: status,
     * payment, delivery and tracking numbers. No basket and no contacts.
     */
    public static function findOrder(array $params): array
    {
        self::checkAccess();
        $query = self::query($params['query'] ?? null);

        $ids = [];
        $byNumber = Order::getList(['select' => ['ID'], 'filter' => ['=ACCOUNT_NUMBER' => $query], 'limit' => 5])->fetchAll();
        foreach ($byNumber as $row) {
            $ids[] = (int)$row['ID'];
        }
        if (!$ids && preg_match('/^\d{1,10}$/', $query)) {
            $ids = array_map(static fn($r) => (int)$r['ID'], Order::getList(['select' => ['ID'], 'filter' => ['=ID' => (int)$query]])->fetchAll());
        }
        $how = 'number';
        if (!$ids) {
            $how = 'contact';
            $ids = array_slice(array_values(array_unique(self::ordersByContact($query))), 0, 5);
        }

        $statuses = OrderService::getStatuses();
        $orders = [];
        foreach ($ids as $id) {
            $order = Order::load($id);
            if (!$order) {
                continue;
            }
            $statusId = (string)$order->getField('STATUS_ID');
            $orders[] = [
                'order_id' => (int)$order->getId(),
                'account_number' => (string)$order->getField('ACCOUNT_NUMBER'),
                'date_insert' => self::format($order->getField('DATE_INSERT')),
                'status_id' => $statusId,
                'status_name' => $statuses[$statusId] ?? null,
                'date_status' => self::format($order->getField('DATE_STATUS')),
                'price' => (float)$order->getPrice(),
                'currency' => (string)$order->getCurrency(),
                'paid' => (bool)$order->isPaid(),
                'canceled' => (bool)$order->isCanceled(),
                'payments' => OrderService::payments($order),
                'shipments' => OrderService::shipments($order),
                // the internal notes of managers (bitrix_add_order_comment): contacts in them masked like in lists
                'manager_comment' => self::contact((string)$order->getField('COMMENTS')),
            ];
        }
        usort($orders, static fn($a, $b) => $b['order_id'] <=> $a['order_id']);

        return [
            'found_by' => $orders ? $how : null,
            'orders' => $orders,
        ];
    }

    /**
     * The link where the buyer sees the order and pays it, as the store's own e-mails give it,
     * with what is left to pay.
     */
    public static function paymentLink(array $params): array
    {
        self::checkAccess();
        // the public order page shows the buyer's name, phone, e-mail and address unmasked, so the link
        // is handed out only where changing orders is allowed too
        if (Option::get(self::MODULE_ID, 'allow_order_manage', 'N') !== 'Y') {
            throw new SystemException(
                'Ссылку на оплату ассистент выдаёт, только когда в настройках модуля yurich.bxmcp включены обе галочки заказов: «Заказы магазина» и «Разрешить также отметку оплаты, трек-номер…». По ссылке открывается страница заказа с именем, телефоном, e-mail и адресом покупателя без маскировки.'
            );
        }
        $orderId = (int)($params['order_id'] ?? 0);
        $order = $orderId > 0 ? Order::load($orderId) : null;
        if (!$order) {
            throw new SystemException("Order #{$orderId} not found.");
        }
        $link = '';
        if (class_exists('\\Bitrix\\Sale\\Helpers\\Order')) {
            $link = (string)\Bitrix\Sale\Helpers\Order::getPublicLink($order);
        }
        $site = \CSite::GetByID($order->getSiteId())->Fetch() ?: [];
        $host = trim((string)($site['SERVER_NAME'] ?? ''));
        if ($link !== '' && $link[0] === '/' && $host !== '') {
            $link = 'https://' . $host . $link;
        }
        $left = round((float)$order->getPrice() - (float)$order->getSumPaid(), 2);

        return [
            'order_id' => $orderId,
            'account_number' => (string)$order->getField('ACCOUNT_NUMBER'),
            'link' => $link !== '' ? $link : null,
            'paid' => (bool)$order->isPaid(),
            'left_to_pay' => max(0.0, $left),
            'currency' => (string)$order->getCurrency(),
            'note' => $link === ''
                ? 'The store does not give orders a public link. It is switched on in the store settings: «Разрешить просмотр заказа по ссылке» with the path of the order page for the site.'
                : null,
        ];
    }
}

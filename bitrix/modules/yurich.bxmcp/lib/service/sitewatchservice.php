<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use Bitrix\Main\Type\DateTime;

/**
 * What happens on the site, read only:
 *  - catalogChanges: what changed in the open infoblocks and the catalogue since a moment, grouped by who did
 *    it (the 1C exchange, staff by name, the assistant, nobody), with the alarming changes flagged;
 *  - exchangeStatus: when the 1C exchange last came and whether it looks stuck;
 *  - mailLog: the e-mails of the site from the mail queue (b_event), "did the buyer get the letter";
 *  - siteHealth: overdue and failing agents, cron or hits, the mail queue, errors and security events of
 *    the event log, the 1C exchange.
 *
 * Only the open infoblocks are looked at; buyers' e-mails and sales sit behind the orders switch and are
 * masked like everywhere else. Every scan is capped, and an answer says when it is not complete.
 */
class SiteWatchService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const MAX_LIMIT = 50;
    private const MAX_IBLOCKS = 30;
    // rows of prices / products / mails / log records looked at in one call
    private const SCAN = 5000;
    private const MAIL_SCAN = 3000;
    private const LOG_SCAN = 2000;
    private const MAX_DAYS = 31;
    // a staff user who changed this many elements at once probably runs the exchange
    private const BULK_AUTHOR = 100;
    private const MASS_HIDE = 20;
    private const EXCHANGE_LOGIN = ['1c', '1с', 'exchange', 'obmen', 'cml'];

    // ----- common -----------------------------------------------------------------------------

    private static ?int $offset = null;

    /**
     * "Now" by the clock of the database. Bitrix stores the times of elements, prices, letters and agents in
     * the database's time; where its time zone differs from PHP's, comparing them with time() shifts every
     * period by hours. Time zones differ by quarters of an hour, so the difference is rounded to that.
     */
    private static function now(): int
    {
        if (self::$offset === null) {
            self::$offset = 0;
            try {
                $row = Application::getConnection()->query('SELECT NOW() AS NOW_AT')->fetch();
                $db = self::ts($row['NOW_AT'] ?? null);
                if ($db > 0) {
                    self::$offset = (int)(round(($db - time()) / 900) * 900);
                }
            } catch (\Throwable $e) {
                self::$offset = 0;
            }
        }

        return time() + self::$offset;
    }

    private static function limit($value, int $default): int
    {
        return max(1, min(self::MAX_LIMIT, (int)($value ?? $default)));
    }

    private static function ordersAllowed(): bool
    {
        return Option::get(self::MODULE_ID, 'allow_orders', 'N') === 'Y';
    }

    /** @return int[] */
    private static function openIblocks(): array
    {
        return array_values(array_filter(
            array_map('intval', explode(',', (string)Option::get(self::MODULE_ID, 'allowed_iblocks', ''))),
            static fn($id) => $id > 0
        ));
    }

    private static function fmt($value): ?string
    {
        if ($value instanceof \Bitrix\Main\Type\Date) {
            return $value->format('Y-m-d H:i:s');
        }
        if ($value === null || $value === '') {
            return null;
        }
        $ts = MakeTimeStamp((string)$value);

        return $ts ? date('Y-m-d H:i:s', $ts) : null;
    }

    private static function ts($value): int
    {
        if ($value instanceof \Bitrix\Main\Type\Date) {
            return (int)$value->getTimestamp();
        }

        return $value ? (int)MakeTimeStamp((string)$value) : 0;
    }

    /**
     * The start of the period: `since` (YYYY-MM-DD or YYYY-MM-DD HH:MM, site time) or the last `hours`;
     * by default 18:00 of yesterday ("what changed overnight").
     */
    public static function since(array $params): int
    {
        $now = self::now();
        if (isset($params['hours']) && $params['hours'] !== null && $params['hours'] !== '') {
            $hours = (int)$params['hours'];
            if ($hours < 1 || $hours > self::MAX_DAYS * 24) {
                throw new SystemException("'hours' must be between 1 and " . (self::MAX_DAYS * 24) . '.');
            }

            return $now - $hours * 3600;
        }
        $since = $params['since'] ?? null;
        if ($since === null || $since === '') {
            return (int)strtotime('yesterday 18:00', $now);
        }
        if (!is_string($since) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?$/', $since, $m)
            || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            throw new SystemException("'since' must be a date YYYY-MM-DD or a moment YYYY-MM-DD HH:MM.");
        }
        $ts = mktime((int)($m[4] ?? 0), (int)($m[5] ?? 0), (int)($m[6] ?? 0), (int)$m[2], (int)$m[3], (int)$m[1]);
        if ($ts > $now) {
            throw new SystemException("'since' is in the future.");
        }
        if ($ts < $now - self::MAX_DAYS * 86400) {
            throw new SystemException("'since' must be within the last " . self::MAX_DAYS . ' days.');
        }

        return $ts;
    }

    // ----- who changed it ---------------------------------------------------------------------

    /** The service user the assistant's changes carry (never created here). */
    private static function assistantId(): int
    {
        return (int)Option::get(self::MODULE_ID, 'assistant_user_id', '0');
    }

    private static function usersOpen(): bool
    {
        return Option::get(self::MODULE_ID, 'allow_users', 'N') === 'Y';
    }

    private static function formsOpen(): bool
    {
        return Option::get(self::MODULE_ID, 'allow_forms', 'N') === 'Y';
    }

    /** Groups allowed to run the 1C exchange of the catalogue and of orders, without the administrators. */
    private static function exchangeGroups(): array
    {
        $ids = [];
        foreach ([['catalog', '1C_GROUP_PERMISSIONS'], ['sale', '1C_SALE_GROUP_PERMISSIONS']] as [$module, $name]) {
            foreach (explode(',', (string)Option::get($module, $name, '')) as $id) {
                if ((int)$id > 1) {
                    $ids[(int)$id] = true;
                }
            }
        }

        return array_keys($ids);
    }

    private static function looksLikeExchangeLogin(string $login, string $name): bool
    {
        $text = mb_strtolower($login . ' ' . $name);
        foreach (self::EXCHANGE_LOGIN as $word) {
            if (mb_strpos($text, $word) !== false) {
                return true;
            }
        }

        return mb_strpos($text, 'обмен') !== false;
    }

    /**
     * Name and kind of each author: exchange_1c, assistant, staff or system (no user: an agent, a script).
     *
     * @param int[] $ids
     * @return array<int, array{user_id: int, name: string, kind: string}>
     */
    private static function authors(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($id) => $id > 0)));
        $out = [];
        if ($ids) {
            $groups = self::exchangeGroups();
            $assistant = self::assistantId();
            $inGroups = [];
            if ($groups) {
                $res = \Bitrix\Main\UserGroupTable::getList(['select' => ['USER_ID'], 'filter' => ['@USER_ID' => $ids, '@GROUP_ID' => $groups]]);
                while ($g = $res->fetch()) {
                    $inGroups[(int)$g['USER_ID']] = true;
                }
            }
            $withLogins = self::usersOpen();
            // without access to users a name is shown only for administrators and the assistant: in infoblocks
            // filled from the public part the authors are buyers, and their names are personal data
            $admins = [];
            if (!$withLogins) {
                $res = \Bitrix\Main\UserGroupTable::getList(['select' => ['USER_ID'], 'filter' => ['@USER_ID' => $ids, '=GROUP_ID' => 1]]);
                while ($g = $res->fetch()) {
                    $admins[(int)$g['USER_ID']] = true;
                }
            }
            $res = \Bitrix\Main\UserTable::getList(['select' => ['ID', 'LOGIN', 'NAME', 'LAST_NAME'], 'filter' => ['@ID' => array_slice($ids, 0, 200)]]);
            while ($u = $res->fetch()) {
                $id = (int)$u['ID'];
                $full = trim((string)$u['NAME'] . ' ' . (string)$u['LAST_NAME']);
                $kind = 'staff';
                if ($id === $assistant) {
                    $kind = 'assistant';
                } elseif (isset($inGroups[$id]) || self::looksLikeExchangeLogin((string)$u['LOGIN'], $full)) {
                    $kind = 'exchange_1c';
                }
                // logins are shown only with access to users; otherwise the name of an administrator or the
                // assistant, or a number
                if (isset($admins[$id]) || $id === $assistant) {
                    $name = $full !== '' ? $full : 'сотрудник #' . $id;
                } elseif ($kind === 'exchange_1c') {
                    $name = 'обмен с 1С (пользователь #' . $id . ')';
                } else {
                    $name = 'пользователь #' . $id;
                }
                if ($withLogins) {
                    $name = $full !== '' ? $full . ' (' . $u['LOGIN'] . ')' : (string)$u['LOGIN'];
                }
                $out[$id] = [
                    'user_id' => $id,
                    'name' => $name,
                    'kind' => $kind,
                ];
            }
        }
        $out[0] = ['user_id' => 0, 'name' => 'no user (an agent, a script or an import)', 'kind' => 'system'];

        return $out;
    }

    /** Users that run the exchange: by their groups or by a login like "1c" / "exchange". @return int[] */
    private static function exchangeUserIds(): array
    {
        $ids = [];
        $groups = self::exchangeGroups();
        if ($groups) {
            $res = \Bitrix\Main\UserGroupTable::getList(['select' => ['USER_ID'], 'filter' => ['@GROUP_ID' => $groups, '=USER.ACTIVE' => 'Y'], 'limit' => 20]);
            while ($u = $res->fetch()) {
                $ids[(int)$u['USER_ID']] = true;
            }
        }
        $or = ['LOGIC' => 'OR'];
        foreach (self::EXCHANGE_LOGIN as $word) {
            $or[] = ['%LOGIN' => $word];
        }
        $res = \Bitrix\Main\UserTable::getList(['select' => ['ID'], 'filter' => [$or], 'limit' => 20]);
        while ($u = $res->fetch()) {
            $ids[(int)$u['ID']] = true;
        }
        unset($ids[self::assistantId()]);

        return array_keys($ids);
    }

    // ----- what changed overnight -------------------------------------------------------------

    /**
     * What changed since a moment in the open infoblocks: elements created, changed and hidden by author;
     * prices and stock that changed; and the alarming part (a price far from what buyers paid, a price
     * under the purchase price or zero, best sellers out of stock, many goods hidden at once).
     */
    public static function catalogChanges(array $params): array
    {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('Module iblock (information blocks) is not installed.');
        }
        $since = self::since($params);
        $limit = self::limit($params['limit'] ?? null, 20);
        $jump = (float)($params['jump_percent'] ?? 30);
        if ($jump < 5 || $jump > 500) {
            throw new SystemException("'jump_percent' must be between 5 and 500.");
        }
        $open = self::openIblocks();
        if (!$open) {
            throw new SystemException('No infoblock is open to the assistant: the site administrator ticks them in the settings of the yurich.bxmcp module.');
        }
        if (!empty($params['iblock_id'])) {
            $one = (int)$params['iblock_id'];
            if (!IblockService::isIblockAllowed($one)) {
                throw new SystemException("Infoblock #{$one} is not open to the assistant.");
            }
            $open = [$one];
        }
        $notes = [];
        if (count($open) > self::MAX_IBLOCKS) {
            $notes[] = 'Only the first ' . self::MAX_IBLOCKS . ' open infoblocks were looked at.';
            $open = array_slice($open, 0, self::MAX_IBLOCKS);
        }
        $sinceStr = ConvertTimeStamp($since, 'FULL');
        $sinceDt = DateTime::createFromTimestamp($since);

        // elements: counts by author and state, one grouped query per infoblock
        $iblocks = [];
        $byAuthor = [];
        $names = [];
        $res = \CIBlock::GetList([], ['ID' => $open, 'CHECK_PERMISSIONS' => 'N']);
        while ($ib = $res->Fetch()) {
            $names[(int)$ib['ID']] = (string)$ib['NAME'];
        }
        foreach ($open as $iblockId) {
            $row = ['iblock_id' => $iblockId, 'name' => $names[$iblockId] ?? null, 'changed' => 0, 'created' => 0, 'hidden_and_changed' => 0];
            $base = ['IBLOCK_ID' => $iblockId, 'CHECK_PERMISSIONS' => 'N', 'SHOW_NEW' => 'Y'];
            $g = \CIBlockElement::GetList([], $base + ['>=TIMESTAMP_X' => $sinceStr], ['MODIFIED_BY', 'ACTIVE']);
            while ($r = $g->Fetch()) {
                $who = (int)$r['MODIFIED_BY'];
                $cnt = (int)$r['CNT'];
                $row['changed'] += $cnt;
                $byAuthor[$who]['changed'] = ($byAuthor[$who]['changed'] ?? 0) + $cnt;
                $byAuthor[$who]['iblocks'][$iblockId] = ($byAuthor[$who]['iblocks'][$iblockId] ?? 0) + $cnt;
                if ($r['ACTIVE'] === 'N') {
                    $row['hidden_and_changed'] += $cnt;
                    $byAuthor[$who]['hidden'] = ($byAuthor[$who]['hidden'] ?? 0) + $cnt;
                }
            }
            $g = \CIBlockElement::GetList([], $base + ['>=DATE_CREATE' => $sinceStr], ['CREATED_BY']);
            while ($r = $g->Fetch()) {
                $who = (int)$r['CREATED_BY'];
                $row['created'] += (int)$r['CNT'];
                $byAuthor[$who]['created'] = ($byAuthor[$who]['created'] ?? 0) + (int)$r['CNT'];
            }
            $iblocks[] = $row;
        }

        // the latest changed and the hidden ones, newest first
        $select = ['ID', 'IBLOCK_ID', 'NAME', 'ACTIVE', 'MODIFIED_BY', 'TIMESTAMP_X', 'DATE_CREATE'];
        $filter = ['IBLOCK_ID' => $open, 'CHECK_PERMISSIONS' => 'N', 'SHOW_NEW' => 'Y', '>=TIMESTAMP_X' => $sinceStr];
        $recent = [];
        $res = \CIBlockElement::GetList(['TIMESTAMP_X' => 'DESC', 'ID' => 'DESC'], $filter, false, ['nTopCount' => $limit], $select);
        while ($r = $res->Fetch()) {
            $recent[] = self::elementRow($r, $since);
        }
        $hidden = [];
        $res = \CIBlockElement::GetList(['TIMESTAMP_X' => 'DESC', 'ID' => 'DESC'], $filter + ['ACTIVE' => 'N'], false, ['nTopCount' => $limit], $select);
        while ($r = $res->Fetch()) {
            $hidden[] = self::elementRow($r, $since);
        }

        $authors = self::authors(array_merge(array_keys($byAuthor), array_column($recent, 'user_id'), array_column($hidden, 'user_id')));
        $who = static function (int $id) use ($authors): array {
            return $authors[$id] ?? ['user_id' => $id, 'name' => self::usersOpen() ? 'user #' . $id . ' (deleted)' : 'пользователь #' . $id, 'kind' => 'staff'];
        };
        foreach ([&$recent, &$hidden] as &$list) {
            foreach ($list as &$item) {
                $a = $who($item['user_id']);
                $item['who'] = $a['kind'];
                $item['author'] = $a['name'];
            }
            unset($item);
        }
        unset($list);

        $alerts = [];
        $people = [];
        foreach ($byAuthor as $id => $info) {
            $a = $who((int)$id);
            $entry = $a + [
                'changed' => (int)($info['changed'] ?? 0),
                'created' => (int)($info['created'] ?? 0),
                'hidden_and_changed' => (int)($info['hidden'] ?? 0),
                'by_iblock' => $info['iblocks'] ?? [],
            ];
            if ($a['kind'] === 'staff' && $entry['changed'] >= self::BULK_AUTHOR) {
                $entry['looks_like_exchange'] = true;
            }
            $people[] = $entry;
            if ($entry['hidden_and_changed'] >= self::MASS_HIDE) {
                $alerts[] = [
                    'kind' => 'many_hidden',
                    'author' => $a['name'],
                    'who' => $a['kind'],
                    'count' => $entry['hidden_and_changed'],
                    'what' => 'Many elements are inactive now and were changed in the period by the same author.',
                ];
            }
        }
        usort($people, static fn($x, $y) => ($y['changed'] + $y['created']) <=> ($x['changed'] + $x['created']));

        $catalog = null;
        if (Loader::includeModule('catalog')) {
            $catalog = self::catalogPart($open, $sinceDt, $limit, $jump, $params, $alerts, $notes);
        }
        if (self::assistantMode() === 'user') {
            $notes[] = 'The assistant acts as an ordinary user of the site (module settings): its changes are counted under that user.';
        }
        $notes[] = 'Hidden means inactive now and changed in the period: an element hidden earlier and edited now counts too. The values before a change of someone else are not kept by Bitrix; the price check compares with what buyers paid.';

        return [
            'since' => date('Y-m-d H:i:s', $since),
            // a real Unix time, for the service's own journal
            'since_ts' => $since - (self::now() - time()),
            'until' => date('Y-m-d H:i:s', self::now()),
            'iblocks' => $iblocks,
            'changed_total' => array_sum(array_column($iblocks, 'changed')),
            'created_total' => array_sum(array_column($iblocks, 'created')),
            'by_author' => $people,
            'latest' => $recent,
            'hidden' => $hidden,
            'catalog' => $catalog,
            'alerts' => $alerts,
            'exchange_1c' => self::exchangeStatus($open),
            'notes' => $notes,
        ];
    }

    private static function assistantMode(): string
    {
        return (string)Option::get(self::MODULE_ID, 'actor_mode', 'assistant');
    }

    private static function elementRow(array $r, int $since): array
    {
        $created = self::ts($r['DATE_CREATE'] ?? null);

        return [
            'element_id' => (int)$r['ID'],
            'iblock_id' => (int)$r['IBLOCK_ID'],
            'name' => (string)$r['NAME'],
            'active' => $r['ACTIVE'] === 'Y',
            'changed_at' => self::fmt($r['TIMESTAMP_X'] ?? null),
            'new' => $created >= $since,
            'user_id' => (int)$r['MODIFIED_BY'],
        ];
    }

    /** Prices and stock that changed, and the alarms about them. */
    private static function catalogPart(array $open, DateTime $since, int $limit, float $jump, array $params, array &$alerts, array &$notes): array
    {
        $types = [];
        $baseType = 0;
        $res = \Bitrix\Catalog\GroupTable::getList(['select' => ['ID', 'NAME', 'BASE']]);
        while ($t = $res->fetch()) {
            $types[(int)$t['ID']] = (string)$t['NAME'];
            if ($t['BASE'] === 'Y') {
                $baseType = (int)$t['ID'];
            }
        }

        // prices: one row per product and price type (ranges by quantity give several rows)
        $prices = [];
        $rows = 0;
        $priceFilter = ['>=TIMESTAMP_X' => $since, '@ELEMENT.IBLOCK_ID' => $open];
        $purchaseHidden = HiddenService::purchaseHidden();
        if ($purchaseHidden && PriceGuard::purchaseTypeId() > 0) {
            // the price type the owner uses as the purchase price is the purchase price itself
            $priceFilter['!=CATALOG_GROUP_ID'] = PriceGuard::purchaseTypeId();
        }
        $res = \Bitrix\Catalog\PriceTable::getList([
            'select' => ['PRODUCT_ID', 'CATALOG_GROUP_ID', 'PRICE', 'CURRENCY', 'TIMESTAMP_X', 'IBLOCK_ID' => 'ELEMENT.IBLOCK_ID', 'NAME' => 'ELEMENT.NAME'],
            'filter' => $priceFilter,
            'order' => ['TIMESTAMP_X' => 'DESC', 'ID' => 'DESC'],
            'limit' => self::SCAN + 1,
        ]);
        while ($p = $res->fetch()) {
            if (++$rows > self::SCAN) {
                break;
            }
            $key = (int)$p['PRODUCT_ID'] . ':' . (int)$p['CATALOG_GROUP_ID'];
            $prices[$key] ??= [
                'product_id' => (int)$p['PRODUCT_ID'],
                'iblock_id' => (int)$p['IBLOCK_ID'],
                'name' => (string)$p['NAME'],
                'price_type' => $types[(int)$p['CATALOG_GROUP_ID']] ?? (string)$p['CATALOG_GROUP_ID'],
                'base' => (int)$p['CATALOG_GROUP_ID'] === $baseType,
                'price' => (float)$p['PRICE'],
                'currency' => (string)$p['CURRENCY'],
                'changed_at' => self::fmt($p['TIMESTAMP_X']),
            ];
        }
        $pricesComplete = $rows <= self::SCAN;

        // products: quantity and purchase price (TIMESTAMP_X moves with any parameter of the product)
        $products = [];
        $prows = 0;
        $res = \Bitrix\Catalog\ProductTable::getList([
            'select' => ['ID', 'QUANTITY', 'PURCHASING_PRICE', 'PURCHASING_CURRENCY', 'TIMESTAMP_X', 'IBLOCK_ID' => 'IBLOCK_ELEMENT.IBLOCK_ID', 'NAME' => 'IBLOCK_ELEMENT.NAME', 'ACTIVE' => 'IBLOCK_ELEMENT.ACTIVE'],
            'filter' => ['>=TIMESTAMP_X' => $since, '@IBLOCK_ELEMENT.IBLOCK_ID' => $open],
            'order' => ['TIMESTAMP_X' => 'DESC'],
            'limit' => self::SCAN + 1,
        ]);
        while ($p = $res->fetch()) {
            if (++$prows > self::SCAN) {
                break;
            }
            $products[(int)$p['ID']] = $p;
        }
        $productsComplete = $prows <= self::SCAN;

        // what buyers paid lately and how well each sells: only with access to orders
        $useOrders = self::ordersAllowed() && ($params['use_orders'] ?? true) !== false && Loader::includeModule('sale');
        $ids = array_values(array_unique(array_merge(array_column($prices, 'product_id'), array_keys($products))));
        $paid = $useOrders ? self::lastPaid(array_slice($ids, 0, self::SCAN)) : [];
        $sold = $useOrders ? self::soldQty(array_slice($ids, 0, self::SCAN), 30) : [];
        if (!$useOrders) {
            $notes[] = 'Without access to orders the price is not compared with what buyers paid, and best sellers are not told apart.';
        }
        if ($purchaseHidden) {
            $notes[] = 'The owner hid the purchase price: prices are not compared with it, and the price type used as the purchase one is left out.';
        }

        // purchase prices of the goods whose price changed
        $purchase = [];
        $missing = array_values(array_diff(array_column($prices, 'product_id'), array_keys($products)));
        foreach ($products as $id => $p) {
            $purchase[$id] = [(float)$p['PURCHASING_PRICE'], (string)$p['PURCHASING_CURRENCY']];
        }
        if ($missing) {
            $res = \Bitrix\Catalog\ProductTable::getList(['select' => ['ID', 'PURCHASING_PRICE', 'PURCHASING_CURRENCY'], 'filter' => ['@ID' => array_slice($missing, 0, self::SCAN)]]);
            while ($p = $res->fetch()) {
                $purchase[(int)$p['ID']] = [(float)$p['PURCHASING_PRICE'], (string)$p['PURCHASING_CURRENCY']];
            }
        }

        $jumps = [];
        foreach ($prices as $p) {
            $pid = $p['product_id'];
            if ($p['price'] <= 0) {
                $alerts[] = ['kind' => 'zero_price', 'product_id' => $pid, 'iblock_id' => $p['iblock_id'], 'name' => $p['name'], 'price_type' => $p['price_type'], 'price' => $p['price'], 'changed_at' => $p['changed_at']];
                continue;
            }
            [$buy, $buyCur] = $purchase[$pid] ?? [0.0, ''];
            // a hidden purchase price is not compared at all: a yes/no per product would tell it
            if (!$purchaseHidden && $p['base'] && $buy > 0 && ($buyCur === '' || $buyCur === $p['currency']) && $p['price'] < $buy) {
                $alerts[] = ['kind' => 'below_purchase', 'product_id' => $pid, 'iblock_id' => $p['iblock_id'], 'name' => $p['name'], 'price' => $p['price'], 'purchase_price' => $buy, 'currency' => $p['currency'], 'changed_at' => $p['changed_at']];
            }
            if ($p['base'] && isset($paid[$pid]) && $paid[$pid]['currency'] === $p['currency'] && $paid[$pid]['price'] > 0) {
                $was = $paid[$pid]['price'];
                $pct = round(($p['price'] - $was) / $was * 100, 1);
                if (abs($pct) >= $jump) {
                    $jumps[] = ['kind' => 'price_jump', 'product_id' => $pid, 'iblock_id' => $p['iblock_id'], 'name' => $p['name'], 'price' => $p['price'], 'paid_last' => $was, 'paid_at' => $paid[$pid]['at'], 'change_percent' => $pct, 'currency' => $p['currency'], 'changed_at' => $p['changed_at']];
                }
            }
        }
        usort($jumps, static fn($a, $b) => abs($b['change_percent']) <=> abs($a['change_percent']));
        foreach (array_slice($jumps, 0, $limit) as $j) {
            $alerts[] = $j;
        }

        $zeroStock = [];
        $outBest = [];
        foreach ($products as $id => $p) {
            if ((float)$p['QUANTITY'] > 0 || $p['ACTIVE'] !== 'Y') {
                continue;
            }
            $row = ['product_id' => (int)$id, 'iblock_id' => (int)$p['IBLOCK_ID'], 'name' => (string)$p['NAME'], 'quantity' => (float)$p['QUANTITY'], 'changed_at' => self::fmt($p['TIMESTAMP_X'])];
            $zeroStock[] = $row;
            if (!empty($sold[$id])) {
                $outBest[] = $row + ['sold_30_days' => $sold[$id]];
            }
        }
        usort($outBest, static fn($a, $b) => $b['sold_30_days'] <=> $a['sold_30_days']);
        foreach (array_slice($outBest, 0, $limit) as $row) {
            $alerts[] = ['kind' => 'best_seller_out_of_stock'] + $row;
        }

        return [
            'prices_changed' => count($prices),
            'prices' => array_slice(array_values($prices), 0, $limit),
            'prices_scan_complete' => $pricesComplete,
            'products_changed' => count($products),
            'products_scan_complete' => $productsComplete,
            'out_of_stock_now' => count($zeroStock),
            'out_of_stock' => array_slice($zeroStock, 0, $limit),
            'price_jump_percent' => $jump,
            'note' => 'A product counts as changed when its quantity, purchase price or any other trade parameter changed.',
        ];
    }

    /** @return array<int, array{price: float, currency: string, at: ?string}> the latest price buyers paid in 180 days */
    private static function lastPaid(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $out = [];
        $res = \Bitrix\Sale\Internals\BasketTable::getList([
            'select' => ['PRODUCT_ID', 'PRICE', 'BASE_PRICE', 'CURRENCY', 'AT' => 'ORDER.DATE_INSERT'],
            'filter' => ['@PRODUCT_ID' => $ids, '>ORDER_ID' => 0, '=ORDER.CANCELED' => 'N', '>=ORDER.DATE_INSERT' => (new DateTime())->add('-180 days')],
            'order' => ['ID' => 'DESC'],
            'limit' => self::SCAN,
        ]);
        while ($r = $res->fetch()) {
            $pid = (int)$r['PRODUCT_ID'];
            if (!isset($out[$pid])) {
                $price = (float)$r['BASE_PRICE'] > 0 ? (float)$r['BASE_PRICE'] : (float)$r['PRICE'];
                $out[$pid] = ['price' => $price, 'currency' => (string)$r['CURRENCY'], 'at' => self::fmt($r['AT'])];
            }
        }

        return $out;
    }

    /** @return array<int, float> quantity sold in the last `days` days */
    private static function soldQty(array $ids, int $days): array
    {
        if (!$ids) {
            return [];
        }
        $out = [];
        $res = \Bitrix\Sale\Internals\BasketTable::getList([
            'select' => ['PRODUCT_ID', 'QTY'],
            'filter' => ['@PRODUCT_ID' => $ids, '>ORDER_ID' => 0, '=ORDER.CANCELED' => 'N', '>=ORDER.DATE_INSERT' => (new DateTime())->add('-' . $days . ' days')],
            'runtime' => [new \Bitrix\Main\ORM\Fields\ExpressionField('QTY', 'SUM(%s)', ['QUANTITY'])],
            'group' => ['PRODUCT_ID'],
        ]);
        while ($r = $res->fetch()) {
            $out[(int)$r['PRODUCT_ID']] = (float)$r['QTY'];
        }

        return $out;
    }

    // ----- the 1C exchange --------------------------------------------------------------------

    /**
     * When the 1C exchange last came: the files it leaves in /upload/1c_catalog/, the latest change of
     * goods by the exchange user, the last export of orders. Stale after two days without anything.
     *
     * @param int[]|null $open the infoblocks to look at (the open ones by default)
     */
    public static function exchangeStatus(?array $open = null): array
    {
        $now = self::now();
        $open ??= self::openIblocks();
        $traces = [];

        $files = self::exchangeFiles();
        if ($files) {
            $traces['catalog_files'] = $files;
        }

        $users = Loader::includeModule('iblock') ? self::exchangeUserIds() : [];
        if ($users && $open) {
            $res = \CIBlockElement::GetList(['TIMESTAMP_X' => 'DESC'], ['IBLOCK_ID' => $open, 'MODIFIED_BY' => $users, 'CHECK_PERMISSIONS' => 'N', 'SHOW_NEW' => 'Y'], false, ['nTopCount' => 1], ['ID', 'TIMESTAMP_X', 'MODIFIED_BY']);
            if ($r = $res->Fetch()) {
                $a = self::authors([(int)$r['MODIFIED_BY']])[(int)$r['MODIFIED_BY']] ?? null;
                $traces['goods_changed_by_exchange'] = ['at' => self::fmt($r['TIMESTAMP_X']), 'ts' => self::ts($r['TIMESTAMP_X']), 'user' => $a['name'] ?? null];
            }
        }

        $orders = self::ordersExport();
        if ($orders) {
            $traces['orders_export'] = $orders;
        }

        $last = 0;
        foreach ($traces as $t) {
            $last = max($last, (int)($t['ts'] ?? 0));
        }
        $status = 'none';
        $note = 'No traces of a 1C exchange: no files in /upload/1c_catalog/, no exchange user, no export of orders. If the shop works with 1C, the exchange goes some other way.';
        if ($last > 0) {
            $hours = (int)floor(($now - $last) / 3600);
            $status = $hours >= 48 ? 'stale' : 'ok';
            $note = $hours >= 48
                ? "Nothing came from 1C for {$hours} hours. If the exchange runs daily, it has stopped: check the schedule in 1C and the exchange settings of the site."
                : "The last trace of the exchange is {$hours} h old.";
            if (!empty($orders['unconfirmed'])) {
                $status = 'stuck';
                $note = '1C started taking orders but has not confirmed them for over an hour: the order exchange looks stuck (1C may show an error).';
            }
        }

        $out = ['status' => $status, 'last_at' => $last ? date('Y-m-d H:i:s', $last) : null, 'hours_ago' => $last ? (int)floor(($now - $last) / 3600) : null, 'note' => $note];
        foreach ($traces as $k => $t) {
            unset($t['ts']);
            $out[$k] = $t;
        }

        return $out;
    }

    /** The newest XML file the exchange left (the folder is fixed: no name from the request). */
    private static function exchangeFiles(): ?array
    {
        $upload = trim((string)Option::get('main', 'upload_dir', 'upload'), '/');
        if ($upload === '' || strpos($upload, '..') !== false) {
            return null;
        }
        $dir = rtrim((string)Application::getDocumentRoot(), '/') . '/' . $upload . '/1c_catalog';
        if (!is_dir($dir)) {
            return null;
        }
        $newest = 0;
        $count = 0;
        foreach (array_merge(glob($dir . '/*.xml') ?: [], glob($dir . '/*/*.xml') ?: []) as $file) {
            if (++$count > 500) {
                break;
            }
            $newest = max($newest, (int)@filemtime($file));
        }
        if ($newest === 0) {
            return null;
        }

        $newest += self::now() - time(); // the clock of the database, like every other time here

        return ['at' => date('Y-m-d H:i:s', $newest), 'ts' => $newest, 'files' => min($count, 500)];
    }

    /** The last export of orders to 1C and whether 1C confirmed it. */
    private static function ordersExport(): ?array
    {
        $last = 0;
        $committed = 0;
        try {
            $options = Option::getForModule('sale');
        } catch (\Throwable $e) {
            return null;
        }
        foreach ($options as $name => $value) {
            if (strpos((string)$name, 'last_export_time_committed_') === 0) {
                $committed = max($committed, (int)$value);
            } elseif (strpos((string)$name, 'last_export_time_') === 0) {
                $last = max($last, (int)$value);
            }
        }
        if ($last === 0 && $committed === 0) {
            return null;
        }
        $shift = self::now() - time();
        $ts = max($last, $committed) + $shift;
        $committedAt = $committed ? $committed + $shift : 0;

        return [
            'at' => date('Y-m-d H:i:s', $ts),
            'ts' => $ts,
            'confirmed_at' => $committedAt ? date('Y-m-d H:i:s', $committedAt) : null,
            'unconfirmed' => $last > $committed && time() - $last > 3600,
        ];
    }

    // ----- mail -------------------------------------------------------------------------------

    /**
     * Groups of mail events and the switch each one needs: the orders switch opens the shop's letters only;
     * letters about accounts (registration, password, e-mail confirmation) need access to users, letters of
     * web forms need access to forms, and the other letters of the site are not shown at all.
     */
    private const MAIL_GROUPS = [
        'shop' => ['re' => '/^SALE_/', 'like' => ['SALE_%'], 'label' => 'письма магазина (SALE_*)'],
        'users' => ['re' => '/^(NEW_USER|USER_|MAIN_)/', 'like' => ['NEW_USER%', 'USER_%', 'MAIN_%'], 'label' => 'письма об учётных записях (NEW_USER, USER_*, MAIN_*)', 'closed' => 'нужен доступ к пользователям в настройках модуля'],
        'forms' => ['re' => '/^(FORM_|FEEDBACK_FORM)/', 'like' => ['FORM_%', 'FEEDBACK_FORM%'], 'label' => 'письма веб-форм (FORM_*, FEEDBACK_FORM)', 'closed' => 'нужен доступ к формам в настройках модуля'],
    ];
    private const MAIL_OTHER_LABEL = 'прочие письма сайта (не магазина, не учётных записей и не форм): ассистенту не показываются';

    /** @return string[] groups of MAIL_GROUPS open with the current switches */
    private static function mailGroupsOpen(): array
    {
        $open = ['shop'];
        if (self::usersOpen()) {
            $open[] = 'users';
        }
        if (self::formsOpen()) {
            $open[] = 'forms';
        }

        return $open;
    }

    /** Groups of letters an answer leaves out, each with the reason. @return string[] */
    private static function mailLeftOut(array $groups): array
    {
        $open = self::mailGroupsOpen();
        $out = [];
        foreach (self::MAIL_GROUPS as $g => $info) {
            if (!in_array($g, $groups, true)) {
                $out[] = $info['label'] . ': ' . (in_array($g, $open, true) ? 'не относятся к заказу' : $info['closed']);
            }
        }
        $out[] = self::MAIL_OTHER_LABEL;

        return $out;
    }

    private static function mailEventOpen(string $event, array $open): bool
    {
        foreach ($open as $g) {
            if (preg_match(self::MAIL_GROUPS[$g]['re'], $event)) {
                return true;
            }
        }

        return false;
    }

    private const MAIL_STATUS = ['Y' => 'sent', 'N' => 'waiting', 'F' => 'error', 'P' => 'partly_sent', '0' => 'no_template'];
    // fields of a mail event that may be shown; others (check words, passwords, texts) never leave the site
    private const MAIL_FIELDS = ['ORDER_ID', 'ORDER_REAL_ID', 'ORDER_ACCOUNT_NUMBER_ENCODE', 'EMAIL', 'SALE_EMAIL', 'ORDER_DATE', 'ORDER_STATUS', 'ORDER_TRACKING_NUMBER', 'TRACKING_NUMBER', 'PRICE'];

    /**
     * The site's e-mails from the mail queue: for an order, an address or a kind of letter, with the state
     * of each (sent, waiting, error, no template), and whether the queue is stuck.
     */
    public static function mailLog(array $params): array
    {
        if (!self::ordersAllowed()) {
            throw new SystemException('Access to orders is disabled. The site administrator can enable it in the settings of the yurich.bxmcp module.');
        }
        if (!class_exists('\\Bitrix\\Main\\Mail\\Internal\\EventTable')) {
            throw new SystemException('This version of Bitrix has no mail queue table the module can read: update the main module.');
        }
        $limit = self::limit($params['limit'] ?? null, 20);
        $hours = (int)($params['hours'] ?? 72);
        if ($hours < 1 || $hours > self::MAX_DAYS * 24) {
            throw new SystemException("'hours' must be between 1 and " . (self::MAX_DAYS * 24) . '.');
        }
        $since = self::now() - $hours * 3600;
        $status = (string)($params['status'] ?? 'any');
        $codes = array_flip(self::MAIL_STATUS);
        if ($status !== 'any' && !isset($codes[$status])) {
            throw new SystemException("'status' must be one of: any, " . implode(', ', self::MAIL_STATUS) . '.');
        }
        $event = isset($params['event']) ? strtoupper(trim((string)$params['event'])) : '';
        if ($event !== '' && !preg_match('/^[A-Z0-9_]{2,50}$/', $event)) {
            throw new SystemException("'event' is the code of a mail event, like SALE_NEW_ORDER.");
        }
        $email = isset($params['email']) ? mb_strtolower(trim((string)$params['email'])) : '';
        if ($email !== '' && !check_email($email)) {
            throw new SystemException("'email' is not an e-mail address.");
        }
        $mask = CustomerService::maskContacts();

        $order = null;
        $orderQuery = isset($params['order']) ? trim((string)$params['order']) : '';
        if ($orderQuery !== '') {
            $order = self::findOrderForMail($orderQuery);
            // letters of an order start when it is placed
            $since = max(self::now() - self::MAX_DAYS * 86400, $order['ts'] - 60);
        }

        // only the letters of the groups the switches open; the address search runs inside them too
        $groups = $order ? ['shop'] : self::mailGroupsOpen();
        if ($event !== '' && !self::mailEventOpen($event, self::mailGroupsOpen())) {
            if (preg_match(self::MAIL_GROUPS['users']['re'], $event)) {
                throw new SystemException("Письма {$event} — это письма об учётных записях покупателей. Их журнал открывается переключателем доступа к пользователям в настройках модуля yurich.bxmcp.");
            }
            if (preg_match(self::MAIL_GROUPS['forms']['re'], $event)) {
                throw new SystemException("Письма {$event} — это письма веб-форм. Их журнал открывается переключателем доступа к формам в настройках модуля yurich.bxmcp.");
            }
            throw new SystemException("Журнал писем показывает письма магазина (SALE_*), а с доступом к пользователям и к формам — ещё письма об учётных записях и веб-форм. Письма {$event} к ним не относятся и не показываются.");
        }
        $filter = ['>=DATE_INSERT' => DateTime::createFromTimestamp($since)];
        if ($event !== '') {
            $filter['=EVENT_NAME'] = $event;
        } else {
            $or = ['LOGIC' => 'OR'];
            foreach ($groups as $g) {
                foreach (self::MAIL_GROUPS[$g]['like'] as $like) {
                    $or[] = ['%=EVENT_NAME' => $like];
                }
            }
            $filter[] = $or;
        }
        if ($status !== 'any') {
            $filter['=SUCCESS_EXEC'] = $codes[$status];
        }

        $rows = [];
        $scanned = 0;
        $complete = true;
        $res = \Bitrix\Main\Mail\Internal\EventTable::getList([
            'select' => ['ID', 'EVENT_NAME', 'MESSAGE_ID', 'LID', 'C_FIELDS', 'DATE_INSERT', 'DATE_EXEC', 'SUCCESS_EXEC'],
            'filter' => $filter,
            'order' => ['ID' => 'DESC'],
            'limit' => self::MAIL_SCAN + 1,
        ]);
        while ($r = $res->fetch()) {
            if (++$scanned > self::MAIL_SCAN) {
                $complete = false;
                break;
            }
            // LIKE treats '_' as any character: check the prefix exactly
            if (!self::mailEventOpen((string)$r['EVENT_NAME'], $groups)) {
                continue;
            }
            $fields = is_array($r['C_FIELDS']) ? $r['C_FIELDS'] : [];
            if ($order && !self::mailOfOrder($fields, $order)) {
                continue;
            }
            if ($email !== '' && !self::mailTo($fields, $email)) {
                continue;
            }
            $rows[] = [$r, $fields];
        }

        $typeNames = self::eventTypeNames(array_unique(array_map(static fn($x) => (string)$x[0]['EVENT_NAME'], $rows)));
        $counts = array_fill_keys(array_values(self::MAIL_STATUS), 0);
        $mails = [];
        foreach ($rows as [$r, $fields]) {
            $state = self::MAIL_STATUS[(string)$r['SUCCESS_EXEC']] ?? 'unknown';
            $counts[$state] = ($counts[$state] ?? 0) + 1;
            if (count($mails) >= $limit) {
                continue;
            }
            $to = (string)($fields['EMAIL'] ?? '');
            $mails[] = [
                'mail_id' => (int)$r['ID'],
                'event' => (string)$r['EVENT_NAME'],
                'event_name' => $typeNames[(string)$r['EVENT_NAME']] ?? null,
                'site_id' => (string)$r['LID'],
                'to' => $to === '' ? null : ($mask ? FormService::maskText($to) : $to),
                'order_number' => isset($fields['ORDER_ID']) ? (string)$fields['ORDER_ID'] : null,
                'status' => $state,
                'created_at' => self::fmt($r['DATE_INSERT']),
                'sent_at' => self::fmt($r['DATE_EXEC']),
            ];
        }

        $queue = self::mailQueue();
        $out = [
            'since' => date('Y-m-d H:i:s', $since),
            'order' => $order ? ['order_id' => $order['id'], 'account_number' => $order['number'], 'placed_at' => date('Y-m-d H:i:s', $order['ts'])] : null,
            'found' => count($rows),
            'by_status' => array_filter($counts),
            'mails' => $mails,
            'scan_complete' => $complete,
            'queue' => $queue,
            'contacts_masked' => $mask,
            'events_shown' => array_values(array_map(static fn($g) => self::MAIL_GROUPS[$g]['label'], $groups)),
            'events_left_out' => self::mailLeftOut($groups),
            'kept_days' => (int)Option::get('main', 'mail_event_period', 14),
            'note' => 'sent: the site handed the letter to its mail server; whether it reached the inbox (or spam) the site cannot see. error: the mail server refused it. no_template: the event happened but no active mail template exists for it, so no letter was made. The queue keeps letters for kept_days days.',
        ];
        if ($order && !$rows) {
            $out['hint'] = 'No letters of this order in the queue: it may be older than the queue keeps, or the store sends no letters for these events (see types=true).';
        }
        if (!empty($params['types'])) {
            $out['types'] = self::mailTypes($limit, self::mailGroupsOpen());
        }

        return $out;
    }

    private static function findOrderForMail(string $query): array
    {
        if (!Loader::includeModule('sale')) {
            throw new SystemException('Module sale (online store) is not installed.');
        }
        if (mb_strlen($query) > 50) {
            throw new SystemException("'order' is the number of an order.");
        }
        $row = \Bitrix\Sale\Order::getList(['select' => ['ID', 'ACCOUNT_NUMBER', 'DATE_INSERT'], 'filter' => ['=ACCOUNT_NUMBER' => $query], 'limit' => 1])->fetch();
        if (!$row && preg_match('/^\d{1,10}$/', $query)) {
            $row = \Bitrix\Sale\Order::getList(['select' => ['ID', 'ACCOUNT_NUMBER', 'DATE_INSERT'], 'filter' => ['=ID' => (int)$query], 'limit' => 1])->fetch();
        }
        if (!$row) {
            throw new SystemException("Order '{$query}' not found.");
        }

        return ['id' => (int)$row['ID'], 'number' => (string)$row['ACCOUNT_NUMBER'], 'ts' => self::ts($row['DATE_INSERT'])];
    }

    private static function mailOfOrder(array $fields, array $order): bool
    {
        if (isset($fields['ORDER_REAL_ID']) && (int)$fields['ORDER_REAL_ID'] === $order['id']) {
            return true;
        }
        foreach (['ORDER_ID', 'ORDER_ACCOUNT_NUMBER_ENCODE'] as $k) {
            if (isset($fields[$k]) && is_scalar($fields[$k]) && in_array((string)$fields[$k], [$order['number'], urlencode($order['number']), (string)$order['id']], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a letter went to this address: a whole address of an e-mail field only, case aside. A
     * part of an address never matches, so a masked address cannot be guessed letter by letter.
     */
    private static function mailTo(array $fields, string $email): bool
    {
        $email = mb_strtolower(trim($email));
        foreach ($fields as $k => $v) {
            if (!is_string($v) || stripos((string)$k, 'EMAIL') === false) {
                continue;
            }
            foreach (preg_split('~[\s,;<>"\'()]+~', mb_strtolower($v), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $address) {
                if ($address === $email) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return array<string, string> code => name of the mail event type */
    private static function eventTypeNames(array $codes): array
    {
        $out = [];
        if (!$codes) {
            return $out;
        }
        $res = \Bitrix\Main\Mail\Internal\EventTypeTable::getList([
            'select' => ['EVENT_NAME', 'NAME', 'LID'],
            'filter' => ['@EVENT_NAME' => array_values($codes)],
        ]);
        while ($r = $res->fetch()) {
            if (!isset($out[$r['EVENT_NAME']]) || $r['LID'] === LANGUAGE_ID) {
                $out[(string)$r['EVENT_NAME']] = (string)$r['NAME'];
            }
        }

        return $out;
    }

    /** Kinds of letters the site has templates for, with their subjects. */
    private static function mailTypes(int $limit, array $groups): array
    {
        $out = [];
        $by = 'event_name';
        $order = 'asc';
        $res = \CEventMessage::GetList($by, $order, []);
        $count = 0;
        while ($m = $res->Fetch()) {
            $code = (string)$m['EVENT_NAME'];
            if (!self::mailEventOpen($code, $groups)) {
                continue;
            }
            $out[$code] ??= ['event' => $code, 'templates' => 0, 'active' => 0, 'subjects' => []];
            $out[$code]['templates']++;
            if ($m['ACTIVE'] === 'Y') {
                $out[$code]['active']++;
                if (count($out[$code]['subjects']) < 3) {
                    $out[$code]['subjects'][] = mb_substr(strip_tags((string)$m['SUBJECT']), 0, 150);
                }
            }
            if (++$count >= 1000) {
                break;
            }
        }
        $names = self::eventTypeNames(array_keys($out));
        foreach ($out as $code => &$t) {
            $t['name'] = $names[$code] ?? null;
        }
        unset($t);
        // the shop's letters first
        uksort($out, static fn($a, $b) => [strpos($a, 'SALE_') !== 0, $a] <=> [strpos($b, 'SALE_') !== 0, $b]);

        return array_slice(array_values($out), 0, max($limit, 50));
    }

    /** Letters waiting to be sent and how long the oldest waits. */
    private static function mailQueue(): array
    {
        $waiting = (int)\Bitrix\Main\Mail\Internal\EventTable::getCount(['=SUCCESS_EXEC' => 'N']);
        $oldest = null;
        if ($waiting > 0) {
            $r = \Bitrix\Main\Mail\Internal\EventTable::getList(['select' => ['DATE_INSERT'], 'filter' => ['=SUCCESS_EXEC' => 'N'], 'order' => ['ID' => 'ASC'], 'limit' => 1])->fetch();
            $oldest = $r ? self::ts($r['DATE_INSERT']) : null;
        }
        $failed = (int)\Bitrix\Main\Mail\Internal\EventTable::getCount(['=SUCCESS_EXEC' => 'F', '>=DATE_INSERT' => (new DateTime())->add('-1 day')]);
        $minutes = $oldest ? (int)floor((self::now() - $oldest) / 60) : 0;
        $stuck = $waiting > 0 && $minutes >= 15;
        $mode = self::schedulerMode();

        return [
            'waiting' => $waiting,
            'oldest_waiting_at' => $oldest ? date('Y-m-d H:i:s', $oldest) : null,
            'oldest_waiting_minutes' => $oldest ? $minutes : null,
            'failed_24h' => $failed,
            'stuck' => $stuck,
            'sent_by' => $mode,
            'why' => $stuck
                ? ($mode === 'cron'
                    ? 'Letters are sent by cron on this site and wait for ' . $minutes . ' min: the cron job (bitrix/modules/main/tools/cron_events.php) does not seem to run.'
                    : 'Letters are sent on visits of the site and wait for ' . $minutes . ' min: there were no visits, or sending fails (check the mail settings of the hosting).')
                : null,
        ];
    }

    // ----- health -----------------------------------------------------------------------------

    /** cron: agents and letters run from the cron job; hits: on visits of the site. */
    private static function schedulerMode(): string
    {
        return (Option::get('main', 'agents_use_crontab', 'N') === 'Y' || (defined('BX_CRONTAB_SUPPORT') && BX_CRONTAB_SUPPORT === true))
            ? 'cron' : 'hits';
    }

    /**
     * A short answer to "is the site all right": overdue and failing agents, how they run, the mail queue,
     * errors and security events of the event log for `hours` (default 24), and the 1C exchange.
     */
    public static function siteHealth(array $params): array
    {
        // agents, the mail queue and the event log are the administrator's business: a switch of its own
        if (Option::get(self::MODULE_ID, 'allow_site_health', 'N') !== 'Y') {
            throw new SystemException(
                'The site health check is disabled. The site administrator can enable it in the settings of the yurich.bxmcp module (tab "Access", "Site health").'
            );
        }
        $limit = self::limit($params['limit'] ?? null, 10);
        $hours = (int)($params['hours'] ?? 24);
        if ($hours < 1 || $hours > self::MAX_DAYS * 24) {
            throw new SystemException("'hours' must be between 1 and " . (self::MAX_DAYS * 24) . '.');
        }
        $problems = [];

        $agents = self::agents($limit);
        if ($agents['overdue_total'] > 0) {
            $problems[] = $agents['overdue_total'] . ' background agent(s) are overdue.';
        }
        if ($agents['failing_total'] > 0) {
            $problems[] = $agents['failing_total'] . ' agent(s) failed on the last run.';
        }
        if ($agents['why']) {
            $problems[] = $agents['why'];
        }

        $mail = null;
        if (class_exists('\\Bitrix\\Main\\Mail\\Internal\\EventTable')) {
            $mail = self::mailQueue();
            if ($mail['stuck']) {
                $problems[] = $mail['why'];
            }
            if ($mail['failed_24h'] > 0) {
                $problems[] = $mail['failed_24h'] . ' letter(s) were refused by the mail server in 24 h.';
            }
        }

        $log = self::eventLog($hours, $limit);
        if ($log['errors_total'] > 0) {
            $problems[] = $log['errors_total'] . ' error(s) in the event log for ' . $hours . ' h.';
        }
        if (($log['security']['failed_logins'] ?? 0) >= 20) {
            $problems[] = $log['security']['failed_logins'] . ' failed logins for ' . $hours . ' h: someone may be guessing passwords.';
        }

        $exchange = self::exchangeStatus();
        if (in_array($exchange['status'], ['stale', 'stuck'], true)) {
            $problems[] = $exchange['note'];
        }

        return [
            'ok' => !$problems,
            'problems' => $problems,
            'agents' => $agents,
            'mail_queue' => $mail,
            'event_log' => $log,
            'exchange_1c' => $exchange,
            'checked_at' => date('Y-m-d H:i:s', self::now()),
            'note' => 'Read only. Agents are switched on and off by the administrator in Settings → Product settings → Agents (/bitrix/admin/agent_list.php): a wrong switch stops letters, the exchange or cache cleaning.',
        ];
    }

    private static function agents(int $limit): array
    {
        $now = self::now();
        $total = 0;
        $active = 0;
        $lastRun = 0;
        $overdue = [];
        $failing = [];
        $res = \CAgent::GetList(['ID' => 'ASC'], []);
        while ($a = $res->Fetch()) {
            if (++$total > 3000) {
                break;
            }
            $lastRun = max($lastRun, self::ts($a['LAST_EXEC'] ?? null));
            if ($a['ACTIVE'] !== 'Y') {
                continue;
            }
            $active++;
            $next = self::ts($a['NEXT_EXEC'] ?? null);
            $interval = max(60, (int)$a['AGENT_INTERVAL']);
            $row = [
                'agent_id' => (int)$a['ID'],
                'module' => (string)$a['MODULE_ID'],
                // what runs, without its arguments (they may hold paths, ids or keys)
                'name' => self::agentName((string)$a['NAME']),
                'last_run' => self::fmt($a['LAST_EXEC'] ?? null),
                'next_run' => self::fmt($a['NEXT_EXEC'] ?? null),
                'interval_minutes' => (int)round($interval / 60),
            ];
            $retries = (int)($a['RETRY_COUNT'] ?? 0);
            $lock = self::ts($a['DATE_CHECK'] ?? null);
            if ($retries > 0 || (($a['RUNNING'] ?? 'N') === 'Y' && $lock > 0 && $lock < $now)) {
                $failing[] = $row + ['failed_runs' => $retries];
            }
            if ($next > 0 && $now - $next > max(900, $interval)) {
                $overdue[] = $row + ['late_minutes' => (int)floor(($now - $next) / 60)];
            }
        }
        usort($overdue, static fn($x, $y) => $y['late_minutes'] <=> $x['late_minutes']);
        $mode = self::schedulerMode();
        $why = null;
        $idle = $lastRun ? (int)floor(($now - $lastRun) / 60) : null;
        if ($overdue && $idle !== null && $idle >= 60) {
            $why = $mode === 'cron'
                ? "No agent has run for {$idle} min and agents run from cron on this site: the cron job (bitrix/modules/main/tools/cron_events.php) does not seem to run."
                : "No agent has run for {$idle} min: agents run on visits of the site, and there were none (or every run fails).";
        }

        return [
            'mode' => $mode,
            'total' => $total,
            'active' => $active,
            'last_run_at' => $lastRun ? date('Y-m-d H:i:s', $lastRun) : null,
            'overdue_total' => count($overdue),
            'overdue' => array_slice($overdue, 0, $limit),
            'failing_total' => count($failing),
            'failing' => array_slice($failing, 0, $limit),
            'why' => $why,
        ];
    }

    /** «CEvent::CleanUpAgent» from «\\CEvent::CleanUpAgent(1, '/path');»: the class without namespace and the method. */
    private static function agentName(string $call): string
    {
        if (preg_match('/([A-Za-z_][A-Za-z0-9_\\\\]*)\s*(?:::|->)\s*([A-Za-z_][A-Za-z0-9_]*)\s*\(/', $call, $m)) {
            $class = (string)substr((string)strrchr('\\' . $m[1], '\\'), 1);

            return $class . '::' . $m[2];
        }
        if (preg_match('/([A-Za-z_][A-Za-z0-9_\\\\]*)\s*\(/', $call, $m)) {
            return (string)substr((string)strrchr('\\' . $m[1], '\\'), 1);
        }

        return 'agent';
    }

    private const SECURITY_TYPES = [
        'USER_LOGINERROR' => 'failed_logins',
        'USER_BLOCKED' => 'users_blocked',
        'USER_PASSWORD_CHANGED' => 'passwords_changed',
        'USER_AUTHORIZE' => 'logins',
        'MCP_GATEWAY_REJECTED' => 'gateway_calls_rejected',
    ];

    /** Errors and security events of the event log: counts and the latest errors, no addresses or logins. */
    private static function eventLog(int $hours, int $limit): array
    {
        $since = self::now() - $hours * 3600;
        $res = \CEventLog::GetList(['ID' => 'DESC'], ['TIMESTAMP_X_1' => ConvertTimeStamp($since, 'FULL')], ['nPageSize' => self::LOG_SCAN, 'iNumPage' => 1, 'bShowAll' => false]);
        $total = (int)$res->NavRecordCount;
        $bySeverity = [];
        $security = [];
        $errorTypes = [];
        $errors = [];
        $scanned = 0;
        while ($r = $res->Fetch()) {
            if (++$scanned > self::LOG_SCAN) {
                break;
            }
            $sev = (string)$r['SEVERITY'];
            $type = (string)$r['AUDIT_TYPE_ID'];
            $bySeverity[$sev] = ($bySeverity[$sev] ?? 0) + 1;
            if (isset(self::SECURITY_TYPES[$type])) {
                $key = self::SECURITY_TYPES[$type];
                $security[$key] = ($security[$key] ?? 0) + 1;
            } elseif ($sev === 'SECURITY') {
                $security['other'] = ($security['other'] ?? 0) + 1;
                $security['other_types'][$type] = true;
            }
            if ($sev === 'ERROR' || $sev === 'CRITICAL') {
                $errorTypes[$type] = ($errorTypes[$type] ?? 0) + 1;
                if (count($errors) < $limit) {
                    // the type, the module and the time only: texts and item ids may hold paths, queries or personal data
                    $errors[] = [
                        'at' => self::fmt($r['TIMESTAMP_X']),
                        'type' => $type,
                        'module' => (string)$r['MODULE_ID'],
                        'severity' => $sev,
                    ];
                }
            }
        }
        if (isset($security['other_types'])) {
            $security['other_types'] = array_slice(array_keys($security['other_types']), 0, 20);
        }
        arsort($errorTypes);

        return [
            'hours' => $hours,
            'records' => $total,
            'by_severity' => $bySeverity,
            'errors_total' => (int)(($bySeverity['ERROR'] ?? 0) + ($bySeverity['CRITICAL'] ?? 0)),
            'error_types' => array_slice($errorTypes, 0, 20, true),
            'errors' => $errors,
            'security' => $security,
            'scan_complete' => $total <= self::LOG_SCAN,
            'note' => 'Texts of the records are not shown: the administrator reads them in Settings → Tools → Event log (/bitrix/admin/event_log.php). Bitrix writes failed logins and other security events only if they are switched on in the settings of the main module (Event log).',
        ];
    }
}

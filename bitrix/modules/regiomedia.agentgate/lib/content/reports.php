<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Main\Type\DateTime;
use Regiomedia\AgentGate\ToolError;

/**
 * Отчёты для агента: дубли товаров и выгрузки таблицей.
 * Только чтение. В выгрузке заказов покупателей нет вовсе — даже номера покупателя.
 */
final class Reports
{
    /** Коды свойства «артикул» в типичных каталогах: обмен с 1С, Аспро, свои. */
    private const ARTICLE_CODES = ['CML2_ARTICLE', 'ARTNUMBER', 'ARTICLE', 'ARTIKUL', 'ART', 'SKU'];

    private const MAX_SCAN = 50000;

    /**
     * Группы товаров с одинаковым названием или артикулом.
     *
     * @param int[] $iblocks доступные ключу типы контента
     */
    public static function duplicates(array $iblocks, string $by, int $limit): array
    {
        $iblocks = Catalog::productIblocks($iblocks);
        if (!$iblocks) {
            throw new ToolError('Среди доступных ключу типов контента нет торгового каталога.');
        }
        Loader::includeModule('iblock');
        $connection = Application::getConnection();
        $groups = [];
        $scanned = 0;
        $article = [];
        foreach ($iblocks as $iblockId) {
            if ($by === 'article') {
                $property = \Bitrix\Iblock\PropertyTable::getList(['select' => ['ID', 'CODE'], 'filter' => ['=IBLOCK_ID' => $iblockId, '@CODE' => self::ARTICLE_CODES, '=PROPERTY_TYPE' => 'S']])->fetchAll();
                if (!$property) {
                    continue;
                }
                $article[$iblockId] = $property[0]['CODE'];
                $rows = $connection->query(
                    'SELECT e.ID, e.NAME, e.ACTIVE, ep.VALUE AS K FROM b_iblock_element e INNER JOIN b_iblock_element_property ep ON ep.IBLOCK_ELEMENT_ID = e.ID AND ep.IBLOCK_PROPERTY_ID = ' . (int) $property[0]['ID']
                    . ' WHERE e.IBLOCK_ID = ' . (int) $iblockId . " AND ep.VALUE <> '' LIMIT " . self::MAX_SCAN
                );
            } else {
                $rows = $connection->query('SELECT e.ID, e.NAME, e.ACTIVE, e.NAME AS K FROM b_iblock_element e WHERE e.IBLOCK_ID = ' . (int) $iblockId . ' LIMIT ' . self::MAX_SCAN);
            }
            while ($row = $rows->fetch()) {
                $scanned++;
                $key = self::normal((string) $row['K']);
                if ($key === '') {
                    continue;
                }
                $groups[$iblockId . '|' . $key][] = ['id' => (int) $row['ID'], 'name' => (string) $row['NAME'], 'active' => $row['ACTIVE'] === 'Y'];
            }
        }
        $groups = array_filter($groups, static fn($g) => count($g) > 1);
        uasort($groups, static fn($a, $b) => count($b) <=> count($a));
        $result = [];
        foreach (array_slice($groups, 0, $limit, true) as $groupKey => $items) {
            [$iblockId, $value] = explode('|', $groupKey, 2);
            $result[] = ['iblock_id' => (int) $iblockId, ($by === 'article' ? 'article' : 'name') => $by === 'article' ? $value : $items[0]['name'], 'count' => count($items), 'products' => array_slice($items, 0, 20)];
        }
        return [
            'by' => $by === 'article' ? 'артикул' . ($article ? ' (свойство ' . implode(', ', array_unique($article)) . ')' : '') : 'название без учёта регистра, пробелов и знаков препинания',
            'groups_total' => count($groups),
            'groups' => $result,
            'scanned' => $scanned,
            'note' => ($by === 'article' && !$article ? 'Свойства артикула (' . implode(', ', self::ARTICLE_CODES) . ') в каталоге не нашлось. ' : '')
                . 'Дубль по названию — не всегда ошибка (разные объёмы, цвета). Склеивать и удалять товары шлюз не умеет: предложите человеку, что сделать.',
        ];
    }

    private static function normal(string $text): string
    {
        $text = mb_strtolower(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return trim((string) preg_replace('/[\s\p{P}]+/u', ' ', $text));
    }

    /** Товары таблицей CSV (разделитель «;»), по частям. */
    public static function products(array $iblocks, array $filter, int $limit, int $page, bool $withCost = false): array
    {
        $found = Catalog::find($iblocks, $filter, $limit, $page, $withCost);
        $sections = [];
        $ids = array_column($found['items'], 'product_id');
        if ($ids) {
            foreach (\Bitrix\Iblock\ElementTable::getList(['select' => ['ID', 'IBLOCK_SECTION_ID', 'CODE', 'XML_ID'], 'filter' => ['@ID' => $ids]])->fetchAll() as $row) {
                $sections[(int) $row['ID']] = $row;
            }
        }
        $names = [];
        $sectionIds = array_filter(array_unique(array_map(static fn($r) => (int) $r['IBLOCK_SECTION_ID'], $sections)));
        if ($sectionIds) {
            foreach (\Bitrix\Iblock\SectionTable::getList(['select' => ['ID', 'NAME'], 'filter' => ['@ID' => array_values($sectionIds)]])->fetchAll() as $row) {
                $names[(int) $row['ID']] = (string) $row['NAME'];
            }
        }
        $lines = [['ID', 'Название', 'Код', 'Внешний код', 'Раздел', 'Активен', 'Можно купить', 'Остаток', 'Базовая цена', 'Валюта', 'С предложениями', 'Адрес']];
        foreach ($found['items'] as $item) {
            $row = $sections[$item['product_id']] ?? [];
            $lines[] = [
                $item['product_id'], $item['name'], (string) ($row['CODE'] ?? ''), (string) ($row['XML_ID'] ?? ''),
                $names[(int) ($row['IBLOCK_SECTION_ID'] ?? 0)] ?? '', $item['active'] ? 'да' : 'нет', $item['can_buy'] ? 'да' : 'нет',
                $item['stock'], $item['base_price'] ?? '', $item['currency'], $item['with_offers'] ? 'да' : 'нет', $item['url'],
            ];
        }
        return [
            'csv' => self::csv($lines),
            'rows' => count($lines) - 1,
            'total' => $found['total'],
            'page' => $found['page'],
            'pages' => $found['pages'],
            'note' => 'CSV в UTF-8, разделитель «;». Следующая часть — page + 1. Закупочные цены сюда не входят.',
        ];
    }

    /** Заказы таблицей CSV: номер, дата, статус, суммы, оплата, доставка, позиции. Без покупателей. */
    public static function orders(DateTime $from, DateTime $to, int $limit, int $page): array
    {
        if (!Loader::includeModule('sale')) {
            throw new ToolError('На сайте нет модуля «Интернет-магазин».');
        }
        $filter = ['@LID' => ShopConfig::sites(), '>=DATE_INSERT' => $from, '<=DATE_INSERT' => $to];
        $total = (int) \Bitrix\Sale\Internals\OrderTable::getCount($filter);
        $rows = \Bitrix\Sale\Internals\OrderTable::getList([
            'select' => ['ID', 'ACCOUNT_NUMBER', 'DATE_INSERT', 'STATUS_ID', 'CANCELED', 'PAYED', 'PRICE', 'PRICE_DELIVERY', 'DISCOUNT_VALUE', 'SUM_PAID', 'CURRENCY', 'LID'],
            'filter' => $filter,
            'order' => ['ID' => 'ASC'],
            'limit' => $limit,
            'offset' => ($page - 1) * $limit,
        ])->fetchAll();
        $ids = array_map(static fn($r) => (int) $r['ID'], $rows);
        $items = [];
        $pays = [];
        $deliveries = [];
        if ($ids) {
            $connection = Application::getConnection();
            $list = implode(',', $ids);
            foreach ($connection->query("SELECT ORDER_ID, COUNT(*) AS N, SUM(QUANTITY) AS Q FROM b_sale_basket WHERE ORDER_ID IN ({$list}) GROUP BY ORDER_ID")->fetchAll() as $row) {
                $items[(int) $row['ORDER_ID']] = [(int) $row['N'], (float) $row['Q']];
            }
            foreach ($connection->query("SELECT ORDER_ID, PAY_SYSTEM_NAME AS NAME FROM b_sale_order_payment WHERE ORDER_ID IN ({$list})")->fetchAll() as $row) {
                $pays[(int) $row['ORDER_ID']][] = (string) $row['NAME'];
            }
            // SYSTEM — зарезервированное слово MySQL 8: имя столбца — в кавычках
            $system = $connection->getSqlHelper()->quote('SYSTEM');
            foreach ($connection->query("SELECT ORDER_ID, DELIVERY_NAME AS NAME FROM b_sale_order_delivery WHERE ORDER_ID IN ({$list}) AND {$system} = 'N'")->fetchAll() as $row) {
                $deliveries[(int) $row['ORDER_ID']][] = (string) $row['NAME'];
            }
        }
        $statuses = [];
        foreach (\Bitrix\Sale\Internals\StatusLangTable::getList(['select' => ['STATUS_ID', 'NAME'], 'filter' => ['=LID' => 'ru']])->fetchAll() as $row) {
            $statuses[(string) $row['STATUS_ID']] = (string) $row['NAME'];
        }
        $lines = [['ID', 'Номер', 'Дата', 'Статус', 'Отменён', 'Оплачен', 'Сумма', 'Доставка, руб.', 'Скидка', 'Оплачено', 'Валюта', 'Позиций', 'Штук', 'Оплата', 'Доставка', 'Сайт']];
        foreach ($rows as $row) {
            $id = (int) $row['ID'];
            $lines[] = [
                $id, (string) $row['ACCOUNT_NUMBER'], $row['DATE_INSERT'] instanceof DateTime ? $row['DATE_INSERT']->format('Y-m-d H:i') : '',
                $statuses[(string) $row['STATUS_ID']] ?? (string) $row['STATUS_ID'], $row['CANCELED'] === 'Y' ? 'да' : 'нет', $row['PAYED'] === 'Y' ? 'да' : 'нет',
                (float) $row['PRICE'], (float) $row['PRICE_DELIVERY'], (float) $row['DISCOUNT_VALUE'], (float) $row['SUM_PAID'], (string) $row['CURRENCY'],
                $items[$id][0] ?? 0, $items[$id][1] ?? 0, implode(', ', $pays[$id] ?? []), implode(', ', $deliveries[$id] ?? []), (string) $row['LID'],
            ];
        }
        return [
            'csv' => self::csv($lines),
            'rows' => count($lines) - 1,
            'total' => $total,
            'page' => $page,
            'pages' => (int) ceil($total / max(1, $limit)),
            'note' => 'CSV в UTF-8, разделитель «;». Покупателей в выгрузке нет: ни имён, ни контактов, ни адресов. Следующая часть — page + 1.',
        ];
    }

    private static function csv(array $lines): string
    {
        $out = fopen('php://temp', 'r+');
        foreach ($lines as $line) {
            // значения, похожие на формулу, не должны выполниться в таблице
            fputcsv($out, array_map(static fn($v) => is_string($v) && $v !== '' && strpos('=+-@', $v[0]) !== false ? "'" . $v : $v, $line), ';', '"', '\\');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);
        return $csv;
    }
}

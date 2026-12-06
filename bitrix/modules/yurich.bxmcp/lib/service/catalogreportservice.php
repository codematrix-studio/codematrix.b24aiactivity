<?php
namespace Mcp\Gateway\Service;

use Bitrix\Catalog\ProductTable;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CIBlockElement;
use CIBlockProperty;
use CIBlockSection;

/**
 * Read-only reports over a catalog: what is missing in products (health), duplicates, and a flat
 * table of products for export. Nothing here writes to the site. Every scan is bounded by a row
 * cap and a time budget, so a big catalog answers partially (and says so) instead of timing out.
 */
class CatalogReportService
{
    public const HEALTH_SCAN_CAP = 2000;
    public const DUPLICATES_SCAN_CAP = 20000;
    public const EXPORT_MAX_LIMIT = 200;
    private const HEALTH_BATCH = 200;
    private const DUPLICATES_BATCH = 1000;
    private const TIME_BUDGET_SECONDS = 8.0;
    private const MAX_ITEMS_PER_PAGE = 100;
    private const MAX_GROUPS_PER_PAGE = 50;
    private const GROUP_ITEMS_LIMIT = 20;
    private const REQUIRED_PROPERTIES_LIMIT = 20;
    private const SECTIONS_CAP = 3000;
    private const SEO_TITLE_CODE = 'ELEMENT_META_TITLE';
    /** Property codes shops usually keep the article in, most common first. */
    private const ARTICLE_CODES = ['ARTNUMBER', 'CML2_ARTICLE', 'ARTICLE', 'ARTIKUL'];

    public const HEALTH_CHECKS = [
        'no_picture', 'no_detail_text', 'no_price', 'zero_stock', 'no_seo_title', 'empty_required_property',
    ];
    public const DUPLICATE_KEYS = ['article', 'xml_id', 'name'];

    private static function checkIblock(int $iblockId): void
    {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('1C-Bitrix iblock module is not installed.');
        }
        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }
    }

    /**
     * @param array<string, string> $skipped
     * @return array<int, array{check: string, reason: string}>
     */
    private static function reasons(array $skipped): array
    {
        $result = [];
        foreach ($skipped as $check => $reason) {
            $result[] = ['check' => $check, 'reason' => $reason];
        }

        return $result;
    }

    /**
     * Base element filter of a report: the infoblock and, optionally, a section with subsections.
     *
     * @return array<string, mixed>
     */
    private static function scopeFilter(int $iblockId, ?int $sectionId): array
    {
        $filter = ['IBLOCK_ID' => $iblockId];
        if ($sectionId !== null && $sectionId > 0) {
            $section = CIBlockSection::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $sectionId], false, ['ID'])->Fetch();
            if (!$section) {
                throw new SystemException("Section #{$sectionId} not found in infoblock #{$iblockId}.");
            }
            $filter['SECTION_ID'] = $sectionId;
            $filter['INCLUDE_SUBSECTIONS'] = 'Y';
        }

        return $filter;
    }

    private static function isCatalog(int $iblockId): bool
    {
        return Loader::includeModule('catalog') && (bool)\CCatalog::GetByID($iblockId);
    }

    /**
     * Stock rows of products as [productId => ['quantity' => float, 'type' => int]].
     *
     * @param int[] $ids
     * @return array<int, array{quantity: float, type: int}>
     */
    private static function readProducts(array $ids): array
    {
        $result = [];
        if (!$ids) {
            return $result;
        }
        $rows = ProductTable::getList(['select' => ['ID', 'QUANTITY', 'TYPE'], 'filter' => ['@ID' => $ids]]);
        while ($row = $rows->fetch()) {
            $result[(int)$row['ID']] = ['quantity' => (float)$row['QUANTITY'], 'type' => (int)$row['TYPE']];
        }

        return $result;
    }

    /** Set by readCommerce(): the offers infoblock is closed to the assistant, offers were not read. */
    private static bool $offersClosed = false;

    /**
     * Price and stock of products, taking trade offers into account: a product sold through
     * offers (sizes, colors) keeps its price and stock on them, not on itself.
     *
     * @param int[] $ids
     * @return array<int, array{price: ?float, currency: ?string, quantity: float, offers: int}>
     */
    private static function readCommerce(int $iblockId, array $ids): array
    {
        self::$offersClosed = false;
        $prices = PriceService::readBasePrices($ids);
        $products = self::readProducts($ids);

        $offersByProduct = [];
        $offerIds = [];
        $sku = \CCatalogSKU::GetInfoByProductIBlock($iblockId);
        if (is_array($sku) && !IblockService::isIblockAllowed((int)($sku['IBLOCK_ID'] ?? 0))) {
            // offers of an infoblock the owner left closed are not read at all: price and stock of the
            // product itself, and the answer says so
            self::$offersClosed = true;
        } elseif (is_array($sku)) {
            $all = \CCatalogSKU::getOffersList($ids, $iblockId, ['ACTIVE' => 'Y'], ['ID']);
            foreach (is_array($all) ? $all : [] as $productId => $offers) {
                $offersByProduct[(int)$productId] = array_map('intval', array_keys($offers));
                foreach ($offersByProduct[(int)$productId] as $offerId) {
                    $offerIds[] = $offerId;
                }
            }
        }
        $offerPrices = [];
        $offerProducts = [];
        foreach (array_chunk($offerIds, 500) as $chunk) {
            $offerPrices += PriceService::readBasePrices($chunk);
            $offerProducts += self::readProducts($chunk);
        }

        $result = [];
        foreach ($ids as $id) {
            $own = $prices[$id] ?? null;
            $price = ($own && $own['price'] > 0) ? $own['price'] : null;
            $currency = $price !== null ? $own['currency'] : null;
            $quantity = $products[$id]['quantity'] ?? 0.0;
            $offers = $offersByProduct[$id] ?? [];
            if ($offers) {
                $offerQuantity = 0.0;
                foreach ($offers as $offerId) {
                    $offerPrice = $offerPrices[$offerId] ?? null;
                    if ($offerPrice && $offerPrice['price'] > 0 && ($price === null || $offerPrice['price'] < $price)) {
                        $price = $offerPrice['price']; // the lowest offer price is what the shop shows as "from"
                        $currency = $offerPrice['currency'];
                    }
                    $offerQuantity += max(0.0, $offerProducts[$offerId]['quantity'] ?? 0.0);
                }
                $quantity = $offerQuantity;
            }
            $result[$id] = ['price' => $price, 'currency' => $currency, 'quantity' => $quantity, 'offers' => count($offers)];
        }

        return $result;
    }

    /**
     * Who has an SEO title template. Without one Bitrix shows the bare product name as the title.
     *
     * @return array{available: bool, iblock: bool, sections: array<int, true>}
     */
    private static function seoTitleCoverage(int $iblockId): array
    {
        $table = '\\Bitrix\\Iblock\\InheritedPropertyTable';
        if (!class_exists($table)) {
            return ['available' => false, 'iblock' => false, 'sections' => []];
        }
        $own = [];
        $iblockLevel = false;
        $rows = $table::getList([
            'select' => ['ENTITY_TYPE', 'ENTITY_ID', 'TEMPLATE'],
            'filter' => ['=IBLOCK_ID' => $iblockId, '=CODE' => self::SEO_TITLE_CODE, '@ENTITY_TYPE' => ['B', 'S']],
        ]);
        while ($row = $rows->fetch()) {
            if (trim((string)$row['TEMPLATE']) === '') {
                continue;
            }
            if ($row['ENTITY_TYPE'] === 'B') {
                $iblockLevel = true;
            } else {
                $own[(int)$row['ENTITY_ID']] = true;
            }
        }
        if ($iblockLevel || !$own) {
            return ['available' => true, 'iblock' => $iblockLevel, 'sections' => []];
        }

        // A section template covers the whole subtree below it
        $covered = [];
        $ranges = [];
        $res = CIBlockSection::GetList(['LEFT_MARGIN' => 'ASC'], ['IBLOCK_ID' => $iblockId], false, ['ID', 'LEFT_MARGIN', 'RIGHT_MARGIN']);
        while ($row = $res->Fetch()) {
            $left = (int)$row['LEFT_MARGIN'];
            while ($ranges && end($ranges) < $left) {
                array_pop($ranges);
            }
            if (isset($own[(int)$row['ID']])) {
                $ranges[] = (int)$row['RIGHT_MARGIN'];
            }
            if ($ranges) {
                $covered[(int)$row['ID']] = true;
            }
        }

        return ['available' => true, 'iblock' => false, 'sections' => $covered];
    }

    /**
     * Element IDs out of $ids that have their own SEO title template.
     *
     * @param int[] $ids
     * @return array<int, true>
     */
    private static function elementsWithOwnSeoTitle(int $iblockId, array $ids): array
    {
        $result = [];
        $table = '\\Bitrix\\Iblock\\InheritedPropertyTable';
        $rows = $table::getList([
            'select' => ['ENTITY_ID', 'TEMPLATE'],
            'filter' => ['=IBLOCK_ID' => $iblockId, '=CODE' => self::SEO_TITLE_CODE, '=ENTITY_TYPE' => 'E', '@ENTITY_ID' => $ids],
        ]);
        while ($row = $rows->fetch()) {
            if (trim((string)$row['TEMPLATE']) !== '') {
                $result[(int)$row['ENTITY_ID']] = true;
            }
        }

        return $result;
    }

    /**
     * Active required properties of an infoblock as [propertyId => code].
     *
     * @return array<int, string>
     */
    private static function requiredProperties(int $iblockId): array
    {
        $result = [];
        $res = CIBlockProperty::GetList(['SORT' => 'ASC', 'ID' => 'ASC'], ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y']);
        while ($prop = $res->Fetch()) {
            if ($prop['IS_REQUIRED'] === 'Y' && count($result) < self::REQUIRED_PROPERTIES_LIMIT
                && !HiddenService::isHidden($iblockId, (int)$prop['ID'])) {
                $result[(int)$prop['ID']] = (string)($prop['CODE'] ?: 'PROP_' . $prop['ID']);
            }
        }

        return $result;
    }

    /**
     * Active sections with no active products in them or below them.
     *
     * @return array{count: int, items: array<int, array{id: int, name: string}>, complete: bool}
     */
    private static function emptySections(int $iblockId, ?int $sectionId, int $limit): array
    {
        $filter = ['IBLOCK_ID' => $iblockId, 'GLOBAL_ACTIVE' => 'Y', 'CNT_ACTIVE' => 'Y'];
        if ($sectionId !== null && $sectionId > 0) {
            $root = CIBlockSection::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $sectionId], false, ['ID', 'LEFT_MARGIN', 'RIGHT_MARGIN'])->Fetch();
            if ($root) {
                $filter['>=LEFT_MARGIN'] = (int)$root['LEFT_MARGIN'];
                $filter['<=RIGHT_MARGIN'] = (int)$root['RIGHT_MARGIN'];
            }
        }
        $res = CIBlockSection::GetList(
            ['LEFT_MARGIN' => 'ASC'],
            $filter,
            ['ELEMENT_SUBSECTIONS' => 'Y', 'CNT_ACTIVE' => 'Y'],
            ['ID', 'NAME'],
            ['nTopCount' => self::SECTIONS_CAP + 1]
        );
        $seen = 0;
        $count = 0;
        $items = [];
        while ($row = $res->Fetch()) {
            if (++$seen > self::SECTIONS_CAP) {
                break;
            }
            if ((int)$row['ELEMENT_CNT'] === 0) {
                $count++;
                if (count($items) < $limit) {
                    $items[] = ['id' => (int)$row['ID'], 'name' => (string)$row['NAME']];
                }
            }
        }

        return ['count' => $count, 'items' => $items, 'complete' => $seen <= self::SECTIONS_CAP];
    }

    /**
     * What is missing in active products of an infoblock (or of one section with subsections).
     *
     * Scans up to HEALTH_SCAN_CAP products in ID order starting after $afterId; when the cap or
     * the time budget stops the scan, `scan_complete` is false and `next_after_id` continues it.
     *
     * @param string[] $checks Subset of HEALTH_CHECKS; empty means all
     */
    public static function catalogHealth(
        int $iblockId,
        ?int $sectionId = null,
        array $checks = [],
        int $limit = 20,
        int $page = 1,
        int $afterId = 0
    ): array {
        self::checkIblock($iblockId);

        $checks = array_values(array_unique(array_map('strval', $checks)));
        foreach ($checks as $check) {
            if (!in_array($check, self::HEALTH_CHECKS, true)) {
                throw new SystemException("Unknown check '{$check}'. Allowed: " . implode(', ', self::HEALTH_CHECKS) . '.');
            }
        }
        $checks = $checks ?: self::HEALTH_CHECKS;
        $limit = max(1, min(self::MAX_ITEMS_PER_PAGE, $limit));
        $page = max(1, $page);
        $afterId = max(0, $afterId);
        $started = microtime(true);

        $filter = self::scopeFilter($iblockId, $sectionId);
        $filter['ACTIVE'] = 'Y';
        $totalActive = (int)CIBlockElement::GetList([], $filter, []);

        $skipped = [];
        $isCatalog = self::isCatalog($iblockId);
        foreach (['no_price', 'zero_stock'] as $check) {
            if (in_array($check, $checks, true) && !$isCatalog) {
                $skipped[$check] = 'The infoblock is not a trade catalog: products have no prices or stock here.';
            }
        }
        $seo = ['available' => false, 'iblock' => false, 'sections' => []];
        if (in_array('no_seo_title', $checks, true)) {
            $seo = self::seoTitleCoverage($iblockId);
            if (!$seo['available']) {
                $skipped['no_seo_title'] = 'SEO templates are not available in this Bitrix version.';
            }
        }
        $required = in_array('empty_required_property', $checks, true) ? self::requiredProperties($iblockId) : [];
        $active = array_values(array_diff($checks, array_keys($skipped)));

        /** @var array<string, array<int, array<string, mixed>>> $found */
        $found = array_fill_keys($active, []);
        $scanned = 0;
        $lastId = $afterId;
        $stoppedBy = null;
        $complete = false;
        self::$offersClosed = false;

        while (true) {
            if ($scanned >= self::HEALTH_SCAN_CAP) {
                $stoppedBy = 'cap';
                break;
            }
            if (microtime(true) - $started > self::TIME_BUDGET_SECONDS) {
                $stoppedBy = 'time';
                break;
            }
            $batchSize = min(self::HEALTH_BATCH, self::HEALTH_SCAN_CAP - $scanned);
            $res = CIBlockElement::GetList(
                ['ID' => 'ASC'],
                $filter + ['>ID' => $lastId],
                false,
                ['nTopCount' => $batchSize],
                ['ID', 'NAME', 'IBLOCK_SECTION_ID', 'PREVIEW_PICTURE', 'DETAIL_PICTURE', 'DETAIL_TEXT']
            );
            $rows = [];
            while ($row = $res->Fetch()) {
                $rows[(int)$row['ID']] = $row;
            }
            if (!$rows) {
                $complete = true;
                break;
            }
            $ids = array_keys($rows);
            $lastId = max($ids);
            $scanned += count($ids);

            $commerce = array_intersect(['no_price', 'zero_stock'], $active) ? self::readCommerce($iblockId, $ids) : [];
            $ownSeo = (in_array('no_seo_title', $active, true) && !$seo['iblock'])
                ? self::elementsWithOwnSeoTitle($iblockId, $ids)
                : [];
            $emptyProps = [];
            foreach ($required as $propId => $code) {
                $propRes = CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $ids, 'PROPERTY_' . $propId => false], false, false, ['ID']);
                while ($p = $propRes->Fetch()) {
                    $emptyProps[(int)$p['ID']][] = $code;
                }
            }

            foreach ($rows as $id => $row) {
                $item = ['id' => $id, 'name' => (string)$row['NAME']];
                if (isset($found['no_picture']) && !$row['PREVIEW_PICTURE'] && !$row['DETAIL_PICTURE']) {
                    $found['no_picture'][] = $item;
                }
                if (isset($found['no_detail_text']) && trim(strip_tags((string)$row['DETAIL_TEXT'])) === '') {
                    $found['no_detail_text'][] = $item;
                }
                if (isset($found['no_price']) && $commerce[$id]['price'] === null) {
                    $found['no_price'][] = $item;
                }
                if (isset($found['zero_stock']) && $commerce[$id]['quantity'] <= 0) {
                    $found['zero_stock'][] = $item;
                }
                if (
                    isset($found['no_seo_title']) && !$seo['iblock'] && !isset($ownSeo[$id])
                    && !isset($seo['sections'][(int)$row['IBLOCK_SECTION_ID']])
                ) {
                    $found['no_seo_title'][] = $item;
                }
                if (isset($found['empty_required_property']) && isset($emptyProps[$id])) {
                    $found['empty_required_property'][] = $item + ['properties' => $emptyProps[$id]];
                }
            }

            if (count($ids) < $batchSize) {
                $complete = true;
                break;
            }
        }

        $report = [];
        foreach ($found as $check => $items) {
            $report[$check] = [
                'count' => count($items),
                'items' => array_slice($items, ($page - 1) * $limit, $limit),
            ];
        }

        $result = [
            'iblock_id' => $iblockId,
            'section_id' => ($sectionId !== null && $sectionId > 0) ? $sectionId : null,
            'total_active' => $totalActive,
            'scanned' => $scanned,
            'scan_complete' => $complete,
            'stopped_by' => $complete ? null : $stoppedBy,
            'next_after_id' => $complete ? null : $lastId,
            'scan_cap' => self::HEALTH_SCAN_CAP,
            'page' => $page,
            'limit' => $limit,
            'checks' => $report,
            'offers_closed' => self::$offersClosed,
            'skipped_checks' => self::reasons($skipped),
            'required_properties' => array_values($required),
        ];
        if ($afterId === 0) {
            // Sections do not depend on the product window: report them with the first one only
            $result['empty_sections'] = self::emptySections($iblockId, $sectionId, $limit);
        }
        $result['message'] = $complete
            ? "Checked {$scanned} active products."
            : "Checked {$scanned} active products and stopped (" . ($stoppedBy === 'time' ? 'time budget' : 'scan cap')
                . "): the counts cover only this part. Call again with after_id={$lastId} to continue.";

        return $result;
    }

    /**
     * The property that holds the article: the requested code, or the first usual one that exists.
     */
    private static function articleProperty(int $iblockId, ?string $code): ?string
    {
        $codes = self::ARTICLE_CODES;
        if ($code !== null && $code !== '') {
            if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,49}$/', $code)) {
                throw new SystemException("Parameter 'article_property' must be a property code such as ARTNUMBER.");
            }
            HiddenService::assertVisible($iblockId, [$code]);
            $codes = [$code];
        }
        foreach ($codes as $candidate) {
            $prop = CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y', 'CODE' => $candidate])->Fetch();
            if ($prop && HiddenService::isHidden($iblockId, (int)$prop['ID'])) {
                continue; // the owner hid it: the article column stays empty rather than leak it
            }
            if ($prop && $prop['MULTIPLE'] !== 'Y' && in_array($prop['PROPERTY_TYPE'], ['S', 'N'], true) && (string)$prop['USER_TYPE'] === '') {
                return (string)$prop['CODE'];
            }
        }
        if ($code !== null && $code !== '') {
            throw new SystemException("Infoblock #{$iblockId} has no single-value string or number property '{$code}'.");
        }

        return null;
    }

    /** A name without case, punctuation, extra spaces and the е/ё difference. */
    public static function normalizeName(string $name): string
    {
        $utf = (string)CharsetService::toService($name);
        $utf = str_replace('ё', 'е', mb_strtolower($utf, 'UTF-8'));
        $utf = (string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', $utf);

        return trim($utf);
    }

    /**
     * Products that share an article, an XML_ID or a normalised name. Read only: nothing is merged.
     *
     * Scans up to DUPLICATES_SCAN_CAP elements; beyond that the answer is partial (`scan_complete`
     * false) and the caller should narrow it to a section.
     *
     * @param string[] $by Subset of DUPLICATE_KEYS; empty means all
     */
    public static function findDuplicates(
        int $iblockId,
        array $by = [],
        ?int $sectionId = null,
        bool $activeOnly = false,
        ?string $articleProperty = null,
        int $limit = 20,
        int $page = 1
    ): array {
        self::checkIblock($iblockId);

        $by = array_values(array_unique(array_map('strval', $by)));
        foreach ($by as $key) {
            if (!in_array($key, self::DUPLICATE_KEYS, true)) {
                throw new SystemException("Unknown key '{$key}'. Allowed: " . implode(', ', self::DUPLICATE_KEYS) . '.');
            }
        }
        $by = $by ?: self::DUPLICATE_KEYS;
        $limit = max(1, min(self::MAX_GROUPS_PER_PAGE, $limit));
        $page = max(1, $page);
        $started = microtime(true);

        $filter = self::scopeFilter($iblockId, $sectionId);
        if ($activeOnly) {
            $filter['ACTIVE'] = 'Y';
        }
        $total = (int)CIBlockElement::GetList([], $filter, []);

        $skipped = [];
        $articleCode = null;
        if (in_array('article', $by, true)) {
            $articleCode = self::articleProperty($iblockId, $articleProperty);
            if ($articleCode === null) {
                $skipped['article'] = 'No article property found (looked for ' . implode(', ', self::ARTICLE_CODES) . ').';
            }
        }
        $keys = array_values(array_diff($by, array_keys($skipped)));
        $select = ['ID', 'NAME', 'XML_ID', 'ACTIVE', 'IBLOCK_SECTION_ID'];
        if ($articleCode !== null) {
            $select[] = 'PROPERTY_' . $articleCode;
        }
        $articleField = $articleCode !== null ? 'PROPERTY_' . strtoupper($articleCode) . '_VALUE' : null;

        /** @var array<string, array<string, int[]>> $index value => element ids, per key */
        $index = array_fill_keys($keys, []);
        /** @var array<string, array<string, string>> $labels the value as first seen, per key */
        $labels = array_fill_keys($keys, []);
        $scanned = 0;
        $lastId = 0;
        $stoppedBy = null;
        $complete = false;

        while (true) {
            if ($scanned >= self::DUPLICATES_SCAN_CAP) {
                $stoppedBy = 'cap';
                break;
            }
            if (microtime(true) - $started > self::TIME_BUDGET_SECONDS) {
                $stoppedBy = 'time';
                break;
            }
            $batchSize = min(self::DUPLICATES_BATCH, self::DUPLICATES_SCAN_CAP - $scanned);
            $res = CIBlockElement::GetList(['ID' => 'ASC'], $filter + ['>ID' => $lastId], false, ['nTopCount' => $batchSize], $select);
            $fetched = 0;
            while ($row = $res->Fetch()) {
                $fetched++;
                $id = (int)$row['ID'];
                $lastId = $id;
                $values = [];
                if (isset($index['name'])) {
                    $values['name'] = [self::normalizeName((string)$row['NAME']), (string)$row['NAME']];
                }
                if (isset($index['xml_id'])) {
                    $xmlId = trim((string)$row['XML_ID']);
                    // Bitrix fills an empty XML_ID with the element's own ID: that is not an external code
                    $values['xml_id'] = [$xmlId === (string)$id ? '' : $xmlId, $xmlId];
                }
                if (isset($index['article'])) {
                    $article = trim((string)($row[$articleField] ?? ''));
                    $values['article'] = [mb_strtolower((string)CharsetService::toService($article), 'UTF-8'), $article];
                }
                foreach ($values as $key => [$normalized, $label]) {
                    if ($normalized === '') {
                        continue;
                    }
                    $index[$key][$normalized][] = $id;
                    $labels[$key][$normalized] ??= $label;
                }
            }
            $scanned += $fetched;
            if ($fetched < $batchSize) {
                $complete = true;
                break;
            }
        }

        // Keep only real groups, biggest first, and load details for the page that is returned
        $pages = [];
        $needed = [];
        foreach ($index as $key => $groups) {
            $groups = array_filter($groups, static fn(array $ids): bool => count($ids) > 1);
            uksort($groups, static function ($a, $b) use ($groups): int {
                return (count($groups[$b]) <=> count($groups[$a])) ?: strcmp((string)$a, (string)$b);
            });
            $slice = array_slice($groups, ($page - 1) * $limit, $limit, true);
            $pages[$key] = ['total' => count($groups), 'products' => array_sum(array_map('count', $groups)), 'slice' => $slice];
            foreach ($slice as $ids) {
                foreach (array_slice($ids, 0, self::GROUP_ITEMS_LIMIT) as $id) {
                    $needed[$id] = true;
                }
            }
        }
        $details = [];
        foreach (array_chunk(array_keys($needed), 500) as $chunk) {
            $res = CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $chunk], false, false, ['ID', 'NAME', 'ACTIVE', 'IBLOCK_SECTION_ID']);
            while ($row = $res->Fetch()) {
                $details[(int)$row['ID']] = [
                    'id' => (int)$row['ID'],
                    'name' => (string)$row['NAME'],
                    'active' => (string)$row['ACTIVE'],
                    'section_id' => $row['IBLOCK_SECTION_ID'] ? (int)$row['IBLOCK_SECTION_ID'] : null,
                ];
            }
        }

        $report = [];
        foreach ($pages as $key => $info) {
            $groups = [];
            foreach ($info['slice'] as $normalized => $ids) {
                $items = [];
                foreach (array_slice($ids, 0, self::GROUP_ITEMS_LIMIT) as $id) {
                    if (isset($details[$id])) {
                        $items[] = $details[$id];
                    }
                }
                $groups[] = ['value' => $labels[$key][$normalized], 'count' => count($ids), 'items' => $items];
            }
            $report[$key] = ['groups_total' => $info['total'], 'products_in_groups' => $info['products'], 'groups' => $groups];
        }

        return [
            'iblock_id' => $iblockId,
            'section_id' => ($sectionId !== null && $sectionId > 0) ? $sectionId : null,
            'total' => $total,
            'scanned' => $scanned,
            'scan_complete' => $complete,
            'stopped_by' => $complete ? null : $stoppedBy,
            'scan_cap' => self::DUPLICATES_SCAN_CAP,
            'article_property' => $articleCode,
            'page' => $page,
            'limit' => $limit,
            'duplicates' => $report,
            'skipped' => self::reasons($skipped),
            'message' => $complete
                ? "Compared {$scanned} products. Nothing was changed."
                : "Compared only the first {$scanned} of {$total} products (" . ($stoppedBy === 'time' ? 'time budget' : 'scan cap')
                    . '): duplicates among the rest are not shown. Narrow the search with section_id.',
        ];
    }

    /** How many look-alikes of a new element are shown at most. */
    public const NEW_ELEMENT_MATCHES = 10;
    /** Candidates read per word when looking for similar names. */
    private const SIMILAR_CANDIDATES = 300;

    /** The words of a normalised name. */
    private static function nameWords(string $normalized): array
    {
        return array_values(array_filter(explode(' ', $normalized), static fn($w) => $w !== ''));
    }

    /** Share of the words two normalised names have in common (0..1). */
    public static function nameSimilarity(string $a, string $b): float
    {
        $wa = array_unique(self::nameWords($a));
        $wb = array_unique(self::nameWords($b));
        if (!$wa || !$wb) {
            return 0.0;
        }
        $common = count(array_intersect($wa, $wb));
        $words = $common / count(array_unique(array_merge($wa, $wb)));
        // close spelling of the whole name counts too: «футболка мужская» and «футболки мужские»
        similar_text($a, $b, $percent);

        return max($words, $percent / 100 * 0.95);
    }

    /** A value of a property given to create_element, by code or by id. */
    private static function givenPropertyValue(array $properties, string $code, int $propId): string
    {
        $value = $properties[$code] ?? $properties[strtolower($code)] ?? $properties[(string)$propId] ?? null;
        if (is_array($value)) {
            $value = $value['VALUE'] ?? reset($value);
            if (is_array($value)) {
                $value = $value['VALUE'] ?? '';
            }
        }

        return is_scalar($value) ? trim((string)$value) : '';
    }

    /**
     * What creating an element would do, without writing anything (`check_new_element`):
     * whether it starts as a draft, and goods that look like it already (same symbolic code,
     * article or XML_ID, the same or a similar name).
     *
     * @param bool|null $active Explicit choice passed to create_element
     */
    public static function checkNewElement(int $iblockId, array $fields, array $properties = [], ?bool $active = null): array
    {
        self::checkIblock($iblockId);
        $name = trim((string)($fields['NAME'] ?? ''));
        if ($name === '') {
            throw new SystemException("Field 'NAME' is required to create an element.");
        }
        [$activeFlag, $draft] = ElementService::newElementActive($iblockId, $fields, true, $active);
        $started = microtime(true);

        /** @var array<int, array{by: string[], similarity?: float}> $found */
        $found = [];
        $mark = static function (int $id, string $by, ?float $similarity = null) use (&$found): void {
            $found[$id]['by'][] = $by;
            if ($similarity !== null) {
                $found[$id]['similarity'] = max($found[$id]['similarity'] ?? 0, round($similarity, 2));
            }
        };
        $exact = static function (array $filter) use ($iblockId): array {
            $ids = [];
            $res = CIBlockElement::GetList(['ID' => 'ASC'], ['IBLOCK_ID' => $iblockId] + $filter, false, ['nTopCount' => self::NEW_ELEMENT_MATCHES], ['ID']);
            while ($row = $res->Fetch()) {
                $ids[] = (int)$row['ID'];
            }
            return $ids;
        };

        $checked = ['name'];
        $code = trim((string)($fields['CODE'] ?? ''));
        if ($code !== '') {
            $checked[] = 'code';
            foreach ($exact(['=CODE' => $code]) as $id) {
                $mark($id, 'code');
            }
        }
        $xmlId = trim((string)($fields['XML_ID'] ?? ''));
        if ($xmlId !== '') {
            $checked[] = 'xml_id';
            foreach ($exact(['=XML_ID' => $xmlId]) as $id) {
                $mark($id, 'xml_id');
            }
        }
        $articleCode = self::articleProperty($iblockId, null);
        $article = '';
        if ($articleCode !== null) {
            $prop = CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId, 'CODE' => $articleCode])->Fetch();
            $article = self::givenPropertyValue($properties, $articleCode, (int)($prop['ID'] ?? 0));
            if ($article !== '') {
                $checked[] = 'article';
                foreach ($exact(['=PROPERTY_' . $articleCode => $article]) as $id) {
                    $mark($id, 'article');
                }
            }
        }
        foreach ($exact(['=NAME' => $name]) as $id) {
            $mark($id, 'name');
        }

        // Similar names: candidates that contain the longest words of the name, compared word by word
        $normalized = self::normalizeName($name);
        $words = array_filter(self::nameWords($normalized), static fn($w) => mb_strlen($w, 'UTF-8') >= 3);
        usort($words, static fn($a, $b) => mb_strlen($b, 'UTF-8') <=> mb_strlen($a, 'UTF-8'));
        $complete = true;
        foreach (array_slice(array_values(array_unique($words)), 0, 2) as $word) {
            // a stem finds «футболки» by «футболка»: drop the ending of long words
            $stem = mb_strlen($word, 'UTF-8') > 5 ? mb_substr($word, 0, -2, 'UTF-8') : $word;
            $res = CIBlockElement::GetList(['ID' => 'ASC'], ['IBLOCK_ID' => $iblockId, '%NAME' => CharsetService::fromService($stem)], false, ['nTopCount' => self::SIMILAR_CANDIDATES + 1], ['ID', 'NAME']);
            $read = 0;
            while ($row = $res->Fetch()) {
                if (++$read > self::SIMILAR_CANDIDATES) {
                    $complete = false;
                    break;
                }
                $other = self::normalizeName((string)$row['NAME']);
                if ($other === $normalized) {
                    $mark((int)$row['ID'], 'same_name');
                    continue;
                }
                $similarity = self::nameSimilarity($normalized, $other);
                if ($similarity >= 0.6) {
                    $mark((int)$row['ID'], 'similar_name', $similarity);
                }
            }
            if (microtime(true) - $started > self::TIME_BUDGET_SECONDS) {
                $complete = false;
                break;
            }
        }

        // Strongest reasons first: code, article, XML_ID, then names
        $weight = static function (array $info): float {
            $by = array_unique($info['by']);
            return (in_array('code', $by, true) ? 8 : 0) + (in_array('article', $by, true) ? 8 : 0) + (in_array('xml_id', $by, true) ? 4 : 0)
                + (array_intersect(['name', 'same_name'], $by) ? 2 : 0) + ($info['similarity'] ?? 0);
        };
        uasort($found, static fn($a, $b) => $weight($b) <=> $weight($a));
        $total = count($found);
        $found = array_slice($found, 0, self::NEW_ELEMENT_MATCHES, true);

        $iblock = \CIBlock::GetArrayByID($iblockId);
        $type = is_array($iblock) ? (string)$iblock['IBLOCK_TYPE_ID'] : '';
        $duplicates = [];
        if ($found) {
            $res = CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => array_keys($found)], false, false, ['ID', 'NAME', 'CODE', 'ACTIVE', 'IBLOCK_SECTION_ID', 'DETAIL_PAGE_URL']);
            $rows = [];
            while ($row = $res->GetNext(true, false)) {
                $rows[(int)$row['ID']] = $row;
            }
            foreach ($found as $id => $info) {
                if (!isset($rows[$id])) {
                    continue;
                }
                $row = $rows[$id];
                $by = array_values(array_unique(array_map(static fn($b) => $b === 'same_name' ? 'name' : $b, $info['by'])));
                $duplicates[] = [
                    'id' => $id,
                    'name' => (string)$row['~NAME'],
                    'code' => (string)$row['~CODE'],
                    'active' => (string)$row['ACTIVE'],
                    'section_id' => $row['IBLOCK_SECTION_ID'] ? (int)$row['IBLOCK_SECTION_ID'] : null,
                    'matched_by' => $by,
                    'similarity' => $info['similarity'] ?? null,
                    'url' => (string)($row['~DETAIL_PAGE_URL'] ?? ''),
                    'admin_url' => '/bitrix/admin/iblock_element_edit.php?IBLOCK_ID=' . $iblockId . '&type=' . rawurlencode($type) . '&ID=' . $id,
                ];
            }
        }

        return [
            'iblock_id' => $iblockId,
            'name' => $name,
            'is_product' => ElementService::isProductIblock($iblockId),
            'active' => $activeFlag,
            'draft' => $draft,
            'checked_by' => $checked,
            'article_property' => $articleCode,
            'duplicates' => $duplicates,
            'duplicates_total' => $total,
            'scan_complete' => $complete,
        ];
    }

    /**
     * Products as a flat table: id, name, article, section, price, currency, stock, active.
     *
     * @param string|null $active 'Y', 'N' or null for both
     */
    public static function exportProducts(
        int $iblockId,
        ?int $sectionId = null,
        ?string $active = null,
        ?string $articleProperty = null,
        int $limit = 100,
        int $page = 1
    ): array {
        self::checkIblock($iblockId);

        $limit = max(1, min(self::EXPORT_MAX_LIMIT, $limit));
        $page = max(1, $page);
        $filter = self::scopeFilter($iblockId, $sectionId);
        if ($active !== null && $active !== '') {
            if (!in_array($active, ['Y', 'N'], true)) {
                throw new SystemException("Parameter 'active' must be 'Y' or 'N'.");
            }
            $filter['ACTIVE'] = $active;
        }
        $articleCode = self::articleProperty($iblockId, $articleProperty);
        $select = ['ID', 'NAME', 'ACTIVE', 'IBLOCK_SECTION_ID'];
        if ($articleCode !== null) {
            $select[] = 'PROPERTY_' . $articleCode;
        }
        $articleField = $articleCode !== null ? 'PROPERTY_' . strtoupper($articleCode) . '_VALUE' : null;

        $res = CIBlockElement::GetList(
            ['ID' => 'ASC'],
            $filter,
            false,
            ['nPageSize' => $limit, 'iNumPage' => $page, 'checkOutOfRange' => true],
            $select
        );
        $elements = [];
        while ($row = $res->Fetch()) {
            $elements[(int)$row['ID']] = $row;
        }
        $total = (int)$res->SelectedRowsCount();
        $ids = array_keys($elements);

        $sections = [];
        $sectionIds = array_values(array_unique(array_filter(array_map(static fn($r) => (int)$r['IBLOCK_SECTION_ID'], $elements))));
        if ($sectionIds) {
            $secRes = CIBlockSection::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $sectionIds], false, ['ID', 'NAME']);
            while ($s = $secRes->Fetch()) {
                $sections[(int)$s['ID']] = (string)$s['NAME'];
            }
        }
        $isCatalog = self::isCatalog($iblockId);
        self::$offersClosed = false;
        $commerce = ($isCatalog && $ids) ? self::readCommerce($iblockId, $ids) : [];

        $rows = [];
        foreach ($elements as $id => $row) {
            $rows[] = [
                $id,
                (string)$row['NAME'],
                $articleField !== null ? (string)($row[$articleField] ?? '') : '',
                $sections[(int)$row['IBLOCK_SECTION_ID']] ?? '',
                $commerce[$id]['price'] ?? null,
                $commerce[$id]['currency'] ?? null,
                $isCatalog ? $commerce[$id]['quantity'] : null,
                (string)$row['ACTIVE'],
            ];
        }

        return [
            'kind' => 'products',
            'iblock_id' => $iblockId,
            'columns' => ['id', 'name', 'article', 'section', 'price', 'currency', 'stock', 'active'],
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'pages' => (int)ceil($total / $limit),
            'article_property' => $articleCode,
            'catalog' => $isCatalog,
            // price and stock are the product's own: its sizes and colors sit in a closed infoblock
            'offers_closed' => self::$offersClosed,
        ];
    }
}

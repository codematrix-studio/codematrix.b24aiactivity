<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CBXSanitizer;
use CIBlockElement;
use CIBlockProperty;

class ElementService
{
    private static function checkModule(): void
    {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('1C-Bitrix iblock module is not installed.');
        }
    }

    /**
     * Sanitize HTML content to prevent XSS attacks while preserving formatting.
     */
    public static function sanitizeHtml(string $html): string
    {
        if (empty(trim($html))) {
            return '';
        }

        $sanitizer = new CBXSanitizer();
        $sanitizer->setLevel(CBXSanitizer::SECURE_LEVEL_MIDDLE);
        $sanitizer->applyDoubleEncode(false);

        return (string)$sanitizer->sanitizeHtml($html);
    }

    /**
     * Invalidate tagged cache for the specified infoblock.
     */
    public static function clearIblockTaggedCache(int $iblockId): void
    {
        $taggedCache = Application::getInstance()->getTaggedCache();
        $taggedCache->clearByTag('iblock_id_' . $iblockId);
        $taggedCache->clearByTag('iblock_id_new');
    }

    /**
     * Process element fields and property files (PREVIEW_PICTURE, DETAIL_PICTURE, type F properties).
     */
    private static function prepareFieldsAndProperties(int $iblockId, array &$fields, array &$properties, array $ownFileIds = [], int $elementId = 0): void
    {
        FileService::assertNoRawFiles($fields, 'the fields');
        FileService::assertNoRawFiles($properties, 'the properties');
        // what the owner hid in the module settings is neither read nor written
        HiddenService::assertVisible($iblockId, array_keys($properties));
        // element and section links point only into infoblocks open to the assistant
        IblockService::assertLinkValues($iblockId, $properties);

        // 1. Process standard image fields
        if (isset($fields['PREVIEW_PICTURE'])) {
            $fields['PREVIEW_PICTURE'] = FileService::prepareFile($fields['PREVIEW_PICTURE'], '', $ownFileIds);
        }
        if (isset($fields['DETAIL_PICTURE'])) {
            $fields['DETAIL_PICTURE'] = FileService::prepareFile($fields['DETAIL_PICTURE'], '', $ownFileIds);
        }

        // 2. HTML Sanitization (the texts as given are checked below too: the sanitizer rewrites all of them)
        $given = [
            'PREVIEW_TEXT' => isset($fields['PREVIEW_TEXT']) ? (string)$fields['PREVIEW_TEXT'] : null,
            'DETAIL_TEXT' => isset($fields['DETAIL_TEXT']) ? (string)$fields['DETAIL_TEXT'] : null,
        ];
        if (isset($fields['PREVIEW_TEXT'])) {
            $previewType = strtolower($fields['PREVIEW_TEXT_TYPE'] ?? 'html');
            $fields['PREVIEW_TEXT_TYPE'] = $previewType; // Bitrix defaults to plain text, which would escape the HTML
            if ($previewType === 'html') {
                $fields['PREVIEW_TEXT'] = self::sanitizeHtml((string)$fields['PREVIEW_TEXT']);
            }
        }
        if (isset($fields['DETAIL_TEXT'])) {
            $detailType = strtolower($fields['DETAIL_TEXT_TYPE'] ?? 'html');
            $fields['DETAIL_TEXT_TYPE'] = $detailType; // Bitrix defaults to plain text, which would escape the HTML
            if ($detailType === 'html') {
                $fields['DETAIL_TEXT'] = self::sanitizeHtml((string)$fields['DETAIL_TEXT']);
            }
        }

        // the texts keep what they already have, but get no new scripts, handlers or script links
        // (the sanitizer's own list of what it lets through is not the only check)
        if (isset($fields['PREVIEW_TEXT']) || isset($fields['DETAIL_TEXT'])) {
            $oldTexts = ['PREVIEW_TEXT' => '', 'DETAIL_TEXT' => ''];
            if ($elementId > 0) {
                $row = CIBlockElement::GetList([], ['ID' => $elementId, 'IBLOCK_ID' => $iblockId], false, false, ['ID', 'PREVIEW_TEXT', 'DETAIL_TEXT'])->Fetch();
                if ($row) {
                    $oldTexts = ['PREVIEW_TEXT' => (string)$row['PREVIEW_TEXT'], 'DETAIL_TEXT' => (string)$row['DETAIL_TEXT']];
                }
            }
            foreach ($oldTexts as $f => $oldText) {
                if (isset($fields[$f])) {
                    ActiveContent::assertNoneAdded($oldText, (string)$given[$f], strtolower($f));
                    ActiveContent::assertNoneGrown($oldText, (string)$fields[$f], strtolower($f));
                }
            }
        }

        // 3. Text and HTML properties are shown on the product card as they are: no new scripts in them
        if (!empty($properties)) {
            self::assertNoActiveProperties($iblockId, $elementId, $properties);
        }

        // 4. Inspect properties of type File (F)
        if (!empty($properties)) {
            // a file property may be named by its code or by its id: both go through prepareFile
            $filePropCodes = [];
            $propRes = CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId, 'PROPERTY_TYPE' => 'F']);
            while ($p = $propRes->Fetch()) {
                if ((string)$p['CODE'] !== '') {
                    $filePropCodes[$p['CODE']] = ($p['MULTIPLE'] === 'Y');
                }
                $filePropCodes[(string)$p['ID']] = ($p['MULTIPLE'] === 'Y');
            }

            foreach ($properties as $code => &$val) {
                // Bitrix reads keys like '12x', ' 12' or '012' as property 12: a key is a code or an id written exactly
                $key = (string)$code;
                if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key) && !preg_match('/^[1-9][0-9]*$/', $key)) {
                    throw new SystemException("Property key '{$key}' is neither a property code nor an id.");
                }
                if (isset($filePropCodes[(string)$code])) {
                    $isMultiple = $filePropCodes[(string)$code];
                    if ($isMultiple && is_array($val)) {
                        $processedList = [];
                        foreach ($val as $singleSource) {
                            $f = FileService::prepareFile($singleSource, '', $ownFileIds);
                            if ($f) {
                                $processedList[] = $f;
                            }
                        }
                        $val = $processedList;
                    } else {
                        $val = FileService::prepareFile($val, '', $ownFileIds);
                    }
                }
            }
        }
    }

    /**
     * A string or HTML property may keep the active content it already has, but a value written by the assistant
     * adds none: scripts, event handlers and script links are the developer's job.
     */
    private static function assertNoActiveProperties(int $iblockId, int $elementId, array $properties): void
    {
        $textProps = [];
        $allProps = [];
        $res = CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId]);
        while ($p = $res->Fetch()) {
            $keys = [(string)$p['ID']];
            if ((string)$p['CODE'] !== '') {
                $keys[] = (string)$p['CODE'];
            }
            $isText = $p['PROPERTY_TYPE'] === 'S' && in_array((string)$p['USER_TYPE'], ['', 'HTML'], true);
            foreach ($keys as $key) {
                $allProps[$key] = $p;
                if ($isText) {
                    $textProps[$key] = $p;
                }
            }
        }
        foreach ($properties as $code => $value) {
            $prop = $allProps[(string)$code] ?? null;
            if ($prop === null) {
                continue;
            }
            $where = 'property ' . ((string)$prop['CODE'] !== '' ? $prop['CODE'] : $prop['ID']);
            $isText = isset($textProps[(string)$code]);
            // a text property: all of its value; any other kind: the descriptions of its values, which
            // templates print as they are
            $new = $isText ? self::textOf($value) : self::descriptionsOf($value);
            if ($new === '') {
                continue;
            }
            $old = '';
            $oldSame = []; // the old value in the same shape as the new one: where the edit is
            if ($elementId > 0) {
                $rows = CIBlockElement::GetProperty($iblockId, $elementId, [], ['ID' => (int)$prop['ID']]);
                while ($row = $rows->Fetch()) {
                    if ($isText) {
                        $old .= self::textOf($row['VALUE'] ?? '') . "\n";
                        $oldSame[] = self::wordsOf($row['VALUE'] ?? '');
                    }
                    $old .= (string)($row['DESCRIPTION'] ?? '') . "\n";
                    if (!$isText && (string)($row['DESCRIPTION'] ?? '') !== '') {
                        $oldSame[] = (string)$row['DESCRIPTION'];
                    }
                }
            }
            // nothing new anywhere in the value, and no edit next to what it already has
            ActiveContent::assertNoneGrown($old, $new, $where);
            ActiveContent::assertNoneAdded(implode("\n", $oldSame), $isText ? self::wordsOf($value) : $new, $where);
        }
    }

    /** The descriptions inside a property value: every DESCRIPTION key at any depth. */
    private static function descriptionsOf($value): string
    {
        if (!is_array($value)) {
            return '';
        }
        $out = [];
        foreach ($value as $key => $item) {
            if ((string)$key === 'DESCRIPTION' && is_scalar($item)) {
                $out[] = (string)$item;
            } elseif (is_array($item)) {
                $out[] = self::descriptionsOf($item);
            }
        }
        return implode("\n", array_filter($out, static fn($v) => $v !== ''));
    }

    /** Every piece of text inside a property value, whatever its shape (string, TEXT/TYPE, VALUE, a list). */
    private static function textOf($value): string
    {
        if (is_scalar($value)) {
            return (string)$value;
        }
        if (!is_array($value)) {
            return '';
        }
        $out = [];
        array_walk_recursive($value, static function ($v) use (&$out) {
            if (is_scalar($v)) {
                $out[] = (string)$v;
            }
        });
        return implode("\n", $out);
    }

    /** The texts of a property value without its TYPE and DESCRIPTION keys, joined by line breaks. */
    private static function wordsOf($value): string
    {
        if (is_scalar($value)) {
            return (string)$value;
        }
        $out = [];
        foreach (is_array($value) ? $value : [] as $key => $item) {
            if ((string)$key === 'TYPE' || (string)$key === 'DESCRIPTION') {
                continue;
            }
            $out[] = self::wordsOf($item);
        }
        return implode("\n", array_filter($out, static fn($v) => $v !== ''));
    }

    /** The files the element already has (pictures and file properties): only these may be named by id. */
    private static function elementFileIds(int $iblockId, int $elementId): array
    {
        $ids = [];
        $row = CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $elementId], false, ['nTopCount' => 1], ['ID', 'PREVIEW_PICTURE', 'DETAIL_PICTURE'])->Fetch();
        foreach (['PREVIEW_PICTURE', 'DETAIL_PICTURE'] as $key) {
            if (!empty($row[$key])) {
                $ids[] = (int)$row[$key];
            }
        }
        $res = CIBlockElement::GetProperty($iblockId, $elementId, [], ['PROPERTY_TYPE' => 'F']);
        while ($p = $res->Fetch()) {
            if (!empty($p['VALUE'])) {
                $ids[] = (int)$p['VALUE'];
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Create an infoblock element with HTML sanitization, file uploading, and cache clearing.
     */
    /**
     * Whether an infoblock holds goods of the trade catalogue (products or their offers).
     */
    public static function isProductIblock(int $iblockId): bool
    {
        return Loader::includeModule('catalog') && (bool)\CCatalog::GetByID($iblockId);
    }

    /**
     * The ACTIVE a new element gets: an explicit `active` wins, then an explicit ACTIVE field;
     * otherwise goods of the trade catalogue start as inactive drafts when $draftByDefault.
     *
     * @return array{0: string, 1: bool} [Y|N, whether it is a draft by default]
     */
    public static function newElementActive(int $iblockId, array $fields, bool $draftByDefault, ?bool $active): array
    {
        if ($active !== null) {
            return [$active ? 'Y' : 'N', false];
        }
        if (isset($fields['ACTIVE']) && is_scalar($fields['ACTIVE'])) {
            $flag = strtoupper(trim((string)$fields['ACTIVE']));
            if (in_array($flag, ['Y', '1', 'TRUE'], true)) {
                return ['Y', false];
            }
            if (in_array($flag, ['N', '0', 'FALSE', ''], true)) {
                return ['N', false];
            }
        }
        if ($draftByDefault && self::isProductIblock($iblockId)) {
            return ['N', true];
        }

        return ['Y', false];
    }

    /**
     * @param bool $draftByDefault Goods of the trade catalogue start inactive unless asked otherwise
     * @param bool|null $active Explicit choice of the user: true publishes at once, false keeps a draft
     */
    public static function createElement(int $iblockId, array $fields, array $properties = [], bool $draftByDefault = false, ?bool $active = null): array
    {
        self::checkModule();

        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }

        if (empty($fields['NAME'])) {
            throw new SystemException("Field 'NAME' is required to create an element.");
        }
        $fields = ActorService::stripSystemFields($fields);
        IblockService::assertFieldSectionsInIblock($iblockId, $fields);
        SeoService::assertFieldsSafe($iblockId, $fields);

        self::prepareFieldsAndProperties($iblockId, $fields, $properties);

        // Set mandatory Bitrix fields
        $fields['IBLOCK_ID'] = $iblockId;
        [$fields['ACTIVE'], $draft] = self::newElementActive($iblockId, $fields, $draftByDefault, $active);

        // Attach properties if provided
        if (!empty($properties)) {
            $fields['PROPERTY_VALUES'] = $properties;
        }

        $el = new CIBlockElement();
        $elementId = $el->Add($fields, false, true, true);

        if (!$elementId) {
            $error = $el->LAST_ERROR ?: 'Unknown error occurred while adding element.';
            throw new SystemException("Failed to create Bitrix element: {$error}");
        }

        // Invalidate tagged cache
        self::clearIblockTaggedCache($iblockId);

        return [
            'id' => (int)$elementId,
            'iblock_id' => $iblockId,
            'name' => (string)$fields['NAME'],
            'created' => true,
            'active' => $fields['ACTIVE'],
            'draft' => $draft,
            'undo' => UndoService::make(
                [['action' => 'delete_element', 'params' => ['iblock_id' => $iblockId, 'element_id' => (int)$elementId]]],
                ["element:{$elementId}"]
            ),
            'message' => "Element #{$elementId} successfully created.",
        ];
    }

    /**
     * Retrieve element by ID with properties and file URLs.
     */
    public static function getElement(int $iblockId, int $elementId): array
    {
        self::checkModule();

        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }

        // filtered by the infoblock too: an id of an element from a closed infoblock finds nothing
        $res = CIBlockElement::GetList(
            [],
            ['IBLOCK_ID' => $iblockId, '=ID' => $elementId],
            false,
            ['nTopCount' => 1]
        );
        $ob = $elementId > 0 ? $res->GetNextElement() : false;

        if (!$ob) {
            throw new SystemException("Element #{$elementId} not found in infoblock #{$iblockId}.");
        }

        $fields = $ob->GetFields();
        $properties = $ob->GetProperties();

        $formattedProps = [];
        foreach ($properties as $propCode => $prop) {
            if (HiddenService::isHidden($iblockId, (int)$prop['ID'])) {
                $hiddenLeft = ($hiddenLeft ?? 0) + 1;
                continue;
            }
            $val = $prop['VALUE'];
            $fileIds = null;
            // If file property, provide URL path
            if ($prop['PROPERTY_TYPE'] === 'F' && !empty($val)) {
                // the ids are what the gallery tool takes to remove a picture
                $fileIds = array_values(array_map('intval', (array)$val));
                if (is_array($val)) {
                    $val = array_map(function ($fid) {
                        return \CFile::GetPath($fid);
                    }, $val);
                } else {
                    $val = \CFile::GetPath($val);
                }
            }

            $formattedProps[$propCode] = [
                'name' => $prop['NAME'],
                'type' => $prop['PROPERTY_TYPE'],
                'value' => $val,
                'value_enum' => $prop['VALUE_ENUM'] ?? null,
            ] + ($fileIds !== null ? ['file_ids' => $fileIds] : []);
        }

        return [
            'id' => (int)$fields['ID'],
            'name' => (string)$fields['NAME'],
            'code' => (string)($fields['CODE'] ?: ''),
            'active' => (string)$fields['ACTIVE'],
            'iblock_section_id' => $fields['IBLOCK_SECTION_ID'] ? (int)$fields['IBLOCK_SECTION_ID'] : null,
            'preview_picture' => $fields['PREVIEW_PICTURE'] ? \CFile::GetPath($fields['PREVIEW_PICTURE']) : null,
            'detail_picture' => $fields['DETAIL_PICTURE'] ? \CFile::GetPath($fields['DETAIL_PICTURE']) : null,
            'preview_text' => (string)($fields['PREVIEW_TEXT'] ?: ''),
            'detail_text' => (string)($fields['DETAIL_TEXT'] ?: ''),
            'date_create' => (string)($fields['DATE_CREATE'] ?: ''),
            'properties' => $formattedProps,
        ] + (!empty($hiddenLeft) ? ['hidden_by_owner' => HiddenService::marker($hiddenLeft)] : []);
    }

    /**
     * Update an existing element and invalidate cache.
     */
    public static function updateElement(
        int $iblockId,
        int $elementId,
        array $fields = [],
        array $properties = [],
        array $options = []
    ): array {
        self::checkModule();

        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }

        IblockService::assertElementInIblock($iblockId, $elementId);
        // the element stays in its infoblock (moving it is not an update), its sections too;
        // the author and the dates are Bitrix's own
        $fields = ActorService::stripSystemFields($fields);
        IblockService::assertFieldSectionsInIblock($iblockId, $fields);
        SeoService::assertFieldsSafe($iblockId, $fields);

        self::prepareFieldsAndProperties($iblockId, $fields, $properties, self::elementFileIds($iblockId, $elementId), $elementId);

        $old = UndoService::snapshotElement($iblockId, $elementId, $fields, $properties);
        // a new code or section gives the product another address: the old one will redirect to it
        $moving = UrlMoveService::enabled($options) && UrlMoveService::touches($fields)
            ? UrlMoveService::snapshotElement($iblockId, $elementId) : null;

        $el = new CIBlockElement();

        if (!empty($fields)) {
            $res = $el->Update($elementId, ActorService::stamp($fields), false, true, true);
            if (!$res) {
                $error = $el->LAST_ERROR ?: 'Failed to update element fields.';
                throw new SystemException($error);
            }
        }

        if (!empty($properties)) {
            CIBlockElement::SetPropertyValuesEx($elementId, $iblockId, $properties);
        }

        self::clearIblockTaggedCache($iblockId);

        $result = [
            'id' => $elementId,
            'iblock_id' => $iblockId,
            'updated' => true,
            'message' => "Element #{$elementId} successfully updated.",
        ];
        $moved = ['undo_steps' => [], 'targets' => []];
        if ($moving !== null) {
            $moved = UrlMoveService::follow($moving, UrlMoveService::snapshotElement($iblockId, $elementId));
            $result['redirects'] = $moved['redirects'];
        }
        if ($old['fields'] || $old['properties']) {
            $result['undo'] = UndoService::make(
                array_merge($moved['undo_steps'], [['action' => 'update_element', 'params' => [
                    'iblock_id' => $iblockId,
                    'element_id' => $elementId,
                    'fields' => $old['fields'],
                    'properties' => $old['properties'],
                    'redirect_old_url' => false, // going back never makes redirects of its own
                ]]]),
                array_merge(["element:{$elementId}"], $moved['targets']),
                $old['partial']
            );
        }

        return $result;
    }

    /**
     * Delete element from infoblock and clear tagged cache.
     */
    public static function deleteElement(int $iblockId, int $elementId): array
    {
        self::checkModule();

        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }

        IblockService::assertElementInIblock($iblockId, $elementId);

        $res = CIBlockElement::Delete($elementId);
        if (!$res) {
            throw new SystemException("Failed to delete element #{$elementId}.");
        }

        self::clearIblockTaggedCache($iblockId);

        return [
            'id' => $elementId,
            'deleted' => true,
            'message' => "Element #{$elementId} successfully deleted.",
        ];
    }

    /**
     * List elements with filtering and pagination.
     */
    public static function listElements(
        int $iblockId,
        array $filter = [],
        int $limit = 20,
        int $page = 1
    ): array {
        self::checkModule();

        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }

        // The top level is always AND (LOGIC is refused there), so the infoblock condition below
        // narrows whatever the request filter says; it is set last so no key can replace it
        $fullFilter = self::sanitizeListFilter($filter);
        HiddenService::assertFilterVisible($iblockId, $fullFilter);
        $fullFilter['IBLOCK_ID'] = $iblockId;

        $limit = max(1, min(100, $limit));
        $page = max(1, $page);

        $navParams = [
            'nPageSize' => $limit,
            'iNumPage' => $page,
            'checkOutOfRange' => true,
        ];

        $res = CIBlockElement::GetList(
            ['SORT' => 'ASC', 'ID' => 'DESC'],
            $fullFilter,
            false,
            $navParams,
            ['ID', 'NAME', 'CODE', 'ACTIVE', 'IBLOCK_SECTION_ID', 'DATE_CREATE', 'PREVIEW_TEXT', 'PREVIEW_PICTURE']
        );

        $items = [];
        while ($row = $res->Fetch()) {
            $items[] = [
                'id' => (int)$row['ID'],
                'name' => (string)$row['NAME'],
                'code' => (string)($row['CODE'] ?: ''),
                'active' => (string)$row['ACTIVE'],
                'section_id' => $row['IBLOCK_SECTION_ID'] ? (int)$row['IBLOCK_SECTION_ID'] : null,
                'date_create' => (string)($row['DATE_CREATE'] ?: ''),
                'preview_text' => (string)($row['PREVIEW_TEXT'] ?: ''),
                'preview_picture' => $row['PREVIEW_PICTURE'] ? \CFile::GetPath($row['PREVIEW_PICTURE']) : null,
            ];
        }

        // Catalog price is what people ask about first: include the base price when the shop has one.
        if ($items && \Bitrix\Main\Loader::includeModule('catalog')) {
            $base = \CCatalogGroup::GetBaseGroup();
            if ($base) {
                $prices = [];
                $priceRes = \Bitrix\Catalog\Model\Price::getList([
                    'filter' => [
                        '@PRODUCT_ID' => array_column($items, 'id'),
                        '=CATALOG_GROUP_ID' => (int)$base['ID'],
                    ],
                    'select' => ['PRODUCT_ID', 'PRICE', 'CURRENCY'],
                ]);
                while ($p = $priceRes->fetch()) {
                    $prices[(int)$p['PRODUCT_ID']] = ['price' => (float)$p['PRICE'], 'currency' => (string)$p['CURRENCY']];
                }
                foreach ($items as &$item) {
                    $item['price'] = $prices[$item['id']]['price'] ?? null;
                    $item['currency'] = $prices[$item['id']]['currency'] ?? null;
                }
                unset($item);
            }
        }

        return [
            'iblock_id' => $iblockId,
            'page' => $page,
            'limit' => $limit,
            'total_count' => (int)$res->SelectedRowsCount(),
            'items' => $items,
        ];
    }

    /** Fields a list filter may use (with Bitrix operator prefixes such as %, !, >=). */
    private const LIST_FILTER_FIELDS = [
        'ID', 'NAME', 'CODE', 'XML_ID', 'EXTERNAL_ID', 'ACTIVE', 'ACTIVE_DATE', 'DATE_ACTIVE_FROM',
        'DATE_ACTIVE_TO', 'SECTION_ID', 'SECTION_CODE', 'IBLOCK_SECTION_ID', 'INCLUDE_SUBSECTIONS',
        'SECTION_ACTIVE', 'SECTION_GLOBAL_ACTIVE', 'DATE_CREATE', 'TIMESTAMP_X', 'DATE_MODIFY_FROM',
        'DATE_MODIFY_TO', 'SORT', 'CREATED_BY', 'MODIFIED_BY', 'PREVIEW_TEXT', 'DETAIL_TEXT',
        'SEARCHABLE_CONTENT', 'TAGS', 'PREVIEW_PICTURE', 'DETAIL_PICTURE', 'AVAILABLE', 'QUANTITY',
        'TYPE', 'LOGIC',
    ];
    private const LIST_FILTER_PREFIXES = ['PROPERTY_', 'CATALOG_PRICE_', 'PRICE_', 'CURRENCY_'];

    /**
     * Keep only element fields and properties in a filter from the request. Anything that could
     * point the query at another infoblock or switch checks off (IBLOCK_*, CHECK_PERMISSIONS,
     * SHOW_NEW...) is refused, also inside nested LOGIC groups.
     */
    public static function sanitizeListFilter(array $filter, int $depth = 0): array
    {
        if ($depth > 3) {
            throw new SystemException('The filter is nested too deeply.');
        }
        $clean = [];
        foreach ($filter as $key => $value) {
            if (is_int($key)) {
                if (!is_array($value)) {
                    throw new SystemException('Unsupported filter group.');
                }
                $clean[] = self::sanitizeListFilter($value, $depth + 1);
                continue;
            }
            $field = strtoupper(ltrim((string)$key, '!=<>%?@~*'));
            $allowed = in_array($field, self::LIST_FILTER_FIELDS, true);
            if (!$allowed) {
                foreach (self::LIST_FILTER_PREFIXES as $prefix) {
                    if (strncmp($field, $prefix, strlen($prefix)) === 0
                        && preg_match('/^[A-Z0-9_]+$/', $field)) { // no '.': PROPERTY_X.NAME would filter by fields of linked elements in other infoblocks
                        $allowed = true;
                        break;
                    }
                }
            }
            if (!$allowed) {
                throw new SystemException(
                    "Filter field \"{$key}\" is not supported. Use element fields (NAME, ACTIVE, SECTION_ID, CODE, XML_ID, DATE_CREATE...) or PROPERTY_<CODE>."
                );
            }
            if ($field === 'LOGIC') {
                if ($depth === 0) {
                    // a top-level OR would also OR the infoblock condition and widen the query
                    throw new SystemException('LOGIC is allowed inside a nested filter group only, e.g. [{"LOGIC": "OR", ...}].');
                }
                $value = strtoupper((string)$value) === 'OR' ? 'OR' : 'AND';
            } elseif (is_array($value)) {
                foreach ($value as $item) {
                    if (is_array($item)) {
                        throw new SystemException("Filter field \"{$key}\" takes a value or a list of values.");
                    }
                }
            }
            $clean[$key] = $value;
        }

        return $clean;
    }
}

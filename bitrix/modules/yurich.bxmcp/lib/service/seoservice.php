<?php
namespace Mcp\Gateway\Service;

use Bitrix\Iblock\InheritedProperty\ElementTemplates;
use Bitrix\Iblock\InheritedProperty\ElementValues;
use Bitrix\Iblock\InheritedProperty\SectionTemplates;
use Bitrix\Iblock\InheritedProperty\SectionValues;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CIBlockElement;
use CIBlockSection;

/**
 * SEO templates of elements and sections (infoblock "inherited properties").
 */
class SeoService
{
    private const MAX_TEMPLATE_LENGTH = 1000;

    /** Short key => Bitrix template code, per target type. */
    private const CODES = [
        'element' => [
            'meta_title' => 'ELEMENT_META_TITLE',
            'meta_description' => 'ELEMENT_META_DESCRIPTION',
            'meta_keywords' => 'ELEMENT_META_KEYWORDS',
            'page_title' => 'ELEMENT_PAGE_TITLE',
            'picture_alt' => 'ELEMENT_PREVIEW_PICTURE_FILE_ALT',
            'picture_title' => 'ELEMENT_PREVIEW_PICTURE_FILE_TITLE',
            'detail_picture_alt' => 'ELEMENT_DETAIL_PICTURE_FILE_ALT',
            'detail_picture_title' => 'ELEMENT_DETAIL_PICTURE_FILE_TITLE',
        ],
        'section' => [
            'meta_title' => 'SECTION_META_TITLE',
            'meta_description' => 'SECTION_META_DESCRIPTION',
            'meta_keywords' => 'SECTION_META_KEYWORDS',
            'page_title' => 'SECTION_PAGE_TITLE',
            'picture_alt' => 'SECTION_PICTURE_FILE_ALT',
            'picture_title' => 'SECTION_PICTURE_FILE_TITLE',
            'detail_picture_alt' => 'SECTION_DETAIL_PICTURE_FILE_ALT',
            'detail_picture_title' => 'SECTION_DETAIL_PICTURE_FILE_TITLE',
        ],
    ];

    /**
     * Codes for the whole infoblock: the templates every element (element_*) or section (section_*)
     * inherits unless it has its own. One change fills, say, the alt of every product picture.
     */
    private static function codes(string $target): array
    {
        if ($target !== 'iblock') {
            return self::CODES[$target] ?? [];
        }
        $out = [];
        foreach (['element', 'section'] as $kind) {
            foreach (self::CODES[$kind] as $key => $code) {
                $out[$kind . '_' . $key] = $code;
            }
        }

        return $out;
    }

    /**
     * Read SEO settings of an element or a section; when $seo is not empty, change them first.
     *
     * @param string $target 'element' or 'section'
     * @param array<string, string> $seo meta_title|meta_description|meta_keywords|page_title => template.
     *        An empty string resets the field to the inherited (infoblock-level) template.
     */
    public static function updateSeo(int $iblockId, string $target, int $targetId, array $seo): array
    {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('Module iblock is not installed.');
        }
        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }
        if (!in_array($target, ['element', 'section', 'iblock'], true)) {
            throw new SystemException("Unknown target '{$target}'. Use 'element', 'section' or 'iblock'.");
        }
        if ($target === 'iblock') {
            $targetId = $iblockId;
        }
        if ($targetId <= 0) {
            throw new SystemException("Parameter 'target_id' must be a positive integer.");
        }

        $name = self::findTargetName($iblockId, $target, $targetId);

        $templates = [];
        foreach ($seo as $key => $value) {
            if (!isset(self::codes($target)[$key])) {
                throw new SystemException(
                    "Unknown SEO field '{$key}'. Allowed: " . implode(', ', array_keys(self::codes($target))) . '.'
                );
            }
            if (!is_string($value)) {
                throw new SystemException("SEO field '{$key}' must be a string.");
            }
            $value = trim($value);
            if (mb_strlen($value) > self::MAX_TEMPLATE_LENGTH) {
                throw new SystemException("SEO field '{$key}' is too long (max " . self::MAX_TEMPLATE_LENGTH . ' characters).');
            }
            if (strpbrk($value, '<>') !== false) {
                throw new SystemException("SEO field '{$key}' must not contain HTML tags.");
            }
            $templates[self::codes($target)[$key]] = $value;
        }
        self::assertTemplatesSafe($iblockId, $templates);

        $before = self::snapshot($iblockId, $target, $targetId);

        if (!$templates) {
            return [
                'target' => $target,
                'target_id' => $targetId,
                'name' => $name,
                'changed' => false,
                'seo' => $before,
                'message' => 'Current SEO settings (nothing was changed).',
            ];
        }

        if ($target === 'iblock') {
            $api = new \CIBlock();
            $ok = $api->Update($iblockId, ['IPROPERTY_TEMPLATES' => $templates]);
            if ($ok) {
                // the values every element and section showed were computed from the old templates
                (new \Bitrix\Iblock\InheritedProperty\IblockValues($iblockId))->clearValues();
            }
        } elseif ($target === 'element') {
            $api = new CIBlockElement();
            $ok = $api->Update($targetId, ActorService::stamp(['IPROPERTY_TEMPLATES' => $templates]));
        } else {
            $api = new CIBlockSection();
            $ok = $api->Update($targetId, ActorService::stamp(['IPROPERTY_TEMPLATES' => $templates]));
        }
        if (!$ok) {
            throw new SystemException('Failed to save SEO settings: ' . (string)($api->LAST_ERROR ?: 'unknown error'));
        }

        ElementService::clearIblockTaggedCache($iblockId);

        // Re-reading inside the same request returns Bitrix's static cache (the old templates),
        // so report what was just written instead; `value` is computed on the next page view.
        $after = $before;
        foreach ($seo as $key => $value) {
            $value = trim($value);
            $after[$key] = [
                'template' => $value,
                'inherited' => $value === '',
                'value' => null,
            ];
        }

        $restore = [];
        foreach (array_keys($seo) as $key) {
            // An inherited field is reset to inheritance (empty template), an own one gets its old text back
            $restore[$key] = ($before[$key]['inherited'] ?? true) ? '' : (string)($before[$key]['template'] ?? '');
        }

        return [
            'target' => $target,
            'target_id' => $targetId,
            'name' => $name,
            'changed' => true,
            'before' => $before,
            'seo' => $after,
            'undo' => UndoService::make(
                [['action' => 'update_seo', 'params' => ['iblock_id' => $iblockId, 'target' => $target, 'target_id' => $targetId, 'seo' => $restore]]],
                ["seo:{$target}:{$targetId}"]
            ),
            'message' => "SEO settings of {$target} '{$name}' (#{$targetId}) updated.",
        ];
    }

    /**
     * SEO templates are an expression language: {=this.property.CODE} puts a property value into the
     * page's meta tags (and into the values this service returns), {=this.catalog.price.<type>} and
     * {=this.catalog.purchasing_price} a price. A template must not reach what the owner hid: a hidden
     * property (also of offers or of linked elements) or, when the purchase price is hidden, the
     * purchase price field or the purchase price type. Called for update_seo and for
     * IPROPERTY_TEMPLATES given to element and section fields.
     *
     * @param array<string, mixed> $templates template code => template text
     * @throws SystemException
     */
    public static function assertTemplatesSafe(int $iblockId, array $templates): void
    {
        foreach ($templates as $template) {
            if (!is_string($template) || $template === '') {
                continue;
            }
            // the template engine's own pattern for an entity path (Bitrix\Iblock\Template\Engine), case-insensitive
            if (!preg_match_all('/[a-zA-Z0-9_]+\.[a-zA-Z0-9_.]+/', $template, $m)) {
                continue;
            }
            foreach ($m[0] as $path) {
                self::checkPath(explode('.', mb_strtolower($path)), $iblockId, 0);
            }
        }
    }

    /** IPROPERTY_TEMPLATES in the fields of an element or a section, checked like update_seo. */
    public static function assertFieldsSafe(int $iblockId, array $fields): void
    {
        foreach ($fields as $key => $value) {
            if (strtoupper((string)$key) !== 'IPROPERTY_TEMPLATES') {
                continue;
            }
            if (!is_array($value)) {
                throw new SystemException('IPROPERTY_TEMPLATES must be a list of SEO templates by code.');
            }
            foreach ($value as $template) {
                if (!is_string($template) && $template !== null) {
                    throw new SystemException('An SEO template must be a string.');
                }
                if (is_string($template) && strpbrk($template, '<>') !== false) {
                    throw new SystemException('SEO templates must not contain HTML tags.');
                }
            }
            self::assertTemplatesSafe($iblockId, $value);
        }
    }

    /**
     * One entity path of a template, lower case, split by dots; the last part is a field. The walk
     * follows how the template entities resolve: property.<code>[.<link field>...], catalog.price.<type>,
     * catalog.sku.property.<code>, catalog.sku.price.<type>, parent/sections (section fields).
     *
     * @param string[] $segs
     */
    private static function checkPath(array $segs, int $iblockId, int $depth): void
    {
        if ($depth > 3) {
            throw new SystemException('An SEO template refers through too many linked elements.');
        }
        $n = count($segs);
        for ($i = 0; $i < $n - 1; $i++) {
            $s = $segs[$i];
            if ($s === 'property') {
                $code = $segs[$i + 1];
                HiddenService::assertVisible($iblockId, [$code]);
                $rest = array_slice($segs, $i + 2);
                // even the bare property prints what it points to: the name of the linked element or
                // section, the name of the reference book row
                self::assertLinkOpen($iblockId, $code);
                if (count($rest) >= 1) {
                    // Anything after the property code reads the element the property points to (its fields,
                    // properties, prices). Bitrix resolves an E property to that element and a G property to
                    // the element whose id equals the section id, so only an E property linked to an open
                    // infoblock may be followed; G, other types and unknown properties stop here.
                    [$type, $link] = self::linkProperty($iblockId, $code);
                    if ($type === 'G') {
                        throw new SystemException("An SEO template reads further through section-link property '{$code}': that is not supported.");
                    }
                    if ($type !== 'E' || $link <= 0 || !IblockService::isIblockAllowed($link)) {
                        throw new SystemException("An SEO template reads property '{$code}' of linked elements: that works only for a property linked to an infoblock open to the assistant.");
                    }
                    self::checkPath($rest, $link, $depth + 1);
                }

                return;
            }
            if ($s === 'catalog') {
                self::checkCatalogPath(array_slice($segs, $i + 1), $iblockId);

                return;
            }
        }
    }

    /** @param string[] $segs the path after "catalog." */
    private static function checkCatalogPath(array $segs, int $iblockId): void
    {
        if (HiddenService::purchaseHidden()) {
            foreach ($segs as $k => $s) {
                if (str_contains($s, 'purchasing')) {
                    HiddenService::assertPurchaseVisible();
                }
                if ($s === 'price' && isset($segs[$k + 1]) && self::isPurchaseType($segs[$k + 1])) {
                    HiddenService::assertPurchaseVisible();
                }
            }
        }
        $sku = array_search('sku', $segs, true);
        if ($sku !== false) {
            // names, properties and prices of offers come from the offers infoblock: it must be open too
            $offers = self::offersIblock($iblockId);
            if ($offers > 0 && !IblockService::isIblockAllowed($offers)) {
                throw new SystemException("An SEO template reads offers of infoblock #{$offers}, which is closed to the assistant in the module settings.");
            }
            if ($offers > 0 && ($segs[$sku + 1] ?? '') === 'property' && isset($segs[$sku + 2])) {
                self::checkPath(array_slice($segs, $sku + 1), $offers, 1);
            }
        }
    }

    /**
     * A property that points somewhere (an element, a section, a reference book row) is read only when
     * what it points to is open to the assistant. Other properties and unknown codes pass.
     *
     * @throws SystemException
     */
    /** User types of properties that print their own value only. */
    private const PLAIN_USER_TYPES = ['HTML', 'Date', 'DateTime', 'Sequence', 'Money'];

    private static function assertLinkOpen(int $iblockId, string $code): void
    {
        [$type, $link, $userType, $settings] = self::linkProperty($iblockId, $code);
        if ($userType === 'directory') {
            $table = is_array($settings) ? (string)($settings['TABLE_NAME'] ?? '') : '';
            $block = 0;
            if ($table !== '' && Loader::includeModule('highloadblock')) {
                $row = \Bitrix\Highloadblock\HighloadBlockTable::getList(['select' => ['ID'], 'filter' => ['=TABLE_NAME' => $table], 'limit' => 1])->fetch();
                $block = $row ? (int)$row['ID'] : 0;
            }
            if ($block <= 0 || !in_array($block, HlblockService::allowedIds(), true)) {
                throw new SystemException("An SEO template reads property '{$code}' from a reference book that is not open to the assistant in the module settings.");
            }
            return;
        }
        // a user type prints its value through another entity (S:UserID a user's login and name,
        // S:ElementXmlID an element of any infoblock, S:employee a staff member): only plain value types
        // and links into an open infoblock are read
        if ($userType !== '' && $type !== 'E' && $type !== 'G' && !in_array($userType, self::PLAIN_USER_TYPES, true)) {
            throw new SystemException("An SEO template reads property '{$code}' of type {$type}:{$userType}: its value is shown through another entity, which the assistant does not read.");
        }
        if ($type === 'E' || $type === 'G') {
            if ($link <= 0 || !IblockService::isIblockAllowed($link)) {
                throw new SystemException("An SEO template reads property '{$code}', which points into an infoblock that is not open to the assistant.");
            }
        }
    }

    /** Whether a price key of a template (a price type id or its code) names the purchase price type. */
    private static function isPurchaseType(string $key): bool
    {
        $type = PriceGuard::purchaseTypeId();
        if ($type <= 0) {
            return false;
        }
        if ($key === (string)$type) {
            return true;
        }
        if (!Loader::includeModule('catalog')) {
            return false;
        }
        $row = \Bitrix\Catalog\GroupTable::getList(['select' => ['NAME'], 'filter' => ['=ID' => $type]])->fetch();

        return $row && mb_strtolower((string)$row['NAME']) === $key;
    }

    /**
     * Type, linked infoblock, user type and its settings of a property by its id or code; ['', 0, '', null]
     * when there is no such property.
     *
     * @return array{0: string, 1: int, 2: string, 3: mixed}
     */
    private static function linkProperty(int $iblockId, string $code): array
    {
        $filter = ['=IBLOCK_ID' => $iblockId];
        if (ctype_digit($code)) {
            $filter['=ID'] = (int)$code;
        } else {
            $filter['=CODE'] = $code; // the template engine matches codes case-insensitively, so does MySQL here
        }
        $row = \Bitrix\Iblock\PropertyTable::getList([
            'select' => ['PROPERTY_TYPE', 'LINK_IBLOCK_ID', 'USER_TYPE', 'USER_TYPE_SETTINGS'],
            'filter' => $filter,
            'limit' => 1,
        ])->fetch();
        if (!$row) {
            return ['', 0, '', null];
        }
        $settings = $row['USER_TYPE_SETTINGS'] ?? null;
        if (is_string($settings) && $settings !== '') {
            $settings = @unserialize($settings, ['allowed_classes' => false]);
        }

        return [strtoupper((string)$row['PROPERTY_TYPE']), (int)$row['LINK_IBLOCK_ID'], (string)$row['USER_TYPE'], $settings];
    }

    private static function offersIblock(int $iblockId): int
    {
        if (!Loader::includeModule('catalog')) {
            return 0;
        }
        $info = \CCatalogSku::GetInfoByProductIBlock($iblockId);

        return is_array($info) ? (int)$info['IBLOCK_ID'] : 0;
    }

    private static function findTargetName(int $iblockId, string $target, int $targetId): string
    {
        if ($target === 'iblock') {
            $row = \CIBlock::GetList([], ['ID' => $iblockId, 'CHECK_PERMISSIONS' => 'N'])->Fetch();
            if (!$row) {
                throw new SystemException("Infoblock #{$iblockId} not found.");
            }
            return (string)$row['NAME'];
        }
        $filter = ['IBLOCK_ID' => $iblockId, '=ID' => $targetId];
        if ($target === 'element') {
            $row = CIBlockElement::GetList([], $filter, false, ['nTopCount' => 1], ['ID', 'NAME'])->Fetch();
        } else {
            $row = CIBlockSection::GetList([], $filter, false, ['ID', 'NAME'])->Fetch();
        }
        if (!$row) {
            throw new SystemException(ucfirst($target) . " #{$targetId} not found in infoblock #{$iblockId}.");
        }

        return (string)$row['NAME'];
    }

    /**
     * Current templates and the values they produce.
     *
     * @return array<string, array{template: string, inherited: bool, value: ?string}>
     */
    private static function snapshot(int $iblockId, string $target, int $targetId): array
    {
        if ($target === 'iblock') {
            $found = (new \Bitrix\Iblock\InheritedProperty\IblockTemplates($iblockId))->findTemplates();
            $values = [];
        } elseif ($target === 'element') {
            $found = (new ElementTemplates($iblockId, $targetId))->findTemplates();
            $values = (new ElementValues($iblockId, $targetId))->getValues();
        } else {
            $found = (new SectionTemplates($iblockId, $targetId))->findTemplates();
            $values = (new SectionValues($iblockId, $targetId))->getValues();
        }

        $result = [];
        foreach (self::codes($target) as $key => $code) {
            $tpl = is_array($found) ? ($found[$code] ?? []) : [];
            $value = is_array($values) ? ($values[$code] ?? null) : null;
            $result[$key] = [
                'template' => (string)($tpl['TEMPLATE'] ?? ''),
                'inherited' => (($tpl['INHERITED'] ?? 'Y') === 'Y'),
                'value' => $value === null ? null : (string)$value,
            ];
        }

        return $result;
    }
}

<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CIBlock;
use CIBlockProperty;
use CIBlockSectionPropertyLink;

/**
 * Which properties the catalogue's smart filter (bitrix:catalog.smart.filter) shows, and switching them.
 *
 * The filter reads b_iblock_section_property: a row per property for the whole infoblock (section 0)
 * and optional rows for a section that override it there and below. Offers' properties of a catalogue
 * keep their rows under the product infoblock. Everything goes through CIBlockSectionPropertyLink,
 * as the infoblock settings page does. A property switched on marks the facet index as outdated:
 * a small catalogue gets it rebuilt at once, a big one is told to rebuild it in the admin.
 */
class SmartFilterService
{
    private const MAX_CHANGES = 50;
    /** The facet index is rebuilt inline up to this many products, otherwise in the admin. */
    public const REINDEX_LIMIT = 3000;
    /** Readable names of the display types, by code (the gateway words them). */
    public const DISPLAY_TYPES = [
        'checkbox' => 'F', 'checkbox_pictures' => 'G', 'checkbox_pictures_names' => 'H', 'radio' => 'K',
        'dropdown' => 'P', 'dropdown_pictures' => 'R', 'range_slider' => 'A', 'range' => 'B', 'calendar' => 'U',
    ];

    private static function modules(): void
    {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('1C-Bitrix iblock module is not installed.');
        }
    }

    private static function openIblock(int $iblockId): void
    {
        if ($iblockId <= 0 || !IblockService::isIblockAllowed($iblockId)) {
            BulkGuard::refuse('iblock_closed', "Access to infoblock #{$iblockId} is restricted.", ['iblock_id' => $iblockId]);
        }
    }

    private static function section(int $iblockId, int $sectionId): ?array
    {
        if ($sectionId <= 0) {
            return null;
        }
        $row = \CIBlockSection::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $sectionId, 'CHECK_PERMISSIONS' => 'N'], false, ['ID', 'NAME'])->Fetch();
        if (!$row) {
            BulkGuard::refuse('section_not_found', "Section #{$sectionId} not found.", ['section_id' => $sectionId]);
        }

        return $row;
    }

    private static function typeName(string $code): string
    {
        $flip = array_flip(self::DISPLAY_TYPES);

        return $flip[$code] ?? $code;
    }

    /** @return string[] readable names of the display types that suit the property */
    private static function allowedTypes(array $prop): array
    {
        $codes = array_keys(CIBlockSectionPropertyLink::getDisplayTypes((string)$prop['PROPERTY_TYPE'], (string)$prop['USER_TYPE']));

        return array_values(array_map([self::class, 'typeName'], $codes));
    }

    /**
     * The infoblocks whose properties the filter of this catalogue shows: itself and its offers.
     *
     * @return array{0: int, 1: string[]} offers infoblock id (0: none or closed), notes
     */
    private static function offers(int $iblockId): array
    {
        $offers = PropertyCleanupService::offersIblock($iblockId);
        if ($offers > 0 && !IblockService::isIblockAllowed($offers)) {
            return [0, ['offers_closed']];
        }

        return [$offers, []];
    }

    private static function indexState(int $iblockId): string
    {
        $state = (string)CIBlock::GetArrayByID($iblockId, 'PROPERTY_INDEX');

        return $state === 'Y' ? 'built' : ($state === 'I' ? 'needs_rebuild' : 'off');
    }

    /** Effective rows of the filter for the section (0: whole infoblock), property id => row. */
    private static function links(int $iblockId, int $sectionId): array
    {
        return CIBlockSectionPropertyLink::GetArray($iblockId, $sectionId);
    }

    /** The stored row of exactly this section and property, or null. */
    private static function ownRow(int $sectionId, int $propertyId): ?array
    {
        if (!class_exists('\\Bitrix\\Iblock\\SectionPropertyTable')) {
            return null;
        }
        $row = \Bitrix\Iblock\SectionPropertyTable::getList([
            'filter' => ['=SECTION_ID' => $sectionId, '=PROPERTY_ID' => $propertyId],
            'limit' => 1,
        ])->fetch();

        return $row ?: null;
    }

    private static function describe(array $prop, ?array $link, bool $isOffer, int $sectionId): array
    {
        $allowed = self::allowedTypes($prop);
        $row = [
            'id' => (int)$prop['ID'],
            'code' => (string)$prop['CODE'],
            'name' => (string)$prop['NAME'],
            'type' => (string)$prop['PROPERTY_TYPE'] . ((string)$prop['USER_TYPE'] !== '' ? ':' . $prop['USER_TYPE'] : ''),
            'offers' => $isOffer,
            'active' => $prop['ACTIVE'] === 'Y',
            'in_filter' => $link !== null && ($link['SMART_FILTER'] ?? 'N') === 'Y',
            'linked' => $link !== null,
            'can_filter' => $allowed !== [],
        ];
        if ($link !== null && $allowed) {
            $row['display_type'] = self::typeName((string)$link['DISPLAY_TYPE']);
            $row['expanded'] = ($link['DISPLAY_EXPANDED'] ?? 'N') === 'Y';
            if ((string)($link['FILTER_HINT'] ?? '') !== '') {
                $row['hint'] = (string)$link['FILTER_HINT'];
            }
            if ($sectionId > 0) {
                $row['set_here'] = (int)($link['INHERITED_FROM'] ?? 0) === $sectionId;
                $row['inherited_from'] = (int)($link['INHERITED_FROM'] ?? 0);
            }
        }
        if ($allowed) {
            $row['display_types'] = $allowed;
        }

        return $row;
    }

    /**
     * What the smart filter shows for the infoblock or one section.
     *
     * Params: iblock_id, section_id (optional).
     */
    public static function getSmartFilter(array $params): array
    {
        self::modules();
        $iblockId = (int)($params['iblock_id'] ?? 0);
        self::openIblock($iblockId);
        $sectionId = (int)($params['section_id'] ?? 0);
        $section = self::section($iblockId, $sectionId);
        [$offers, $notes] = self::offers($iblockId);

        $rows = [];
        $hidden = 0;
        foreach (array_filter([$iblockId, $offers]) as $ib) {
            $links = self::links($ib, $sectionId);
            $res = CIBlockProperty::GetList(['SORT' => 'ASC', 'ID' => 'ASC'], ['IBLOCK_ID' => $ib]);
            while ($prop = $res->Fetch()) {
                if ($ib !== $iblockId && (string)$prop['USER_TYPE'] === 'SKU') {
                    continue; // the link to the product itself
                }
                if (HiddenService::isHidden($ib, (string)(int)$prop['ID'])) {
                    $hidden++;
                    continue;
                }
                $rows[] = self::describe($prop, $links[(int)$prop['ID']] ?? null, $ib !== $iblockId, $sectionId);
            }
        }
        usort($rows, static fn($a, $b) => [$b['in_filter'], $a['offers']] <=> [$a['in_filter'], $b['offers']]);
        $sectionProperties = CIBlock::GetArrayByID($iblockId, 'SECTION_PROPERTY') === 'Y';
        if (!$sectionProperties) {
            $notes[] = 'section_properties_off';
        }

        return [
            'iblock_id' => $iblockId,
            'section' => $section ? ['id' => (int)$section['ID'], 'name' => (string)$section['NAME']] : null,
            'offers_iblock_id' => $offers ?: null,
            'in_filter' => count(array_filter($rows, static fn($r) => $r['in_filter'])),
            'properties' => $rows,
            'facet_index' => self::indexState($iblockId),
            'section_properties' => $sectionProperties,
            'notes' => $notes,
        ] + ($hidden > 0 ? ['hidden_by_owner' => HiddenService::marker($hidden)] : []);
    }

    /**
     * Switch properties in or out of the smart filter, change how they look.
     *
     * Params: iblock_id, section_id (optional, 0 = whole infoblock), changes [{property, smart_filter?,
     * display_type?, expanded?}], dry_run.
     */
    public static function setSmartFilter(array $params): array
    {
        self::modules();
        $iblockId = (int)($params['iblock_id'] ?? 0);
        self::openIblock($iblockId);
        $sectionId = max(0, (int)($params['section_id'] ?? 0));
        $section = self::section($iblockId, $sectionId);
        $dryRun = ($params['dry_run'] ?? true) !== false;
        $changes = array_values((array)($params['changes'] ?? []));
        if (!$changes) {
            BulkGuard::refuse('nothing_to_change_filter', 'Name the properties to switch.');
        }
        if (count($changes) > self::MAX_CHANGES) {
            BulkGuard::refuse('too_many', 'Too many properties in one call.', ['cap' => self::MAX_CHANGES, 'given' => count($changes)]);
        }
        [$offers] = self::offers($iblockId);

        // properties of the catalogue and of its open offers, by code and by id
        $props = [];
        foreach (array_filter([$iblockId, $offers]) as $ib) {
            $res = CIBlockProperty::GetList([], ['IBLOCK_ID' => $ib]);
            while ($prop = $res->Fetch()) {
                $props[] = $prop;
            }
        }
        $lists = ['to_change' => [], 'unchanged' => [], 'cannot_change' => [], 'suspicious' => []];
        $plan = [];
        $seen = [];
        $effective = [];
        foreach ($changes as $change) {
            if (!is_array($change)) {
                BulkGuard::refuse('bad_change', 'A change is {property, smart_filter, display_type, expanded}.');
            }
            $code = trim((string)($change['property'] ?? ''));
            $prop = null;
            foreach ($props as $p) {
                if ($code !== '' && (strcasecmp((string)$p['CODE'], $code) === 0 || (ctype_digit($code) && (int)$p['ID'] === (int)$code))) {
                    $prop = $p;
                    break;
                }
            }
            if (!$prop) {
                $lists['cannot_change'][] = ['property' => $code, 'reason' => 'unknown_property_here'];
                continue;
            }
            // a hidden property in the filter would show its values to every visitor
            HiddenService::assertVisible((int)$prop['IBLOCK_ID'], [(string)(int)$prop['ID']]);
            $pid = (int)$prop['ID'];
            if (isset($seen[$pid])) {
                BulkGuard::refuse('duplicate_property', 'A property is named twice.', ['property' => (string)$prop['CODE']]);
            }
            $seen[$pid] = true;
            $owner = (int)$prop['IBLOCK_ID'];
            $isOffer = $owner !== $iblockId;
            $item = ['property' => (string)$prop['CODE'], 'name' => (string)$prop['NAME'], 'offers' => $isOffer];
            $allowed = self::allowedTypes($prop);
            if (!$allowed || (string)$prop['USER_TYPE'] === 'SKU') {
                $lists['cannot_change'][] = $item + ['reason' => 'cannot_filter'];
                continue;
            }
            if (CIBlock::GetArrayByID($owner, 'SECTION_PROPERTY') !== 'Y') {
                $lists['cannot_change'][] = $item + ['reason' => 'section_properties_off', 'iblock_id' => $owner];
                continue;
            }
            if (!isset($effective[$owner])) {
                $effective[$owner] = self::links($owner, $sectionId);
            }
            $link = $effective[$owner][$pid] ?? null;
            $old = [
                'smart_filter' => $link !== null && ($link['SMART_FILTER'] ?? 'N') === 'Y',
                'display_type' => $link !== null ? self::typeName((string)$link['DISPLAY_TYPE']) : self::typeName((string)array_key_first(CIBlockSectionPropertyLink::getDisplayTypes((string)$prop['PROPERTY_TYPE'], (string)$prop['USER_TYPE']))),
                'expanded' => $link !== null && ($link['DISPLAY_EXPANDED'] ?? 'N') === 'Y',
            ];
            $new = $old;
            if (array_key_exists('smart_filter', $change) && $change['smart_filter'] !== null) {
                $new['smart_filter'] = (bool)$change['smart_filter'];
            }
            if (array_key_exists('expanded', $change) && $change['expanded'] !== null) {
                $new['expanded'] = (bool)$change['expanded'];
            }
            if (isset($change['display_type']) && $change['display_type'] !== '') {
                $type = (string)$change['display_type'];
                $type = isset(self::DISPLAY_TYPES[$type]) ? $type : self::typeName($type);
                if (!in_array($type, $allowed, true)) {
                    $lists['cannot_change'][] = $item + ['reason' => 'display_type_not_allowed', 'allowed' => $allowed];
                    continue;
                }
                $new['display_type'] = $type;
            }
            $item += ['was' => $old, 'will_be' => $new];
            if ($new === $old) {
                $lists['unchanged'][] = $item;
                continue;
            }
            $row = self::ownRow($sectionId, $pid);
            $plan[] = ['item' => $item, 'prop' => $prop, 'owner' => $owner, 'is_offer' => $isOffer, 'new' => $new, 'row' => $row];
            $lists['to_change'][] = $item;
        }

        $planHash = BulkGuard::planHash(array_map(static fn($p) => [(int)$p['prop']['ID'], $p['item']['was'], $p['new']], $plan));
        $response = BulkGuard::response($dryRun, $lists, $lists['to_change'], false, count($changes), 0);
        $response += [
            'iblock_id' => $iblockId,
            'section' => $section ? ['id' => (int)$section['ID'], 'name' => (string)$section['NAME']] : null,
            'facet_index' => self::indexState($iblockId),
            'plan_hash' => $planHash,
        ];
        if ($sectionId > 0) {
            $response['scope_note'] = 'section_and_below';
        }
        if ($dryRun || !$plan) {
            return $response;
        }
        BulkGuard::checkPlan(isset($params['expected_plan']) ? (string)$params['expected_plan'] : null, $planHash, false);

        $indexBefore = [];
        foreach (array_unique(array_merge([$iblockId], array_column($plan, 'owner'))) as $ib) {
            $indexBefore[$ib] = (string)CIBlock::GetArrayByID($ib, 'PROPERTY_INDEX');
        }
        $restore = [];
        $switchedOn = false;
        foreach ($plan as $p) {
            $pid = (int)$p['prop']['ID'];
            $restore[] = $p['row'] === null
                ? ['property_id' => $pid, 'section_id' => $sectionId, 'existed' => false]
                : [
                    'property_id' => $pid, 'section_id' => $sectionId, 'existed' => true,
                    'smart_filter' => (string)$p['row']['SMART_FILTER'] === 'Y', 'display_type' => (string)$p['row']['DISPLAY_TYPE'],
                    'expanded' => (string)$p['row']['DISPLAY_EXPANDED'] === 'Y', 'iblock_id' => (int)$p['row']['IBLOCK_ID'],
                ];
            self::writeLink($iblockId, $sectionId, $pid, $p['is_offer'], [
                'SMART_FILTER' => $p['new']['smart_filter'] ? 'Y' : 'N',
                'DISPLAY_TYPE' => self::DISPLAY_TYPES[$p['new']['display_type']] ?? 'F',
                'DISPLAY_EXPANDED' => $p['new']['expanded'] ? 'Y' : 'N',
            ]);
            $switchedOn = $switchedOn || ($p['new']['smart_filter'] && !$p['item']['was']['smart_filter']);
        }
        $response['facet_index'] = self::afterWrite($iblockId, $indexBefore, $switchedOn);
        $response['applied'] = count($plan);
        $response['failed'] = [];
        $response['undo'] = UndoService::make(
            [['action' => 'restore_smart_filter', 'params' => [
                'iblock_id' => $iblockId,
                'items' => $restore,
                'tag' => UndoService::tag('restore_smart_filter', self::restoreDigest($iblockId, $restore)),
            ]]],
            array_map(static fn($r) => 'filter:' . $r['section_id'] . ':' . $r['property_id'], $restore)
        );
        $response['message'] = 'Smart filter changed for ' . count($plan) . ' propert(ies).';

        return $response;
    }

    /** @param array{SMART_FILTER: string, DISPLAY_TYPE: string, DISPLAY_EXPANDED: string} $link */
    private static function writeLink(int $iblockId, int $sectionId, int $propertyId, bool $isOffer, array $link): void
    {
        if ($isOffer) {
            // offers' properties keep their rows under the product infoblock, as the infoblock settings page writes them
            $link['IBLOCK_ID'] = (string)$iblockId;
        }
        CIBlockSectionPropertyLink::Set($sectionId, $propertyId, $link);
    }

    /**
     * Caches and the facet index after a change. A switched-on property makes Bitrix mark the index
     * outdated; we rebuild it when it was in use and the catalogue is small, and put back "off" when
     * the site never used one.
     *
     * @param array<int, string> $before PROPERTY_INDEX per infoblock before the change
     */
    private static function afterWrite(int $iblockId, array $before, bool $switchedOn): string
    {
        if ($switchedOn && class_exists('\\Bitrix\\Iblock\\PropertyIndex\\Manager')) {
            $wasBuilt = ($before[$iblockId] ?? '') === 'Y';
            if (!$wasBuilt) {
                foreach ($before as $ib => $state) {
                    if ($state === 'N' && (string)CIBlock::GetArrayByID($ib, 'PROPERTY_INDEX') === 'I') {
                        \Bitrix\Iblock\IblockTable::update($ib, ['PROPERTY_INDEX' => 'N']);
                    }
                }
                CIBlock::CleanCache($iblockId);
                \Bitrix\Iblock\PropertyIndex\Manager::checkAdminNotification();
            } else {
                $indexer = \Bitrix\Iblock\PropertyIndex\Manager::createIndexer($iblockId);
                if ($indexer->estimateElementCount() <= self::REINDEX_LIMIT) {
                    $indexer->startIndex();
                    $indexer->continueIndex(0);
                    $indexer->endIndex();
                    \Bitrix\Iblock\PropertyIndex\Manager::checkAdminNotification();
                }
            }
        }
        foreach (array_keys($before) as $ib) {
            ElementService::clearIblockTaggedCache($ib);
        }
        if (class_exists('\\CBitrixComponent')) {
            \CBitrixComponent::clearComponentCache('bitrix:catalog.smart.filter');
        }

        return self::indexState($iblockId);
    }

    /** What the undo tag of restore_smart_filter signs: the infoblock and every restored row, normalised. */
    private static function restoreDigest(int $iblockId, array $items): array
    {
        $rows = array_map(static fn($x) => is_array($x) ? [
            (int)($x['property_id'] ?? 0),
            max(0, (int)($x['section_id'] ?? 0)),
            !empty($x['existed']),
            !empty($x['smart_filter']),
            (string)($x['display_type'] ?? ''),
            !empty($x['expanded']),
        ] : null, array_values($items));

        return [$iblockId, UndoService::digest($rows)];
    }

    /**
     * Undo: rows that did not exist are removed (the section inherits again), the others get their values back.
     *
     * Params: iblock_id, items [{property_id, section_id, existed, smart_filter?, display_type?, expanded?}].
     */
    public static function restoreSmartFilter(array $params): array
    {
        self::modules();
        $iblockId = (int)($params['iblock_id'] ?? 0);
        self::openIblock($iblockId);
        $items = array_values((array)($params['items'] ?? []));
        if (count($items) > self::MAX_CHANGES) {
            throw new SystemException('Too many items to restore in one call.');
        }
        UndoService::assertTag('restore_smart_filter', self::restoreDigest($iblockId, $items), $params['tag'] ?? null);
        [$offers] = self::offers($iblockId);
        $owners = array_filter([$iblockId, $offers]);
        $before = [];
        foreach ($owners as $ib) {
            $before[$ib] = (string)CIBlock::GetArrayByID($ib, 'PROPERTY_INDEX');
        }
        $restored = 0;
        $switchedOn = false;
        foreach ($items as $item) {
            $pid = (int)($item['property_id'] ?? 0);
            $sectionId = max(0, (int)($item['section_id'] ?? 0));
            $prop = $pid > 0 ? CIBlockProperty::GetByID($pid)->Fetch() : false;
            if (!$prop || !in_array((int)$prop['IBLOCK_ID'], $owners, true)) {
                continue;
            }
            if ($sectionId > 0 && !\CIBlockSection::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $sectionId, 'CHECK_PERMISSIONS' => 'N'], false, ['ID'])->Fetch()) {
                continue;
            }
            // a hidden property is not put back into the public filter; taking it out is allowed
            if (!empty($item['existed']) && !empty($item['smart_filter'])) {
                HiddenService::assertVisible((int)$prop['IBLOCK_ID'], [(string)$pid]);
            }
            if (empty($item['existed'])) {
                CIBlockSectionPropertyLink::Delete($sectionId, $pid);
            } else {
                $type = (string)($item['display_type'] ?? 'F');
                $link = [
                    'SMART_FILTER' => !empty($item['smart_filter']) ? 'Y' : 'N',
                    'DISPLAY_TYPE' => in_array($type, self::DISPLAY_TYPES, true) ? $type : 'F',
                    'DISPLAY_EXPANDED' => !empty($item['expanded']) ? 'Y' : 'N',
                ];
                $switchedOn = $switchedOn || $link['SMART_FILTER'] === 'Y';
                if ((int)$prop['IBLOCK_ID'] !== $iblockId) {
                    $link['IBLOCK_ID'] = (string)$iblockId;
                }
                CIBlockSectionPropertyLink::Set($sectionId, $pid, $link);
            }
            $restored++;
        }
        $state = self::afterWrite($iblockId, $before, $switchedOn);

        return ['restored' => $restored, 'facet_index' => $state, 'message' => "Smart filter restored for {$restored} propert(ies)."];
    }
}

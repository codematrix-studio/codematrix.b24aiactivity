<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CIBlock;
use CIBlockElement;
use CIBlockSection;

/**
 * Close search misses with tags: people search for «кофеварка», the shop calls it «кофемашина».
 *
 * search_miss_plan (read): for each phrase that found nothing (from the search module's statistics,
 * or given by the caller together with the words to look for) the products of the open infoblocks
 * that match by name, section name, tags or a string/list property, and whether the phrase is
 * already in their tags. Phrases with no product at all are demand for goods the shop does not have.
 *
 * add_search_tags (guarded write): adds phrases to the TAGS field of chosen products. Bitrix puts
 * TAGS into the search index, so after the change the phrase finds the product; the element is
 * re-indexed by the update itself when its infoblock is indexed. Preview by default, plan hash,
 * undo puts the old tags back.
 */
class SearchTagService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const MAX_PHRASES = 30;
    private const MAX_WORDS = 5;
    private const MAX_CANDIDATES = 10;
    private const MAX_ITEMS = 200;
    private const MAX_TAGS_PER_ITEM = 10;
    private const TAGS_BYTES = 255;
    private const MANY_TAGS = 20;

    private static function checkModule(): void
    {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('1C-Bitrix iblock module is not installed.');
        }
    }

    /** @return int[] */
    private static function openIblocks(): array
    {
        return array_values(array_filter(
            array_map('intval', explode(',', (string)Option::get(self::MODULE_ID, 'allowed_iblocks', ''))),
            static fn($id) => $id > 0
        ));
    }

    private static function words(string $text): array
    {
        $text = mb_strtolower(trim($text));
        $parts = preg_split('/[^\p{L}\p{N}\-]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter($parts, static fn($w) => mb_strlen($w) >= 3)));
    }

    /** A crude Russian/English stem: long words lose their ending, so «кофеварки» finds «кофеварка». */
    private static function stem(string $word): string
    {
        $len = mb_strlen($word);

        return $len >= 7 ? mb_substr($word, 0, $len - 2) : ($len >= 5 ? mb_substr($word, 0, $len - 1) : $word);
    }

    private static function splitTags(string $tags): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $tags)), static fn($t) => $t !== ''));
    }

    public static function plan(array $params): array
    {
        self::checkModule();
        $iblocks = self::openIblocks();
        if (!$iblocks) {
            throw new SystemException('No infoblock is open to the assistant: the site administrator ticks them in the settings of the yurich.bxmcp module.');
        }
        if (isset($params['iblock_id'])) {
            $want = (int)$params['iblock_id'];
            if (!in_array($want, $iblocks, true)) {
                throw new SystemException("Access to infoblock #{$want} is restricted.");
            }
            $iblocks = [$want];
        }

        $phrases = [];
        $fromStats = false;
        if (!empty($params['phrases']) && is_array($params['phrases'])) {
            foreach (array_slice($params['phrases'], 0, self::MAX_PHRASES) as $p) {
                $phrase = is_array($p) ? (string)($p['phrase'] ?? '') : (string)$p;
                $phrase = mb_substr(trim($phrase), 0, 100);
                if ($phrase === '') {
                    continue;
                }
                $extra = is_array($p) && is_array($p['words'] ?? null) ? array_map('strval', $p['words']) : [];
                $phrases[] = ['phrase' => $phrase, 'searches' => null, 'words' => $extra];
            }
        } else {
            $fromStats = true;
            $misses = AnalyticsService::searchMisses(['date_from' => $params['date_from'] ?? null, 'date_to' => $params['date_to'] ?? null, 'limit' => min(self::MAX_PHRASES, max(1, (int)($params['limit'] ?? 20)))]);
            foreach ($misses['phrases'] as $m) {
                $phrases[] = ['phrase' => $m['phrase'], 'searches' => $m['searches'], 'words' => []];
            }
        }

        $indexed = [];
        foreach ($iblocks as $id) {
            $ib = CIBlock::GetArrayByID($id);
            if ($ib) {
                $indexed[$id] = ($ib['INDEX_ELEMENT'] ?? 'N') === 'Y';
            }
        }
        $iblocks = array_keys($indexed);
        $props = self::searchableProperties($iblocks);

        $plan = [];
        $absent = [];
        foreach ($phrases as $p) {
            $words = array_slice(array_values(array_unique(array_merge(
                self::words(implode(' ', $p['words'])),
                self::words($p['phrase'])
            ))), 0, self::MAX_WORDS);
            $candidates = $words ? self::candidates($iblocks, $words, $props, $p['phrase']) : [];
            $row = [
                'phrase' => $p['phrase'],
                'searches' => $p['searches'],
                'looked_for' => $words,
                'candidates' => array_values($candidates),
            ];
            if ($candidates) {
                $plan[] = $row;
            } else {
                $absent[] = ['phrase' => $p['phrase'], 'searches' => $p['searches'], 'looked_for' => $words];
            }
        }

        $notIndexed = array_keys(array_filter($indexed, static fn($v) => !$v));

        return [
            'from_statistics' => $fromStats,
            'phrases' => count($phrases),
            'with_candidates' => $plan,
            'not_in_catalog' => $absent,
            'search_module' => Loader::includeModule('search'),
            'iblocks_not_indexed' => $notIndexed,
            'note' => $notIndexed
                ? 'Some open infoblocks are not indexed by the site search (infoblock settings, «Индексировать элементы для модуля поиска»): tags do not help there until indexing is on.'
                : null,
        ];
    }

    /** String and list properties of the open infoblocks: [iblock_id => [[id, code, type]]]. */
    private static function searchableProperties(array $iblocks): array
    {
        $out = [];
        $res = \Bitrix\Iblock\PropertyTable::getList([
            'select' => ['ID', 'IBLOCK_ID', 'CODE', 'PROPERTY_TYPE', 'USER_TYPE'],
            'filter' => ['@IBLOCK_ID' => $iblocks, '=ACTIVE' => 'Y', '@PROPERTY_TYPE' => ['S', 'L']],
            'order' => ['SORT' => 'ASC'],
            'limit' => 100,
        ]);
        while ($row = $res->fetch()) {
            if ((string)$row['USER_TYPE'] !== '' && $row['PROPERTY_TYPE'] === 'S' && (string)$row['USER_TYPE'] !== 'HTML') {
                continue; // dates, links to users and other special strings
            }
            if (HiddenService::isHidden((int)$row['IBLOCK_ID'], (string)(int)$row['ID'])) {
                continue; // a match by a property the owner hid would tell its value
            }
            if (count($out[(int)$row['IBLOCK_ID']] ?? []) >= 10) {
                continue;
            }
            $out[(int)$row['IBLOCK_ID']][] = ['id' => (int)$row['ID'], 'code' => (string)$row['CODE'], 'type' => (string)$row['PROPERTY_TYPE']];
        }

        return $out;
    }

    private static function candidates(array $iblocks, array $words, array $props, string $phrase): array
    {
        $found = [];
        $lowerPhrase = mb_strtolower($phrase);
        foreach ($iblocks as $iblockId) {
            foreach ($words as $word) {
                $stem = self::stem($word);
                $groups = [
                    'name' => ['%NAME' => $stem],
                    'tags' => ['%TAGS' => $stem],
                ];
                // sections named like the word: their products
                $sec = CIBlockSection::GetList([], ['IBLOCK_ID' => $iblockId, '%NAME' => $stem, 'ACTIVE' => 'Y'], false, ['ID', 'NAME'], ['nTopCount' => 5]);
                $sectionIds = [];
                $sectionNames = [];
                while ($s = $sec->Fetch()) {
                    $sectionIds[] = (int)$s['ID'];
                    $sectionNames[(int)$s['ID']] = (string)$s['NAME'];
                }
                if ($sectionIds) {
                    $groups['section'] = ['SECTION_ID' => $sectionIds, 'INCLUDE_SUBSECTIONS' => 'Y'];
                }
                foreach ($props[$iblockId] ?? [] as $p) {
                    if ($p['type'] === 'S') {
                        $groups['property:' . ($p['code'] ?: $p['id'])] = ['%PROPERTY_' . $p['id'] => $stem];
                        continue;
                    }
                    $enum = \CIBlockPropertyEnum::GetList([], ['PROPERTY_ID' => $p['id']]);
                    $ids = [];
                    while ($e = $enum->Fetch()) {
                        if (mb_stripos((string)$e['VALUE'], $stem) !== false) {
                            $ids[] = (int)$e['ID'];
                        }
                    }
                    if ($ids) {
                        $groups['property:' . ($p['code'] ?: $p['id'])] = ['PROPERTY_' . $p['id'] => $ids];
                    }
                }
                foreach ($groups as $why => $cond) {
                    if (count($found) >= self::MAX_CANDIDATES) {
                        break 3;
                    }
                    $res = CIBlockElement::GetList(
                        ['SHOWS' => 'DESC', 'ID' => 'ASC'],
                        array_merge(['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y'], $cond),
                        false,
                        ['nTopCount' => self::MAX_CANDIDATES],
                        ['ID', 'IBLOCK_ID', 'NAME', 'TAGS', 'IBLOCK_SECTION_ID']
                    );
                    while ($row = $res->Fetch()) {
                        $key = $iblockId . ':' . $row['ID'];
                        if (isset($found[$key])) {
                            if (!in_array($why, $found[$key]['matched_by'], true)) {
                                $found[$key]['matched_by'][] = $why;
                            }
                            continue;
                        }
                        if (count($found) >= self::MAX_CANDIDATES) {
                            break;
                        }
                        $tags = self::splitTags((string)$row['TAGS']);
                        $found[$key] = [
                            'iblock_id' => $iblockId,
                            'element_id' => (int)$row['ID'],
                            'name' => (string)$row['NAME'],
                            'matched_by' => [$why],
                            'tags' => $tags,
                            'has_phrase' => in_array($lowerPhrase, array_map('mb_strtolower', $tags), true),
                        ];
                    }
                }
            }
        }

        return $found;
    }

    /**
     * Add phrases to TAGS: items [{iblock_id, element_id, tags: string[]}].
     */
    public static function addTags(array $params): array
    {
        self::checkModule();
        $dryRun = !array_key_exists('dry_run', $params) || $params['dry_run'] !== false;
        $items = $params['items'] ?? null;
        if (!is_array($items) || !$items) {
            throw new SystemException("'items' is required: a list of {iblock_id, element_id, tags}.");
        }
        if (count($items) > self::MAX_ITEMS) {
            BulkGuard::refuse('too_many', 'Too many items in one call.', ['cap' => self::MAX_ITEMS, 'given' => count($items)]);
        }
        $open = self::openIblocks();
        $lists = ['to_change' => [], 'unchanged' => [], 'cannot_change' => [], 'suspicious' => []];
        $changes = [];
        $byElement = [];
        foreach (array_values($items) as $i => $item) {
            $iblockId = (int)($item['iblock_id'] ?? 0);
            $elementId = (int)($item['element_id'] ?? 0);
            if (!in_array($iblockId, $open, true)) {
                BulkGuard::refuse('iblock_closed', "Access to infoblock #{$iblockId} is restricted.", ['iblock_id' => $iblockId]);
            }
            $add = [];
            foreach ((array)($item['tags'] ?? []) as $t) {
                foreach (explode(',', (string)$t) as $one) {
                    $one = trim(preg_replace('/\s+/u', ' ', strip_tags($one)));
                    if ($one !== '' && mb_strlen($one) <= 100) {
                        $add[] = $one;
                    }
                }
            }
            if (!$add || count($add) > self::MAX_TAGS_PER_ITEM) {
                BulkGuard::refuse('bad_tags', "items[{$i}].tags must hold 1 to " . self::MAX_TAGS_PER_ITEM . ' phrases.', ['cap' => self::MAX_TAGS_PER_ITEM]);
            }
            $key = $iblockId . ':' . $elementId;
            $byElement[$key] = ['iblock_id' => $iblockId, 'element_id' => $elementId, 'add' => array_merge($byElement[$key]['add'] ?? [], $add)];
        }

        foreach ($byElement as $key => $want) {
            $row = $want['element_id'] > 0 ? CIBlockElement::GetList([], ['IBLOCK_ID' => $want['iblock_id'], '=ID' => $want['element_id']], false, ['nTopCount' => 1], ['ID', 'NAME', 'TAGS', 'ACTIVE'])->Fetch() : false;
            if (!$row) {
                $lists['cannot_change'][] = ['id' => $want['element_id'], 'iblock_id' => $want['iblock_id'], 'name' => '', 'reason' => 'not_found'];
                continue;
            }
            $old = (string)$row['TAGS'];
            $tags = self::splitTags($old);
            $lower = array_map('mb_strtolower', $tags);
            $added = [];
            foreach ($want['add'] as $t) {
                if (!in_array(mb_strtolower($t), $lower, true)) {
                    $tags[] = $t;
                    $lower[] = mb_strtolower($t);
                    $added[] = $t;
                }
            }
            $item = ['id' => (int)$row['ID'], 'iblock_id' => $want['iblock_id'], 'name' => (string)$row['NAME'], 'old' => $old];
            if (!$added) {
                $lists['unchanged'][] = $item;
                continue;
            }
            $new = implode(', ', $tags);
            if (strlen($new) > self::TAGS_BYTES) {
                $lists['cannot_change'][] = $item + ['reason' => 'tags_too_long'];
                continue;
            }
            $item += ['new' => $new, 'added' => $added];
            $changes[$key] = ['iblock_id' => $want['iblock_id'], 'id' => (int)$row['ID'], 'old' => $old, 'new' => $new];
            $warnings = [];
            if (count($tags) > self::MANY_TAGS) {
                $warnings[] = 'many_tags';
            }
            if ($row['ACTIVE'] !== 'Y') {
                $warnings[] = 'inactive';
            }
            if ($warnings) {
                $lists['suspicious'][] = $item + ['warnings' => $warnings];
            } else {
                $lists['to_change'][] = $item;
            }
        }

        $include = !empty($params['include_suspicious']) && $params['include_suspicious'] !== 'false';
        $apply = $include ? array_merge($lists['to_change'], $lists['suspicious']) : $lists['to_change'];
        usort($apply, static fn($a, $b) => [$a['iblock_id'], $a['id']] <=> [$b['iblock_id'], $b['id']]);
        $plan = BulkGuard::planHash(array_map(static fn($i) => [$i['iblock_id'], $i['id'], $i['old'], $i['new']], $apply));
        $response = BulkGuard::response($dryRun, $lists, $apply, $include, count($byElement), 0);
        $response['plan_hash'] = $plan;
        $indexed = [];
        foreach (array_unique(array_column($apply, 'iblock_id')) as $iblockId) {
            $ib = CIBlock::GetArrayByID((int)$iblockId);
            $indexed[(int)$iblockId] = ($ib['INDEX_ELEMENT'] ?? 'N') === 'Y';
        }
        $response['search_reindex'] = Loader::includeModule('search') && $indexed && !in_array(false, $indexed, true);
        if ($dryRun) {
            return $response;
        }
        BulkGuard::checkPlan(isset($params['expected_plan']) ? (string)$params['expected_plan'] : null, $plan);

        $applied = [];
        $failed = [];
        $el = new CIBlockElement();
        foreach ($apply as $item) {
            // bUpdateSearch=true: Bitrix re-indexes the element for the site search with its new tags
            if ($el->Update($item['id'], ActorService::stamp(['TAGS' => $item['new']]), false, true)) {
                $applied[$item['iblock_id']][] = ['id' => $item['id'], 'tags' => $item['old']];
            } else {
                $failed[] = ['id' => $item['id'], 'name' => $item['name'], 'error' => (string)$el->LAST_ERROR];
            }
        }
        $steps = [];
        $targets = [];
        foreach ($applied as $iblockId => $rows) {
            ElementService::clearIblockTaggedCache((int)$iblockId);
            $steps[] = ['action' => 'restore_search_tags', 'params' => ['iblock_id' => (int)$iblockId, 'items' => $rows]];
            foreach ($rows as $r) {
                $targets[] = 'element:' . $r['id'];
            }
        }
        if ($steps) {
            $response['undo'] = UndoService::make($steps, $targets);
        }
        $count = array_sum(array_map('count', $applied));
        $response['applied'] = $count;
        $response['failed'] = $failed;
        $response['message'] = "Search tags added to {$count} of " . count($apply) . ' elements.';

        return $response;
    }

    /** Undo of add_search_tags: put the old TAGS back. Items: [{id, tags}]. */
    public static function restoreTags(array $params): array
    {
        self::checkModule();
        $iblockId = (int)($params['iblock_id'] ?? 0);
        if (!in_array($iblockId, self::openIblocks(), true)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }
        $items = (array)($params['items'] ?? []);
        if (count($items) > self::MAX_ITEMS) {
            throw new SystemException('Too many items to restore in one call.');
        }
        $el = new CIBlockElement();
        $restored = 0;
        foreach ($items as $item) {
            $id = (int)($item['id'] ?? 0);
            if ($id <= 0 || !CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $id], false, ['nTopCount' => 1], ['ID'])->Fetch()) {
                continue;
            }
            if ($el->Update($id, ActorService::stamp(['TAGS' => mb_substr((string)($item['tags'] ?? ''), 0, 255)]), false, true)) {
                $restored++;
            }
        }
        if ($restored) {
            ElementService::clearIblockTaggedCache($iblockId);
        }

        return ['restored' => $restored, 'message' => "Search tags restored for {$restored} elements."];
    }
}

<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CIBlockElement;
use CIBlockProperty;
use CIBlockPropertyEnum;
use CIBlockSection;

/**
 * One operation on one property of many elements: set, clear, append, remove, replace text, copy.
 *
 * Values are checked against the infoblock schema before anything is previewed: list values must
 * already exist (nothing is created here), numbers must parse, linked elements and sections must
 * exist. Files, the SKU link and the properties 1C manages are refused outright.
 */
class PropertyBulkService
{
    public const BULK_LIMIT = 200;
    public const OPERATIONS = ['set', 'clear', 'append', 'remove', 'replace', 'copy'];
    /** Written by the 1C exchange or holding the product–offer link: never edited in bulk. */
    public const SYSTEM_CODES = ['CML2_LINK', 'CML2_TRAITS', 'CML2_TAXES', 'CML2_BASE_UNIT', 'CML2_ATTRIBUTES'];
    private const PLAIN_USER_TYPES = ['', 'Date', 'DateTime'];
    private const MAX_VALUES = 50;
    private const MAX_VALUE_LENGTH = 2000;

    private static function checkIblock(int $iblockId): void
    {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('1C-Bitrix iblock module is not installed.');
        }
        if (!IblockService::isIblockAllowed($iblockId)) {
            BulkGuard::refuse('iblock_closed', "Access to infoblock #{$iblockId} is restricted.", ['iblock_id' => $iblockId]);
        }
    }

    /**
     * A property that may be edited in bulk, by code or numeric id.
     *
     * @return array<string, mixed> Row of CIBlockProperty
     */
    public static function editableProperty(int $iblockId, string $code): array
    {
        $code = trim($code);
        $found = null;
        $codes = [];
        $res = CIBlockProperty::GetList(['SORT' => 'ASC', 'ID' => 'ASC'], ['IBLOCK_ID' => $iblockId]);
        while ($prop = $res->Fetch()) {
            if ($prop['ACTIVE'] === 'Y' && (string)$prop['CODE'] !== '' && count($codes) < 40
                && !HiddenService::isHidden($iblockId, (int)$prop['ID'])) {
                $codes[] = (string)$prop['CODE'];
            }
            if ($code !== '' && (strcasecmp((string)$prop['CODE'], $code) === 0 || (ctype_digit($code) && (int)$prop['ID'] === (int)$code))) {
                $found = $prop;
            }
        }
        if (!$found) {
            BulkGuard::refuse('unknown_property', "Infoblock #{$iblockId} has no property '{$code}'.", ['property' => $code, 'available' => $codes]);
        }
        HiddenService::assertVisible($iblockId, [(string)$found['ID']]);
        $data = ['property' => (string)$found['CODE']];
        if ($found['ACTIVE'] !== 'Y') {
            BulkGuard::refuse('inactive_property', 'The property is switched off.', $data);
        }
        if ($found['PROPERTY_TYPE'] === 'F') {
            BulkGuard::refuse('file_property', 'File properties are not edited in bulk.', $data);
        }
        if (in_array(strtoupper((string)$found['CODE']), self::SYSTEM_CODES, true) || (string)$found['USER_TYPE'] === 'SKU') {
            BulkGuard::refuse('system_property', 'This property is managed by the shop itself (offer link or 1C exchange).', $data);
        }
        if (!in_array((string)$found['USER_TYPE'], self::PLAIN_USER_TYPES, true)) {
            BulkGuard::refuse('unsupported_property_type', 'Properties of this kind are not edited in bulk.', $data + ['kind' => (string)$found['USER_TYPE']]);
        }

        return $found;
    }

    /**
     * Enum values of a list property as [id => ['value' => string, 'xml_id' => string]].
     *
     * @return array<int, array{value: string, xml_id: string}>
     */
    private static function enums(int $propertyId): array
    {
        $result = [];
        $res = CIBlockPropertyEnum::GetList(['SORT' => 'ASC', 'VALUE' => 'ASC'], ['PROPERTY_ID' => $propertyId]);
        while ($enum = $res->Fetch()) {
            $result[(int)$enum['ID']] = ['value' => (string)$enum['VALUE'], 'xml_id' => (string)$enum['XML_ID']];
        }

        return $result;
    }

    private static function lower(string $value): string
    {
        return mb_strtolower((string)CharsetService::toService(trim($value)), 'UTF-8');
    }

    /**
     * Turn the caller's values into what Bitrix stores for this property, or refuse.
     *
     * @param array<int, mixed> $values
     * @return array<int, string> Stored values (enum ids for lists, numbers as written, ids of links)
     */
    private static function storedValues(array $prop, array $values): array
    {
        $code = (string)$prop['CODE'];
        $type = (string)$prop['PROPERTY_TYPE'];
        if (count($values) > self::MAX_VALUES) {
            BulkGuard::refuse('too_many_values', 'Too many values.', ['cap' => self::MAX_VALUES]);
        }
        if (count($values) > 1 && $prop['MULTIPLE'] !== 'Y') {
            BulkGuard::refuse('not_multiple', 'The property holds a single value.', ['property' => $code]);
        }
        $enums = $type === 'L' ? self::enums((int)$prop['ID']) : [];
        $stored = [];
        foreach ($values as $value) {
            if (is_array($value) || is_object($value) || is_bool($value)) {
                BulkGuard::refuse('bad_value', 'A value must be a string or a number.', ['property' => $code]);
            }
            $text = trim((string)$value);
            if ($text === '') {
                BulkGuard::refuse('empty_value', "An empty value is not a value: use the 'clear' operation.", ['property' => $code]);
            }
            if (strlen($text) > self::MAX_VALUE_LENGTH) {
                BulkGuard::refuse('value_too_long', 'A value is too long.', ['property' => $code, 'cap' => self::MAX_VALUE_LENGTH]);
            }
            if ($type === 'L') {
                $match = null;
                foreach ($enums as $id => $enum) {
                    if (self::lower($enum['value']) === self::lower($text) || $enum['xml_id'] === $text) {
                        $match = $id;
                        break;
                    }
                }
                if ($match === null) {
                    $near = array_map(static fn($e) => $e['value'], $enums);
                    usort($near, static function ($a, $b) use ($text) {
                        similar_text(self::lower($a), self::lower($text), $pa);
                        similar_text(self::lower($b), self::lower($text), $pb);
                        return $pb <=> $pa;
                    });
                    BulkGuard::refuse('unknown_list_value', "The list has no value '{$text}'. Nothing is created here.", [
                        'property' => $code, 'value' => $text, 'nearest' => array_slice($near, 0, 5),
                    ]);
                }
                $stored[] = (string)$match;
            } elseif ($type === 'N') {
                $number = str_replace([' ', ','], ['', '.'], $text);
                if (!is_numeric($number) || !is_finite((float)$number)) {
                    BulkGuard::refuse('not_a_number', "'{$text}' is not a number.", ['property' => $code, 'value' => $text]);
                }
                $stored[] = $number;
            } elseif ($type === 'E' || $type === 'G') {
                $id = ctype_digit($text) ? (int)$text : 0;
                $linked = (int)$prop['LINK_IBLOCK_ID'];
                $filter = ['=ID' => $id] + ($linked > 0 ? ['IBLOCK_ID' => $linked] : []);
                $exists = $id > 0 && ($type === 'E'
                    ? CIBlockElement::GetList([], $filter, false, ['nTopCount' => 1], ['ID'])->Fetch()
                    : CIBlockSection::GetList([], $filter, false, ['ID'])->Fetch());
                if (!$exists) {
                    BulkGuard::refuse('linked_not_found', "The linked record '{$text}' does not exist.", [
                        'property' => $code, 'value' => $text, 'kind' => $type === 'E' ? 'element' : 'section', 'iblock_id' => $linked,
                    ]);
                }
                IblockService::assertLinkTargets($prop, [$id]);
                $stored[] = (string)$id;
            } else {
                $stored[] = $text;
            }
        }

        return array_values(array_unique($stored));
    }

    /**
     * Current values of a property of one element.
     *
     * @return array{raw: string[], shown: string[]}
     */
    private static function currentValues(int $iblockId, int $elementId, array $prop): array
    {
        $raw = [];
        $shown = [];
        $res = CIBlockElement::GetProperty($iblockId, $elementId, ['sort' => 'asc', 'id' => 'asc'], ['ID' => (int)$prop['ID']]);
        while ($row = $res->Fetch()) {
            $value = $row['VALUE'];
            if (is_array($value) || $value === null || trim((string)$value) === '') {
                continue;
            }
            $raw[] = (string)$value;
            $shown[] = $prop['PROPERTY_TYPE'] === 'L' ? (string)$row['VALUE_ENUM'] : (string)$value;
        }

        return ['raw' => $raw, 'shown' => $shown];
    }

    /** @param string[] $a @param string[] $b */
    private static function sameValues(array $a, array $b, bool $numeric): bool
    {
        if ($numeric) {
            $a = array_map('floatval', $a);
            $b = array_map('floatval', $b);
        }
        sort($a);
        sort($b);

        return $a == $b;
    }

    /**
     * Elements of the selection as [id => name], with how many were left out by the cap.
     *
     * @return array{0: array<int, string>, 1: int[], 2: int, 3: ?int}
     */
    private static function select(int $iblockId, ?int $sectionId, array $elementIds, int $afterId): array
    {
        $elementIds = array_values(array_unique(array_filter(array_map('intval', $elementIds), static fn($id) => $id > 0)));
        $sectionId = ($sectionId !== null && $sectionId > 0) ? $sectionId : null;
        if ($sectionId === null && !$elementIds) {
            BulkGuard::refuse('no_selection', "Specify 'section_id' or 'element_ids': the whole infoblock at once is not allowed.");
        }
        if (count($elementIds) > self::BULK_LIMIT) {
            BulkGuard::refuse('too_many', 'Too many elements in one call.', ['cap' => self::BULK_LIMIT, 'given' => count($elementIds)]);
        }
        $filter = ['IBLOCK_ID' => $iblockId];
        if ($sectionId !== null) {
            if (!CIBlockSection::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $sectionId], false, ['ID'])->Fetch()) {
                BulkGuard::refuse('section_not_found', "Section #{$sectionId} not found.", ['section_id' => $sectionId]);
            }
            $filter['SECTION_ID'] = $sectionId;
            $filter['INCLUDE_SUBSECTIONS'] = 'Y';
        }
        if ($elementIds) {
            $filter['=ID'] = $elementIds;
        }
        $total = (int)CIBlockElement::GetList([], $filter + ['>ID' => max(0, $afterId)], []);
        $res = CIBlockElement::GetList(['ID' => 'ASC'], $filter + ['>ID' => max(0, $afterId)], false, ['nTopCount' => self::BULK_LIMIT], ['ID', 'NAME']);
        $elements = [];
        while ($row = $res->Fetch()) {
            $elements[(int)$row['ID']] = (string)$row['NAME'];
        }
        $leftOut = max(0, $total - count($elements));
        $missing = $sectionId === null ? array_values(array_diff($elementIds, array_keys($elements))) : [];

        return [$elements, $missing, $leftOut, ($leftOut > 0 && $elements) ? max(array_keys($elements)) : null];
    }

    /**
     * Preview or apply one operation on a property of the selected elements.
     *
     * @param array{op: string, property: string, value?: mixed, find?: string, replace?: string, from_property?: string} $operation
     */
    public static function bulkUpdate(
        int $iblockId,
        ?int $sectionId,
        array $elementIds,
        array $operation,
        int $afterId = 0,
        bool $includeSuspicious = false,
        bool $dryRun = true,
        ?string $expectedPlan = null
    ): array {
        self::checkIblock($iblockId);

        $op = (string)($operation['op'] ?? '');
        if (!in_array($op, self::OPERATIONS, true)) {
            BulkGuard::refuse('unknown_operation', "Unknown operation '{$op}'.", ['allowed' => self::OPERATIONS]);
        }
        $prop = self::editableProperty($iblockId, (string)($operation['property'] ?? ''));
        $code = (string)$prop['CODE'];
        $multiple = $prop['MULTIPLE'] === 'Y';
        $numeric = $prop['PROPERTY_TYPE'] === 'N';

        $values = [];
        $find = '';
        $replace = '';
        $source = null;
        if (in_array($op, ['set', 'append', 'remove'], true)) {
            if (!array_key_exists('value', $operation) || $operation['value'] === null || $operation['value'] === []) {
                BulkGuard::refuse('value_required', "The operation '{$op}' needs a value.", ['op' => $op]);
            }
            if ($op !== 'set' && !$multiple) {
                BulkGuard::refuse('not_multiple', 'The property holds a single value: use set or clear.', ['property' => $code]);
            }
            $values = self::storedValues($prop + ($op === 'set' ? [] : ['MULTIPLE' => 'Y']), is_array($operation['value']) ? array_values($operation['value']) : [$operation['value']]);
        } elseif ($op === 'replace') {
            if ($prop['PROPERTY_TYPE'] !== 'S' || (string)$prop['USER_TYPE'] !== '') {
                BulkGuard::refuse('replace_needs_string', 'Find-and-replace works in string properties only.', ['property' => $code]);
            }
            $find = (string)($operation['find'] ?? '');
            $replace = (string)($operation['replace'] ?? '');
            if ($find === '') {
                BulkGuard::refuse('find_required', "The operation 'replace' needs the text to find.");
            }
            if ($find === $replace || strlen($replace) > self::MAX_VALUE_LENGTH) {
                BulkGuard::refuse('bad_value', 'The replacement must differ from the searched text and fit the length limit.', ['property' => $code]);
            }
        } elseif ($op === 'copy') {
            $from = (string)($operation['from_property'] ?? '');
            $all = CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y']);
            while ($row = $all->Fetch()) {
                if ($from !== '' && strcasecmp((string)$row['CODE'], $from) === 0) {
                    $source = $row;
                }
            }
            if (!$source) {
                BulkGuard::refuse('unknown_property', "Infoblock #{$iblockId} has no property '{$from}'.", ['property' => $from, 'available' => []]);
            }
            HiddenService::assertVisible($iblockId, [(string)$source['ID']]);
            if ((int)$source['ID'] === (int)$prop['ID']) {
                BulkGuard::refuse('copy_same_property', 'The source and the target are the same property.', ['property' => $code]);
            }
            $pair = $source['PROPERTY_TYPE'] . '>' . $prop['PROPERTY_TYPE'];
            $sameLink = (int)$source['LINK_IBLOCK_ID'] === (int)$prop['LINK_IBLOCK_ID'];
            $plainSource = in_array((string)$source['USER_TYPE'], self::PLAIN_USER_TYPES, true);
            if (!$plainSource || !(in_array($pair, ['S>S', 'N>S', 'N>N', 'S>N'], true) || (in_array($pair, ['E>E', 'G>G'], true) && $sameLink))) {
                BulkGuard::refuse('copy_incompatible', 'These two properties hold values of different kinds.', [
                    'from' => (string)$source['CODE'], 'to' => $code,
                ]);
            }
        }

        [$elements, $missing, $leftOut, $nextAfterId] = self::select($iblockId, $sectionId, $elementIds, $afterId);

        $lists = ['to_change' => [], 'unchanged' => [], 'cannot_change' => [], 'suspicious' => []];
        foreach ($missing as $id) {
            $lists['cannot_change'][] = ['id' => $id, 'reason' => 'not_found'];
        }
        $changes = [];
        foreach ($elements as $id => $name) {
            $old = self::currentValues($iblockId, $id, $prop);
            $item = ['id' => $id, 'name' => $name, 'old' => $old['shown']];
            $reason = null;
            if ($op === 'set') {
                $new = $values;
            } elseif ($op === 'clear') {
                $new = [];
            } elseif ($op === 'append') {
                $new = array_values(array_unique(array_merge($old['raw'], $values)));
            } elseif ($op === 'remove') {
                $new = array_values(array_diff($old['raw'], $values));
            } elseif ($op === 'replace') {
                $new = array_values(array_filter(
                    array_map(static fn($v) => trim(str_replace($find, $replace, $v)), $old['raw']),
                    static fn($v) => $v !== ''
                ));
            } else {
                $new = self::currentValues($iblockId, $id, $source)['raw'];
                if ($numeric) {
                    foreach ($new as $k => $v) {
                        $number = str_replace([' ', ','], ['', '.'], $v);
                        if (!is_numeric($number)) {
                            $reason = 'source_not_a_number';
                        }
                        $new[$k] = $number;
                    }
                }
                if (!$multiple && count($new) > 1) {
                    $reason = 'source_has_several_values';
                }
            }
            if ($reason === null && $prop['PROPERTY_TYPE'] === 'S') {
                $was = implode("\n", $old['raw']);
                $now = implode("\n", array_map('strval', $new));
                // a replace is checked occurrence by occurrence in every value, any other change as a whole
                $near = false;
                if ($op === 'replace') {
                    foreach ($old['raw'] as $v) {
                        $near = $near || ActiveContent::addedByReplace((string)$v, $find, $replace) !== [];
                    }
                }
                if ($near || ($op === 'replace' ? ActiveContent::grown($was, $now) : ActiveContent::added($was, $now))) {
                    $reason = 'active_content'; // a script, a handler or a script link is the developer's job
                }
            }
            if ($reason === null && !$new && $prop['IS_REQUIRED'] === 'Y' && $old['raw']) {
                $reason = 'required_property';
            }
            if ($reason !== null) {
                $lists['cannot_change'][] = $item + ['reason' => $reason];
                continue;
            }
            if (self::sameValues($old['raw'], $new, $numeric)) {
                $lists['unchanged'][] = $item;
                continue;
            }
            $changes[$id] = ['item' => $item, 'old' => $old['raw'], 'new' => $new, 'clears' => $old['raw'] && !$new];
        }

        // What the new values look like to a person (list values by their text)
        $enums = $prop['PROPERTY_TYPE'] === 'L' ? self::enums((int)$prop['ID']) : [];
        $clearing = count(array_filter($changes, static fn($c) => $c['clears']));
        $manyCleared = $clearing > count($elements) / 2;
        foreach ($changes as $id => $change) {
            $shown = array_map(static fn($v) => isset($enums[(int)$v]) ? $enums[(int)$v]['value'] : $v, $change['new']);
            $item = $change['item'] + ['new' => array_values($shown)];
            if ($change['clears'] && $manyCleared) {
                $lists['suspicious'][] = $item + ['warnings' => ['clears_value']];
            } else {
                $lists['to_change'][] = $item;
            }
        }

        $apply = $includeSuspicious ? array_merge($lists['to_change'], $lists['suspicious']) : $lists['to_change'];
        usort($apply, static fn($a, $b) => $a['id'] <=> $b['id']);
        $plan = BulkGuard::planHash(array_map(static fn($i) => [$i['id'], $changes[$i['id']]['old'], $changes[$i['id']]['new']], $apply));

        $response = BulkGuard::response($dryRun, $lists, $apply, $includeSuspicious, count($elements) + count($missing), $leftOut);
        $response['iblock_id'] = $iblockId;
        $response['operation'] = $op;
        $response['property'] = ['code' => $code, 'name' => (string)$prop['NAME'], 'type' => (string)$prop['PROPERTY_TYPE'], 'multiple' => $multiple];
        $response['clears_non_empty'] = $clearing;
        $response['next_after_id'] = $nextAfterId;
        $response['plan_hash'] = $plan;
        if ($dryRun) {
            return $response;
        }

        BulkGuard::checkPlan($expectedPlan, $plan);

        $applied = [];
        $failed = [];
        foreach ($apply as $item) {
            $id = $item['id'];
            try {
                self::write($iblockId, $id, $prop, $changes[$id]['new']);
                $applied[] = ['id' => $id, 'value' => $changes[$id]['old']];
            } catch (\Throwable $e) {
                $failed[] = ['id' => $id, 'name' => $item['name'], 'error' => SecurityService::publicError($e)];
            }
        }
        if ($applied) {
            ElementService::clearIblockTaggedCache($iblockId);
            $response['undo'] = UndoService::make(
                [self::restoreStep($iblockId, (int)$prop['ID'], $applied)],
                array_map(static fn($a) => 'element:' . $a['id'], $applied)
            );
        }
        $response['applied'] = count($applied);
        $response['failed'] = $failed;
        $response['message'] = "Property {$code} changed for " . count($applied) . ' of ' . count($apply) . ' elements.';

        return $response;
    }

    /** @param string[] $values Stored values; [] clears the property */
    private static function write(int $iblockId, int $elementId, array $prop, array $values): void
    {
        // every link (also one copied from another property or put back by undo) into an open infoblock only
        IblockService::assertLinkTargets($prop, array_map('intval', $values));
        $value = $values ? ($prop['MULTIPLE'] === 'Y' ? array_values($values) : $values[0]) : false;
        CIBlockElement::SetPropertyValuesEx($elementId, $iblockId, [(int)$prop['ID'] => $value]);
        if (class_exists('\\Bitrix\\Iblock\\PropertyIndex\\Manager')) {
            \Bitrix\Iblock\PropertyIndex\Manager::updateElementIndex($iblockId, $elementId);
        }
    }

    /**
     * The undo step that puts the values back, signed over exactly the elements and values it writes:
     * restore_properties accepts no other element, property or value.
     */
    public static function restoreStep(int $iblockId, int $propertyId, array $items): array
    {
        $items = array_values($items);

        return ['action' => 'restore_properties', 'params' => [
            'iblock_id' => $iblockId,
            'property_id' => $propertyId,
            'items' => $items,
            'tag' => UndoService::tag('restore_properties', self::restoreDigest($iblockId, $propertyId, $items)),
        ]];
    }

    private static function restoreDigest(int $iblockId, int $propertyId, array $items): array
    {
        $norm = array_map(static fn($x) => is_array($x) ? [
            (int)($x['id'] ?? 0),
            array_map('strval', array_values(array_filter((array)($x['value'] ?? []), 'is_scalar'))),
        ] : null, array_values($items));

        return [$iblockId, $propertyId, UndoService::digest($norm)];
    }

    /**
     * Put property values back (used by undo). Items: [{id, value: string[]}], exactly as the signed step
     * of the change listed them.
     */
    public static function restoreProperties(int $iblockId, int $propertyId, array $items, $tag = null): array
    {
        self::checkIblock($iblockId);
        if (count($items) > self::BULK_LIMIT) {
            throw new SystemException('Too many items to restore in one call.');
        }
        // only a step this site issued for these very values (no other element, property or text)
        UndoService::assertTag('restore_properties', self::restoreDigest($iblockId, $propertyId, $items), $tag);
        $prop = self::editableProperty($iblockId, (string)$propertyId);
        $restored = 0;
        foreach ($items as $item) {
            $id = (int)($item['id'] ?? 0);
            if ($id <= 0 || !CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $id], false, ['nTopCount' => 1], ['ID'])->Fetch()) {
                continue;
            }
            self::write($iblockId, $id, $prop, array_map('strval', array_values(array_filter((array)($item['value'] ?? []), 'is_scalar'))));
            $restored++;
        }
        if ($restored) {
            ElementService::clearIblockTaggedCache($iblockId);
        }

        return ['restored' => $restored, 'message' => "Property {$prop['CODE']} restored for {$restored} elements."];
    }
}

<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CIBlockElement;
use CIBlockSection;

class SectionService
{
    private static function checkModule(): void
    {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('1C-Bitrix iblock module is not installed.');
        }
    }

    /**
     * Clear tagged cache for infoblock sections.
     */
    private static function clearSectionCache(int $iblockId): void
    {
        $taggedCache = Application::getInstance()->getTaggedCache();
        $taggedCache->clearByTag('iblock_id_' . $iblockId);
        $taggedCache->clearByTag('iblock_id_new');
    }

    /**
     * Retrieve list or tree of sections (categories) in an infoblock.
     *
     * @param int $iblockId Infoblock ID
     * @param int|null $parentSectionId Filter by direct parent (0 for root, null for all)
     * @param bool $asTree If true, build nested children hierarchy
     * @return array List or tree of sections
     */
    public static function listSections(int $iblockId, ?int $parentSectionId = null, bool $asTree = false): array
    {
        self::checkModule();

        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }

        $filter = [
            'IBLOCK_ID' => $iblockId,
            'ACTIVE' => 'Y',
            'GLOBAL_ACTIVE' => 'Y',
        ];

        if ($parentSectionId !== null) {
            $filter['SECTION_ID'] = $parentSectionId;
        }

        $res = CIBlockSection::GetList(
            ['LEFT_MARGIN' => 'ASC', 'SORT' => 'ASC'],
            $filter,
            true, // Count elements
            ['ID', 'IBLOCK_ID', 'IBLOCK_SECTION_ID', 'NAME', 'CODE', 'SORT', 'ACTIVE', 'DEPTH_LEVEL', 'PICTURE', 'DESCRIPTION']
        );

        $sections = [];
        while ($row = $res->Fetch()) {
            $item = [
                'id' => (int)$row['ID'],
                'parent_id' => $row['IBLOCK_SECTION_ID'] ? (int)$row['IBLOCK_SECTION_ID'] : 0,
                'name' => (string)$row['NAME'],
                'code' => (string)($row['CODE'] ?: ''),
                'depth_level' => (int)$row['DEPTH_LEVEL'],
                'sort' => (int)$row['SORT'],
                'element_count' => (int)($row['ELEMENT_CNT'] ?? 0),
                'picture' => $row['PICTURE'] ? \CFile::GetPath($row['PICTURE']) : null,
                // Short plain-text teaser: full HTML descriptions make the list huge; get_section has the full text
                'description' => mb_substr(trim(strip_tags((string)($row['DESCRIPTION'] ?: ''))), 0, 120),
            ];
            $sections[] = $item;
        }

        if ($asTree) {
            return self::buildTree($sections, $parentSectionId ?: 0);
        }

        return $sections;
    }

    /**
     * Retrieve single section details.
     */
    public static function getSection(int $iblockId, int $sectionId): array
    {
        self::checkModule();

        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }

        $res = CIBlockSection::GetByID($sectionId);
        $section = $res->Fetch();

        if (!$section || (int)$section['IBLOCK_ID'] !== $iblockId) {
            throw new SystemException("Section #{$sectionId} not found in infoblock #{$iblockId}.");
        }

        return [
            'id' => (int)$section['ID'],
            'iblock_id' => (int)$section['IBLOCK_ID'],
            'parent_id' => $section['IBLOCK_SECTION_ID'] ? (int)$section['IBLOCK_SECTION_ID'] : 0,
            'name' => (string)$section['NAME'],
            'code' => (string)($section['CODE'] ?: ''),
            'sort' => (int)$section['SORT'],
            'active' => (string)$section['ACTIVE'],
            'description' => (string)($section['DESCRIPTION'] ?: ''),
            'picture' => $section['PICTURE'] ? \CFile::GetPath($section['PICTURE']) : null,
        ];
    }

    /** User field types whose values are plain values: numbers, dates, yes/no. */
    private const UF_PLAIN = ['integer', 'double', 'boolean', 'date', 'datetime'];

    /** User field types whose values are text that may reach a page. */
    private const UF_TEXT = ['string', 'string_formatted', 'url'];

    /**
     * The section's own user fields (UF_*) in a create or update: text gets no new active content, links to
     * elements and sections point into infoblocks open to the assistant, list values belong to the field,
     * and a field of any other type (files, highload references, video...) is changed in the admin panel.
     *
     * @throws SystemException
     */
    public static function assertUserFields(int $iblockId, int $sectionId, array $fields): void
    {
        $keys = array_values(array_filter(array_keys($fields), static fn($k) => strncasecmp((string)$k, 'UF_', 3) === 0));
        if (!$keys) {
            return;
        }
        global $USER_FIELD_MANAGER;
        $entity = 'IBLOCK_' . $iblockId . '_SECTION';
        $defs = [];
        if (isset($USER_FIELD_MANAGER)) {
            $defs = (array)$USER_FIELD_MANAGER->GetUserFields($entity, $sectionId > 0 ? $sectionId : 0);
        }
        foreach ($keys as $key) {
            $def = $defs[(string)$key] ?? null;
            if ($def === null) {
                throw new SystemException("Раздел инфоблока #{$iblockId} не имеет поля {$key}. Ничего не изменено.");
            }
            $type = (string)($def['USER_TYPE_ID'] ?? '');
            $value = $fields[$key];
            $values = is_array($value) ? $value : [$value];
            foreach ($values as $one) {
                if (!is_scalar($one) && $one !== null) {
                    throw new SystemException("Поле {$key}: значение должно быть строкой или числом. Ничего не изменено.");
                }
            }
            if (in_array($type, self::UF_PLAIN, true)) {
                continue;
            }
            if (in_array($type, self::UF_TEXT, true)) {
                $old = $sectionId > 0 ? $def['VALUE'] ?? '' : '';
                $oldText = implode("\n", array_map('strval', is_array($old) ? $old : [$old]));
                ActiveContent::assertNoneAdded($oldText, implode("\n", array_map('strval', $values)), 'field ' . $key);
                continue;
            }
            if ($type === 'iblock_element' || $type === 'iblock_section') {
                IblockService::assertLinkTargets([
                    'ID' => (int)$def['ID'],
                    'CODE' => (string)$key,
                    'NAME' => (string)$key,
                    'PROPERTY_TYPE' => $type === 'iblock_element' ? 'E' : 'G',
                    'LINK_IBLOCK_ID' => (int)($def['SETTINGS']['IBLOCK_ID'] ?? 0),
                ], array_map('intval', $values));
                continue;
            }
            if ($type === 'enumeration') {
                $allowed = [];
                $rs = \CUserFieldEnum::GetList([], ['USER_FIELD_ID' => (int)$def['ID']]);
                while ($row = $rs->Fetch()) {
                    $allowed[(int)$row['ID']] = true;
                }
                foreach ($values as $one) {
                    if ((string)$one !== '' && !isset($allowed[(int)$one])) {
                        throw new SystemException("Поле {$key}: значения #{$one} нет в его списке. Ничего не изменено.");
                    }
                }
                continue;
            }
            throw new SystemException(
                "Поле {$key} (тип {$type}) меняется в админке: ассистент не может проверить такое значение. Ничего не изменено."
            );
        }
    }

    /**
     * Create a new category/section in an infoblock.
     */
    public static function createSection(int $iblockId, array $fields): array
    {
        self::checkModule();

        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }

        if (empty($fields['NAME'])) {
            throw new SystemException("Field 'NAME' is required to create a section.");
        }
        $fields = ActorService::stripSystemFields($fields);
        IblockService::assertFieldSectionsInIblock($iblockId, $fields);
        SeoService::assertFieldsSafe($iblockId, $fields);
        self::assertUserFields($iblockId, 0, $fields);

        $fields['IBLOCK_ID'] = $iblockId;
        if (!isset($fields['ACTIVE'])) {
            $fields['ACTIVE'] = 'Y';
        }

        FileService::assertNoRawFiles($fields, 'the fields');
        foreach (['PICTURE', 'DETAIL_PICTURE'] as $key) {
            if (isset($fields[$key])) {
                $fields[$key] = FileService::prepareFile($fields[$key]);
            }
        }

        // HTML Sanitization for description; no scripts, handlers or script links in a new one
        if (isset($fields['DESCRIPTION'])) {
            $fields['DESCRIPTION'] = ElementService::sanitizeHtml((string)$fields['DESCRIPTION']);
            ActiveContent::assertNoneAdded('', $fields['DESCRIPTION'], 'description');
        }

        $sec = new CIBlockSection();
        $sectionId = $sec->Add($fields, true, true);

        if (!$sectionId) {
            $error = $sec->LAST_ERROR ?: 'Failed to create section.';
            throw new SystemException($error);
        }

        self::clearSectionCache($iblockId);

        return [
            'id' => (int)$sectionId,
            'iblock_id' => $iblockId,
            'name' => (string)$fields['NAME'],
            'code' => (string)($fields['CODE'] ?? ''),
            'created' => true,
            'undo' => UndoService::make(
                [['action' => 'delete_section', 'params' => ['iblock_id' => $iblockId, 'section_id' => (int)$sectionId]]],
                ["section:{$sectionId}"]
            ),
            'message' => "Section #{$sectionId} successfully created.",
        ];
    }

    /**
     * Update an existing category/section.
     */
    public static function updateSection(int $iblockId, int $sectionId, array $fields, array $options = []): array
    {
        self::checkModule();

        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }

        IblockService::assertSectionInIblock($iblockId, $sectionId);
        // a section stays in its infoblock, a new parent must be from the same one; the author,
        // the dates and the tree margins are Bitrix's own
        $fields = ActorService::stripSystemFields($fields);
        IblockService::assertFieldSectionsInIblock($iblockId, $fields);
        SeoService::assertFieldsSafe($iblockId, $fields);
        self::assertUserFields($iblockId, $sectionId, $fields);

        FileService::assertNoRawFiles($fields, 'the fields');
        $own = [];
        $current = \CIBlockSection::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $sectionId], false, ['ID', 'PICTURE', 'DETAIL_PICTURE'])->Fetch();
        foreach (['PICTURE', 'DETAIL_PICTURE'] as $key) {
            if (!empty($current[$key])) {
                $own[] = (int)$current[$key];
            }
        }
        foreach (['PICTURE', 'DETAIL_PICTURE'] as $key) {
            if (isset($fields[$key])) {
                $fields[$key] = FileService::prepareFile($fields[$key], '', $own);
            }
        }

        if (isset($fields['DESCRIPTION'])) {
            $given = (string)$fields['DESCRIPTION'];
            $fields['DESCRIPTION'] = ElementService::sanitizeHtml($given);
            $was = \CIBlockSection::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $sectionId], false, ['ID', 'DESCRIPTION'])->Fetch();
            // the edit as given, and what the sanitizer left of it
            ActiveContent::assertNoneAdded((string)($was['DESCRIPTION'] ?? ''), $given, 'description');
            ActiveContent::assertNoneGrown((string)($was['DESCRIPTION'] ?? ''), $fields['DESCRIPTION'], 'description');
        }

        $old = UndoService::snapshotSection($iblockId, $sectionId, $fields);
        // a new code or parent moves the section, and with it its products and subsections
        $moving = UrlMoveService::enabled($options) && UrlMoveService::touches($fields)
            ? UrlMoveService::snapshotSection($iblockId, $sectionId) : null;

        $sec = new CIBlockSection();
        $res = $sec->Update($sectionId, ActorService::stamp($fields), true, true);

        if (!$res) {
            $error = $sec->LAST_ERROR ?: 'Failed to update section.';
            throw new SystemException($error);
        }

        self::clearSectionCache($iblockId);

        $result = [
            'id' => $sectionId,
            'iblock_id' => $iblockId,
            'updated' => true,
            'message' => "Section #{$sectionId} successfully updated.",
        ];
        $moved = ['undo_steps' => [], 'targets' => []];
        if ($moving !== null) {
            $moved = UrlMoveService::follow($moving, UrlMoveService::snapshotSection($iblockId, $sectionId));
            $result['redirects'] = $moved['redirects'];
        }
        if ($old['fields']) {
            $result['undo'] = UndoService::make(
                array_merge($moved['undo_steps'], [['action' => 'update_section', 'params' => [
                    'iblock_id' => $iblockId,
                    'section_id' => $sectionId,
                    'fields' => $old['fields'],
                    'redirect_old_url' => false, // going back never makes redirects of its own
                ]]]),
                array_merge(["section:{$sectionId}"], $moved['targets']),
                $old['partial']
            );
        }

        return $result;
    }

    /**
     * Delete category/section.
     */
    public static function deleteSection(int $iblockId, int $sectionId, bool $deleteElements = false): array
    {
        self::checkModule();

        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }

        IblockService::assertSectionInIblock($iblockId, $sectionId);

        if (!$deleteElements) {
            // Bitrix removes the elements that live only in a deleted section; never do that silently
            $hasElements = CIBlockElement::GetList(
                [],
                ['IBLOCK_ID' => $iblockId, 'SECTION_ID' => $sectionId, 'INCLUDE_SUBSECTIONS' => 'Y'],
                false,
                ['nTopCount' => 1],
                ['ID']
            )->Fetch();
            $hasChildren = CIBlockSection::GetList([], ['IBLOCK_ID' => $iblockId, 'SECTION_ID' => $sectionId], false, ['ID'], ['nTopCount' => 1])->Fetch();
            if ($hasElements || $hasChildren) {
                throw new SystemException(
                    "Section #{$sectionId} is not empty (it has elements or subsections). Move or delete them first, or pass delete_elements=true."
                );
            }
        }

        // Access is the module's list of open infoblocks, checked above for this very section. The
        // assistant acts as a service user without groups, so Bitrix's own group rights would hide
        // every section from it: they are not the boundary here and are not asked again.
        $res = CIBlockSection::Delete($sectionId, false);
        if (!$res) {
            throw new SystemException("Failed to delete section #{$sectionId}.");
        }

        self::clearSectionCache($iblockId);

        return [
            'id' => $sectionId,
            'deleted' => true,
            'message' => "Section #{$sectionId} successfully deleted.",
        ];
    }

    /**
     * Convert flat section array into nested tree hierarchy.
     */
    private static function buildTree(array $elements, int $parentId = 0): array
    {
        $branch = [];
        foreach ($elements as $element) {
            if ($element['parent_id'] === $parentId) {
                $children = self::buildTree($elements, $element['id']);
                if (!empty($children)) {
                    $element['children'] = $children;
                }
                $branch[] = $element;
            }
        }
        return $branch;
    }
}

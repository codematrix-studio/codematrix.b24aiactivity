<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CIBlockElement;

/**
 * Mass switching of element activity (ACTIVE) and sort order (SORT).
 */
class ActivityService
{
    /** Maximum number of elements a single call may touch. */
    public const BULK_LIMIT = 200;

    private const MAX_SORT = 2147483647;

    /**
     * Show or hide elements and/or change their sort index, with a preview mode.
     *
     * @param int[] $elementIds
     * @param string|null $active 'Y', 'N' or null to leave unchanged
     * @param int|null $sort New SORT value or null to leave unchanged
     */
    public static function setElementActive(
        int $iblockId,
        array $elementIds,
        ?string $active,
        ?int $sort,
        bool $dryRun = true
    ): array {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('Module iblock is not installed.');
        }
        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }
        if ($active !== null && $active !== 'Y' && $active !== 'N') {
            throw new SystemException("Parameter 'active' must be 'Y' or 'N'.");
        }
        if ($sort !== null && ($sort < 0 || $sort > self::MAX_SORT)) {
            throw new SystemException("Parameter 'sort' must be between 0 and " . self::MAX_SORT . '.');
        }
        if ($active === null && $sort === null) {
            throw new SystemException("Specify 'active' and/or 'sort' to change.");
        }

        $elementIds = array_values(array_unique(array_filter(array_map('intval', $elementIds), fn($id) => $id > 0)));
        if (!$elementIds) {
            throw new SystemException("Parameter 'element_ids' must contain at least one element ID.");
        }
        if (count($elementIds) > self::BULK_LIMIT) {
            throw new SystemException('Too many elements in one call (max ' . self::BULK_LIMIT . '). Split the list.');
        }

        $res = CIBlockElement::GetList(
            ['ID' => 'ASC'],
            ['IBLOCK_ID' => $iblockId, '=ID' => $elementIds],
            false,
            false,
            ['ID', 'NAME', 'ACTIVE', 'SORT']
        );
        $found = [];
        while ($row = $res->Fetch()) {
            $found[(int)$row['ID']] = $row;
        }

        $notFound = array_values(array_diff($elementIds, array_keys($found)));

        $items = [];
        $unchanged = [];
        foreach ($found as $id => $row) {
            $newActive = $active ?? (string)$row['ACTIVE'];
            $newSort = $sort ?? (int)$row['SORT'];
            if ($newActive === (string)$row['ACTIVE'] && $newSort === (int)$row['SORT']) {
                $unchanged[] = ['id' => $id, 'name' => (string)$row['NAME']];
                continue;
            }
            $items[] = [
                'id' => $id,
                'name' => (string)$row['NAME'],
                'old_active' => (string)$row['ACTIVE'],
                'new_active' => $newActive,
                'old_sort' => (int)$row['SORT'],
                'new_sort' => $newSort,
            ];
        }

        $response = [
            'dry_run' => $dryRun,
            'requested' => count($elementIds),
            'to_change' => count($items),
            'items' => $items,
            'unchanged' => $unchanged,
            'not_found' => $notFound,
        ];

        if ($dryRun) {
            $response['message'] = 'Preview only, nothing was changed. Show the list to the user and call again with dry_run=false to apply.';

            return $response;
        }

        $applied = 0;
        $failed = [];
        $api = new CIBlockElement();
        foreach ($items as $item) {
            $fields = [];
            if ($active !== null) {
                $fields['ACTIVE'] = $item['new_active'];
            }
            if ($sort !== null) {
                $fields['SORT'] = $item['new_sort'];
            }
            if ($api->Update($item['id'], ActorService::stamp($fields))) {
                $applied++;
            } else {
                $failed[] = ['id' => $item['id'], 'name' => $item['name'], 'error' => (string)$api->LAST_ERROR];
            }
        }

        if ($applied > 0) {
            ElementService::clearIblockTaggedCache($iblockId);
        }

        $response['applied'] = $applied;
        $response['failed'] = $failed;
        $response['message'] = "Updated {$applied} of " . count($items) . ' elements.';

        $failedIds = array_column($failed, 'id');
        $groups = [];
        foreach ($items as $item) {
            if (in_array($item['id'], $failedIds, true)) {
                continue;
            }
            $groups[$item['old_active'] . '|' . $item['old_sort']][] = $item;
        }
        $steps = [];
        $targets = [];
        foreach ($groups as $group) {
            $steps[] = ['action' => 'set_element_active', 'params' => [
                'iblock_id' => $iblockId,
                'element_ids' => array_column($group, 'id'),
                'active' => $group[0]['old_active'],
                'sort' => $group[0]['old_sort'],
                'dry_run' => false,
            ]];
            foreach ($group as $item) {
                $targets[] = 'active:' . $item['id'];
            }
        }
        if ($steps) {
            $response['undo'] = UndoService::make($steps, $targets);
        }

        return $response;
    }
}

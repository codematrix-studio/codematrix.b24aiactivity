<?php

namespace Bestrank\BusinessAiHelper\Prompt;

use Bitrix\Crm\Model\Dynamic;
use Bitrix\Bizproc\Workflow\Template\Entity\WorkflowTemplateTable;
use Bitrix\Iblock\IblockTable;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\UI\PageNavigation;
use Bitrix\Main\UI\Filter;
use Bitrix\Main;

class UsesGrid
{
    private ?\CDBResult $gridQuery;
    private $promptId;
    private $modelId;

    public function __construct($promptId, $modelId)
    {
        $this->promptId = $promptId;
        $this->modelId = $modelId;
    }

    public function getGridId(): string
    {
        return 'uses_activity_prompts_grid_id';
    }

    public function getGridFilterId(): string
    {
        return 'uses_activity_prompts';
    }

    public function getTotalRowsCount(): int
    {
        return $this->gridQuery->NavRecordCount;
    }

    public function getPageSizes(): array
    {
        return [
            ['NAME' => "5", 'VALUE' => '5'],
            ['NAME' => '10', 'VALUE' => '10'],
            ['NAME' => '20', 'VALUE' => '20'],
            ['NAME' => '50', 'VALUE' => '50'],
            ['NAME' => '100', 'VALUE' => '100'],
        ];
    }

    public function getNavObject(): PageNavigation
    {
        if (is_null($this->navObject)) {
            $gridOptions = $this->getGridOptions();
            $navParams = $gridOptions->GetNavParams();
            $this->navObject = new PageNavigation("page-" . $this->getGridId());

            $this->navObject
                ->allowAllRecords(false)
                ->setPageSize($navParams['nPageSize'])
                ->initFromUri();
        }

        return $this->navObject;
    }

    public function getGridOptions(): Main\Grid\Options
    {
        if (is_null($this->gridOptions)) {
            $this->gridOptions = new Main\Grid\Options($this->getGridId());
        }
        return $this->gridOptions;
    }

    public function getGridParams(): array
    {
        return [
            "GRID_ID" => $this->getGridId(),
            "COLUMNS" => $this->getGridColumns(),
            'SHOW_ROW_CHECKBOXES' => false,
            "NAV_OBJECT" => $this->getNavObject(),
            'AJAX_MODE' => 'Y',
            'AJAX_ID' => \CAjax::getComponentID('bitrix:main.ui.grid', '.default', ''),
            'PAGE_SIZES' => $this->getPageSizes(),
            'AJAX_OPTION_JUMP' => 'N',
            'SHOW_ROW_ACTIONS_MENU' => false,
            'SHOW_GRID_SETTINGS_MENU' => false,
            'SHOW_NAVIGATION_PANEL' => true,
            'SHOW_PAGINATION' => true,
            'SHOW_SELECTED_COUNTER' => false,
            'SHOW_TOTAL_COUNTER' => true,
            'SHOW_PAGESIZE' => true,
            'SHOW_ACTION_PANEL' => false,
            'ALLOW_COLUMNS_SORT' => true,
            'ALLOW_COLUMNS_RESIZE' => false,
            'ALLOW_HORIZONTAL_SCROLL' => true,
            'ALLOW_SORT' => true,
            'ALLOW_PIN_HEADER' => true,
            'AJAX_OPTION_HISTORY' => 'N'
        ];
    }

    public function getGridColumns(): array
    {
        $result[] = [
            "id" => 'BP_LINK',
            "name" => Loc::GetMessage('BR_BAH_COLUMN_TITLE_LINK'),
            "default" => true,
        ];
        $result[] = [
            "id" => 'ENTITY',
            "name" => Loc::GetMessage('BR_BAH_COLUMN_TITLE_ENTITY'),
            "default" => true,
        ];
        $result[] = [
            "id" => 'ACTIVITY_LINKS',
            "name" => Loc::GetMessage('BR_BAH_COLUMN_TITLE_ACTIVITY_NAME'),
            "default" => true,
        ];
        $result[] = [
            "id" => 'ACTIVITY_COUNT',
            "name" => Loc::GetMessage('BR_BAH_COLUMN_TITLE_ACTIVITY_COUNT'),
            "default" => true,
        ];

        return $result;
    }


    public function initFilterToolbar(): void
    {
        \Bitrix\UI\Toolbar\Facade\Toolbar::addFilter([
            'GRID_ID' => $this->getGridId(),
            'FILTER_ID' => $this->getGridFilterId(),
            'FILTER' => $this->getFilterFields(),
            'FILTER_PRESETS' => [],
            'ENABLE_LABEL' => true,
        ]);
    }


    public function getQuery()//: \Bitrix\Main\ORM\Query\Result
    {
        $labelRows = $this->getActivitiesInTemplates();

        $this->gridQuery = new \CDBResult;
        $this->gridQuery->InitFromArray($labelRows);
        return $this->gridQuery;
    }

    /**
     * Create an HTML link with optional styling based on activated status
     *
     * @param array $activity The activity data
     * @param string $href The href attribute value
     * @param string $namePrefix The prefix to add before the activity name
     * @return string The HTML link
     */
    private function createActivityLink(array $activity, string $href, string $namePrefix = ''): string
    {
        $style = ($activity['ACTIVATED'] == 'N') ? ' style="color:grey"' : '';
        $titleAttr = isset($activity['COMMENT'])
            ? ' title="' . htmlspecialcharsbx((string)$activity['COMMENT']) . '"'
            : '';
        $linkHref = htmlspecialcharsbx((string)$href . rawurlencode((string)$namePrefix . (string)$activity['NAME']));
        $linkText = htmlspecialcharsbx((string)$activity['TITLE']);

        return '<a target="_blank"' . $style . $titleAttr . ' href="' . $linkHref . '">' . $linkText . '</a>';
    }

    private function createGridLink(string $href, string $text): string
    {
        return '<a target="_blank" href="' . htmlspecialcharsbx($href) . '">' . htmlspecialcharsbx($text) . '</a>';
    }

    /**
     * Create activity links for a row
     *
     * @param array $activities The activities array
     * @param string $hrefPrefix The prefix for the href attribute
     * @return array Array of activity links
     */
    private function createActivityLinks(array $activities, string $hrefPrefix): array
    {
        $links = [];
        foreach ($activities as $activity) {
            $links[] = $this->createActivityLink($activity, $hrefPrefix);
        }
        return $links;
    }

    protected function prepeareLinksToActivity($rows, $iblockIds)
    {
        $result = [];

        $iblocksData = self::getIblocksInfoByIds($iblockIds);
        $crmAllEntityNames = self::getAllEntityTypes(true);
        foreach ($rows as $row) {
            $links = [];
            $templeteLink = '';
            $entityLink = '';

            switch ($row['MODULE_ID']):
                case 'iblock':
                    $iblockId = (int)str_replace('iblock_', '', (string)$row['DOCUMENT_TYPE']);
                    $templeteLink = $this->createGridLink(
                        '/bitrix/admin/iblock_bizproc_workflow_edit.php?document_type=' . rawurlencode((string)$row['DOCUMENT_TYPE'])
                        . '&ID=' . (int)$row['ID'],
                        (string)$row['NAME'],
                    );
                    $entityLink = $this->createGridLink(
                        '/bitrix/admin/iblock_list_admin.php?IBLOCK_ID=' . $iblockId
                        . '&type=' . rawurlencode((string)$iblocksData[$iblockId]['IBLOCK_TYPE_ID']),
                        (string)$iblocksData[$iblockId]['NAME'],
                    );

                    $hrefPrefix = '/bitrix/admin/iblock_bizproc_workflow_edit.php?document_type=' . $row['DOCUMENT_TYPE'] . '&ID=' . $row['ID'] . '/#';
                    $links = $this->createActivityLinks($row['FIND_ACTIVITY'], $hrefPrefix);
                    break;

                case 'lists':
                    $iblockId = (int)str_replace('iblock_', '', (string)$row['DOCUMENT_TYPE']);

                    switch ($iblocksData[$iblockId]['IBLOCK_TYPE_ID']):
                        case 'lists':
                            $templeteLink = $this->createGridLink(
                                '/services/lists/' . $iblockId . '/bp_edit/' . (int)$row['ID'] . '/',
                                (string)$row['NAME'],
                            );
                            $entityLink = $this->createGridLink(
                                '/services/lists/' . $iblockId . '/view/0/',
                                (string)$iblocksData[$iblockId]['NAME'],
                            );

                            $hrefPrefix = '/services/lists/' . $iblockId . '/bp_edit/' . $row['ID'] . '/#';
                            $links = $this->createActivityLinks($row['FIND_ACTIVITY'], $hrefPrefix);
                            break;

                        case 'bitrix_processes':
                            $templeteLink = $this->createGridLink(
                                '/bizproc/processes/' . $iblockId . '/bp_edit/' . (int)$row['ID'] . '/',
                                (string)$row['NAME'],
                            );
                            $entityLink = $this->createGridLink(
                                '/bizproc/processes/' . $iblockId . '/view/0/',
                                (string)$iblocksData[$iblockId]['NAME'],
                            );

                            $hrefPrefix = '/bizproc/processes/' . $iblockId . '/bp_edit/' . $row['ID'] . '/#';
                            $links = $this->createActivityLinks($row['FIND_ACTIVITY'], $hrefPrefix);
                            break;

                        case 'lists_socnet':
                            $groupId = (int)$iblocksData[$iblockId]['SOCNET_GROUP_ID'];
                            $templeteLink = $this->createGridLink(
                                '/workgroups/group/' . $groupId . '/lists/' . $iblockId . '/bp_edit/' . (int)$row['ID'] . '/',
                                (string)$row['NAME'],
                            );
                            $entityLink = $this->createGridLink(
                                '/workgroups/group/' . $groupId . '/lists/' . $iblockId . '/view/0/',
                                (string)$iblocksData[$iblockId]['NAME'],
                            );

                            $hrefPrefix = '/workgroups/group/' . $iblocksData[$iblockId]['SOCNET_GROUP_ID'] . '/lists/' . $iblockId . '/bp_edit/' . $row['ID'] . '/#';
                            $links = $this->createActivityLinks($row['FIND_ACTIVITY'], $hrefPrefix);
                            break;
                    endswitch;
                    break;

                case 'crm':
                    $templeteLink = $this->createGridLink(
                        '/crm/configs/bp/CRM_' . rawurlencode((string)$row['DOCUMENT_TYPE']) . '/edit/' . (int)$row['ID'] . '/',
                        (string)$row['NAME'],
                    );

                    $hrefPrefix = '/crm/configs/bp/CRM_' . $row['DOCUMENT_TYPE'] . '/edit/' . $row['ID'] . '/#';
                    $links = $this->createActivityLinks($row['FIND_ACTIVITY'], $hrefPrefix);

                    if (strpos((string)$row['DOCUMENT_TYPE'], 'DYNAMIC') === 0) {
                        $entityId = (int)str_replace('DYNAMIC_', '', (string)$row['DOCUMENT_TYPE']);
                        $entityLink = $this->createGridLink(
                            '/crm/type/' . $entityId . '/kanban/category/0/',
                            (string)$crmAllEntityNames[$row['DOCUMENT_TYPE']],
                        );
                    } else {
                        $entityLink = $this->createGridLink(
                            '/crm/' . strtolower((string)$row['DOCUMENT_TYPE']) . '/list/',
                            (string)$crmAllEntityNames[$row['DOCUMENT_TYPE']],
                        );
                    }
                    break;

                case 'disk':
                    $templeteLink = $this->createGridLink(
                        '/docs/shared/bp_edit/' . (int)$row['ID'] . '/',
                        (string)$row['NAME'],
                    );
                    $entityLink = $this->createGridLink(
                        '/docs/shared/bp_edit/',
                        (string)GetMessage('BR_BAH_ENTITY_DISK_TITLE'),
                    );

                    $hrefPrefix = '/docs/shared/bp_edit/' . $row['ID'] . '/#';
                    $links = $this->createActivityLinks($row['FIND_ACTIVITY'], $hrefPrefix);
                    break;
            endswitch;

            if (!empty($links)) {
                $result[] = [
                    'BP_LINK' => $templeteLink,
                    'ACTIVITY_LINKS' => implode('<br>', $links),
                    'ENTITY' => $entityLink,
                    'COUNT' => count($links)
                ];
            }
        }
        return $result;
    }

    public static function getIblocksInfoByIds($iblockIds)
    {
        if (!Loader::includeModule('iblock'))
            return [];

        $result = [];
        $iblockRows = IblockTable::getList(array('select' => ['ID', 'IBLOCK_TYPE_ID', 'NAME', 'SOCNET_GROUP_ID'], 'filter' => array('ID' => $iblockIds)));
        while ($row = $iblockRows->fetch()) {
            $result[$row['ID']] = $row;
        }
        return $result;

    }

    public static function getAllEntityTypes()
    {
        if (!Loader::includeModule('crm'))
            return [];

        $entityTypeList = [
            \CCrmOwnerType::LeadName => Loc::getMessage("BR_BAH_ENTITY_TYPE_LEAD"),
            \CCrmOwnerType::DealName => Loc::getMessage("BR_BAH_ENTITY_TYPE_DEAL"),
            \CCrmOwnerType::ContactName => Loc::getMessage("BR_BAH_ENTITY_TYPE_CONTACT"),
            \CCrmOwnerType::CompanyName => Loc::getMessage("BR_BAH_ENTITY_TYPE_COMPANY"),
        ];


        if (class_exists('\Bitrix\Crm\Model\Dynamic\TypeTable')) {
            $rows = Dynamic\TypeTable::getList();
            while ($row = $rows->fetch()) {
                $entityKey = 'DYNAMIC_' . $row['ENTITY_TYPE_ID'];
                $entityTypeList[$entityKey] = $row['TITLE'];
            }
        }

        return $entityTypeList;
    }

    protected function getActivitiesInTemplates(): array
    {
        if (!Loader::includeModule('bizproc'))
            return [];
        $filter = $this->getDataFilter();
        $filterKey = md5(serialize($filter));

        $result = [];
        $iBlockIds = [];
        $tempalates = [];

        if ($filter) {
            // Use a more efficient query with select to only fetch the needed fields
            $rows = WorkflowTemplateTable::getList([
                'select' => ['ID', 'NAME', 'TEMPLATE', 'DOCUMENT_TYPE', 'MODULE_ID']
            ]);

            while ($row = $rows->fetch()) {
                if (!is_array($row['TEMPLATE']) || empty($row['TEMPLATE'])) {
                    continue;
                }

                foreach ($row['TEMPLATE'] as $template) {
                    if (!isset($template['Children']) || !is_array($template['Children'])) {
                        continue;
                    }

                    $row['FIND_ACTIVITY'] = self::searchActivityInChildren($template['Children'], $filter, $row);
                    if ($row['FIND_ACTIVITY']) {
                        $tempalates[$row['ID']]['ID'] = $row['ID'];
                        $tempalates[$row['ID']]['NAME'] = $row['NAME'];
                        $tempalates[$row['ID']]['ENTITY'] = $row['DOCUMENT_TYPE'];
                        $tempalates[$row['ID']]['FIND_ACTIVITY'] = $row['FIND_ACTIVITY'];
                        $tempalates[$row['ID']]['MODULE_ID'] = $row['MODULE_ID'];
                        $tempalates[$row['ID']]['DOCUMENT_TYPE'] = $row['DOCUMENT_TYPE'];

                        if ($row['MODULE_ID'] == 'lists' || $row['MODULE_ID'] == 'iblock') {
                            $iblockId = str_replace('iblock_', '', $row['DOCUMENT_TYPE']);
                            $iBlockIds[] = $iblockId;
                        }
                        continue 2;
                    }
                }
            }

            if ($tempalates) {
                $result = self::prepeareLinksToActivity($tempalates, $iBlockIds);
            }
        }

        $this->cacheActivitiesInTemplates[$filterKey] = $result;
        return $result;
    }


    protected function getGridOrder(): array
    {
        $defaultSort = ['ID' => 'DESC'];
        $gridOptions = $this->getGridOptions();
        $sorting = $gridOptions->getSorting(['sort' => $defaultSort]);

        $by = key($sorting['sort']);
        $order = mb_strtoupper(current($sorting['sort'])) === 'ASC' ? 'ASC' : 'DESC';

        $list = [];
        foreach ($this->getGridColumns() as $column) {
            if (!isset($column['sort']) || !$column['sort']) {
                continue;
            }

            $list[] = $column['sort'];
        }

        if (!in_array($by, $list)) {
            return $defaultSort;
        }

        return [$by => $order];
    }


    protected function getAllActivities(): array
    {
        return [
            [
                'id' => 'BrBusinessAiHelperSend',
                'entityId' => 'activity',
                'title' => Loc::GetMessage('BR_BAH_ACTIVITY_SEND_TITLE'),
                'tabs' => 'activity_tab'
            ],
            [
                'id' => 'BrBusinessAiHelperOCR',
                'entityId' => 'activity',
                'title' => Loc::GetMessage('BR_BAH_ACTIVITY_OCR_TITLE'),
                'tabs' => 'activity_tab'
            ]
        ];
    }


    protected function checkFilter(array $children, array $filter, array $parentTemplate, string $parentActive = 'Y'): bool
    {
        if (isset($filter['ACTIVITY'])) {
            if (!in_array($children['Type'], $filter['ACTIVITY'])) {
                return false;
            }
        }
        if (isset($filter['PROMPT_ID'])) {
            if ($children['Properties']['PromptId'] != $filter['PROMPT_ID']) {
                return false;
            }
        }
        if (isset($filter['MODEL_ID'])) {
            if ($children['Properties']['ModelId'] != $filter['MODEL_ID']) {
                return false;
            }
        }
        if (isset($filter['ACTIVITY_ID'])) {
            if ($children['Name'] !== $filter['ACTIVITY_ID']) {
                return false;
            }
        }

        if (isset($filter['ACTIVATED'])) {
            if (!$children['Activated']) $children['Activated'] = 'Y';
            if ($children['Activated'] !== $filter['ACTIVATED'])
                return false;
        }

        return true;
    }


    /**
     * Search for activities in children recursively
     *
     * @param array $childrenList List of children to search in
     * @param array $filter Filter to apply
     * @param array $parentTemplate Parent template data
     * @param string $parentActive Parent activity status
     * @return array Found activities
     */
    protected function searchActivityInChildren(array $childrenList, array $filter, array $parentTemplate, string $parentActive = 'Y')
    {

        $Elements = [];

        foreach ($childrenList as $children) {
            // Skip invalid children
            if (!is_array($children) || empty($children)) {
                continue;
            }

            // Process children recursively if they exist
            if (!empty($children['Children']) && is_array($children['Children'])) {
                $newParentActive = ($children['Activated'] == 'N') ? $children['Activated'] : $parentActive;

                $childElements = self::searchActivityInChildren($children['Children'], $filter, $parentTemplate, $newParentActive);

                if (!empty($childElements)) {
                    $Elements = array_merge($Elements, $childElements);
                }
            }

            // Set activated status
            $children['Activated'] = ($parentActive != 'N') ? $children['Activated'] : 'N' ?? 'Y';

            // Check if this child matches the filter
            if (self::checkFilter($children, $filter, $parentTemplate)) {

                $Elements[] = [
                    'NAME' => $children['Name'],
                    'TITLE' => $children['Properties']['Title'],
                    'COMMENT' => $children['Properties']['EditorComment'] ?? '',
                    'ACTIVATED' => $children['Activated']
                ];
            }


        }

        return $Elements;
    }

//region Фильтр

    /**
     * Create a filter field for entity selector
     *
     * @param string $id The filter field ID
     * @param string $name The filter field name
     * @param array $items The items for the entity selector
     * @param string $tabId The tab ID
     * @param string $tabTitle The tab title
     * @return array The filter field
     */
    protected function createEntitySelectorFilterField(string $id, string $name, array $items, string $tabId, string $tabTitle, string $typeFilter = 'entity_selector'): array
    {
        return [
            "id" => $id,
            "name" => $name,
            "default" => true,
            "type" => $typeFilter,
            'params' => [
                'multiple' => true,
                'addEntityIdToResult' => false,
                'dialogOptions' => [
                    'items' => $items,
                    'preselectedItems' => $items,
                    'tabs' => [
                        ['id' => $tabId, 'title' => $tabTitle]
                    ],
                    'recentTabOptions' => [
                        'visible' => false
                    ],
                    'showAvatars' => false,
                ]
            ],
        ];
    }

    public function getFilterFields(): array
    {
        $activityItems = self::getAllActivities();
        $fields = [
            [
                "id" => 'ACTIVITY_ID',
                "name" => Loc::getMessage('BR_BAH_FILTER_ACTIVITY_ID_TITLE'),
                "default" => true,
                "type" => 'string',
            ],
            $this->createEntitySelectorFilterField(
                'ACTIVITY',
                Loc::getMessage('BR_BAH_FILTER_ACTIVITY_TITLE'),
                $activityItems,
                'activity_tab',
                Loc::getMessage('BR_BAH_UI_ACTIVITY_TAB')
            ),
            [
                "id" => 'ACTIVATED',
                "name" => GetMessage('BR_BAH_FILTER_ACTIVETED_TITLE'),
                "default" => true,
                "type" => Filter\FieldAdapter::LIST,
                'items' => ['Y' => Loc::getMessage('BR_BAH_BOOL_VALUE_Y'), 'N' => Loc::getMessage('BR_BAH_BOOL_VALUE_N')]
            ],
        ];

        return $fields;
    }

    /**
     * Add a filter condition if it's set in the request filter
     *
     * @param array $filter The filter array
     * @param array $requestFilter The request filter array
     * @param string $key The filter key
     * @return array The updated filter array
     */
    protected function addFilterCondition(array $filter, array $requestFilter, string $key): array
    {
        if (isset($requestFilter[$key]) && $requestFilter[$key]) {
            $filter[$key] = $requestFilter[$key];
        }
        return $filter;
    }

    protected function getDataFilter(): array
    {
        $filterOptions = new Filter\Options($this->getGridFilterId());
        $requestFilter = $filterOptions->getFilter($this->getFilterFields());

        $filter = [];

        $filterKeys = [
            'ACTIVITY_ID',
            'ACTIVATED',
            'ACTIVITY',
        ];

        foreach ($filterKeys as $key) {
            $filter = $this->addFilterCondition($filter, $requestFilter, $key);
        }
        if ($this->promptId) {
            $filter['PROMPT_ID'] = $this->promptId;
        } else {
            $filter['MODEL_ID'] = $this->modelId;
        }

        return $filter;
    }

}
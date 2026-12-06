<?php

namespace Bestrank\BusinessAiHelper\Helpers;

use Bitrix\Mail\MailMessageTable;
use Bitrix\Main;
use Bitrix\Main\UI\PageNavigation;

abstract class Grid
{
    public ?PageNavigation $navObject = null;
    public ?Main\Grid\Options $gridOptions = null;
    public Main\Filter\Filter $gridFilter;
    public ?\Bitrix\Main\ORM\Query\Result $gridQuery = null;

    protected array $fieldMap = [];

    abstract public function getTableClass(): string;

    abstract public function getGridColumns(): array;

    abstract public function getDataProvider(): \Bitrix\Main\Filter\EntityDataProvider;

    protected function getTableFields(): array
    {
        if (empty($this->fieldMap)) {
            $this->fieldMap = $this->getTableClass()::getMap();
        }
        return $this->fieldMap;
    }

    //region Filter
    public function getGridId(): string
    {
        return $this->getTableClass()::getTableName() . '_grid';
    }

    public function initFilter(): void
    {
        $this->gridFilter = new Main\Filter\Filter(
            $this->getGridFilterId(),
            $this->getDataProvider(),
        );
    }

    public function getListFilter(): array
    {
        $filterOptions = new Main\UI\Filter\Options($this->gridFilter->getID());
        $filterFields = $this->gridFilter->getFieldArrays();
        $filter = $filterOptions->getFilterLogic($filterFields);
        return $this->prepareListFilter($filter);
    }

    public function prepareListFilter($filter)
    {
        $preparedFilter = $filter;
        $filterOptions = new Main\UI\Filter\Options($this->gridFilter->getID());
        $searchString = $filterOptions->getSearchString();

        foreach ($this->getStingFields() as $key) {
            if (isset($preparedFilter[$key])) {
                $preparedFilter[$key] = '%' . $preparedFilter[$key] . '%';
            }
        }

        if ($searchString) {
            $preparedFilter['TITLE'] = '%' . $searchString . '%';
        }
        return $preparedFilter;
    }

    public function initFilterToolbar(): void
    {
        \Bitrix\UI\Toolbar\Facade\Toolbar::addFilter([
            'GRID_ID' => $this->getGridId(),
            'FILTER_ID' => $this->gridFilter->getID(),
            'FILTER' => $this->gridFilter->getFieldArrays(),
            'FILTER_PRESETS' => [],
            'ENABLE_LABEL' => true,
            'THEME' => Main\UI\Filter\Theme::LIGHT,
        ]);
    }

    public function getStingFields(): array
    {
        return ['TITLE'];
    }
    //endregion Filter


    //region Grid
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
//            'SHOW_CHECK_ALL_CHECKBOXES' => true,
            'SHOW_ROW_ACTIONS_MENU' => true,
            'SHOW_GRID_SETTINGS_MENU' => true,
            'SHOW_NAVIGATION_PANEL' => true,
            'SHOW_PAGINATION' => true,
            'SHOW_SELECTED_COUNTER' => true,
            'SHOW_TOTAL_COUNTER' => true,
            'SHOW_PAGESIZE' => true,
            'SHOW_ACTION_PANEL' => true,
//            'ACTION_PANEL' => $this->getGroupActionPanel(),
            'ALLOW_COLUMNS_SORT' => true,
            'ALLOW_COLUMNS_RESIZE' => true,
            'ALLOW_HORIZONTAL_SCROLL' => true,
            'ALLOW_SORT' => true,
            'ALLOW_PIN_HEADER' => true,
            'AJAX_OPTION_HISTORY' => 'N',
            'TOTAL_ROWS_COUNT' => $this->getTotalRowsCount(),
        ];
    }

    public function getGridFilterId(): string
    {
        return $this->getTableClass()::getTableName() . '_grid_filter';
    }

    public function getNavObject(): PageNavigation
    {
        if (is_null($this->navObject)) {
            $gridOptions = $this->getGridOptions();
            $navParams = $gridOptions->GetNavParams();
            $this->navObject = new PageNavigation("page-" . $this->getGridId());

            $this->navObject
                ->allowAllRecords(true)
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

    public function getTotalRowsCount(): int
    {
        return $this->getTableClass()::getCount($this->getListFilter());
    }

    public function getQuery(): \Bitrix\Main\ORM\Query\Result
    {
        if (is_null($this->gridQuery)) {
            $filter = $this->getListFilter();
            $nav = $this->getNavObject();
            $runtimeFields = $this->getRuntimeFields();

            $parameters = [
                'select' => $this->getSelect(),
                'filter' => $filter,
                'offset' => $nav->getOffset(),
                'limit' => $nav->getLimit(),
                'count_total' => true,
                'order' => $this->getGridOrder(),
            ];
            if (!empty($runtimeFields)) {
                $parameters['runtime'] = $runtimeFields;
            }
            $this->gridQuery = $this->getTableClass()::getList($parameters);
        }
        return $this->gridQuery;
    }

    public function getSelect(): array
    {
        return ['*'];
    }

    public function getRuntimeFields(): array
    {
        return [];
    }

    private function getGridOrder(): array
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
    //endregion Grid
}
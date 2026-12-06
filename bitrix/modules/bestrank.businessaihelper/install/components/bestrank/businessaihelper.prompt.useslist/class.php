<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main,
    Bitrix\Main\SystemException;
use Bitrix\UI;
use Bestrank\BusinessAiHelper\Prompt;
use Bitrix\Main\Localization\Loc;

class BusinessAiHelperPromptUsesList extends CBitrixComponent
{
    private Prompt\UsesGrid $gridHelper;

    private function loadModules(): void
    {
        if (!Main\Loader::includeModule('bestrank.businessaihelper')) {
            throw new SystemException(Loc::getMessage('MODULE_LOAD_ERROR'));
        }
    }
    private function initGridHelper(): void
    {
        $this->gridHelper = new Prompt\UsesGrid($this->arParams["PROMPT_ID"], $this->arParams["MODEL_ID"]);
    }


    private function initResult(): void
    {
        $this->arResult = [
            'GRID_PARAMS' => $this->getGridParams(),
        ];
    }

    //region Grid
    private function getGridParams(): array
    {
        return array_merge($this->gridHelper->getGridParams(), [
            "ROWS" => $this->getRows(),
            'TOTAL_ROWS_COUNT' => $this->gridHelper->getTotalRowsCount()
        ]);
    }

    private function getRows(): array
    {
        $query = $this->gridHelper->getQuery();
        $nav = $this->gridHelper->getNavObject();

        $rows = [];
        if (!$nav->allRecordsShown())
            $query->NavStart($nav->getPageSize(), false,$nav->getCurrentPage());

        while ($row = $query->fetch()) {
            $rows[] = [
                'data' => [
                    'BP_LINK' => $row['BP_LINK'],
                    'ACTIVITY_LINKS' => $row['ACTIVITY_LINKS'],
                    'ENTITY' => $row['ENTITY'],
                    'ACTIVITY_COUNT' => $row['COUNT'],
                ],
                'columns' => $row
            ];
        }

        $nav->setRecordCount($query->NavRecordCount);
        return $rows;
    }

    //endregion Grid

    private function prepareToolbar(): void
    {
        $this->gridHelper->initFilterToolbar();
    }

    public function executeComponent(): void
    {
        try {
            $this->loadModules();
            $this->initGridHelper();
            $this->initResult();
            $this->prepareToolbar();
            $this->includeComponentTemplate();
        } catch (SystemException $exception) {
            ShowError($exception->getMessage());
        }
    }

}
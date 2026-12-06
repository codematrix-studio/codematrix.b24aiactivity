<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main,
    Bitrix\Main\SystemException;
use Bitrix\UI;
use Bitrix\Main\Localization\Loc;
use Bestrank\BusinessAiHelper\ModelProfile;

class BusinessAiHelperModelProfileList extends CBitrixComponent implements Main\Engine\Contract\Controllerable
{
    private array $modelList = [];
    private ModelProfile\Grid $gridHelper;

    private function loadModules(): void
    {
        if (!Main\Loader::includeModule('bestrank.businessaihelper')) {
            throw new SystemException(Loc::getMessage('MODULE_LOAD_ERROR'));
        }
    }

    public function configureActions()
    {
    }

    private function initGridHelper(): void
    {
        $this->gridHelper = new ModelProfile\Grid();
    }

    private function initFilter(): void
    {
        $this->gridHelper->initFilter();
    }

    private function initResult(): void
    {
        \Bestrank\BusinessAiHelper\ModelProfile\UiForm::bindAnchors();
        $this->arResult = [
            'GRID_PARAMS' => $this->getGridParams(),
            'LIST_URL' => $this->arParams['PATH_TO']['LIST'],
            'DETAIL_URL' => $this->getDetailComponentPath(),
            'SLIDER_OPTIONS' => \Bestrank\BusinessAiHelper\ModelProfile\UiForm::getSidePanelOptions(),
            'USER_DATA' =>$this->getUsersData()
        ];
    }
    private function getUsersData(): array
    {
        global $USER;
        $rsUser = $USER->GetByID($USER->GetID());
        $arUser = $rsUser->Fetch();

        return [
            'ID' => $arUser['ID'],
            'NAME' => $arUser['NAME'],
            'LAST_NAME' => $arUser['LAST_NAME'],
            'EMAIL' => $arUser['EMAIL'],
            'WORK_PHONE' => $arUser['WORK_PHONE'],
            'PERSONAL_MOBILE'=> $arUser['PERSONAL_PHONE'],
        ];

    }
    private function loadModelList(): void
    {
        $this->modelList = \Bestrank\BusinessAiHelper\Connector\Connector::getAvailableProviders();
    }

    //region Grid
    private function getGridParams(): array
    {
        return array_merge($this->gridHelper->getGridParams(), [
            "ROWS" => $this->getRows(),
//            'ACTION_PANEL' => $this->getGroupActionPanel(),
        ]);
    }

    private function getRows(): array
    {
        $query = $this->gridHelper->getQuery();
        $nav = $this->gridHelper->getNavObject();

        $rows = [];
        while ($row = $query->fetch()) {
            if ($row['PROVIDER'] && $row['MODEL']) {
                $row['MODEL'] = \Bestrank\BusinessAiHelper\Connector\Connector::getModelName(
                    $row['PROVIDER'],
                    $row['MODEL']
                );
            }

            $rows[] = [
                'id' => $row['ID'],
                'data' => [
                    'ID' => $row['ID'],
                    'ACTIVE' => $row['ACTIVE'],
                    'TITLE' => $row['TITLE'],
                    'MODEL' => $row['MODEL'],
                ],
                'actions' => $this->getItemActions($row),
                'columns' => $this->getItemColumn($row),
            ];
        }

        $nav->setRecordCount($query->getCount());
        return $rows;
    }

    private function getItemActions(array $item): array
    {
        $urlToDetail = $this->getDetailComponentPath($item['ID']);

        $actions[] = [
            'TITLE' => Loc::getMessage('BR_BUH_ITEM_ACTIONS_OPEN'),
            'TEXT' => Loc::getMessage('BR_BUH_ITEM_ACTIONS_OPEN'),
            'ONCLICK' => "BX.BusinessAiHelper.Component.ModelProfileList.Instance.open('$urlToDetail')",
            'DEFAULT' => true,
        ];

        $actions[] = [
            'TITLE' => Loc::getMessage('BR_BUH_ITEM_ACTIONS_DELETE'),
            'TEXT' => Loc::getMessage('BR_BUH_ITEM_ACTIONS_DELETE'),
            'ONCLICK' => "BX.BusinessAiHelper.Component.ModelProfileList.Instance.delete({$item['ID']})",
        ];

        return $actions;
    }

    private function getItemColumn(array $item): array
    {
        $column = $item;

        $urlToDetail = $this->getDetailComponentPath($item['ID']);
        $column['TITLE'] = '<a target="_top" href="' . $urlToDetail . '">' . htmlspecialcharsbx($column['TITLE']) . '</a>';
        $column['MODEL'] = $this->modelList[$column['MODEL']] ?? $column['MODEL'];

        return $column;
    }

    private function getDetailComponentPath(int $id = 0): string
    {
        $pathToPaymentDetailTemplate = $this->arParams['PATH_TO']['DETAIL'] ?? '';
        if ($pathToPaymentDetailTemplate === '')
        {
            return $pathToPaymentDetailTemplate;
        }

        return str_replace('#MODEL_PROFILE_ID#', $id, $pathToPaymentDetailTemplate);
    }

    private function getGroupActionPanel(): ?array
    {
        $resultItems = [];

        $snippet = new Main\Grid\Panel\Snippet();

        $removeButton = $snippet->getRemoveButton();
        $snippet->setButtonActions($removeButton, [
            [
                'ACTION' => Main\Grid\Panel\Actions::CALLBACK,
                'CONFIRM' => true,
                'DATA' => [
                    [
                        'JS' => 'BX.BusinessAiHelper.Component.AdminGrid.Instance.deleteList()'
                    ],
                ],
            ]
        ]);

        $resultItems[] = $removeButton;

        return [
            'GROUPS' => [
                [
                    'ITEMS' => $resultItems,
                ],
            ]
        ];
    }
    //endregion Grid

    private function prepareToolbar(): void
    {
        $this->gridHelper->initFilterToolbar();

        $addContractorButton = UI\Buttons\CreateButton::create([
            'click' => new UI\Buttons\JsHandler(
                'BX.BusinessAiHelper.Component.ModelProfileList.Instance.create',
                'BX.BusinessAiHelper.Component.ModelProfileList.Instance',
            ),
        ]);
        UI\Toolbar\Facade\Toolbar::addButton($addContractorButton, UI\Toolbar\ButtonLocation::AFTER_TITLE);
    }

    public function executeComponent(): void
    {
        try {
            $this->loadModules();
            $this->loadModelList();
            $this->initGridHelper();
            $this->initFilter();
            $this->initResult();
            $this->prepareToolbar();
            $this->includeComponentTemplate();
        } catch (SystemException $exception) {
            ShowError($exception->getMessage());
        }
    }

    public function getFieldsAction()
    {
        return \Bitrix\Main\Web\Json::decode(file_get_contents('https://businessaihelper.bestrank.ru/fields.conf')) ?? '';
    }

}
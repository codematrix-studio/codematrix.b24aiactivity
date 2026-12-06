<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main,
    Bitrix\Main\SystemException;
use Bitrix\UI;
use Bestrank\BusinessAiHelper\Prompt;
use Bestrank\BusinessAiHelper\ModelProfile;
use Bitrix\Main\Localization\Loc;

class BusinessAiHelperPromptList extends CBitrixComponent
{
    private Prompt\Grid $gridHelper;
    private array $modelProfiles = [];

    private function loadModules(): void
    {
        if (!Main\Loader::includeModule('bestrank.businessaihelper')) {
            throw new SystemException(Loc::getMessage('MODULE_LOAD_ERROR'));
        }
    }

    private function loadModelProfiles(): void
    {
        $this->modelProfiles = [];
        $query = \Bestrank\BusinessAiHelper\Model\ModelProfileTable::query()
            ->setSelect(['ID', 'TITLE'])
            ->exec();

        while ($row = $query->fetch()) {
            $this->modelProfiles[$row['ID']] = $row['TITLE'];
        }

        ModelProfile\UiForm::bindAnchors();
    }

    private function initGridHelper(): void
    {
        $this->gridHelper = new Prompt\Grid();
    }

    private function initFilter(): void
    {
        $this->gridHelper->initFilter();
    }

    private function initResult(): void
    {
        \Bestrank\BusinessAiHelper\Prompt\UiForm::bindAnchors();
        $this->arResult = [
            'GRID_PARAMS' => $this->getGridParams(),
            'LIST_URL' => $this->arParams['PATH_TO']['LIST'],
            'DETAIL_URL' => $this->getDetailComponentPath(),
            'SLIDER_OPTIONS' => \Bestrank\BusinessAiHelper\Prompt\UiForm::getSidePanelOptions()
        ];
    }

    //region Grid
    private function getGridParams(): array
    {
        return array_merge($this->gridHelper->getGridParams(), [
            "ROWS" => $this->getRows(),
            'ACTION_PANEL' => $this->getGroupActionPanel(),
        ]);
    }

    private function getRows(): array
    {
        $query = $this->gridHelper->getQuery();
        $nav = $this->gridHelper->getNavObject();

        $rows = [];
        while ($row = $query->fetch()) {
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

        $rows = $this->fillRowsModelProfile($rows);

        $nav->setRecordCount($query->getCount());
        return $rows;
    }

    private function getItemActions(array $item): array
    {
        $urlToDetail = $this->getDetailComponentPath($item['ID']);

        $actions[] = [
            'TITLE' => Loc::getMessage('BR_BUH_ITEM_ACTIONS_OPEN'),
            'TEXT' => Loc::getMessage('BR_BUH_ITEM_ACTIONS_OPEN'),
            'ONCLICK' => "BX.BusinessAiHelper.Component.PromptList.Instance.open('$urlToDetail')",
            'DEFAULT' => true,
        ];

        $actions[] = [
            'TITLE' => Loc::getMessage('BR_BUH_ITEM_ACTIONS_COPY'),
            'TEXT' => Loc::getMessage('BR_BUH_ITEM_ACTIONS_COPY'),
            'ONCLICK' => "BX.BusinessAiHelper.Component.PromptList.Instance.copy({$item['ID']})",
        ];

        if ($this->arParams['EDITABLE']) {
            $actions[] = [
                'TITLE' => Loc::getMessage('BR_BUH_ITEM_ACTIONS_DELETE'),
                'TEXT' => Loc::getMessage('BR_BUH_ITEM_ACTIONS_DELETE'),
                'ONCLICK' => "BX.BusinessAiHelper.Component.PromptList.Instance.delete({$item['ID']})",
            ];
        }

        return $actions;
    }

    private function getItemColumn(array $item): array
    {
        $column = $item;

        $urlToDetail = $this->getDetailComponentPath($item['ID']);
        $column['TITLE'] = '<a target="_top" href="' . $urlToDetail . '">' . htmlspecialcharsbx(
                $column['TITLE'],
            ) . '</a>';

        if (array_key_exists((int)$column['MODEL_ID'], $this->modelProfiles)) {
            $profileId = (int)$column['MODEL_ID'];
            $profileTitle = htmlspecialcharsbx((string)$this->modelProfiles[$profileId]);
            $column['MODEL_ID'] = '<a href="' . ModelProfile\UiForm::getPath() . '?ID=' . $profileId . '">' . $profileTitle . '</a>';
        }

        return $column;
    }

    public function getDetailComponentPath(int $id = 0): string
    {
        $pathToPaymentDetailTemplate = $this->arParams['PATH_TO']['DETAIL'] ?? '';
        if ($pathToPaymentDetailTemplate === '') {
            return $pathToPaymentDetailTemplate;
        }

        return str_replace('#PROMPT_ID#', $id, $pathToPaymentDetailTemplate);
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
                        'JS' => 'BX.BusinessAiHelper.Component.PromptList.Instance.deleteList()',
                    ],
                ],
            ],
        ]);

        $resultItems[] = $removeButton;

        return [
            'GROUPS' => [
                [
                    'ITEMS' => $resultItems,
                ],
            ],
        ];
    }
    //endregion Grid

    private function prepareToolbar(): void
    {
        $this->gridHelper->initFilterToolbar();

        if ($this->arParams['EDITABLE']) {
            $newItemButton = UI\Buttons\CreateButton::create([
                'click' => new UI\Buttons\JsHandler(
                    'BX.BusinessAiHelper.Component.PromptList.Instance.create',
                    'BX.BusinessAiHelper.Component.PromptList.Instance',
                ),
            ]);
            UI\Toolbar\Facade\Toolbar::addButton($newItemButton, UI\Toolbar\ButtonLocation::AFTER_TITLE);
        }
    }

    public function executeComponent(): void
    {
        try {
            $this->loadModules();
            $this->loadModelProfiles();
            $this->initGridHelper();
            $this->initFilter();
            $this->initResult();
            $this->prepareToolbar();
            $this->includeComponentTemplate();
        } catch (SystemException $exception) {
            ShowError($exception->getMessage());
        }
    }

    private function fillRowsModelProfile(array $rows = []): array
    {
        $modelProfileIds = [];
        foreach ($rows as $row) {
            $modelProfileIds[] = $row['data']['MODEL'];
        }
        if (!empty($modelProfileIds)) {
            $modelProfiles = \Bestrank\BusinessAiHelper\Model\ModelProfileTable::query()
                ->whereIn('ID', $modelProfileIds)
                ->setSelect(['ID', 'TITLE'])
                ->fetchAll();

            foreach ($modelProfiles as $profile) {
                foreach ($rows as &$row) {
                    if ($profile['ID'] != $row['data']['MODEL']) {
                        continue;
                    }

                    $row['data']['MODEL'] = $profile['TITLE'];
                }
            }
        }


        return $rows;
    }
}
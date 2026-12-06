<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main,
    Bitrix\Main\SystemException;
use Bitrix\UI;
use Bestrank\BusinessAiHelper\Helper\UserDisplay;
use \Bestrank\BusinessAiHelper\History;
use Bestrank\BusinessAiHelper\ModelProfile;
use Bestrank\BusinessAiHelper\Prompt;
use Bitrix\Main\Localization\Loc;

class BusinessAiHelperHistorytGrid extends CBitrixComponent
{
    private History\Grid $gridHelper;

    private function loadModules(): void
    {
        if (!Main\Loader::includeModule('bestrank.businessaihelper')) {
            throw new SystemException(Loc::getMessage('MODULE_LOAD_ERROR'));
        }
    }

    private function initGridHelper(): void
    {
        $this->gridHelper = new History\Grid();
    }

    private function initFilter(): void
    {
        $this->gridHelper->initFilter();
    }

    private function initResult(): void
    {
        ModelProfile\UiForm::bindAnchors();
        History\UiForm::bindAnchors();
        Prompt\UiForm::bindAnchors();
        $this->arResult = [
            'GRID_PARAMS' => $this->getGridParams(),
            'LIST_URL' => History\Grid::getPath(),
            'DETAIL_URL' => $this->getDetailComponentPath(),
            'SLIDER_OPTIONS' => History\UiForm::getSidePanelOptions()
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

        $nav->setRecordCount($query->getCount());
        return $rows;
    }

    private function getItemActions(array $item): array
    {
        $urlToDetail = $this->getDetailComponentPath($item['ID']);

        $actions[] = [
            'TITLE' => Loc::getMessage('BR_BUH_ITEM_ACTIONS_OPEN'),
            'TEXT' => Loc::getMessage('BR_BUH_ITEM_ACTIONS_OPEN'),
            'ONCLICK' => "BX.BusinessAiHelper.Component.HistoryGrid.Instance.open('$urlToDetail')",
            'DEFAULT' => true,
        ];
        $actions[] = [
            'TITLE' => Loc::getMessage('BR_BUH_ITEM_ACTIONS_DELETE'),
            'TEXT' => Loc::getMessage('BR_BUH_ITEM_ACTIONS_DELETE'),
            'ONCLICK' => "BX.BusinessAiHelper.Component.HistoryGrid.Instance.delete('{$item['ID']}')",
            'DEFAULT' => true,
        ];

        return $actions;
    }

    private function getItemColumn(array $item): array
    {
        $column = $item;
        $urlToDetail = $this->getDetailComponentPath($item['ID']);

        $column['ID'] = '<a target="_top" href="' . $urlToDetail . '">' . htmlspecialcharsbx($column['ID']) . '</a>';

        $column['MODEL_ID'] = '<a href="' . ModelProfile\UiForm::getPath() . '?ID=' . (int)$column['MODEL_ID'] . '">'
            . htmlspecialcharsbx((string)$column['MODEL_PROFILE_TITLE']) . '</a>';
        $column['PROMPT_ID'] = '<a href="' . Prompt\UiForm::getPath() . '?ID=' . (int)$column['PROMPT_ID'] . '">'
            . htmlspecialcharsbx((string)$column['PROMPT_TITLE']) . '</a>';

//        $column['IS_CORRECT'] = match ($column['IS_CORRECT']) {
//            'Y' => Loc::getMessage('BR_BUH_BR_BUH_ITEM_IS_CORRECT_Y'),
//            'N' => Loc::getMessage('BR_BUH_BR_BUH_ITEM_IS_CORRECT_N'),
//            default => $column['IS_CORRECT'],
//        };

        if (isset($column['CREATED_BY_ID']))
        {
            $column['CREATED_BY_ID'] = $this->getUserDisplay($column, $column['CREATED_BY_ID'], 'CREATED_BY_USER');
        }
        return $column;
    }

    private function getDetailComponentPath(int $id = 0): string
    {
        return History\UiForm::getPath()."?ID=".$id;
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
                        'JS' => 'BX.BusinessAiHelper.Component.HistoryGrid.Instance.deleteList()',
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

    private function getUserDisplay($column, $userId, $userReferenceName): string
    {
        $safeUserName = UserDisplay::formatUserName([
            'LOGIN' => $column[$userReferenceName . '_LOGIN'],
            'NAME' => $column[$userReferenceName . '_NAME'],
            'LAST_NAME' => $column[$userReferenceName . '_LAST_NAME'],
            'SECOND_NAME' => $column[$userReferenceName . '_SECOND_NAME'],
        ], true);

        $personalUrl = $this->getUserPersonalUrl($userId);
        $safePersonalUrl = htmlspecialcharsbx((string)$personalUrl);
        $userNameElement = "<span class='agent-contract-grid-username-inner'>{$safeUserName}</span>";

        return "<a target='_blank' href='{$safePersonalUrl}'>{$userNameElement}</a>";
    }

    private function getUserPersonalUrl(int $userId): Main\Web\Uri
    {
        $template = $this->getUserPersonalUrlTemplate();

        return new Main\Web\Uri(
            str_replace(
                [
                    '#USER_ID#',
                    '#ID#',
                    '#user_id#',
                ],
                $userId,
                $template
            )
        );
    }

    private function getUserPersonalUrlTemplate(): string
    {
        return Main\Config\Option::get(
            'intranet',
            'path_user',
            '/company/personal/user/#USER_ID#/',
            $this->getSiteId(),
        );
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
            $this->initFilter();
            $this->initResult();
            $this->prepareToolbar();
            $this->includeComponentTemplate();
        } catch (SystemException $exception) {
            ShowError($exception->getMessage());
        }
    }
}
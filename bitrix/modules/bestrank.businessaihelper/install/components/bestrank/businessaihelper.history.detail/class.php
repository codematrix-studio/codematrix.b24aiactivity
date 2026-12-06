<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bestrank\BusinessAiHelper\Model\HistoryTable;
use Bestrank\BusinessAiHelper\History;
use Bitrix\Main,
    Bitrix\Main\Localization\Loc,
    Bitrix\Main\SystemException;

class BusinessAiHelperHistoryDetail extends CBitrixComponent implements Main\Engine\Contract\Controllerable,
                                                                       Main\Errorable
{
    use Main\ErrorableImplementation;

    private History\UiForm $formHelper;

    public function configureActions()
    {
    }

    public function onPrepareComponentParams($arParams)
    {
        $this->errorCollection = new Main\ErrorCollection();

        $arParams['ID'] = (int)($arParams['ID'] ?? 0);

        return parent::onPrepareComponentParams($arParams);
    }

    protected function listKeysSignedParameters(): array
    {
        return [
            'ID',
        ];
    }

    private function loadModules(): void
    {
        if (!Main\Loader::includeModule('bestrank.businessaihelper')) {
            throw new SystemException(Loc::getMessage('MODULE_LOAD_ERROR'));
        }
    }

    private function initFormHelper(): void
    {
        $this->formHelper = new History\UiForm($this->arParams['ID'], $this->arParams);
    }

    private function initResult(): void
    {
        $this->arResult = array_merge(
            $this->formHelper->getDefaultResult(),
            $this->formHelper->getPreparedFormData(),
        );
    }

    public function executeComponent()
    {
        try {
            $this->loadModules();
            $this->initFormHelper();
            $this->initResult();

            $this->includeComponentTemplate();
        } catch (SystemException $exception) {
            ShowError($exception->getMessage());
        }
    }
}
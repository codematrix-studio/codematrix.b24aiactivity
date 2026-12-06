<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bestrank\BusinessAiHelper\Helper\ModuleAccess;
use Bestrank\BusinessAiHelper\Prompt;
use Bitrix\Main;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\SystemException;
use Bestrank\BusinessAiHelper\Connector;

class BusinessAiHelperPromptDetail extends CBitrixComponent implements Main\Engine\Contract\Controllerable,
    Main\Errorable
{
    use Main\ErrorableImplementation;

    private Prompt\UiForm $formHelper;

    public function configureActions()
    {
        // Экшены компонента доступны напрямую через /bitrix/services/main/ajax.php,
        // поэтому фильтры объявлены явно, а не наследуются из дефолтов фреймворка.
        $writePrefilters = [
            'prefilters' => [
                new Main\Engine\ActionFilter\Authentication(),
                new Main\Engine\ActionFilter\HttpMethod([Main\Engine\ActionFilter\HttpMethod::METHOD_POST]),
                new Main\Engine\ActionFilter\Csrf(),
            ],
        ];

        return [
            'save' => $writePrefilters,
            'copy' => $writePrefilters,
        ];
    }

    public function onPrepareComponentParams($arParams)
    {
        $this->errorCollection = new Main\ErrorCollection();

        $arParams['ID'] = (int)($arParams['ID'] ?? 0);
        $arParams['MODEL_ID'] = (int)($arParams['MODEL_ID'] ?? 0);

        return parent::onPrepareComponentParams($arParams);
    }

    protected function listKeysSignedParameters(): array
    {
        return [
            'ID',
            'PATH_TO',
            'EDITABLE',
            'MODEL_ID',
        ];
    }

    private function loadModules(): void
    {
        if (!Main\Loader::includeModule('bestrank.businessaihelper')) {
            throw new SystemException(Loc::getMessage('MODULE_LOAD_ERROR'));
        }
    }

    private function assertCanManage(): void
    {
        ModuleAccess::assertCanManage();
    }

    private function initFormHelper(): void
    {
        $this->formHelper = new Prompt\UiForm(
            $this->arParams['ID'],
            $this->arParams
        );
    }


    private function checkRestrictions($data = []): void
    {
        if ($this->formHelper->connector) {
            foreach ($this->formHelper->connector->getParametersRestrictions() as $parametr => $restriction) {
                if (isset($data[$parametr]) && !empty($data[$parametr])) {
                    switch ($restriction['type']) {

                        case 'number':
                            if ($this->formHelper->connector->getName() == Connector\Yandex::getName()) {
                                if ($data[$parametr] < $restriction['min'] || $data[$parametr] > $restriction['max']) {
                                    throw new SystemException(Loc::getMessage('RESTRICTION_ERR_NUMBER', ['#MIN#' => $restriction['min'], '#MAX#' => $restriction['max']]));
                                }
                            } else {
                                if ($data[$parametr] < $restriction['min'] || $data[$parametr] >= $restriction['max']) {
                                    throw new SystemException(Loc::getMessage('RESTRICTION_ERR_NUMBER', ['#MIN#' => $restriction['min'], '#MAX#' => $restriction['max']]));
                                }
                            }
                            break;
                        case 'json':
                            if (!empty(trim($data[$parametr])) && !\Bitrix\Main\Web\Json::validate($data[$parametr]))
                                throw new SystemException(Loc::getMessage('RESTRICTION_ERR_JSON'));

                            break;
                        case 'regexp':
                            preg_match($restriction['expression'], $data[$parametr], $match);
                            if (!empty(trim($data[$parametr])) && !$match)
                                throw new SystemException(Loc::getMessage('RESTRICTION_ERR_DOMAIN_SEARCH'));
                            if ($this->formHelper->connector->getName() == Connector\YandexSearch::getName()) {
                                $connectorParams = $this->formHelper->connector->getRequestBody([]);
                                $hostList = explode(',', $match[0]);
                                if ($match)
                                if (in_array($connectorParams['type'],['site','host'])){
                                    if (count($hostList)>5)
                                        throw new SystemException(Loc::getMessage('RESTRICTION_ERR_DOMAIN_SEARCH_COUNT',["#TYPE#" =>$connectorParams['type'],"#COUNT#"=>5]));
                                }elseif($connectorParams['type'] == 'url')
                                    if (count($hostList)>10)
                                        throw new SystemException(Loc::getMessage('RESTRICTION_ERR_DOMAIN_SEARCH_COUNT',["#TYPE#" =>$connectorParams['type'],"#COUNT#"=>10]));
                            }
                            break;
                    }
                }
            }
        }
    }

    private function initResult(): void
    {
        $this->arResult = array_merge(
            $this->formHelper->getDefaultResult(),
            $this->formHelper->getPreparedFormData(),
        );
    }

    private function initializeMode(): void
    {
        if ($this->request->get('copy') !== null) {
            $this->arResult['ACTION'] = 'copy';
            $this->arResult['INITIAL_MODE'] = 'edit';
            $this->arResult['TITLE'] = $this->arResult['TITLE'] . Loc::getMessage('COPY_TEXT');
            $this->arResult['ENTITY_DATA']['TITLE'] = $this->arResult['TITLE'];
        } else
            $this->arResult['ACTION'] = 'save';

        $this->arResult['RESTRICTIONS'] = [];
        if ($this->formHelper->connector) {
            foreach ($this->formHelper->connector->getParametersRestrictions() as $parametr => $restriction) {
                switch ($restriction['type']) {
                    case 'number':
                        if ($this->formHelper->connector->getName() == Connector\Yandex::getName()) {
                            $this->arResult['RESTRICTIONS'][$parametr]['max'] = $restriction['max'];
                            $this->arResult['RESTRICTIONS'][$parametr]['min'] = $restriction['min'];
                        } else {
                            $this->arResult['RESTRICTIONS'][$parametr]['max'] = $restriction['max'] - 0.1;
                            $this->arResult['RESTRICTIONS'][$parametr]['min'] = $restriction['min'];
                        }

                        break;
                }
            }
        }
        $this->arResult['TABS'] = $this->getTabs();
    }

    public function executeComponent()
    {
        try {
            $this->loadModules();
            $this->initFormHelper();
            $this->initResult();
            $this->initializeMode();
            $this->includeComponentTemplate();
        } catch (SystemException $exception) {
            ShowError($exception->getMessage());
        }
    }

    public function saveAction(array $data = []): array
    {
            $this->loadModules();
        $this->assertCanManage();

        try {
            $this->initFormHelper();
            $this->checkRestrictions($data);
            return $this->formHelper->saveAction($this, $data);
        } catch (SystemException $exception) {
            $this->errorCollection->setError(new Main\Error($exception->getMessage()));
            return [
                'ERROR' => $exception->getMessage()
            ];
        }
    }

    public function copyAction(array $data = []): array
    {
            $this->loadModules();
        $this->assertCanManage();

        try {
            $this->initFormHelper();
            $data['COPY_MODE'] = true;
            return $this->formHelper->saveAction($this, $data);
        } catch (SystemException $exception) {
            $this->errorCollection->setError(new Main\Error($exception->getMessage()));
            return [
                'ERROR' => $exception->getMessage()
            ];
        }
    }

    public function reloadAction(array $data = []): array
    {
        $this->loadModules();
        $this->assertCanManage();
        $this->initFormHelper();

        $result = [
//            'REDIRECT_URL' => $this->getDetailComponentPath($this->arParams['ID']),
//            'ENTITY_ID' => $this->arParams['ID'],
            'ENTITY_DATA' => $this->formHelper->convertEntityDataToForm($this->formHelper->getEntityData(true)),
        ];


        return $result;
    }

    public function switchModelAction(int $modelId): array
    {
        $this->loadModules();
        $this->assertCanManage();

        $promptId = (int)($this->arParams['ID'] ?? 0);
        $modelId = max(0, $modelId);

        // Preview only: do not persist until the user clicks Save.
        $provider = '';
        if ($modelId > 0) {
            try {
            $connector = Connector\Connector::getConnector($modelId, $promptId > 0 ? $promptId : null);
            $provider = $connector::getName();
            } catch (SystemException $exception) {
                $this->errorCollection->setError(new Main\Error($exception->getMessage()));

                return [
                    'success' => false,
                    'modelId' => $modelId,
                    'provider' => '',
                    'ERROR' => $exception->getMessage(),
                ];
            }
        }

        return [
            'success' => true,
            'modelId' => $modelId,
            'provider' => $provider,
        ];
    }

    public function getPromptMetaAction(int $modelId, string $currentProvider = ''): array
    {
        $this->loadModules();
        $this->assertCanManage();

        $modelId = max(0, $modelId);
        if ($modelId <= 0) {
            return [
                'provider' => '',
                'needsFullReload' => true,
                'visibleFieldIds' => [],
                'listFields' => [],
                'restrictions' => [],
            ];
        }

        $promptId = (int)($this->arParams['ID'] ?? 0);
        try {
        $connector = Connector\Connector::getConnector($modelId, $promptId > 0 ? $promptId : null);
        } catch (SystemException $exception) {
            $this->errorCollection->setError(new Main\Error($exception->getMessage()));

            return [
                'provider' => '',
                'needsFullReload' => true,
                'visibleFieldIds' => [],
                'listFields' => [],
                'restrictions' => [],
                'ERROR' => $exception->getMessage(),
            ];
        }
        $provider = $connector::getName();
        $needsFullReload = $currentProvider !== '' && $currentProvider !== $provider;

        $visibleFieldIds = ['TITLE', 'MODEL_ID', 'DESCRIPTION'];
        $listFields = [];

        foreach ($connector->getPromptMessagesMap() as $role) {
            if (!empty($role['name'])) {
                $visibleFieldIds[] = $role['name'];
            }
        }

        $isV2 = $connector::isV2Provider();
        $settingsGroups = $isV2 ? ['ADD_SETTINGS'] : ['ADD_SETTINGS', 'RESULT_SETTINGS'];
        foreach ($settingsGroups as $name) {
            $arrSettings = $name === 'ADD_SETTINGS'
                ? $connector->getAdditionalSettings()
                : $connector->getResultProcessingSettings();

            foreach ($arrSettings as $setting) {
                if (empty($setting['items']) || !is_array($setting['items'])) {
                    continue;
                }
                foreach ($setting['items'] as $settingItem) {
                    if (empty($settingItem['name'])) {
                        continue;
                    }
                    if ($isV2) {
                        $code = Prompt\UiForm::getInputName(['SETTINGS', $settingItem['name']]);
                    } else {
                        $code = Prompt\UiForm::getInputName([
                            $name,
                            $setting['name'],
                            $settingItem['name'],
                        ]);
                    }
                    $visibleFieldIds[] = $code;
                    if (($settingItem['type'] ?? '') === 'list' && !empty($settingItem['data']['items'])) {
                        $listFields[$code] = $settingItem['data']['items'];
                    }
                }
            }
        }

        $restrictions = [];
        foreach ($connector->getParametersRestrictions() as $parametr => $restriction) {
            if (($restriction['type'] ?? '') !== 'number') {
                continue;
            }
            if ($connector->getName() === Connector\Yandex::getName()) {
                $restrictions[$parametr]['max'] = $restriction['max'];
                $restrictions[$parametr]['min'] = $restriction['min'];
            } else {
                $restrictions[$parametr]['max'] = $restriction['max'] - 0.1;
                $restrictions[$parametr]['min'] = $restriction['min'];
            }
        }

        return [
            'provider' => $provider,
            'needsFullReload' => $needsFullReload || in_array($provider, array_map(
                static fn(string $className): string => $className::getName(),
                Connector\Connector::getProviderWithoutPrompt()
            ), true) || in_array($currentProvider, array_map(
                static fn(string $className): string => $className::getName(),
                Connector\Connector::getProviderWithoutPrompt()
            ), true),
            'visibleFieldIds' => array_values(array_unique($visibleFieldIds)),
            'listFields' => $listFields,
            'restrictions' => $restrictions,
        ];
    }

    public function getDetailComponentPath(int $id): string
    {
        $pathToPaymentDetailTemplate = $this->arParams['PATH_TO']['DETAIL'] ?? '';
        if ($pathToPaymentDetailTemplate === '') {
            return $pathToPaymentDetailTemplate;
        }
        return str_replace('#PROMPT_ID#', $id, $pathToPaymentDetailTemplate);
    }

    public function getTabs(): array
    {
        $tabs = [];
        $params = null;

        $tabs[] = [
            'id' => "main",
            'name' => Loc::getMessage('MAIN_TAB_TITLE'),
            'active' => true,
            'sort' => -1,
        ];

        $modelId = (int)($this->arResult['ENTITY_DATA']['MODEL_ID'] ?? 0);
        $connector = $this->formHelper->connector;
        if ($connector === null && $modelId > 0) {
            try {
                $connector = Connector\Connector::getConnector($modelId);
            } catch (SystemException) {
                $connector = null;
            }
        }

        if ($modelId > 0 && $connector !== null && in_array(get_class($connector), Connector\Connector::getProviderWithoutPrompt(), true)) {
            $params = [
                'MODEL_ID' => $modelId,
                'SERVICE_URL' => "/local/components/bestrank/businessaihelper.prompt.useslist/lazyload.ajax.php"
            ];
        } else if ($this->arResult['ID']){
            $params = [
                'PROMPT_ID' => $this->arResult['ID'],
                'SERVICE_URL' => "/local/components/bestrank/businessaihelper.prompt.useslist/lazyload.ajax.php"
            ];
        }
        if ($params){
            $tabs[] = [
                'id' => "uses",
                'name' => Loc::getMessage('USES_TAB_TITLE'),
                'loader' => [
                    'serviceUrl' => "/local/components/bestrank/businessaihelper.prompt.useslist/lazyload.ajax.php?" . bitrix_sessid_get(),
                    'componentData' => [
                        'template' => "",
                        'params' => $params
                    ],
                ],
                'sort' => 100,
            ];
        }


        return $tabs;
    }
}
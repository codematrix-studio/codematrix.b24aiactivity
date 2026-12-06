<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bestrank\BusinessAiHelper\Connector\Connector;
use Bestrank\BusinessAiHelper\Connector\YandexVisionOCR;
use Bestrank\BusinessAiHelper\Helper\ModuleAccess;
use Bestrank\BusinessAiHelper\ModelProfile;
use Bitrix\Main;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\SystemException;

class BusinessAiHelperModelProfileDetail extends CBitrixComponent implements Main\Engine\Contract\Controllerable, Main\Errorable
{
    use Main\ErrorableImplementation;

    private ModelProfile\UiForm $formHelper;

    public function configureActions()
    {
        // Экшены компонента доступны напрямую через /bitrix/services/main/ajax.php,
        // поэтому фильтры объявлены явно, а не наследуются из дефолтов фреймворка.
        return [
            'save' => [
                'prefilters' => [
                    new Main\Engine\ActionFilter\Authentication(),
                    new Main\Engine\ActionFilter\HttpMethod([Main\Engine\ActionFilter\HttpMethod::METHOD_POST]),
                    new Main\Engine\ActionFilter\Csrf(),
                ],
            ],
        ];
    }

    public function onPrepareComponentParams($arParams)
    {
        $this->errorCollection = new Main\ErrorCollection();

        $arParams['ID'] = (int)($arParams['ID'] ?? 0);
        $arParams['PROVIDER'] = (string)($arParams['PROVIDER'] ?? '');

        return parent::onPrepareComponentParams($arParams);
    }

    protected function listKeysSignedParameters()
    {
        return [
            'ID',
            'PATH_TO',
            'PROVIDER',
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
        $this->formHelper = new ModelProfile\UiForm($this->arParams['ID'], $this->arParams);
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

    public function saveAction(array $data = []): array
    {
        $this->loadModules();
        $this->assertCanManage();
        $this->initFormHelper();
        $connector = $this->formHelper->getConnector();

        if (empty($data))
        {
            $requestData = $this->request->get('data');
            $data = ($requestData && is_array($requestData)) ? $requestData : [];
        }

        $fields = [];

        if (!empty($data['TITLE']))
        {
            $fields['TITLE'] = $data['TITLE'];
        }

        if (!empty($data['PROVIDER']))
        {
            $fields['PROVIDER'] = $data['PROVIDER'];
        }

        $documentData = $this->formHelper->getDocumentData();
        $fields['SETTINGS'] = is_array($documentData['SETTINGS'] ?? null) ? $documentData['SETTINGS'] : [];

        $providerName = (string)($fields['PROVIDER'] ?? ($documentData['PROVIDER'] ?? ''));
        $providerClass = '\\Bestrank\\BusinessAiHelper\\Connector\\' . $providerName;
        $apiProtocol = '';
        if ($providerName !== '' && class_exists($providerClass) && is_subclass_of($providerClass, Connector::class)) {
            $supportedProtocols = $providerClass::getSupportedProtocols();

            if (!empty($data['API_PROTOCOL']) && in_array($data['API_PROTOCOL'], $supportedProtocols, true)) {
                $apiProtocol = $data['API_PROTOCOL'];
            } elseif (!empty($documentData['API_PROTOCOL']) && in_array($documentData['API_PROTOCOL'], $supportedProtocols, true)) {
                $apiProtocol = $documentData['API_PROTOCOL'];
            } else {
                $apiProtocol = $this->formHelper->resolveDefaultProtocol($supportedProtocols);
            }
            $fields['API_PROTOCOL'] = $apiProtocol;
        }

        $connector = $this->formHelper->createConnectorByProvider(
            $providerName,
            $apiProtocol,
            (int)($this->arParams['ID'] ?? 0),
        );

        if ($connector) {
            $modelProfileConfig = $connector->getModelProfileConfig();
            foreach ($modelProfileConfig as $item) {
                if (array_key_exists($item['id'], $data)) {
                    $fields['SETTINGS'][$item['id']] = $data[$item['id']];
                }
            }

            if ($connector->getName() !== YandexVisionOCR::getName()) {
                $modelItems = $connector->getModelListByProtocol();
                $modelValues = array_column($modelItems, 'VALUE');
                $model = (string)($data['MODEL'] ?? '');
                if ($model === '' || !in_array($model, $modelValues, true)) {
                    $existingModel = (string)($documentData['MODEL'] ?? '');
                    if (in_array($existingModel, $modelValues, true)) {
                        $model = $existingModel;
            } else {
                        $model = (string)($modelItems[0]['VALUE'] ?? '');
                    }
            }
                if ($model !== '') {
                    $fields['MODEL'] = $model;
                }
            } else {
                $fields['MODEL'] = '';
        }
        } elseif (!empty($data['MODEL'])) {
            $fields['MODEL'] = $data['MODEL'];
        }

        $response = [];

        $id = (int)($this->arParams['ID'] ?? 0);
        if ($id > 0)
        {
            $result = \Bestrank\BusinessAiHelper\Model\ModelProfileTable::update($id, $fields);
        }
        else
        {
            $result = \Bestrank\BusinessAiHelper\Model\ModelProfileTable::add($fields);
            if ($result->isSuccess())
            {
                $id = $result->getId();
                $response['REDIRECT_URL'] = $this->getDetailComponentPath($id);
            }
        }

        if ($result->isSuccess())
        {
            $response += [
                'ENTITY_ID' => $id,
                'ENTITY_DATA' => $this->formHelper->getEntityData(true),
            ];
        }
        else
        {
            $this->errorCollection->add($result->getErrors());
            $response['ERROR'] = implode('<br>', $result->getErrorMessages());
        }

        return $response;
    }

    public function getModelItemsAction(string $provider, string $apiProtocol = '', int $id = 0): array
    {
        $this->loadModules();
        $this->assertCanManage();
        $this->initFormHelper();

        $meta = $this->buildProviderMeta($provider, $apiProtocol, $id);

        return [
            'items' => $meta['items'],
        ];
    }

    public function getProviderMetaAction(string $provider, string $apiProtocol = '', int $id = 0): array
    {
        $this->loadModules();
        $this->assertCanManage();
        $this->initFormHelper();

        return $this->buildProviderMeta($provider, $apiProtocol, $id);
    }

    public function switchProviderAction(string $provider, int $id = 0): array
    {
        $this->loadModules();
        $this->assertCanManage();
        $this->initFormHelper();

        $provider = trim($provider);
        $meta = $this->buildProviderMeta($provider, '', $id > 0 ? $id : (int)($this->arParams['ID'] ?? 0));

        // Preview only: do not persist until the user clicks Save.
        return [
            'success' => true,
            'provider' => $provider,
            'apiProtocol' => $meta['apiProtocol'] ?? '',
            'model' => $meta['items'][0]['VALUE'] ?? '',
            'hasModel' => (bool)($meta['hasModel'] ?? true),
        ];
    }

    private function buildProviderMeta(string $provider, string $apiProtocol = '', int $id = 0): array
    {
        $providerClass = '\\Bestrank\\BusinessAiHelper\\Connector\\' . $provider;
        if ($provider === '' || !class_exists($providerClass) || !is_subclass_of($providerClass, Connector::class)) {
            return [
                'items' => [],
                'protocolItems' => [],
                'apiProtocol' => '',
                'showProtocol' => false,
                'hasModel' => false,
            ];
        }

        $supportedProtocols = $providerClass::getSupportedProtocols();
        if ($apiProtocol === '' || !in_array($apiProtocol, $supportedProtocols, true)) {
            $apiProtocol = $this->formHelper->resolveDefaultProtocol($supportedProtocols);
        }

        $connector = $this->formHelper->createConnectorByProvider($provider, $apiProtocol, $id);
        $modelItems = $connector ? $connector->getModelListByProtocol() : [];

        $providersWithoutModel = array_map(
            static fn(string $className): string => $className::getName(),
            Connector::getProviderWithoutPrompt()
        );

        return [
            'items' => $modelItems,
            'protocolItems' => $this->formHelper->buildProtocolItems($supportedProtocols),
            'apiProtocol' => $apiProtocol,
            'showProtocol' => count($supportedProtocols) > 1,
            'hasModel' => !in_array($provider, $providersWithoutModel, true),
        ];
    }

    private function getDetailComponentPath(int $id): string
    {
        $pathToPaymentDetailTemplate = $this->arParams['PATH_TO']['DETAIL'] ?? '';
        if ($pathToPaymentDetailTemplate === '')
        {
            return $pathToPaymentDetailTemplate;
        }

        return str_replace('#MODEL_PROFILE_ID#', $id, $pathToPaymentDetailTemplate);
    }
}
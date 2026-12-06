<?php

namespace Bestrank\BusinessAiHelper\ModelProfile;

use Bestrank\BusinessAiHelper\Connector;
use Bestrank\BusinessAiHelper\Helpers;
use Bestrank\BusinessAiHelper\Model\ModelProfileTable;
use Bitrix\Main\Localization\Loc;

class UiForm extends Helpers\UiForm
{
    protected ?Connector\Connector $connector = null;
    protected string $connectorProvider = '';

    public static function getPath(): string
    {
        return '/bitrix/admin/bestrank_businessaihelper_model_profile.php';
    }

    public static function getSidePanelOptions(): array
    {
        return [
            'copyLinkLabel' => true,
            'cacheable' => false,
            'width' => 650,
        ];
    }

    public function getTableClass(): string
    {
        return ModelProfileTable::class;
    }

    public function getDefaultTitle(): string
    {
        return Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_DEF_TITLE');
    }

    public function getInitialMode(): string
    {
        if ($this->elementId <= 0) {
            return 'edit';
        }

        // Soft-reload preview of another provider must open in edit mode
        // so Save stays available until the user confirms.
        $requestedProvider = (string)($this->params['PROVIDER'] ?? '');
        if ($requestedProvider !== '') {
            $providers = Connector\Connector::getAvailableProviders();
            if (isset($providers[$requestedProvider])) {
                return 'edit';
            }
        }

        return 'view';
    }

    public function getEntityFields(): array
    {
        $result = [];
        $connector = $this->getConnector();
        $entityData = $this->getEntityData();
        foreach ($this->getFields() as $name => $title) {
            $entityField = [
                'id' => $name,
                'title' => $title,
                'name' => $name,
                'type' => 'text',
                'isDragEnabled' => false,
                'editable' => true,
                'showAlways' => true,
            ];
            switch ($name) {
                case 'ID':
                    $entityField = array_merge($entityField, [
                        'type' => 'number',
                        'editable' => false,
                        'showAlways' => false,
                    ]);
                    break;
                case 'TITLE':
                    $entityField = array_merge($entityField, [
                        'required' => true,
                    ]);
                    break;
                case 'SETTINGS':
                    if ($connector) {
                        foreach ($connector->getModelProfileConfig() as $configItem) {
                            $result[] = array_merge($entityField, $configItem);
                        }
                    }
                    continue 2;

                case 'PROVIDER':
                    $items = [];
                    foreach (Connector\Connector::getAvailableProviders() as $itemCode => $itemTitle) {
                        $items[] = [
                            'NAME' => $itemTitle,
                            'VALUE' => $itemCode,
                        ];
                    }
                    $entityField = array_merge($entityField, [
                        'type' => 'list',
                        'data' => [
                            'items' => $items,
                        ],
                    ]);
                    break;

                case 'MODEL':
                    if ($connector && $connector->getName() !== Connector\YandexVisionOCR::getName()) {
                        $modelItems = $connector->getModelListByProtocol();
                        $currentModelCode = (string)($entityData['MODEL'] ?? '');

                        if ($currentModelCode !== '') {
                            $isCurrentModelInList = false;
                            foreach ($modelItems as $modelItem) {
                                if ((string)($modelItem['VALUE'] ?? '') === $currentModelCode) {
                                    $isCurrentModelInList = true;
                                    break;
                                }
                            }

                            if (!$isCurrentModelInList) {
                                array_unshift($modelItems, [
                                    'VALUE' => $currentModelCode,
                                    'NAME' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_MODEL_NOT_FILLED'),
                                ]);
                            }
                        }

                        $result[] = array_merge($entityField, [
                            'type' => 'list',
                            'hint' => ($connector->getName() == Connector\Perplexity::getName()) ? Loc::getMessage('BR_BAH_PERPLEXITY_MODEL_HINT') : '',
                            'data' => [
                                'items' => $modelItems,
                            ],
                        ]);
                        continue 2;
                    }

                    break;
                case 'API_PROTOCOL':
                    if (!$connector) {
                        continue 2;
                    }

                    $supportedProtocols = $connector::getSupportedProtocols();
                    if (count($supportedProtocols) < 2) {
                        continue 2;
                    }

                    $protocolItems = [];
                    foreach ($supportedProtocols as $protocolCode) {
                        $protocolItems[] = [
                            'NAME' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_API_PROTOCOL_' . strtoupper($protocolCode)),
                            'VALUE' => $protocolCode,
                        ];
                    }

                    $result[] = array_merge($entityField, [
                        'type' => 'list',
                        'data' => [
                            'items' => $protocolItems,
                        ],
                    ]);
                    continue 2;
            }

            $result[] = $entityField;
        }
        return $result;
    }

    public function getEntityConfig(): array
    {
        $connector = $this->getConnector();

        $elements = [
            ['name' => 'TITLE'],
            ['name' => 'PROVIDER'],
        ];
        if ($connector && $connector->getName() != Connector\YandexVisionOCR::getName()) {
            $elements[] = ['name' => 'MODEL'];
        }
        if ($connector && count($connector::getSupportedProtocols()) > 1) {
            $elements[] = ['name' => 'API_PROTOCOL'];
        }
        $config = [
            [
                'title' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_COMMON'),
                'name' => 'common',
                'type' => 'section',
                'elements' => $elements,
                'data' => [
                    'isChangeable' => false,
                    'isRemovable' => false,
                ],
            ]
        ];

        if ($connector) {
            $config[] = [
                'title' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_SETTINGS'),
                'name' => 'settings',
                'type' => 'section',
                'elements' => array_reduce($connector->getModelProfileConfig(), function ($carry, $item) {
                    $carry[] = ['name' => $item['id']];
                    return $carry;
                }, []),
                'data' => [
                    'isChangeable' => false,
                    'isRemovable' => false,
                ],
            ];
        }
        return $config;
    }

    public function getEntityData(bool $reload = false): array
    {
        $entityData = ['ID' => $this->elementId];
        $documentData = $this->getDocumentData($reload);

        if ($documentData) {
            foreach ($documentData as $code => $data) {
                if ($code === 'SETTINGS') {
                    foreach ($data as $key => $value) {
                        $entityData[$key] = $value;
                    }
                } else {
                    $entityData[$code] = $data;
                }
            }
        }

        $providers = Connector\Connector::getAvailableProviders();
        $requestedProvider = (string)($this->params['PROVIDER'] ?? '');
        $hasProviderOverride = $requestedProvider !== '' && isset($providers[$requestedProvider]);
        $storedProvider = (string)($entityData['PROVIDER'] ?? '');

        if ($hasProviderOverride || $this->elementId <= 0) {
            $provider = $hasProviderOverride
                ? $requestedProvider
                : $storedProvider;
            if ($provider === '' || !isset($providers[$provider])) {
                $provider = (string)array_key_first($providers);
            }
            $entityData['PROVIDER'] = $provider;

            $connector = $this->getConnector($provider);
            if ($connector) {
                $supportedProtocols = $connector::getSupportedProtocols();
                $apiProtocol = (string)($entityData['API_PROTOCOL'] ?? '');
                // Reset protocol/model when provider preview differs from stored one.
                if ($hasProviderOverride && $requestedProvider !== $storedProvider) {
                    $apiProtocol = '';
                    $entityData['MODEL'] = '';
                }
                if ($apiProtocol === '' || !in_array($apiProtocol, $supportedProtocols, true)) {
                    $entityData['API_PROTOCOL'] = $this->resolveDefaultProtocol($supportedProtocols);
                }

                if ($connector->getName() !== Connector\YandexVisionOCR::getName()) {
                    $modelItems = $connector->getModelListByProtocol();
                    $model = (string)($entityData['MODEL'] ?? '');
                    $modelValues = array_column($modelItems, 'VALUE');
                    if ($model === '' || !in_array($model, $modelValues, true)) {
                        $entityData['MODEL'] = (string)($modelItems[0]['VALUE'] ?? '');
                    }
                } else {
                    $entityData['MODEL'] = '';
                }
            }
        }

        return $entityData;
    }

    public function getEntityControllers(): array
    {
        return [
            [
                'name' => 'MODEL_PROFILE',
                'type' => 'model_profile',
                'config' => [],
            ],
        ];
    }

    public function resolveDefaultProtocol(array $supportedProtocols): string
    {
        if (in_array('responses', $supportedProtocols, true)) {
            return 'responses';
        }
        if (in_array('custom', $supportedProtocols, true)) {
            return 'custom';
        }

        return (string)reset($supportedProtocols);
    }

    public function buildProtocolItems(array $supportedProtocols): array
    {
        $protocolItems = [];
        foreach ($supportedProtocols as $protocolCode) {
            $protocolItems[] = [
                'NAME' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_API_PROTOCOL_' . strtoupper($protocolCode)),
                'VALUE' => $protocolCode,
            ];
        }

        return $protocolItems;
    }

    public function createConnectorByProvider(string $provider, string $apiProtocol = '', int $id = 0): ?Connector\Connector
    {
        $providerClass = '\\Bestrank\\BusinessAiHelper\\Connector\\' . $provider;
        if (
            $provider === ''
            || !class_exists($providerClass)
            || !is_subclass_of($providerClass, Connector\Connector::class)
        ) {
            return null;
        }

        $supportedProtocols = $providerClass::getSupportedProtocols();
        if ($apiProtocol === '' || !in_array($apiProtocol, $supportedProtocols, true)) {
            $apiProtocol = $this->resolveDefaultProtocol($supportedProtocols);
        }

        $profile = [
            'ID' => $id,
            'PROVIDER' => $provider,
            'API_PROTOCOL' => $apiProtocol,
        ];

        return new $providerClass($id, null, [], [], $profile);
    }

    public function getConnector(?string $provider = null): ?Connector\Connector
    {
        $providers = Connector\Connector::getAvailableProviders();
        $requestedProvider = $provider;
        if ($requestedProvider === null || $requestedProvider === '') {
            $requestedProvider = (string)($this->params['PROVIDER'] ?? '');
        }

        $hasProviderOverride = $requestedProvider !== '' && isset($providers[$requestedProvider]);

        if ($this->elementId > 0 && !$hasProviderOverride) {
        if (is_null($this->connector)) {
            $modelProfile = ModelProfileTable::query()
                ->where('ID', $this->elementId)
                ->setSelect(['*'])
                ->fetch();

                if (!$modelProfile) {
                    return null;
                }

                $this->connectorProvider = (string)$modelProfile['PROVIDER'];
            $this->connector = Connector\Connector::newConnectorByName(
                    $this->connectorProvider,
                    (int)$modelProfile['ID'],
            );
        }

            return $this->connector;
        }

        if (!$hasProviderOverride) {
            $requestedProvider = (string)array_key_first($providers);
        }

        if ($requestedProvider === '' || !isset($providers[$requestedProvider])) {
            return null;
        }

        if ($this->connector !== null && $this->connectorProvider === $requestedProvider) {
            return $this->connector;
        }

        $this->connectorProvider = $requestedProvider;
        $this->connector = $this->createConnectorByProvider(
            $requestedProvider,
            '',
            $this->elementId > 0 ? $this->elementId : 0,
        );

        return $this->connector;
    }
}
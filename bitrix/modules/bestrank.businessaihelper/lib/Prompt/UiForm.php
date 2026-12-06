<?php

namespace Bestrank\BusinessAiHelper\Prompt;

use Bestrank\BusinessAiHelper\Connector\Connector;
use Bestrank\BusinessAiHelper\Connector\Yandex as YandexConnector;
use Bestrank\BusinessAiHelper\Helpers;
use Bestrank\BusinessAiHelper\Model\ModelProfileTable;
use Bestrank\BusinessAiHelper\Model\PromptTable;
use Bitrix\Main,
    Bitrix\Main\Localization\Loc,
    Bitrix\Main\SystemException;

class UiForm extends Helpers\UiForm
{
    public array $messageRoles = [];
    public ?Connector $connector = null;
    protected int $modelId = 0;

    public function __construct(
        protected int   $elementId = 0,
        protected array $params = [],
    )
    {
        parent::__construct($elementId, $params);

        $this->modelId = $this->resolveModelId();
        if ($this->modelId > 0) {
            // Preview / default model without writing to DB until Save.
            try {
            $this->connector = Connector::getConnector(
                $this->modelId,
                $elementId > 0 ? $elementId : null,
            );
            } catch (SystemException) {
                // Broken/incomplete model profile must not break the form.
                $this->connector = null;
                if ($elementId <= 0) {
                    $this->modelId = 0;
                }
            }
        }

        $this->messageRoles = [
            'ROLE_SYSTEM' => Loc::getMessage('BR_BUH_UI_PROMPT_ROLE_SYSTEM'),
//            'ROLE_ASSISTANT' => Loc::getMessage('BR_BUH_UI_PROMPT_ROLE_ASSISTANT'),
            'ROLE_USER' => Loc::getMessage('BR_BUH_UI_PROMPT_ROLE_USER'),
//            'ROLE_USER_2' => Loc::getMessage('BR_BUH_UI_PROMPT_ROLE_USER'). " 2",
        ];
    }

    /**
     * MODEL_ID from request preview, existing prompt, or first usable profile on create.
     */
    protected function resolveModelId(): int
    {
        $requestedModelId = (int)($this->params['MODEL_ID'] ?? 0);
        if ($requestedModelId > 0) {
            return $requestedModelId;
        }

        if ($this->elementId > 0) {
            $prompt = PromptTable::query()
                ->where('ID', $this->elementId)
                ->setSelect(['MODEL_ID'])
                ->fetch();

            return (int)($prompt['MODEL_ID'] ?? 0);
        }

        $profiles = ModelProfileTable::query()
            ->setSelect(['ID'])
            ->setOrder(['ID' => 'ASC'])
            ->fetchAll();

        foreach ($profiles as $profile) {
            $profileId = (int)($profile['ID'] ?? 0);
            if ($profileId <= 0) {
                continue;
            }
            try {
                Connector::getConnector($profileId, null);

                return $profileId;
            } catch (SystemException) {
                continue;
            }
        }

        return 0;
    }

    public static function getPath(): string
    {
        return '/bitrix/admin/bestrank_businessaihelper_prompt.php';
    }

    public function getInitialMode(): string
    {
        if ($this->elementId <= 0) {
            return 'edit';
        }

        // Soft-reload preview of another model must open in edit mode
        // so Save stays available until the user confirms.
        if ((int)($this->params['MODEL_ID'] ?? 0) > 0) {
            return 'edit';
        }

        return 'view';
    }

    public static function getSidePanelOptions(): array
    {
        return [
            'copyLinkLabel' => true,
            'cacheable' => false,
            'width' => 1050,
        ];
    }

    public function getTableClass(): string
    {
        return PromptTable::class;
    }

    public function getDefaultTitle(): string
    {
        return Loc::getMessage('BR_BAH_UI_PROMPT_DEF_TITLE');
    }

    public function getEntityFields(): array
    {
        $result = [];

        foreach ($this->getFields() as $name => $title) {
            $entityField = [
                'id' => $name,
                'title' => $title,
                'name' => $name,
                'type' => 'text',
                'isDragEnabled' => false,
                'editable' => $this->params['EDITABLE'],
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
                        'editable' => $this->params['EDITABLE'],
                        'isHeading' => true
                    ]);
                    break;
                case 'DESCRIPTION':
                    $entityField = array_merge($entityField, [
                        'type' => 'html',
                        'editable' => $this->params['EDITABLE'],
                    ]);
                    break;
                case 'MODEL_ID':
                    $rows = ModelProfileTable::query()
                        ->setSelect(['ID', 'TITLE'])
                        ->fetchAll();
                    $modelList = array_reduce($rows, function ($carry, $model) {
                        $carry[] = [
                            'NAME' => $model['TITLE'],
                            'VALUE' => $model['ID'],
                        ];
                        return $carry;
                    }, []);
                    $entityField = array_merge($entityField, [
                        'type' => 'list',
                        'editable' => true,
                        'data' => [
                            'items' => $modelList,
                        ],
                    ]);
                    break;
                case 'SETTINGS':
//                    $promptMessagesMap = [
//                        ['name' => 'messages_user']
//                    ];
                    $promptMessagesMap = [];
                    if ($this->connector) {
                        $promptMessagesMap = $this->connector->getPromptMessagesMap();
                    }
                    foreach ($promptMessagesMap as $role) {
                        $code = $role['name'];
                        $role = str_replace('messages_', '', $code);
                        $result[] = [
                            'id' => $code,
                            'title' => Loc::getMessage('BR_BUH_UI_PROMPT_ROLE_' . $role),
                            'name' => $code,
                            'type' => 'html',
                            'isDragEnabled' => false,
                            'editable' => $this->params['EDITABLE'],
                            'showAlways' => true,
                            'hint' => Loc::getMessage('BR_BUH_UI_PROMPT_ROLE_' . $role . '_HINT'),
                        ];
                    }
                    continue 2;
                case 'ADD_SETTINGS':
                case 'RESULT_SETTINGS':
                    if ($this->connector) {
                        $isV2 = $this->connector::isV2Provider();
                        if ($isV2 && $name === 'RESULT_SETTINGS') {
                            continue 2;
                        }

                        $arrSettings = [];
                        if ($name === 'ADD_SETTINGS') {
                            $arrSettings = $this->connector->getAdditionalSettings();
                        } elseif ($name === 'RESULT_SETTINGS') {
                            $arrSettings = $this->connector->getResultProcessingSettings();
                        }
                        foreach ($arrSettings as $setting) {
                            if (!empty($setting['items'])) {
                                foreach ($setting['items'] as $settingItem) {
                                    if ($isV2) {
                                        $code = self::getInputName(['SETTINGS', $settingItem['name']]);
                                    } else {
                                        $code = self::getInputName([
                                            $name,
                                            $setting['name'],
                                            $settingItem['name'],
                                        ]);
                                    }
                                    $result[] = array_merge(
                                        [
                                            'isDragEnabled' => false,
                                            'editable' => $this->params['EDITABLE'],
                                            'showAlways' => true,
                                        ],
                                        $settingItem,
                                        [
                                            'id' => $code,
                                            'name' => $code,
                                        ],
                                    );
                                }
                            }
                        }
                    }
                    continue 2;
            }

            $result[] = $entityField;
        }
        return $result;
    }

    public function getEntityConfig(): array
    {
        $config = [
            [
                'title' => Loc::getMessage('BR_BAH_UI_PROMPT_COMMON'),
                'name' => 'common',
                'type' => 'section',
                'elements' => [
                    ['name' => 'TITLE'],
                    ['name' => 'MODEL_ID'],
                    ['name' => 'DESCRIPTION'],
                ],
                'data' => [
                    'isChangeable' => false,
                    'isRemovable' => false,
                ],
            ],
        ];

        if ($this->params['EDITABLE']) {
//            $promptMessagesMap = [
//                ['name' => 'messages_user']
//            ];
            $promptMessagesMap = [];
            if ($this->connector) {
                $promptMessagesMap = $this->connector->getPromptMessagesMap();
            }

            if ($promptMessagesMap) {
                $config[] = [
                    'title' => Loc::getMessage('BR_BAH_UI_PROMPT_PROMPT'),
                    'name' => 'prompt',
                    'type' => 'section',
                    'elements' => $promptMessagesMap,
                    'data' => [
                        'isChangeable' => false,
                        'isRemovable' => false,
                    ],
                ];
            }

            if ($this->connector) {
                $isV2 = $this->connector::isV2Provider();

                $settingsGroups = $isV2
                    ? ['ADD_SETTINGS']
                    : ['ADD_SETTINGS', 'RESULT_SETTINGS'];

                foreach ($settingsGroups as $name) {
                    $arrSettings = [];
                    if ($name === 'ADD_SETTINGS') {
                        $arrSettings = $this->connector->getAdditionalSettings();
                    } elseif ($name === 'RESULT_SETTINGS') {
                        $arrSettings = $this->connector->getResultProcessingSettings();
                    }

                    foreach ($arrSettings as $setting) {
                        if (!empty($setting['items'])) {
                            $sectionName = $setting['name'] ?? $setting['title'];

                            $config[] = [
                                'title' => $setting['title'],
                                'name' => $sectionName,
                                'type' => 'section',
                                'elements' => array_reduce($setting['items'], function ($carry, $item) use ($setting, $name, $isV2) {
                                    if ($isV2) {
                                        $carry[] = ['name' => self::getInputName(['SETTINGS', $item['name']])];
                                    } else {
                                        $carry[] = ['name' => self::getInputName([
                                            $name,
                                            $setting['name'],
                                            $item['name'],
                                        ])];
                                    }
                                    return $carry;
                                }, []),
                                'data' => [
                                    'isChangeable' => false,
                                    'isRemovable' => false,
                                ],
                            ];
                        }
                    }
                }
            }

        }
        return $config;
    }

    public function getEntityData(bool $reload = false): array
    {
        $entityData = ['ID' => $this->elementId];
        $documentData = $this->getDocumentData($reload);

        $isV2 = $this->connector && $this->connector::isV2Provider();

        if ($documentData) {
            foreach ($documentData as $code => $data) {
                if ($code === 'SETTINGS') {
                    if ($isV2 && is_array($data)) {
                        foreach ($data as $key => $value) {
                            if (str_starts_with($key, 'messages_')) {
                                $entityData[$key] = $value;
                            } elseif (is_array($value)) {
                                foreach (self::flattenArray(['SETTINGS' => [$key => $value]]) as $flatKey => $flatVal) {
                                    $entityData[$flatKey] = $flatVal;
                                }
                            } else {
                                $entityData['SETTINGS___' . $key] = $value;
                            }
                        }
                    } elseif (is_array($data)) {
                        foreach ($data as $key => $value) {
                            $entityData[$key] = $value;
                        }
                    }
                } elseif (in_array($code, ['ADD_SETTINGS', 'RESULT_SETTINGS'])) {
                    if ($isV2) {
                        continue;
                    }
                    if (is_array($data)) {
                        foreach (self::flattenArray([$code => $data]) as $key => $flatData) {
                            $entityData[$key] = $flatData;
                        }
                    }
                } else {
                    $entityData[$code] = $data;
                }
            }
        }
        if ($this->connector && $this->connector->getModelExamples()) {
            $entityData[$this->connector->getExamplesPath()] = $this->connector->getModelExamples();
        }

        if ($this->modelId > 0) {
            $entityData['MODEL_ID'] = $this->modelId;
        }

        return $entityData;
    }

    public function getEntityControllers(): array
    {
        return [
            [
                'name' => 'PROMPT',
                'type' => 'prompt',
                'config' => [
                    'provider' => $this->connector ? $this->connector::getName() : '',
                    'modelId' => $this->modelId,
                ],
            ],
        ];
    }

    /**
     * @throws SystemException
     */
    public function saveAction(&$component, array $data = []): array
    {
        if (empty($data)) {
            $requestData = $component->request->get('data');
            $data = ($requestData && is_array($requestData)) ? $requestData : [];
        }

        $data = self::parseFormData($data);

        $id = (int)($component->arParams['ID'] ?? 0);
        $documentData = $this->getDocumentData();

        $fields = [];

        if (!empty($data['MODEL_ID'])) {
            $fields['MODEL_ID'] = $data['MODEL_ID'];
        }

        $apiProtocol = '';
        $modelId = (int)($fields['MODEL_ID'] ?? $documentData['MODEL_ID'] ?? 0);
        if ($modelId > 0) {
            $modelProfile = ModelProfileTable::query()
                ->where('ID', $modelId)
                ->setSelect(['ID', 'API_PROTOCOL', 'PROVIDER', 'MODEL'])
                ->fetch();
            $apiProtocol = (string)($modelProfile['API_PROTOCOL'] ?? '');
        }

        $isV2 = $this->connector && $this->connector::isV2Provider();

        if ($component->arParams['EDITABLE']) {
            if (!empty($data['TITLE'])) {
                $fields['TITLE'] = $data['TITLE'];
            }

            if (!empty($data['DESCRIPTION'])) {
                $fields['DESCRIPTION'] = $data['DESCRIPTION'];
            }

            if (!$isV2) {
                foreach (['ADD_SETTINGS', 'RESULT_SETTINGS'] as $code) {
                    if (!empty($data[$code])) {
                        if (is_array($data[$code])) {
                            foreach ($data[$code] as $key => $datum) {
                                if (is_array($datum)) {
                                    $documentData[$code][$key] = array_merge(
                                        $documentData[$code][$key] ?? [],
                                        $datum,
                                    );
                                } else {
                                    $documentData[$code][$key] = $datum;
                                }
                            }
                            $fields[$code] = $documentData[$code];
                        } else {
                            $fields[$code] = $data[$code];
                        }
                    }
                }
            }

            $fields['SETTINGS'] = [];
            foreach (['system', 'user', 'taskDescription', 'text'] as $role) {
                $code = 'messages_' . $role;
                if (isset($data[$code])) {
                    $fields['SETTINGS'][$code] = $data[$code];
                }
            }

            if ($isV2 && !empty($data['SETTINGS']) && is_array($data['SETTINGS'])) {
                $fields['SETTINGS'] = array_replace_recursive(
                    $fields['SETTINGS'],
                    self::normalizeV2SettingsInput($data['SETTINGS'])
                );
            }

            if (
                $isV2
                && isset($fields['SETTINGS']['temperature'])
                && (string)($modelProfile['PROVIDER'] ?? '') === YandexConnector::getName()
            ) {
                $fields['SETTINGS']['temperature'] = YandexConnector::normalizeTemperatureByModel(
                    (string)($modelProfile['MODEL'] ?? ''),
                    $fields['SETTINGS']['temperature']
                );
            }

            if (!empty($fields['SETTINGS'])) {
                $baseSettings = ['messages_system' => '', 'messages_user' => ''];
                $storedSettings = is_array($documentData['SETTINGS']) ? $documentData['SETTINGS'] : [];
                $fields['SETTINGS'] = array_replace_recursive(
                    $baseSettings,
                    $storedSettings,
                    $fields['SETTINGS'],
                );
                if ($isV2) {
                    self::trimSettingsRecursive($fields['SETTINGS']);
                } else {
                    TrimArr($fields['SETTINGS']);
                }
            } else {
                unset($fields['SETTINGS']);
            }

            if ($isV2) {
                $fields['ADD_SETTINGS'] = null;
                $fields['RESULT_SETTINGS'] = null;
            }
        }

        $fields = Helpers\UiForm::filterEmptyElements($fields);

        $response = [];

        if ($id > 0 && !$data['COPY_MODE']) {
            $result = PromptTable::update($id, $fields);
        } else {
            $result = PromptTable::add($fields);
            if ($result->isSuccess()) {
                $id = $result->getId();
                $response['REDIRECT_URL'] = $component->getDetailComponentPath($id);
            }
        }

        if ($result->isSuccess()) {
            $response += [
                'ENTITY_ID' => $id,
                'ENTITY_DATA' => $this->convertEntityDataToForm($this->getEntityData(true)),
            ];
        } else {
            throw new SystemException(implode('<br>', $result->getErrorMessages()));
        }

        return $response;
    }

    private static function trimSettingsRecursive(array &$arr): void
    {
        foreach ($arr as $key => &$value) {
            if (is_array($value)) {
                self::trimSettingsRecursive($value);
                if ($value === []) {
                    unset($arr[$key]);
                }
            } elseif (is_string($value) && trim($value) === '') {
                unset($arr[$key]);
            }
        }
        unset($value);
    }

    private static function normalizeV2SettingsInput(array $settings): array
    {
        foreach ($settings as $key => $value) {
            if (!is_string($key) || !str_ends_with($key, '_text')) {
                continue;
            }

            $baseKey = mb_substr($key, 0, -5);
            if ($baseKey === '') {
                continue;
            }

            if (!array_key_exists($baseKey, $settings)) {
                $settings[$baseKey] = $value;
            }

            unset($settings[$key]);
        }

        return $settings;
    }
}
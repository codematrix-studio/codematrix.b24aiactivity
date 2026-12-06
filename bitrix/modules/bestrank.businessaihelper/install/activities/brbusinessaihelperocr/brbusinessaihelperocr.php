<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Bizproc\FieldType;
use Bitrix\Bizproc\SchedulerEventTable;
use Bitrix\Main\SystemException;
use Bitrix\Main\Localization\Loc;
use \Bitrix\Bizproc\Activity;
use Bestrank\BusinessAiHelper\Helpers\Prompts;
use Bestrank\BusinessAiHelper\Helpers\ModelProfile;
use Bestrank\BusinessAiHelper\Connector;
use Bitrix\Bizproc;
use Bitrix\Disk\File;
use Bitrix\Main\Application;
use Bestrank\BusinessAiHelper\OCR\OCR;
use Bestrank\BusinessAiHelper\Service\FileSourceResolver;

class CBPBrBusinessAiHelperOCR
    extends Activity\BaseActivity
    implements IBPEventActivity, IBPActivityExternalEventListener
{
    protected static $requiredModules = ['bestrank.businessaihelper', 'disk'];
    protected const CLOUD_PROVIDER_NAME = 'cloud';
    protected const CLOUD_LANGUAGES = ['rus','eng','deu','fra','spa','ita','por','nld'];
    public function __construct($name)
    {
        parent::__construct($name);
        $this->arProperties = [
            "Title" => null,
            "Provider" => null,
            "Sources" => null,
            "Language" => null,
            "FileType" => null,
            "ResultFields" => [],


            "ModelParams" => null,
            "PromptParams" => null,
        ];
    }


    protected function reInitialize()
    {
        parent::reInitialize();

        $this->ResultFields = [];
        $this->Provider = null;
        $this->Sources = null;
        $this->Language = null;
        $this->FileType = null;

        $this->ModelParams = null;
        $this->PromptParams = null;

    }

    public function Execute()
    {
        try {
            if (!self::checkModules()) {
                throw new SystemException(Loc::getMessage('BAH_OCR_ERROR_MODULE_LOAD'));
            }
            $pp = $this->PromptParams ?? [];
            $this->setPropertiesTypes(self::buildResultFieldsTypesMap(
                (string)$this->Provider,
                (int)($pp['PromptId'] ?? 0)
            ));
            $sources = $this->Sources;

            if (empty($sources)) {
                throw new SystemException(Loc::getMessage('BAH_OCR_FILE_IDS_EMPTY_ERROR'));
            }
            if (!is_array($sources))
                $sources = [$sources];
            else if ($this->Provider !== Connector\Perplexity::getName() && count($sources)>1)
                throw new SystemException(Loc::getMessage('BAH_OCR_FILE_IDS_TOO_MANY_ERROR',["#PROVIDER#"=>$this->Provider]));
            if ($this->Provider == self::CLOUD_PROVIDER_NAME) {
                if (!in_array($this->Language,self::CLOUD_LANGUAGES)){
                    throw new SystemException(Loc::getMessage('BAH_OCR_LANGUAGE_ERROR',['#LANG#'=>$this->Language]));
                }
                OCR::addOCRJob(
                    workflowInstanceActivity: $this->workflow->getInstanceId() . '-' . $this->name,
                    language: $this->Language,
                    sourceType: $this->FileType ?? '',
                    sources: $sources ?? []
                );
            } else {

                $promptParams = $this->PromptParams ?? [];
                if ($promptParams) {
                    $promptId = (int)$promptParams['PromptId'];
                    if (empty($promptId)) {
                        throw new SystemException(Loc::getMessage('BAH_OCR_ERROR_PROMPT_NOT_FOUND'));
                    }

                    $prompt = Prompts::getPromptById($promptId);

                    if (empty($prompt)) {
                        throw new SystemException(Loc::getMessage('BAH_OCR_ERROR_PROMPT_NOT_FOUND'));
                    }
                    $modelId = (int)$prompt['MODEL_ID'];
                    $connector = Connector\Connector::getConnector(
                        $modelId,
                        $prompt['ID'],
                    );
                } else {
                    $promptParams = $this->ModelParams ?? [];
                    $modelId = (int)$promptParams['ModelId'];
                    unset($promptParams['ModelId']);
                    $connector = Connector\Connector::getConnector(
                        $modelId,
                        0,
                    );
                }

                if ($this->FileType === 'link') {
                    $promptParams['Sources'] = [];
                    foreach ($sources as $source) {
                        if (!$source)
                            throw new SystemException(Loc::getMessage('BAH_OCR_FILE_IDS_EMPTY_ERROR'));
                        if ($connector->isSupportedImageLink($source, $error)) {
                            if (strtolower(substr($source, -3)) == 'pdf') {
                                $promptParams['Sources'][] = [
                                    'file' => $source,
                                    'url_type' => 'file_url',
                                ];

                            } else {
                                $promptParams['Sources'][] = [
                                    'file' => $source,
                                    'url_type' => 'image_url',
                                ];
                            }
                        } else {
                            throw new SystemException($error);
                        }
                    }
                } else {
                    $filesInfo = self::getFilesInfo($sources, $this->FileType);
                    foreach ($filesInfo as $fileInfo) {
                        if (!$connector->isSupportedImageFile($fileInfo, $error))
                            throw new SystemException($error);
                    }
                    $promptParams['Sources'] = $connector->prepareImagesToSend($filesInfo);
                }

                $requestBody = $connector->getRequestBody($promptParams);
                $requestBody = \Bitrix\Main\Web\Json::encode($connector->getPostData($requestBody), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

                $result = \Bestrank\BusinessAiHelper\Model\HistoryTable::add([
                    'PROMPT_ID' => $prompt['ID'] ?? 0,
                    'MODEL_ID' => $modelId,
                    'REQUEST_TEXT' => $requestBody,
                    'CREATED_BY_ID' => \Bestrank\BusinessAiHelper\Helper\UserDisplay::resolveHistoryCreatedByUserId(
                        $this->getWorkflowInstanceId(),
                    ),
                    'ENDPOINT' => $connector->getURL()
                ]);

                if (!$result->isSuccess()) {
                    throw new SystemException($result->getErrors());
                }
                $resultId = $result->getId();
                \Bestrank\BusinessAiHelper\Request\Request::addToSend($resultId);
                $resultFields["ResultId"] = $resultId;
                $this->ResultFields = $resultFields;
            }
            $this->Subscribe($this);
            $providerNames = self::getProvidersList();
            $this->WriteToTrackingService(Loc::getMessage('BAH_OCR_ANSWER_WAITING', ['#PROVIDER#' => $providerNames[$this->Provider]]));
            return CBPActivityExecutionStatus::Executing;
        } catch (\Exception|\Error $e) {
            $errorMessage = trim((string)$e->getMessage());
            if ($errorMessage === '') {
                $errorMessage = Loc::getMessage('BAH_OCR_UNKNOWN_EXECUTE_ERROR');
            }
            $resultFields['ExecuteError'] = $errorMessage;
            $this->ResultFields = $resultFields;
            $this->SetProperties($resultFields);
            $this->WriteToTrackingService($errorMessage, 0, CBPTrackingType::Report);
            return CBPActivityExecutionStatus::Closed;
        }
    }

    public static function getPropertiesDialog(
        $documentType,
        $activityName,
        $workflowTemplate,
        $workflowParameters,
        $workflowVariables,
        $currentValues = null,
        $formName = '',
        $popupWindow = null,
        $siteId = '',
    )
    {
        if (!self::checkModules()) {
            return false;
        }

        if (is_null($currentValues)) {
            $currentActivity = &CBPWorkflowTemplateLoader::FindActivityByName($workflowTemplate, $activityName);
            if (is_array($currentActivity["Properties"])) {
                $currentValues = $currentActivity["Properties"];
            }
        }

        $dialog = new Activity\PropertiesDialog(self::getFileName(), [
            'documentType' => $documentType,
            'activityName' => $activityName,
            'workflowTemplate' => $workflowTemplate,
            'workflowParameters' => $workflowParameters,
            'workflowVariables' => $workflowVariables,
            'currentValues' => $currentValues,
            'formName' => $formName,
            'siteId' => $siteId,
        ]);

        $runtimeData = [
            "renderPromptLink" => ""
        ];
        $runtimeData["renderPromptLink"] = self::getPromptLinkRender(
            $currentValues['PromptParams']['PromptId']
        );
        $dialog->setRuntimeData($runtimeData);
        $dialog->setMap(self::getPropertiesDialogMap($dialog));

        return $dialog;
    }

    public static function getPropertiesDialogValues(
        $documentType,
        $activityName,
        &$workflowTemplate,
        &$workflowParameters,
        &$workflowVariables,
        $currentValues,
        &$errors,
    ): bool
    {
        if (!parent::getPropertiesDialogValues(
            $documentType,
            $activityName,
            $workflowTemplate,
            $workflowParameters,
            $workflowVariables,
            $currentValues,
            $errors,
        )) {
            return false;
        }

        $currentActivity = &\CBPWorkflowTemplateLoader::FindActivityByName(
            $workflowTemplate,
            $activityName,
        );

        $promptId = (int)$currentActivity['Properties']['PromptId'];
        $currentActivity['Properties']['ResultFields'] = self::buildResultFieldsTypesMap(
            (string)$currentActivity['Properties']['Provider'],
            $promptId
        );
        if ($promptId) {
            $promptParams = $currentActivity['Properties'];
            $currentActivity['Properties']['PromptParams'] = $promptParams;
        }

        $modelId = (int)$currentActivity['Properties']['ModelId'];
        if ($modelId) {
            $connectorProfile = Connector\Connector::getConnector(
                $modelId,
                0
            );

            foreach ($connectorProfile->getActivitySettings() as $fieldName => $fieldValue) {
                $modelParams[$fieldName] = $currentActivity['Properties'][$fieldName];
            }
            $modelParams['ModelId'] = $modelId;
            $currentActivity['Properties']['ModelParams'] = $modelParams;
        }


        $arErrors = self::ValidateProperties($currentActivity['Properties'], new CBPWorkflowTemplateUser(CBPWorkflowTemplateUser::CurrentUser));
        if (count($arErrors) > 0) {
            return false;
        }
        return true;
    }

    protected static function buildResultFieldsTypesMap(string $provider, int $promptId): array
    {
        $map = [
            'Result' => [
                'Name' => Loc::getMessage('BAH_OCR_RESULT'),
                'Type' => 'string'
            ],
            'ExecuteError' => [
                'Name' => Loc::getMessage('BAH_OCR_EXECUTE_ERROR'),
                'Type' => 'string'
            ],
        ];
        if ($provider !== self::CLOUD_PROVIDER_NAME) {
            $map['ResultId'] = [
                'Name' => Loc::getMessage('BAH_OCR_RESULT_ID'),
                'Type' => 'string'
            ];
        }
        if ($promptId > 0) {
            $prompt = Prompts::getPromptById($promptId);
            if (!empty($prompt)) {
                $connectorProfile = Connector\Connector::getConnector(
                    $prompt['MODEL_ID'],
                    $prompt['ID']
                );
                foreach ($connectorProfile->getAdditionalResult() as $fieldName => $fieldValue) {
                    $map[$fieldName] = $fieldValue;
                }
            }
        }

        return $map;
    }

    public static function ValidateProperties($arProperties = [], CBPWorkflowTemplateUser $user = null)
    {
        $arErrors = [];
        if (!self::checkModules()) {
            return false;
        }
        if ($arProperties["Provider"] !== self::CLOUD_PROVIDER_NAME && $arProperties["Provider"] !== Connector\YandexVisionOCR::getName() && !$arProperties["PromptId"]) {
            $arErrors[] = [
                "code" => "PromptEmpty",
                "message" => Loc::getMessage("BAH_OCR_ERROR_PROMPT_EMPTY")
            ];
        } elseif ($arProperties["Provider"] == Connector\YandexVisionOCR::getName() && !$arProperties["ModelId"]) {
            $arErrors[] = [
                "code" => "ModelEmpty",
                "message" => Loc::getMessage("BAH_OCR_ERROR_MODEL_EMPTY")
            ];
        } elseif ($arProperties["Provider"] == self::CLOUD_PROVIDER_NAME && !$arProperties["Language"] ){
            $arErrors[] = [
                "code" => "LanguageEmpty",
                "message" => Loc::getMessage("BAH_OCR_ERROR_LANGUAGE_EMPTY")
            ];
        }

        if (($arProperties['FileType'] === "file" || $arProperties['FileType'] === "disk") && !empty($arProperties['Sources'])) {

            if (is_array($arProperties['Sources'])) {
                $sources = $arProperties['Sources'];
            } else {
                $sources[] = $arProperties['Sources'];
            }
            foreach ($sources as $source) {
                if (substr(trim($source), 0, 2) !== "{=" && !(int)$source) {
                    $arErrors[] = [
                        "code" => "FileSourceWrong",
                        "message" => Loc::getMessage("BAH_OCR_ERROR_FILE_SOURCE_WRONG")
                    ];
                }
            }
        }

        return array_merge($arErrors, parent::ValidateProperties($arProperties, $user));
    }


    public static function getAjaxResponse($request): string
    {
        if (!self::checkModules()) {
            return "";
        }

        switch ($request['ajaxAction']) {
            case 'getProviderParams':
                $dialog = new Activity\PropertiesDialog(__FILE__, [
                    'documentType' => $request['document_type'],
                    'activityName' => $request['activity'],
                    'workflowTemplate' => $request['workflowTemplate'],
                    'formName' => $request['formName'],
                    'siteId' => $request['site_id'],
                ]);
                $map = self::getProviderParamsMap($request['providerId']);
                return self::renderProviderParams($dialog, $map);
            case 'getPromptParams':
                $dialog = new Activity\PropertiesDialog(__FILE__, [
                    'documentType' => $request['document_type'],
                    'activityName' => $request['activity'],
                    'workflowTemplate' => $request['workflowTemplate'],
                    'formName' => $request['formName'],
                    'siteId' => $request['site_id'],
                ]);
                return self::renderPromptParams($dialog, (int)$request['promptId']);
            case 'getPromptLink':
                return static::getPromptLinkRender(
                    $request['promptId']
                );
            case 'getModelParams':
                $dialog = new Activity\PropertiesDialog(__FILE__, [
                    'documentType' => $request['document_type'],
                    'activityName' => $request['activity'],
                    'workflowTemplate' => $request['workflowTemplate'],
                    'formName' => $request['formName'],
                    'siteId' => $request['site_id'],
                ]);
                return self::renderModelParams($dialog, (int)$request['modelId']);
            default:
                return "";
        }
    }


    private static function getProvidersList(): array
    {
        $result = [self::CLOUD_PROVIDER_NAME => Loc::getMessage('BAH_OCR_CLOUD_OCR')];
        $imageModels = Connector\Connector::getAvailableImageProviders();
        $result = array_replace($result, $imageModels);
        return $result;
    }

    private static function getProviderParamsMap($provider = '', $fileType = '', $promptId = '', $modelId = ''): array
    {
        $providers = self::getProvidersList();
        $fileTypeList = [
            'file' => Loc::getMessage('BAH_OCR_FILE_TYPE_FILE'),
            'disk' => Loc::getMessage('BAH_OCR_FILE_TYPE_DISK')
        ];

        $additionalProviderMap = [];
        $isSourcesMulty = false;

        switch ($provider) :
            case  null:
            case self::CLOUD_PROVIDER_NAME:
                $additionalProviderMap = [
                    'Language' => [
                        'Name' => Loc::getMessage('BAH_OCR_LANGUAGE_ID'),
                        'FieldName' => 'Language',
                        'Type' => FieldType::SELECT,
                        'Options' => [
                            "eng" => Loc::getMessage('BAH_OCR_CLOUD_ENG'),
                            "rus" => Loc::getMessage('BAH_OCR_CLOUD_RUS'),
                            "deu" => Loc::getMessage('BAH_OCR_CLOUD_DEU'),
                            "fra" => Loc::getMessage('BAH_OCR_CLOUD_FRA'),
                            "spa" => Loc::getMessage('BAH_OCR_CLOUD_SPA'),
                            "ita" => Loc::getMessage('BAH_OCR_CLOUD_ITA'),
                            "por" => Loc::getMessage('BAH_OCR_CLOUD_POR'),
                            "nld" => Loc::getMessage('BAH_OCR_CLOUD_NLD'),
                            "chi" => Loc::getMessage('BAH_OCR_CLOUD_CHI'),
                            "zho" => Loc::getMessage('BAH_OCR_CLOUD_ZHO'),
                        ],
                        'AllowSelection' => true,
                    ]
                ];
                break;
            case 'Perplexity':
                // $isSourcesMulty = true; // оставил если решим вернуть множественность фалов и ссылок для отправки
                $sourceTitle = Loc::getMessage('BAH_OCR_FILE_ID');
                $fileTypeList['link'] = Loc::getMessage('BAH_OCR_FILE_TYPE_LINK');
                if ($fileType == 'link') {
                    $sourceTitle = Loc::getMessage('BAH_OCR_LINK');
                }

                $imageModelProfiles = ModelProfile::getModelProfilesByProvider($provider);
                $imageModelProfileIds = array_keys($imageModelProfiles);
                $imagePrompts = Prompts::getPromptsByModels($imageModelProfileIds);
                $promptOptions = [];

                foreach ($imagePrompts as $prompt) {
                    $promptOptions[$prompt['ID']] = $prompt['TITLE'];
                }
                $additionalProviderMap = [
                    'PromptId' => [
                        'Name' => Loc::getMessage('BAH_OCR_PROMPT_ID'),
                        'FieldName' => 'PromptId',
                        'Type' => FieldType::SELECT,
                        'Options' => $promptOptions,
                        'Required' => true,
                    ]
                ];

                if ($promptId) {
                    $promptParams = self::getPromptParams($promptId);
                    $additionalProviderMap = array_merge($additionalProviderMap, $promptParams);
                }
                break;
            case 'YandexVisionOCR':
                $imageModelProfiles = ModelProfile::getModelProfilesByProvider($provider);
                $additionalProviderMap = [
                    'ModelId' => [
                        'Name' => Loc::getMessage('BAH_OCR_MODEL_ID'),
                        'FieldName' => 'ModelId',
                        'Type' => FieldType::SELECT,
                        'Options' => $imageModelProfiles,
                        'Required' => true,
                    ]
                ];

                if ($modelId) {

                    $ModelParams = self::getModelParams($modelId);
                    $additionalProviderMap = array_merge($additionalProviderMap, $ModelParams);
                }

                break;
            default:


        endswitch;


        $map = [
            "Provider" => [
                'Name' => Loc::getMessage('BAH_OCR_PROVIDER_TITLE'),
                'FieldName' => 'Provider',
                'Type' => FieldType::SELECT,
                'Options' => $providers,
                'Settings' => [
                    'ShowEmptyValue' => false,
                ],
                'AllowSelection' => false,
                'Required' => true,
            ],
            "FileType" => [
                'Name' => Loc::getMessage('BAH_OCR_FILE_TYPE'),
                'FieldName' => 'FileType',
                'Type' => FieldType::SELECT,
                'Options' => $fileTypeList,
                'Settings' => [
                    'ShowEmptyValue' => false
                ],
                'AllowSelection' => false,
                'Required' => true,
            ],
            'Sources' => [
                'Name' => $sourceTitle ?? Loc::getMessage('BAH_OCR_FILE_ID'),
                'FieldName' => 'Sources',
                'Type' => Bizproc\FieldType::STRING,
//                'Type' => FieldType::FILE,
//                'Type' => FieldType::INT,
                'AllowSelection' => true,
                'Required' => true,
                'Multiple' => $isSourcesMulty,
            ],
        ];
        $map = array_merge($map, $additionalProviderMap);

        return $map;
    }

    public static function getPropertiesDialogMap(?Activity\PropertiesDialog $dialog = null): array
    {
        $map = [];
        if (!self::checkModules()) {
            return $map;
        }

        if (!is_null($dialog)) {
            $selectedProvider = $dialog->getCurrentValue('Provider');
            $selectedFileType = $dialog->getCurrentValue('FileType');
            $selectedPrompt = $dialog->getCurrentValue('PromptId');
            $selectedModel = $dialog->getCurrentValue('ModelId');
        }

        $map = self::getProviderParamsMap($selectedProvider, $selectedFileType, $selectedPrompt, $selectedModel);

        return $map;
    }

    public static function renderPromptParams($dialog, $promptId = null): string
    {
        if (!$promptId) {
            return "";
        }
        $params = self::getPromptParams($promptId);
        $dialog->setMap($params);
        ob_start();
        foreach ($dialog->getMap() as $field): ?>
            <tr>
                <td style="text-align: right; width: 40%">
                    <?= ($field["Required"])
                        ? "<span class=\"adm-required-field\">" . htmlspecialcharsbx($field["Name"]) . "</span>"
                        : htmlspecialcharsbx($field["Name"]) ?>:
                </td>
                <td style="width: 60%">
                    <?php
                    $filedType = $dialog->getFieldTypeObject($field);
                    echo $filedType->renderControl([
                        'Form' => $dialog->getFormName(),
                        'Field' => $field['FieldName'],
                    ], $dialog->getCurrentValue($field['FieldName']), $field['AllowSelection'], FieldType::RENDER_MODE_DESIGNER);
                    ?>
                </td>
            </tr>
        <?php
        endforeach;
        return ob_get_clean();
    }

    public static function renderModelParams($dialog, $modelId = null): string
    {
        if (!$modelId) {
            return "";
        }
        $params = self::getModelParams($modelId);
        $dialog->setMap($params);
        ob_start();
        foreach ($dialog->getMap() as $field): ?>
            <tr>
                <td style="text-align: right; width: 40%">
                    <?= ($field["Required"])
                        ? "<span class=\"adm-required-field\">" . htmlspecialcharsbx($field["Name"]) . "</span>"
                        : htmlspecialcharsbx($field["Name"]) ?>:
                </td>
                <td style="width: 60%">
                    <?php
                    $filedType = $dialog->getFieldTypeObject($field);
                    echo $filedType->renderControl([
                        'Form' => $dialog->getFormName(),
                        'Field' => $field['FieldName'],
                    ], $dialog->getCurrentValue($field['FieldName']), $field['AllowSelection'], FieldType::RENDER_MODE_DESIGNER);
                    ?>
                </td>
            </tr>
        <?php
        endforeach;
        return ob_get_clean();
    }

    public static function renderProviderParams($dialog, array $map): string
    {

        $dialog->setMap($map);
        ob_start();
        foreach ($dialog->getMap() as $field):
            if ($field["FieldName"] == 'Provider')
                continue;
            ?>

            <tr>
                <td style="text-align: right; width: 40%" class="adm-detail-content-cell-l">
                    <?= ($field["Required"])
                        ? "<span " . (($field['FieldName'] == 'Sources') ? 'id=sourceTitle' : '') . " class=\"adm-required-field\">" . htmlspecialcharsbx($field["Name"]) . "</span>"
                        : htmlspecialcharsbx($field["Name"]) ?>:
                </td>
                <td style="width: 60%" class="adm-detail-content-cell-r">
                    <?php
                    $filedType = $dialog->getFieldTypeObject($field);
                    echo $filedType->renderControl([
                        'Form' => $dialog->getFormName(),
                        'Field' => $field['FieldName'],
                    ], $dialog->getCurrentValue($field['FieldName']), $field['AllowSelection'], FieldType::RENDER_MODE_DESIGNER);
                    ?>
                </td>
            </tr>

        <?php
        endforeach;
        return ob_get_clean();
    }

    protected static function getPromptParams(int $promptId = null): array
    {
        if (!$promptId) {
            return [];
        }
        $prompt = Prompts::getPromptById($promptId);

        if (empty($prompt)) {
            return [];
        }

        $promptParams = [];
        $variableKeys = ['user'];
        foreach ($prompt['SETTINGS'] as $key => $value) {
            $key = explode('_', $key);
            if (in_array($key[1], $variableKeys)) {
                $roleUser = $value;
                preg_match_all('/#([^#]+)#/', $roleUser, $matches);
                $roleUserParams = array_unique($matches[1]);

                foreach ($roleUserParams as $param) {
                    $promptParams['PromptParam_' . $param] = [
                        'FieldName' => 'PromptParam_' . $param,
                        'Name' => $param,
                        'Type' => FieldType::STRING,
                        'Required' => true,
                        'AllowSelection' => true,
                    ];
                }
            }
        }

        return $promptParams;
    }

    protected static function getModelParams(int $modelId = null): array
    {
        if (!$modelId) {
            return [];
        }
        $connectorProfile = Connector\Connector::getConnector(
            $modelId,
            0
        );
        $modelParams = $connectorProfile->getActivitySettings();

        return $modelParams;
    }

    protected
    static function getPromptLinkRender($promptId)
    {
        $promptId = (int)$promptId;
        if ($promptId > 0) {
            $prompt = Prompts::getPromptById($promptId);
            $title = htmlspecialcharsbx((string)($prompt['TITLE'] ?? ''));
            $url = '<a target="_blank" href="/bitrix/admin/bestrank_businessaihelper_prompt.php?ID=' . $promptId . '">' . $title . '</a>';
        } else {
            $url = '<a target="_blank" href="/bitrix/admin/bestrank_businessaihelper_prompt.php?ID=0">'
                . htmlspecialcharsbx((string)Loc::getMessage('BAH_OCR_CREATE_PROMPT_TITLE')) . '</a>';
        }
        ob_start(); ?>
        <tr>
            <td style="text-align: right; width: 40%">
            </td>
            <td style="width: 60%;">
                <?= $url ?>
            </td>
        </tr>
        <?
        return ob_get_clean();
    }

    protected
    static function getFileName(): string
    {
        return __FILE__;
    }

    public
    function subscribe(IBPActivityExternalEventListener $eventHandler): void
    {
        if ($eventHandler == null) {
            throw new SystemException("eventHandler");
        }

        if ($this->Provider == self::CLOUD_PROVIDER_NAME) {
            $this->SubscribeOnEvent(
                $this->workflow->GetInstanceId(),
                $this->name,
                "bestrank.businessaihelper",
                "OnAfterOCRRequest",
                $this->workflow->getInstanceId() . '-' . $this->name,
            );
        } else {
            $this->SubscribeOnEvent(
                $this->workflow->GetInstanceId(),
                $this->name,
                "bestrank.businessaihelper",
                "OnAfterRequest",
                $this->ResultFields['ResultId'],
            );
        }

        $this->workflow->AddEventHandler($this->name, $eventHandler);
    }

    private
    function subscribeOnEvent($workflowId, $eventHandlerName, $eventModule, $eventName, $entityId = null): void
    {
        if (!SchedulerEventTable::isSubscribed($workflowId, $eventHandlerName, $eventModule, $eventName, $entityId)) {
            SchedulerEventTable::add([
                'WORKFLOW_ID' => (string)$workflowId,
                'HANDLER' => (string)$eventHandlerName,
                'EVENT_MODULE' => (string)$eventModule,
                'EVENT_TYPE' => (string)$eventName,
                'ENTITY_ID' => (string)$entityId,
            ]);
        }
    }

    public
    function unsubscribe(IBPActivityExternalEventListener $eventHandler): void
    {
        if ($eventHandler == null) {
            throw new SystemException("eventHandler");
        }
        if ($this->Provider == self::CLOUD_PROVIDER_NAME) {
            $this->UnSubscribeOnEvent(
                $this->workflow->GetInstanceId(),
                $this->name,
                "bestrank.businessaihelper",
                "OnAfterOCRRequest",
                $this->workflow->getInstanceId() . '-' . $this->name,
            );
        } else {
            $this->UnSubscribeOnEvent(
                $this->workflow->GetInstanceId(),
                $this->name,
                "bestrank.businessaihelper",
                "OnAfterRequest",
                $this->ResultFields['ResultId'],
            );
        }
        $this->workflow->RemoveEventHandler($this->name, $eventHandler);

        if (!self::checkModules()) {
            throw new SystemException(Loc::getMessage('BAH_OCR_ERROR_MODULE_LOAD'));
        }
        \Bestrank\BusinessAiHelper\Request\Request::removeToSend((int)$this->ResultFields['ResultId']);

    }

    private
    function unSubscribeOnEvent(
        $workflowId,
        $eventHandlerName,
        $eventModule,
        $eventName,
        $entityId = null,
    ): void
    {
        SchedulerEventTable::deleteBySubscription($workflowId, $eventHandlerName, $eventModule, $eventName, $entityId);
    }

    public
    function onExternalEvent($arEventParameters = []): void
    {
        if ($this->executionStatus != CBPActivityExecutionStatus::Closed) {
            $eventEntityId = (string)($arEventParameters[0] ?? '');
            if ($this->Provider == self::CLOUD_PROVIDER_NAME) {
                if ($this->workflow->getInstanceId() . '-' . $this->name !== $eventEntityId) {
                    return;
                }
            } elseif ((string)($this->arProperties['ResultFields']['ResultId'] ?? '') !== $eventEntityId) {
                return;
            }

            if ($arEventParameters[1]) {

                if ($this->ResultToArray) {
                    try {
                        $arEventParameters[2] = \Bitrix\Main\Web\Json::decode($arEventParameters[2]);
                    } catch (Exception|Error $exception) {

                    }
                }
                if ($this->Provider != self::CLOUD_PROVIDER_NAME) {
                    $resultFields['ResultId'] = $arEventParameters[0];
                }
                $resultFields['Result'] = $arEventParameters[2];
                if (isset($arEventParameters[4]) && is_array($arEventParameters[4]) && $arEventParameters[4]) {
                    foreach ($arEventParameters[4] as $additionalTitle => $additionalResult) {
                        $resultFields[$additionalTitle] = $additionalResult;
                    }
                }
            } else {
                if ($this->Provider != self::CLOUD_PROVIDER_NAME) {
                    $resultFields['ResultId'] = $arEventParameters[0];
                }
                $errorMessage = trim((string)($arEventParameters[2] ?? ''));
                if ($errorMessage === '') {
                    $errorMessage = Loc::getMessage('BAH_OCR_UNKNOWN_EXECUTE_ERROR');
                }
                $resultFields['ExecuteError'] = $errorMessage;
                $this->WriteToTrackingService($errorMessage, 0, CBPTrackingType::Report);
            }
            $this->ResultFields = $resultFields;
            $this->SetProperties($resultFields);
            $this->unsubscribe($this);
            $this->workflow->closeActivity($this);
        }
    }

    public
    function cancel()
    {
        $this->unsubscribe($this);
        return parent::cancel();
    }

    protected
    static function getFilesInfo(array $sources, string $sourceType): array
    {
        $result = [];
        foreach ($sources as $fileId) {
            if (!$fileId) {
                throw new \Exception(Loc::getMessage('BAH_OCR_FILE_IDS_EMPTY_ERROR'));
            }

            try {
                $fileInfo = FileSourceResolver::resolveForOcr((int)$fileId, $sourceType);
            } catch (\Throwable $e) {
                throw new \Exception($e->getMessage(), 0, $e);
            }

            $result[] = [
                'path' => $fileInfo['path'],
                'file_type' => $fileInfo['file_type'],
                'height' => $fileInfo['height'],
                'width' => $fileInfo['width'],
                'size' => $fileInfo['size'],
                'name' => $fileInfo['name'],
                'ext' => $fileInfo['ext'],
            ];
        }

        return $result;
    }

}
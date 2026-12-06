<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Bizproc\SchedulerEventTable;
use Bitrix\Main\SystemException;
use Bitrix\Main\Localization\Loc;
use \Bitrix\Bizproc\Activity;
use Bestrank\BusinessAiHelper\Helpers\Prompts;

class CBPBrBusinessAiHelperSend
    extends Activity\BaseActivity
    implements IBPEventActivity, IBPActivityExternalEventListener
{
    protected static $requiredModules = ['bestrank.businessaihelper'];

    public function __construct($name)
    {
        parent::__construct($name);
        $this->arProperties = [
            "Title" => null,
            "ResultFields" => [],

            "PromptParams" => null,
            "ResultToArray" => null,
        ];
    }

    protected function reInitialize()
    {
        parent::reInitialize();

        $this->ResultFields = [];
        $this->PromptParams = null;
        $this->ResultToArray = null;
    }

    public function Execute()
    {
        try {
            if (!self::checkModules()) {
                throw new SystemException(Loc::getMessage('BAH_S_ERROR_MODULE_LOAD'));
            }

            $promptParams = $this->PromptParams ?? [];
            $promptId = (int)$promptParams['PromptId'];
            if (empty($promptId)) {
                throw new SystemException(Loc::getMessage('BAH_S_ERROR_PROMPT_NOT_FOUND'));
            }

            $prompt = Prompts::getPromptById($promptId);

            if (empty($prompt)) {
                throw new SystemException(Loc::getMessage('BAH_S_ERROR_PROMPT_NOT_FOUND'));
            }

            $this->setPropertiesTypes(self::buildResultFieldsTypesMapFromPrompt($prompt));

            $connector = \Bestrank\BusinessAiHelper\Connector\Connector::getConnector(
                $prompt['MODEL_ID'],
                $prompt['ID'],
            );

            foreach ($promptParams as $paramKey => $paramValue) {
                if (strpos($paramKey, 'PromptParam_') === 0 && trim((string)$paramValue) === '') {
                    $paramName = substr($paramKey, strlen('PromptParam_'));
                    $resultFields['ExecuteError'] = Loc::getMessage('BAH_S_ERROR_PROMPT_PARAM_EMPTY', ['#PARAM#' => $paramName]);
                    $this->ResultFields = $resultFields;
                    $this->SetProperties($resultFields);
                    return CBPActivityExecutionStatus::Closed;
                }
            }

            $requestBody = $connector->getRequestBody($promptParams);
            $messages = $requestBody['messages'] ?? $requestBody['input'] ?? [];
            $userMessageIsNotEmpty = false;
            foreach ($messages as $message) {
                if (($message['role'] == 'user' || $message['role'] == 'ROLE_USER') && ($message['text'] ?? $message['content'] ?? '')) {
                    $userMessageIsNotEmpty = true;
                }
            }
            if (!$userMessageIsNotEmpty) {
                $resultFields['ExecuteError'] = Loc::getMessage('BAH_S_ERROR_USER_MESSAGE_IS_EMPTY');
                $this->ResultFields = $resultFields;
                $this->SetProperties($resultFields);
                return CBPActivityExecutionStatus::Closed;
            }

            $requestBody = \Bitrix\Main\Web\Json::encode($connector->getPostData($requestBody));
            $result = \Bestrank\BusinessAiHelper\Model\HistoryTable::add([
                'PROMPT_ID' => $prompt['ID'],
                'MODEL_ID' => $prompt['MODEL_ID'],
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
            $this->Subscribe($this);
            $this->WriteToTrackingService(Loc::getMessage(' BAH_S_ANSWER_WAITING'));
            return CBPActivityExecutionStatus::Executing;
        } catch (\Exception|\Error $e) {
            $resultFields['ExecuteError'] = $e->getMessage();
            $this->ResultFields = $resultFields;
            $this->SetProperties($resultFields);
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
        $promptForMap = $promptId ? Prompts::getPromptById($promptId) : null;
        $currentActivity['Properties']['ResultFields'] = self::buildResultFieldsTypesMapFromPrompt($promptForMap);

        $currentActivity['Properties']['PromptParams'] = $currentActivity['Properties'];

        return true;
    }

    protected static function buildResultFieldsTypesMapFromPrompt(?array $prompt): array
    {
        $map = [
            'ResultId' => [
            'Name' => Loc::getMessage('BAH_S_RESULT_ID'),
            'Type' => 'string'
            ],
            'Result' => [
            'Name' => Loc::getMessage('BAH_S_RESULT'),
            'Type' => 'string'
            ],
        ];
        if (!empty($prompt)) {
        $connectorProfile = \Bestrank\BusinessAiHelper\Connector\Connector::getConnector(
            $prompt['MODEL_ID'],
            $prompt['ID']
        );

        foreach ($connectorProfile->getAdditionalResult() as $fieldName => $fieldValue) {
                $map[$fieldName] = $fieldValue;
        }
        }
        $map['ExecuteError'] = [
            'Name' => Loc::getMessage('BAH_S_EXECUTE_ERROR'),
            'Type' => 'string'
        ];
        return $map;
    }

    public static function getAjaxResponse($request): string
    {
        if (!self::checkModules()) {
            return "";
        }

        switch ($request['ajaxAction']) {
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
            default:
                return "";
        }
    }

    public static function getPropertiesDialogMap(?Activity\PropertiesDialog $dialog = null): array
    {
        $map = [];
        if (!self::checkModules()) {
            return $map;
        }
        $prompts = Prompts::getAllPrompts();

        $promptOptions = [];

        foreach ($prompts as $prompt) {
            $promptOptions[$prompt['ID']] = $prompt['TITLE'];
        }

        $map['PromptId'] = [
            'Name' => Loc::getMessage('BAH_S_PROMPT_ID'),
            'FieldName' => 'PromptId',
            'Type' => \Bitrix\Bizproc\FieldType::SELECT,
            'Options' => $promptOptions,
            'Required' => true,
        ];
        $map['ResultToArray'] = [
            'Name' => Loc::getMessage('BAH_S_RESULT_TO_ARRAY'),
            'FieldName' => 'ResultToArray',
            'Type' => \Bitrix\Bizproc\FieldType::SELECT,
            'Options' => [
                'N' => Loc::getMessage('BAH_S_ACTION_NO'),
                'Y' => Loc::getMessage('BAH_S_ACTION_YES'),
            ],
            'Settings' => [
                'ShowEmptyValue' => false,
            ],
            'AllowSelection' => false,
        ];
        if (!is_null($dialog)) {
            $selectedPrompt = $dialog->getCurrentValue($map['PromptId']['FieldName']);
            if ($selectedPrompt)
                $map = array_merge($map, self::getPromptParams($selectedPrompt));
        }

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
                    ], $dialog->getCurrentValue($field['FieldName']), $field['AllowSelection'], 0);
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

        $connectorProfile = \Bestrank\BusinessAiHelper\Connector\Connector::getConnector(
            $prompt['MODEL_ID'],
            $prompt['ID']
        );

        $promptParams = [];

        $variableKeys = ['user'];
        if (get_class($connectorProfile) === \Bestrank\BusinessAiHelper\Connector\YandexCls::class) {
            $variableKeys = ['text'];
            if (!$connectorProfile->isFineTunedModel()) {
                $variableKeys[] = 'taskDescription';
            }
        }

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
                        'Type' => \Bitrix\Bizproc\FieldType::STRING,
                        'Required' => true,
                        'AllowSelection' => true,
                    ];
                }
            }
        }

        return $promptParams;
    }

    protected static function getPromptLinkRender($promptId)
    {
        $promptId = (int)$promptId;
        if ($promptId > 0) {
            $prompt = Prompts::getPromptById($promptId);
            $title = htmlspecialcharsbx((string)($prompt['TITLE'] ?? ''));
            $url = '<a target="_blank" href="/bitrix/admin/bestrank_businessaihelper_prompt.php?ID=' . $promptId . '">' . $title . '</a>';
        } else {
            $url = '<a target="_blank" href="/bitrix/admin/bestrank_businessaihelper_prompt.php?ID=0">'
                . htmlspecialcharsbx((string)Loc::getMessage('BAH_S_CREATE_PROMPT_TITLE')) . '</a>';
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

    protected static function getFileName(): string
    {
        return __FILE__;
    }

    public function subscribe(IBPActivityExternalEventListener $eventHandler): void
    {
        if ($eventHandler == null) {
            throw new SystemException("eventHandler");
        }

        $this->SubscribeOnEvent(
            $this->workflow->GetInstanceId(),
            $this->name,
            "bestrank.businessaihelper",
            "OnAfterRequest",
            $this->ResultFields['ResultId'],
        );

        $this->workflow->AddEventHandler($this->name, $eventHandler);
    }

    private function subscribeOnEvent($workflowId, $eventHandlerName, $eventModule, $eventName, $entityId = null): void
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

    public function unsubscribe(IBPActivityExternalEventListener $eventHandler): void
    {
        if ($eventHandler == null) {
            throw new SystemException("eventHandler");
        }

        $this->UnSubscribeOnEvent(
            $this->workflow->GetInstanceId(),
            $this->name,
            "bestrank.businessaihelper",
            "OnAfterRequest",
            $this->ResultFields['ResultId'],
        );

        $this->workflow->RemoveEventHandler($this->name, $eventHandler);

        if (!self::checkModules()) {
            throw new SystemException(Loc::getMessage('BAH_S_ERROR_MODULE_LOAD'));
        }
        \Bestrank\BusinessAiHelper\Request\Request::removeToSend((int)$this->ResultFields['ResultId']);
    }

    private function unSubscribeOnEvent(
        $workflowId,
        $eventHandlerName,
        $eventModule,
        $eventName,
        $entityId = null,
    ): void
    {
        SchedulerEventTable::deleteBySubscription($workflowId, $eventHandlerName, $eventModule, $eventName, $entityId);
    }

    public function onExternalEvent($arEventParameters = []): void
    {
        if ($this->executionStatus != CBPActivityExecutionStatus::Closed) {
            if ($this->arProperties['ResultFields']['ResultId'] != $arEventParameters[0])
                return;

            if ($arEventParameters[1]) {

                if ($this->ResultToArray == 'Y') {
                    try {
                        $arEventParameters[2] = \Bitrix\Main\Web\Json::decode($arEventParameters[2]);
                    } catch (Exception|Error $exception) {

                    }
                }
                $resultFields['ResultId'] = $arEventParameters[0];
                $resultFields['Result'] = $arEventParameters[2];
                if (isset($arEventParameters[3]) && is_array($arEventParameters[3]) && $arEventParameters[3]) {
                    foreach ($arEventParameters[3] as $additionalTitle => $additionalResult) {
                        $resultFields[$additionalTitle] = $additionalResult;
                    }
                }
            } else {
                $resultFields['ResultId'] = $arEventParameters[0];
                $resultFields['ExecuteError'] = $arEventParameters[2];
            }
            $this->ResultFields = $resultFields;
            $this->SetProperties($resultFields);
            $this->unsubscribe($this);
            $this->workflow->closeActivity($this);
        }
    }

    public function cancel()
    {
        $this->unsubscribe($this);
        return parent::cancel();
    }
}
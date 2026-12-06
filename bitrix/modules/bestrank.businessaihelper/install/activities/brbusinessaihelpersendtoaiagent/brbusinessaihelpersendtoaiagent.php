<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Bizproc\Activity\PropertiesDialog;
use Bitrix\Main\Localization\Loc;
use Bitrix\Bizproc\Activity;
use Bitrix\Main\Web\Json;
use \Bitrix\Main\Web\HttpClient;
use Bitrix\Main\Web\Http;

class CBPBrBusinessAiHelperSendToAiAgent
    extends Activity\BaseActivity
{
    protected static $requiredModules = ['bestrank.businessaihelper'];
    protected static $modelUrl = 'https://rest-assistant.api.cloud.yandex.net/v1/responses';

    public function __construct($name)
    {
        parent::__construct($name);
        $this->arProperties = [
            "Title" => null,
            "ResultFields" => [],

            "ApiKey" => null,
            "PromptId" => null,
            "Prompt" => null,
            "ClearJson" => null,
        ];
    }

    protected function reInitialize(): void
    {
        parent::reInitialize();

        $this->ResultFields = [];
        $this->ApiKey = null;
        $this->PromptId = null;
        $this->Prompt = null;
        $this->ClearJson = null;
    }

    public function Execute()
    {
        if (!self::checkModules()) {
            $resultFields["ExecuteError"] = Loc::getMessage('BAH_STAA_MODULE_NOT_INSTALLED');
            $this->ResultFields = $resultFields;
            return CBPActivityExecutionStatus::Closed;
        }
        $errors = [];
        $apiKey = trim($this->ApiKey);
        if (empty($apiKey)) {
            $errors[] = Loc::getMessage('BAH_SAA_ERROR_APIKEY_EMPTY');

        }
        $promptId = trim($this->PromptId);
        if (empty($promptId)) {
            $errors[] = Loc::getMessage('BAH_SAA_ERROR_PROMPT_ID_EMPTY');
        }

        $prompt = trim($this->Prompt);
        if (empty($prompt)) {
            $errors[] = Loc::getMessage('BAH_SAA_ERROR_PROMPT_EMPTY');
        }
        if (!empty($errors)) {
            $resultFields['ExecuteError'] = implode('; ', $errors);
            $this->ResultFields = $resultFields;
            return CBPActivityExecutionStatus::Closed;
        }

        $data = [
            'prompt' => [
                'id' => $promptId
            ],
            'input' => $prompt
        ];
        $postData = Json::encode($data);

        $httpClient = new HttpClient([
            'headers' => [
                'Authorization' => "Bearer " . $apiKey,
                'Content-Type' => 'application/json',
            ]
        ]);

        try {
            $startTime = microtime(true);
            $httpClient->query(
                Http\Method::POST,
                self::$modelUrl,
                $postData
            );
            $resultFields['ExecutionTime'] = round(microtime(true) - $startTime, 2);
            $result = json_decode($httpClient->getResult(), true);
            foreach ($result['output'] as $resultData) {
                switch ($resultData['type']) {
                    case 'message':
                        if ($this->ClearJson == 'Y') {
                            $resultFields['ResultMessage'] = trim($resultData['content'][0]['text'], '`');
                        } else {
                            $resultFields['ResultMessage'] = $resultData['content'][0]['text'];
                        }
                        break;
                    case 'file_search_call':
                        try {
                            $resultFields['FileSearchResult'] = Json::encode($resultData['results']);
                        }catch (\Exception|\Error $error){
                            $resultFields['FileSearchResult'] = $resultData['results'];
                        }

                        break;
                    default:
                        $resultFields['ExecuteError'] = Loc::getMessage('BR_TFC_NOT_EXPECTED_RESULT_ERROR'). $resultData;
                }

            }
            $resultFields['InputTokens'] = $result['usage']['input_tokens'];
            $resultFields['OutputTokens'] = $result['usage']['output_tokens'];
            $resultFields['TotalTokens'] = $result['usage']['total_tokens'];
            if ($result['error']) {
                if ($resultFields['ExecuteError']){
                    $resultFields['ExecuteError'] =$resultFields['ExecuteError'].PHP_EOL. $result['error'];
                }else{
                    $resultFields['ExecuteError'] = $result['message'] ?? $result['error'];
                }
            }
        } catch (\Exception|\Error $error) {
            $resultFields['ExecuteError'] = Loc::getMessage('BR_TFC_JSON_DECODE_ERROR');
        }
        $this->ResultFields = $resultFields;
        $this->SetProperties($resultFields);
        return CBPActivityExecutionStatus::Closed;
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

        $currentActivity['Properties']['ResultFields']['ResultMessage'] = [
            'Name' => Loc::getMessage('BAH_STAA_RESULT_MESSAGE'),
            'Type' => \Bitrix\Bizproc\FieldType::TEXT
        ];
        $currentActivity['Properties']['ResultFields']['FileSearchResult'] = [
            'Name' => Loc::getMessage('BAH_STAA_FILE_SEARCH_RESULT'),
            'Type' => \Bitrix\Bizproc\FieldType::TEXT
        ];
        $currentActivity['Properties']['ResultFields']['InputTokens'] = [
            'Name' => Loc::getMessage('BAH_STAA_INPUT_TOKENS'),
            'Type' => \Bitrix\Bizproc\FieldType::INT
        ];
        $currentActivity['Properties']['ResultFields']['OututTokens'] = [
            'Name' => Loc::getMessage('BAH_STAA_OUTPUT_TOKENS'),
            'Type' => \Bitrix\Bizproc\FieldType::INT
        ];
        $currentActivity['Properties']['ResultFields']['TotalTokens'] = [
            'Name' => Loc::getMessage('BAH_STAA_TOTAL_TOKENS'),
            'Type' => \Bitrix\Bizproc\FieldType::INT
        ];
        $currentActivity['Properties']['ResultFields']['ExecutionTime'] = [
            'Name' => Loc::getMessage('BAH_STAA_EXECUTION_TIME'),
            'Type' => \Bitrix\Bizproc\FieldType::INT
        ];


        $currentActivity['Properties']['ResultFields']['ExecuteError'] = [
            'Name' => Loc::getMessage('BAH_STAA_EXECUTE_ERROR'),
            'Type' => 'string'
        ];
        $currentActivity['Properties']['PromptParams'] = $currentActivity['Properties'];

        return true;
    }

    public static function getPropertiesDialogMap(?PropertiesDialog $dialog = null): array
    {
        $map = [];
        if (!self::checkModules()) {
            return $map;
        }

        $map['ApiKey'] = [
            'Name' => Loc::getMessage('BAH_STAA_API_KEY_TITLE'),
            'FieldName' => 'ApiKey',
            'Type' => \Bitrix\Bizproc\FieldType::STRING,
            'Required' => true,
        ];
        $map['PromptId'] = [
            'Name' => Loc::getMessage('BAH_STAA_PROMPT_ID_TITLE'),
            'FieldName' => 'PromptId',
            'Type' => \Bitrix\Bizproc\FieldType::STRING,
            'Required' => true,
        ];
        $map['Prompt'] = [
            'Name' => Loc::getMessage('BAH_STAA_PROMPT_TITLE'),
            'FieldName' => 'Prompt',
            'Type' => \Bitrix\Bizproc\FieldType::TEXT,
            'Required' => true,
        ];

        $map['ClearJson'] = [
            'Name' => Loc::getMessage('BAH_STAA_CLEARE_JSON_TITLE'),
            'FieldName' => 'ClearJson',
            'Type' => \Bitrix\Bizproc\FieldType::SELECT,
            'Options' => [
                'N' => Loc::getMessage('BAH_STAA_ACTION_NO'),
                'Y' => Loc::getMessage('BAH_STAA_ACTION_YES'),
            ],
            'Settings' => [
                'ShowEmptyValue' => false,
            ],
            'AllowSelection' => false,
        ];

        return $map;
    }

    protected static function getFileName(): string
    {
        return __FILE__;
    }
}
<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bestrank\BusinessAiHelper\Parser\Parser;
use Bestrank\BusinessAiHelper\Parser\PropertiesException;
use Bitrix\Bizproc\Activity\PropertiesDialog;
use Bitrix\Bizproc\SchedulerEventTable;
use Bitrix\Main\Localization\Loc;
use Bitrix\Bizproc;
use Bitrix\Main\SystemException;
use Bitrix\Bizproc\Activity;

class CBPBrBusinessAiHelperFileParser
    extends Activity\BaseActivity
    implements IBPEventActivity, IBPActivityExternalEventListener
{
    protected static $requiredModules = ['bestrank.businessaihelper', 'disk'];
    protected string $eventModule = "bestrank.businessaihelper";
    protected string $eventName = "OnAfterFileConvert";

    public function __construct($name)
    {
        parent::__construct($name);
        $this->arProperties = [
            "Title" => null,
            "Result" => null,
            'ExecuteError' => null,

            "useCloudConverter"=> null,
            "sourceType"=> null,
            "parseTablesFromLink"=> null,
            "requestExecutionType"=> null,
            "resultFormat"=> null,
            "sourceLink"=> null,
            "sourceText"=> null,
            "SOURCE_FILE"=> null,
            "SOURCE_FILE_TYPE"=> null,
        ];

        $this->setPropertiesTypes([
            'Result' => [
                'Type' => \Bitrix\Bizproc\FieldType::STRING,
            ],
            'ExecuteError' => [
                'Type' => \Bitrix\Bizproc\FieldType::STRING,
            ],
        ]);
    }

    protected function reInitialize(): void
    {
        parent::reInitialize();

        $this->Result = null;
        $this->ExecuteError = null;
        $this->useCloudConverter = null;
        $this->sourceType = null;
        $this->parseTablesFromLink = null;
        $this->requestExecutionType = null;
        $this->resultFormat = null;
        $this->sourceLink = null;
        $this->sourceText = null;
        $this->SOURCE_FILE = null;
        $this->SOURCE_FILE_TYPE = null;
    }

    public function Execute()
    {
        try {
            if (!self::checkModules()) {
                throw new SystemException(Loc::getMessage('BAH_S_ERROR_MODULE_LOAD'));
            }

            $this->Subscribe($this);

            Parser::addConvertJob(
                workflowInstanceActivity: $this->workflow->getInstanceId().'-'.$this->name,
                useCloudConverter: $this->useCloudConverter === 'Y',
                sourceType: trim($this->sourceType ?? '') ?: Parser::SOURCE_TYPE_FILE,
                parseTablesFromLink: $this->parseTablesFromLink === 'Y',
                requestExecutionType: trim($this->requestExecutionType ?? '') ?: Parser::EXECUTION_TYPE_SYNC,
                resultFormat: trim($this->resultFormat ?? '') ?: Parser::RESULT_FORMAT_MD,
                sourceLink: trim($this->sourceLink),
                sourceText: trim($this->sourceText),
                sourceFile: (int) ((is_array($this->SOURCE_FILE)) ? array_shift($this->SOURCE_FILE) : $this->SOURCE_FILE),
                sourceFileType: trim($this->SOURCE_FILE_TYPE),
            );

            $this->WriteToTrackingService(Loc::getMessage('BAH_FP_WAIT'));
            return CBPActivityExecutionStatus::Executing;
        } catch (PropertiesException $e) {
            $errorMessage = [];
            $errProperties = explode('|', $e->getMessage());
            $propertiesMap = self::getPropertiesDialogMap();
            foreach ($errProperties as $propKey) {
                if ($propertiesMap[$propKey]) {
                    $errorMessage[] = $propertiesMap[$propKey]['Name'];
                }
            }
            $errorMessage = "Не заполнены поля: ".implode(', ', $errorMessage);
            $this->ExecuteError = $errorMessage;
            $this->SetProperties([
                'Result' => null,
                'ExecuteError' => $errorMessage,
            ]);
            return CBPActivityExecutionStatus::Closed;
        } catch (\Exception|\Error $e) {
            $this->ExecuteError = $e->getMessage();
            $this->SetProperties([
                'Result' => null,
                'ExecuteError' => $e->getMessage(),
            ]);
            return CBPActivityExecutionStatus::Closed;
        }
    }

    public static function getPropertiesDialogMap(?PropertiesDialog $dialog = null): array
    {
        if (!self::checkModules()) {
            return [];
        }
        return [
            'useCloudConverter' => [
                'Name' => Loc::getMessage('BAH_FP_USE_CLOUD_CONVERTER'),
                'FieldName' => 'useCloudConverter',
                'Type' => Bizproc\FieldType::BOOL,
                'AllowSelection' => false,
                'Default' => 'N',
            ],
            'sourceType' => [
                'Name' => Loc::getMessage('BAH_FP_SOURCE_TYPE'),
                'FieldName' => 'sourceType',
                'Type' => Bizproc\FieldType::SELECT,
                'Options' => [
                    Parser::SOURCE_TYPE_FILE => Loc::getMessage('BAH_FP_SOURCE_TYPE_FILE'),
                    Parser::SOURCE_TYPE_LINK => Loc::getMessage('BAH_FP_SOURCE_TYPE_LINK'),
                    Parser::SOURCE_TYPE_TEXT => Loc::getMessage('BAH_FP_SOURCE_TYPE_TEXT'),
                ],
                'Settings' => [
                    'ShowEmptyValue' => false,
                ],
                'AllowSelection' => false,
            ],
            'parseTablesFromLink' => [
                'Name' => Loc::getMessage('BAH_FP_PARSE_TABLES_FROM_LINK'),
                'FieldName' => 'parseTablesFromLink',
                'Type' => Bizproc\FieldType::BOOL,
                'JsHide'=> true,
            ],
            'requestExecutionType' => [
                'Name' => Loc::getMessage('BAH_FP_REQUEST_TYPE'),
                'FieldName' => 'requestExecutionType',
                'Type' => Bizproc\FieldType::SELECT,
                'Options' => [
                    Parser::EXECUTION_TYPE_SYNC => Loc::getMessage('BAH_FP_REQUEST_EXECUTION_TYPE_SYNC'),
                    Parser::EXECUTION_TYPE_ASYNC => Loc::getMessage('BAH_FP_REQUEST_EXECUTION_TYPE_ASYNC'),
                ],
                'Settings' => [
                    'ShowEmptyValue' => false,
                ],
                'AllowSelection' => false,
                'JsHide'=> true,
            ],
            'resultFormat' => [
                'Name' => Loc::getMessage('BAH_FP_RESULT_FORMAT'),
                'FieldName' => 'resultFormat',
                'Type' => Bizproc\FieldType::SELECT,
                'Options' => [
                    Parser::RESULT_FORMAT_MD => Loc::getMessage('BAH_FP_RESULT_FORMAT_MD'),
                    Parser::RESULT_FORMAT_TEXT => Loc::getMessage('BAH_FP_RESULT_FORMAT_TEXT'),
                    Parser::RESULT_FORMAT_HTML => Loc::getMessage('BAH_FP_RESULT_FORMAT_HTML'),
                    Parser::RESULT_FORMAT_DOCTAGS => Loc::getMessage('BAH_FP_RESULT_FORMAT_DOCTAGS'),
                ],
                'Settings' => [
                    'ShowEmptyValue' => false,
                ],
                'AllowSelection' => false,
                'JsHide'=> true,
            ],
            'sourceLink' => [
                'Name' => Loc::getMessage('BAH_FP_SOURCE_LINK'),
                'FieldName' => 'sourceLink',
                'Type' => Bizproc\FieldType::STRING,
                'AllowSelection' => true,
                'JsHide'=> true,
            ],
            'sourceText' => [
                'Name' => Loc::getMessage('BAH_FP_SOURCE_TEXT'),
                'FieldName' => 'sourceText',
                'Type' => Bizproc\FieldType::STRING,
                'AllowSelection' => true,
                'JsHide'=> true,
            ],
            'SOURCE_FILE' => [
                'Name' => Loc::getMessage('BAH_FP_SOURCE_FILE'),
                'FieldName' => 'SOURCE_FILE',
                'Type' => Bizproc\FieldType::STRING,
                'AllowSelection' => true,
                'JsHide'=> true,
            ],
            "SOURCE_FILE_TYPE" => [
                'Name' => Loc::getMessage('BAH_FP_SOURCE_FILE_TYPE'),
                'FieldName' => 'SOURCE_FILE_TYPE',
                'Type' => Bizproc\FieldType::SELECT,
                'Options' => [
                    'file' => Loc::getMessage('BAH_FP_SOURCE_FILE_TYPE_FILE'),
                    'disk' => Loc::getMessage('BAH_FP_SOURCE_FILE_TYPE_DISK'),
                ],
                'Settings' => [
                    'ShowEmptyValue' => false,
                ],
                'AllowSelection' => false,
                'JsHide'=> true,
            ],
        ];
    }

    protected static function getFileName(): string
    {
        return __FILE__;
    }

    protected static function getFileId($fileProp, $fileType): int
    {
        switch ($fileType) {
            case 'file':
                if (is_array($fileProp)) {
                    return (int)$fileProp[0];
                }
                return (int)$fileProp;
            case 'disk':
                $diskObject = \Bitrix\Disk\Internals\ObjectTable::query()
                    ->where('ID', array_shift($fileProp))
                    ->setSelect(['FILE_ID'])
                    ->fetch();

                if (!empty($diskObject['FILE_ID'])) {
                    return (int)$diskObject['FILE_ID'];
                }
            default:
                return 0;
        }
    }

    public function subscribe(IBPActivityExternalEventListener $eventHandler): void
    {
        if ($eventHandler == null) {
            throw new SystemException("eventHandler");
        }

        $this->SubscribeOnEvent(
            $this->workflow->GetInstanceId(),
            $this->name,
            $this->eventModule,
            $this->eventName,
            $this->workflow->getInstanceId().'-'.$this->name,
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
            $this->eventModule,
            $this->eventName,
            $this->workflow->getInstanceId().'-'.$this->name,
        );

        $this->workflow->RemoveEventHandler($this->name, $eventHandler);

        if (!self::checkModules()) {
            throw new SystemException(Loc::getMessage('BAH_S_ERROR_MODULE_LOAD'));
        }
        try {
        Parser::removeConvertJob(
            workflowInstanceActivity: $this->workflow->getInstanceId().'-'.$this->name,
            useCloudConverter: $this->useCloudConverter === 'Y',
            sourceType: trim($this->sourceType ?? '') ?: Parser::SOURCE_TYPE_FILE,
            parseTablesFromLink: $this->parseTablesFromLink === 'Y',
            requestExecutionType: trim($this->requestExecutionType ?? '') ?: Parser::EXECUTION_TYPE_SYNC,
            resultFormat: trim($this->resultFormat ?? '') ?: Parser::RESULT_FORMAT_MD,
            sourceLink: trim($this->sourceLink),
            sourceText: trim($this->sourceText),
            sourceFile: (int) ((is_array($this->SOURCE_FILE)) ? array_shift($this->SOURCE_FILE) : $this->SOURCE_FILE),
            sourceFileType: trim($this->SOURCE_FILE_TYPE),
        );
        } catch (\Throwable) {
        }
    }

    private function unSubscribeOnEvent($workflowId, $eventHandlerName, $eventModule, $eventName, $entityId = null)
    {
        SchedulerEventTable::deleteBySubscription($workflowId, $eventHandlerName, $eventModule, $eventName, $entityId);
    }

    public function onExternalEvent($arEventParameters = []): void
    {
        if ($this->executionStatus !== CBPActivityExecutionStatus::Closed)
        {
            if ($this->workflow->getInstanceId().'-'.$this->name !== $arEventParameters[0])
                return;

            if ($arEventParameters[1]) {
                $this->Result = $arEventParameters[2];
                $this->SetProperties([
                    'Result' => $arEventParameters[2],
                    'ExecuteError' => null,
                ]);
            } else {
                $this->ExecuteError = $arEventParameters[2];
                $this->SetProperties([
                    'Result' => null,
                    'ExecuteError' => $arEventParameters[2],
                ]);
            }

            $this->unsubscribe($this);
            $this->workflow->closeActivity($this);
        }
    }

    public function cancel()
    {
        $this->unsubscribe($this);
        return parent::cancel();
    }

    public static function validateProperties($testProperties = [], \CBPWorkflowTemplateUser $user = null): array
    {
        $errors = [];
        $propFields = static::getPropertiesDialogMap();
        $isEmpty = fn($value) => \CBPHelper::isEmptyValue($value ?? null);

        $addError = function(string $field) use (&$errors, $propFields) {
            $errors[] = [
                'code' => 'NotExist',
                'parameter' => 'FieldValue',
                'message' => Loc::getMessage(
                    'BIZPROC_BA_EMPTY_PROP',
                    ['#PROPERTY#' => $propFields[$field]['Name']]
                ),
            ];
        };

        if (($testProperties['useCloudConverter'] ?? '') === 'Y') {
            if ($isEmpty($testProperties['sourceType'] ?? null)) {
                $addError('sourceType');
            }

            match ($testProperties['sourceType'] ?? '') {
                Parser::SOURCE_TYPE_LINK => $isEmpty($testProperties['sourceLink'] ?? null) && $addError('sourceLink'),
                Parser::SOURCE_TYPE_TEXT => $isEmpty($testProperties['sourceText'] ?? null) && $addError('sourceText'),
                Parser::SOURCE_TYPE_FILE => array_map(
                    fn($key) => $isEmpty($testProperties[$key] ?? null) && $addError($key),
                    ['SOURCE_FILE', 'SOURCE_FILE_TYPE']
                ),
                default => null
            };
        } else {
            array_map(
                fn($key) => $isEmpty($testProperties[$key] ?? null) && $addError($key),
                ['SOURCE_FILE', 'SOURCE_FILE_TYPE']
            );
        }

        return array_merge($errors, parent::ValidateProperties($testProperties, $user));
    }
}
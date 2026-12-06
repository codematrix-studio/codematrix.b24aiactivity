<?php if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Bizproc\FieldType;
use Bitrix\Bizproc\Activity\PropertiesDialog;
use Bitrix\Main\Error;
use Bitrix\Main\Localization\Loc;
use Bitrix\Bizproc\Activity;
use Bestrank\BusinessAiHelper\Helpers\Options;
use Bitrix\Main\Web\JSON;

/**
 * Активити "[Бестранк] AI Операции с данными"
 *
 * Class CBPBrBusinessAiHelperArrayActions
 */
class CBPBrBusinessAiHelperArrayActions extends \Bitrix\Bizproc\Activity\BaseActivity
{
    protected static $requiredModules = ['bestrank.businessaihelper'];

    public function __construct($name)
    {
        parent::__construct($name);

        $this->arProperties = [
            'Title' => '',
            'Data' => [],
            'SubArrayToJson' => [],
            'Action' => [],
            'FieldIds' => [],
            'JmesPathExpressions' => [],
            //return
            "ResultFields" => []
        ];
    }

    protected function reInitialize()
    {
        parent::reInitialize();

        $this->ResultFields = [];
    }

    public function execute()
    {
        if (!static::checkModules()) {
            return \CBPActivityExecutionStatus::Closed;
        }

        try {
            $data = $this->Data;
            if (empty($data)) {
                $resultFields['ExecuteError'] = Loc::getMessage('BAH_ARAC_DATA_IS_EMPTY');
                $this->ResultFields = $resultFields;
                $this->SetProperties($this->ResultFields);
                return \CBPActivityExecutionStatus::Closed;
            }

            $action = $this->Action;
            switch ($action) {
                case 'get_by_indexes' :
                    if (!is_array($data)) {
                        $resultFields['ExecuteError'] = Loc::getMessage('BAH_ARAC_DATA_IS_NOT_ARRAY');
                        $this->ResultFields = $resultFields;
                    } else
                        self::getByIndexes($data);
                    break;
                case 'json_to_array' :
                    if (is_array($data)) {
                        $resultFields['ExecuteError'] = Loc::getMessage('BAH_ARAC_DATA_IS_NOT_STRING');
                        $this->ResultFields = $resultFields;
                    } else
                        self::jsonToArray($data);
                    break;
                case 'jmeshpath_parse':
                    if (!is_array($data)) {
                        try {
                            $data = Json::decode($data);
                        } catch (\Exception $e) {
                            $resultFields['ExecuteError'] = Loc::getMessage("BAH_ARAC_ERR_JSON");
                            $this->ResultFields = $resultFields;
                            $this->SetProperties($this->ResultFields);
                            return \CBPActivityExecutionStatus::Closed;
                        }
                    }
                    self::jmesPathParse($data);
                    break;
                case 'parse_file_extension':
                    if (is_array($data)) {
                        $resultFields['ExecuteError'] = Loc::getMessage('BAH_ARAC_DATA_IS_NOT_STRING');
                        $this->ResultFields = $resultFields;
                    } else {
                        $this->parseFileExtension((string)$data);
                    }
                    break;
                default:
            }
        } catch (\Exception $e) {
            $resultFields['ExecuteError'] = $e->getMessage();
            $this->ResultFields = $resultFields;
        }

        $this->SetProperties($this->ResultFields);
        return \CBPActivityExecutionStatus::Closed;
    }

    protected static function getFileName(): string
    {
        return __FILE__;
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

    /**
     * Открытие диалога
     *
     * @param PropertiesDialog|null $dialog
     * @return array[]
     */
    public static function getPropertiesDialogMap(?\Bitrix\Bizproc\Activity\PropertiesDialog $dialog = null): array
    {
        $map = [
            'Data' => [
                'Name' => Loc::getMessage('BAH_ARAC_FIELD_DATA'),
                'FieldName' => 'Data',
                'Type' => FieldType::STRING,
                'AllowSelection' => true,
                'Required' => true
            ],
            'SubArrayToJson' => [
                'Name' => Loc::getMessage('BAH_ARAC_FIELD_SUB_ARRAY_TO_JSON'),
                'FieldName' => 'SubArrayToJson',
                'Type' => FieldType::SELECT,
                'Options' => [
                    'N' => Loc::getMessage('BAH_ARAC_ACTION_NO'),
                    'Y' => Loc::getMessage('BAH_ARAC_ACTION_YES'),
                ],
                'Settings' => [
                    'ShowEmptyValue' => false,
                ],
            ],
            'Action' => [
                'Name' => Loc::getMessage('BAH_ARAC_FIELD_ACTION'),
                'FieldName' => 'Action',
                'Type' => FieldType::SELECT,
                'Options' => [
                    'get_by_indexes' => Loc::getMessage('BAH_ARAC_ACTION_GET_BY_INDEXES'),
                    'json_to_array' => Loc::getMessage('BAH_ARAC_ACTION_JSON_TO_ARRAY'),
                    'jmeshpath_parse' => Loc::getMessage('BAH_ARAC_ACTION_JMESPATH_PARSE'),
                    'parse_file_extension' => Loc::getMessage('BAH_ARAC_ACTION_PARSE_FILE_EXTENSION'),
                ],
                'Required' => true,
                'AllowSelection' => false,
            ]
        ];
        if (!is_null($dialog)) {
            $selectedAction = $dialog->getCurrentValue('Action');
        }

        if ($selectedAction) {
            $map = array_merge($map, self::getActionParamsMap($selectedAction));
        }

        return $map;
    }

    public static function getActionParamsMap($action): array
    {
        $result = [];
        switch ($action) :
            case 'get_by_indexes':
                $result['FieldIds'] = [
                    'Name' => Loc::getMessage('BAH_ARAC_PROPS_INDEX'),
                    'FieldName' => 'FieldIds',
                    'Type' => \Bitrix\Bizproc\FieldType::STRING,
                    'Multiple' => true,
                    'AllowSelection' => true,
                    'Required' => true,
                ];
                break;
            case 'jmeshpath_parse':
                $result['JmesPathExpressions'] = [
                    'Name' => Loc::getMessage('BAH_ARAC_JMESPATH_EXPRESSIONS'),
                    'FieldName' => 'JmesPathExpressions',
                    'Type' => \Bitrix\Bizproc\FieldType::STRING,
                    'Multiple' => true,
                    'AllowSelection' => true,
                    'Required' => true,
                ];
                break;
            default:
        endswitch;
        return $result;
    }

    public static function getAjaxResponse($request): string
    {
        if (!self::checkModules()) {
            return "";
        }

        switch ($request['ajaxAction']) {
            case 'getActionParams':
                $dialog = new Activity\PropertiesDialog(__FILE__, [
                    'documentType' => $request['document_type'],
                    'activityName' => $request['activity'],
                    'workflowTemplate' => $request['workflowTemplate'],
                    'formName' => $request['formName'],
                    'siteId' => $request['site_id'],
                ]);
                $map = self::getActionParamsMap($request['actionId']);
                return self::renderActionParams($dialog, $map);
            default:
                return "";
        }
    }

    public static function renderActionParams($dialog, array $map): string
    {
        $dialog->setMap($map);
        ob_start();
        if (isset($map['JmesPathExpressions'])) {
            $url = '<a target="_blank"
                   href="https://jmespath.org/tutorial.html">' . Loc::getMessage('BAH_ARAC_JMES_TUTORIAL') . '</a>';
            ?>
            <tr>
                <td style="text-align: right; width: 40%">
                </td>
                <td style="width: 60%;">
                    <?= $url ?>
                </td>
            </tr>
            <?
        }
        foreach ($dialog->getMap() as $field) { ?>
            <tr>
                <td style="text-align: right; width: 40%" class="adm-detail-content-cell-l">
                    <?= ($field["Required"])
                        ? "<span  class=\"adm-required-field\">" . htmlspecialcharsbx($field["Name"]) . "</span>"
                        : htmlspecialcharsbx($field["Name"]) ?>:
                </td>
                <td style="width: 60%" class="adm-detail-content-cell-r">
                    <?php
                    $filedType = $dialog->getFieldTypeObject($field);
                    echo $filedType->renderControl([
                        'Form' => $dialog->getFormName(),
                        'Field' => $field['FieldName'],
                    ], $dialog->getCurrentValue($field['FieldName']), $field['AllowSelection'], \Bitrix\Bizproc\FieldType::RENDER_MODE_DESIGNER);
                    ?>
                </td>
            </tr>
            <?
        }
        return ob_get_clean();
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

        if ($currentActivity['Properties']['Action'] == 'jmeshpath_parse') {
            foreach ($currentActivity['Properties']['JmesPathExpressions'] as $key => $name) {
                $currentActivity['Properties']['ResultFields']['Result' . $key] = [
                    'Name' => Loc::getMessage('BAH_ARAC_RESULT', ['#NAME#' => $name]),
                    'Type' => 'string'
                ];
            }
        } else if ($currentActivity['Properties']['Action'] == 'get_by_indexes') {
            foreach ($currentActivity['Properties']['FieldIds'] as $key => $name) {
                $currentActivity['Properties']['ResultFields']['Result' . $key] = [
                    'Name' => Loc::getMessage('BAH_ARAC_RESULT', ['#NAME#' => $name]),
                    'Type' => 'string'
                ];
            }

        } else {
            $currentActivity['Properties']['ResultFields']['Result'] = [
                'Name' => Loc::getMessage('BAH_ARAC_RESULT', ['#NAME#' => '']),
                'Type' => 'string'
            ];
        }

        $currentActivity['Properties']['ResultFields']['ExecuteError'] = [
            'Name' => Loc::getMessage('BAH_ARAC_EXECUTE_ERROR'),
            'Type' => 'string'
        ];

        $arErrors = self::ValidateProperties($currentActivity['Properties'], new CBPWorkflowTemplateUser(CBPWorkflowTemplateUser::CurrentUser));
        if (count($arErrors) > 0) {
            return false;
        }
        return true;
    }

    /**
     * Получить элементы массива по фильтру
     *
     * @param array $data
     */
    protected function jmesPathParse(array $data): void
    {
        $result = [];
        $errors = [];
        require(Options::getModuleDir(true) . "lib/vendor/autoload.php");
        $expressions = $this->JmesPathExpressions;
        if (empty($expressions)) {
            $errors[] = Loc::getMessage('BAH_ARAC_EXPRESSION_NOT_GET_FOUND');
        }
        foreach ($expressions as $key => $expression) {
            try {
                $arrayData = JmesPath\search($expression, $data);
                if (is_array($arrayData) && $this->SubArrayToJson == 'Y') {
                    foreach ($arrayData as $index => $value) {
                        if (is_array($value))
                            $result['Result' . $key][$index] = JSON::encode($value);
                        else
                            $result['Result' . $key][$index] = $value;
                    }
                } else
                    $result['Result' . $key] = $arrayData;
            } catch (\Exception $e) {
                if (strpos($e->getMessage(), 'Syntax error') !== false)
                    $errors[] = Loc::getMessage('BAH_ARAC_INVALID_EXPRESSION', ['#EXPRESSION#' => $expression]);
                else
                    $errors[] = $e->getMessage();
            }

        }
        $resultFields = $result;
        if (!empty($errors)) {
            $resultFields['ExecuteError'] = $errors;
        }

        $this->ResultFields = $resultFields;
    }

    /**
     * Получить элементы массива по индексам
     *
     * @param array $data
     */
    protected function getByIndexes(array $data): void
    {
        $result = [];
        $errors = [];
        $indexes = $this->FieldIds;

        if (empty($indexes)) {
            $errors[] = new Error(Loc::getMessage('BAH_ARAC_INDEX_NOT_GET_FOUND'));
        }

        foreach ($indexes as $key => $index) {
            if (is_array($index)) {
                $errors[] = Loc::getMessage('BAH_ARAC_INDEX_IS_ARRAY', ['#INDEX#' => implode(',', $index)]);
            } else if (!in_array($index, array_keys($data))) {
                $errors[] = Loc::getMessage('BAH_ARAC_INDEX_NOT_FOUND', ['#INDEX#' => $index]);
            } else {
                if (is_array($data[$index]) && ($this->SubArrayToJson == 'Y'))
                    $result['Result' . $key] = JSON::encode($data[$index]);
                else
                    $result['Result' . $key] = $data[$index];
            }
        }
        $resultFields = $result;
        if (!empty($errors)) {
            $resultFields['ExecuteError'] = $errors;
        }

        $this->ResultFields = $resultFields;

    }

    /**
     * Получить расширение файла по имени
     */
    protected function parseFileExtension(string $filename): void
    {
        $filename = trim($filename);
        if ($filename === '') {
            $this->ResultFields = [
                'ExecuteError' => Loc::getMessage('BAH_ARAC_DATA_IS_EMPTY'),
            ];
            return;
        }

        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        if ($extension === '') {
            $this->ResultFields = [
                'ExecuteError' => Loc::getMessage('BAH_ARAC_FILE_EXTENSION_NOT_FOUND', ['#FILENAME#' => $filename]),
            ];
            return;
        }

        $this->ResultFields = [
            'Result' => mb_strtolower($extension),
        ];
    }

    /**
     * Преобразовать json строку в массив
     *
     * @param array $data
     */
    protected function jsonToArray(string $data): void
    {
        try {
            $arrayData = Json::decode($data);
            foreach ($arrayData as $index => $value) {
                if (is_array($value) && ($this->SubArrayToJson == 'Y'))
                    $result[$index] = Json::encode($value);
                else
                    $result[$index] = $value;
            }
            $resultFields['Result'] = $result;
        } catch (\Exception $e) {
            $resultFields['ExecuteError'] = Loc::getMessage("BAH_ARAC_ERR_JSON");
        }
        $this->ResultFields = $resultFields;
    }


    public static function ValidateProperties($arTestProperties = [], CBPWorkflowTemplateUser $user = null)
    {
        $arErrors = [];
        if ($arTestProperties['Action'] === 'jmeshpath_parse') {
            if (!$arTestProperties['JmesPathExpressions'])
                $arErrors[] = array(
                    "code" => "emptyCode",
                    "message" => Loc::getMessage("BAH_ARAC_FIELD_EMPTY", array('#NAME#' => Loc::getMessage("BAH_ARAC_JMESPATH_EXPRESSIONS"))),
                );
        } else if ($arTestProperties['Action'] === 'get_by_indexes') {
            if (!$arTestProperties['FieldIds'])
                $arErrors[] = array(
                    "code" => "emptyCode",
                    "message" => Loc::getMessage("BAH_ARAC_FIELD_EMPTY", array('#NAME#' => Loc::getMessage("BAH_ARAC_PROPS_INDEX"))),
                );
        }

        return array_merge($arErrors, parent::ValidateProperties($arTestProperties, $user));
    }
}

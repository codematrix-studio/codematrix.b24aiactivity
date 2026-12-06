<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bestrank\BusinessAiHelper\Model\HistoryTable;
use Bitrix\Bizproc\Activity\PropertiesDialog;
use Bitrix\Main\ErrorCollection;
use Bitrix\Main\Localization\Loc;
use Bitrix\Bizproc;

class CBPBrBusinessAiHelperResultEvaluation extends Bizproc\Activity\BaseActivity
{
    protected static $requiredModules = ['bestrank.businessaihelper'];

    public function __construct($name)
    {
        parent::__construct($name);
        $this->arProperties = [
            "Title" => null,
            'ExecuteError' => null,

            "HISTORY_ID" => null,
            "EVALUATION" => null,
        ];
    }

    protected function reInitialize(): void
    {
        parent::reInitialize();

        $this->ExecuteError = null;
        $this->HISTORY_ID = null;
        $this->EVALUATION = null;
    }

    protected function internalExecute(): ErrorCollection
    {
        $errors = new ErrorCollection();
        try {
            $historyId = (int) $this->HISTORY_ID;
            $evaluation = (bool) $this->EVALUATION;

            $historyItem = HistoryTable::query()
                ->where('ID', $historyId)
                ->setSelect(['ID'])
                ->fetchObject();

            if (!$historyItem) {
                throw new \Bitrix\Main\SystemException(Loc::getMessage('BAH_RE_RESULT_NOT_FOUND'));
            }
//            $historyItem->set('IS_CORRECT', $evaluation);
            $historyItem->save();
        } catch (\Bitrix\Main\SystemException $e) {
            $this->ExecuteError = $e->getMessage();
            $errors->add([new \Bitrix\Main\Error($e->getMessage())]);
        }

        return $errors;
    }


    public static function getPropertiesDialogMap(?PropertiesDialog $dialog = null): array
    {
        return [
            'HISTORY_ID' => [
                'Name' => Loc::getMessage('BAH_RE_HISTORY_ID'),
                'FieldName' => 'HISTORY_ID',
                'Type' => Bizproc\FieldType::INT,
                'AllowSelection' => true,
                'Required' => true,
            ],
            "EVALUATION" => [
                'Name' => Loc::getMessage('BAH_RE_EVALUATION'),
                'FieldName' => 'EVALUATION',
                'Type' => Bizproc\FieldType::BOOL,
                'Required' => true,
                'AllowSelection' => false,
            ],
        ];
    }

    protected static function getFileName(): string
    {
        return __FILE__;
    }
}
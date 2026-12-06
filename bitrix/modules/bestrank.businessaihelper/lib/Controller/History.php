<?php

namespace Bestrank\BusinessAiHelper\Controller;

use Bestrank\BusinessAiHelper\Helper\ModuleAccess;
use Bestrank\BusinessAiHelper\Model;
use Bitrix\Main;
use Bitrix\Main\Engine\ActionFilter;
use Bitrix\Main\IO\File;
use Bitrix\Main\Localization\Loc;

class History extends Main\Engine\Controller
{
    private const HISTORY_LOG_FOLDER = '/upload/bestrank/AIHistoryLog/';

    public function configureActions(): array
    {
        $secured = [
            'prefilters' => [
                new ActionFilter\Authentication(),
                new ActionFilter\HttpMethod([ActionFilter\HttpMethod::METHOD_POST]),
                new ActionFilter\Csrf(),
            ],
        ];

        return [
            'delete' => $secured,
            'deleteList' => $secured,
            'downloadLogFile' => $secured,
            'deleteFile' => $secured,
        ];
    }

    public function deleteAction(int $id): void
    {
        ModuleAccess::assertCanManage();

        $deleteResult = Model\HistoryTable::delete($id);
        if (!$deleteResult->isSuccess()) {
            $this->addErrors($deleteResult->getErrors());
        }
    }

    public function deleteListAction(array $ids): void
    {
        ModuleAccess::assertCanManage();

        foreach ($ids as $id) {
            $deleteResult = Model\HistoryTable::delete((int)$id);
            if (!$deleteResult->isSuccess()) {
                $this->addErrors($deleteResult->getErrors());
            }
        }
    }

    public function downloadLogFileAction(int $historyId): string
    {
        ModuleAccess::assertCanManage();

        $historyId = (int)$historyId;
        $historyRow = Model\HistoryTable::query()
            ->where('ID', $historyId)
            ->setSelect([
                'REQUEST_TEXT',
                'RESULT_TEXT',
                'PROMPT_TOKENS',
                'COMPLETION_TOKENS',
                'TOTAL_TOKENS',
                'EXECUTION_TIME',
                'ENDPOINT',
            ])
            ->fetch();

        if (!$historyRow) {
            throw new Main\SystemException((string)Loc::getMessage('BR_BAH_HISTORY_ERROR_ROW_NOT_FOUND'));
        }

        try {
            $historyRow['REQUEST_TEXT'] = Main\Web\Json::decode((string)$historyRow['REQUEST_TEXT']);
        } catch (\Exception $e) {
        }
        try {
            $historyRow['RESULT_TEXT'] = Main\Web\Json::decode((string)$historyRow['RESULT_TEXT']);
        } catch (\Exception $e) {
        }

        return Main\Web\Json::encode(
            $historyRow,
            JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE,
        );
    }

    public function deleteFileAction(int $historyId): void
    {
        ModuleAccess::assertCanManage();

        $filePath = $this->getHistoryLogFilePath((int)$historyId);
        if (File::isFileExists($filePath)) {
            @unlink($filePath);
        }
    }

    private function getHistoryLogFilePath(int $historyId): string
    {
        if ($historyId <= 0) {
            throw new Main\SystemException((string)Loc::getMessage('BR_BAH_HISTORY_ERROR_INVALID_ID'));
        }

        return rtrim((string)$_SERVER['DOCUMENT_ROOT'], '/\\') . self::HISTORY_LOG_FOLDER . $historyId . '.log';
    }
}

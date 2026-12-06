<?php



namespace Despi\Aiconnector\AdminApp\System;

use Despi\Aiconnector\Core\Debug;
use Despi\Aiconnector\Core\Services\Module\ConfigService;





class LogActions 
{
    public const ACTION_MAP = [
        'getLogMessages' => [
            'params' => [
                'profileId' => 'int',
                'file' => 'string',
            ]
        ],
        'getLogFileList' => [
            'params' => [
                'profileId' => 'int',
            ]
        ],
        'getLogFileContent' => [
            'params' => [
                'profileId' => 'int',
                'file' => 'string',
            ]
        ],
        'refreshLogFile' => [
            'params' => [
                'profileId' => 'int',
            ]
        ],
    ];

    


    public function getLogMessages(string $file = ''): array
    {
        $result = [];

        $fileController = Debug\FileController::getInstance();

        if ($file === '') {
            $file = $fileController->getDefaultLogFileName();
        }

        $file = $this->resolveSafeLogFileName($file, $fileController);

        $result['log'] = Debug\Reader::parseLogFile($file);

        if(empty($result['log'][0]['DATE']) && empty($result['log'][0]['HEAD'])){
            $result['log'] = [];
        }

        $result['file'] = $file;
        $result['meta'] = Debug\Reader::summarizeFile($file);

        
        return $result;
    }

    






    public function getLogFileContent(string $file = ''): array
    {
        $fileController = Debug\FileController::getInstance();

        if ($file === '') {
            $file = $fileController->getDefaultLogFileName();
        }

        $file = $this->resolveSafeLogFileName($file, $fileController);
        $summary = Debug\Reader::summarizeFile($file);

        $fallbackDay = $summary['DATE'] !== '' ? self::dayPart($summary['DATE']) : date('d.m.Y');
        $fromDay = $summary['FIRST_DATE'] !== '' ? self::dayPart($summary['FIRST_DATE']) : $fallbackDay;
        $toDay = $summary['LAST_DATE'] !== '' ? self::dayPart($summary['LAST_DATE']) : $fallbackDay;

        return [
            'name' => ConfigService::getModuleId() . '_log_' . $fromDay . '-' . $toDay . '.txt',
            'content' => Debug\Reader::formatPlainText($file),
        ];
    }

    
    private static function dayPart(string $dateTime): string
    {
        return explode(' ', trim($dateTime))[0];
    }

    





    private function resolveSafeLogFileName(string $file, Debug\FileController $fileController): string
    {
        if (
            str_contains($file, '..')
            || str_contains($file, '/')
            || str_contains($file, '\\')
            || str_contains($file, "\0")
        ) {
            throw new \InvalidArgumentException('Invalid log file name');
        }

        $default = $fileController->getDefaultLogFileName();

        $allowed = Debug\Reader::getFileNameList();
        $allowed[] = $default;

        return in_array($file, $allowed, true) ? $file : $default;
    }

    


    public function getLogFileList(): array
    {
        $fileController = Debug\FileController::getInstance();

        return [
            'files' => Debug\Reader::getFileList(),
            'policy' => [
                'MAX_SIZE_KB' => $fileController->getMaxFileSize(),
                'RETENTION_DAYS' => $fileController->getRetentionDays(),
            ],
        ];
    }

    


    public function refreshLogFile(): array
    {
        (new Debug\File())->refreshFile();
        return ['success' => true];
    }

}

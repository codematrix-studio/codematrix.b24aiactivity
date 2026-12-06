<?php


namespace Despi\Aiconnector\Core\Debug;

class File
{
    private string $fileName;

    private string $fullFilePath = '';
    
    private $fOpenFileName = null;

    private FileController $fileController;

    public function __construct(string $fileName = '')
    {
        $this->fileController = FileController::getInstance();
        if (!empty($fileName)) {
            $this->fileName = $fileName;
        } else {
            $this->fileName = $this->fileController->getDefaultLogFileName();
        }
        $this->fullFilePath = $this->fileController->getLogDirPath() . $this->fileName;
    }

    public function open(): void
    {
        $this->fOpenFileName = fopen($this->fullFilePath, 'a');
    }

    public function write(string $string = ''): void
    {
        if (!is_resource($this->fOpenFileName)) {
            throw new \RuntimeException('Log file is not open for writing');
        }
        fwrite($this->fOpenFileName, self::escapeLine($string) . "\n");
    }

    public function writeString(string $string = ''): void
    {
        $tempFile = fopen($this->fullFilePath, "a");
        if (!is_resource($tempFile)) {
            throw new \RuntimeException('Failed to open log file for writing');
        }
        fwrite($tempFile, self::escapeLine($string) . "\n");
        fclose($tempFile);
    }

    










    private static function escapeLine(string $string): string
    {
        return str_replace(["\r\n", "\r", "\n"], '///n', $string);
    }

    public function close(): void
    {
        if (!is_resource($this->fOpenFileName)) {
            throw new \RuntimeException('Log file is not open');
        }
        fclose($this->fOpenFileName);
    }

    public function refreshFile(): void
    {
        if ($this->fileController->renameFile($this->fileName)) {
            $this->fOpenFileName = null;
            $this->open();
            $this->close();
        }
    }

    public function getContent(): string|false
    {
        if (!file_exists($this->fullFilePath)) {
            return false;
        }
        return file_get_contents($this->fullFilePath);
    }

    public function isMaxFileSize(): bool
    {
        if (\file_exists($this->fullFilePath)) {
            if (filesize($this->fullFilePath) / 1024 >= $this->fileController->getMaxFileSize()) {
                return true;
            }
        }
        return false;
    }
    
}

<?php
/**
 * Created by @just_kiryushka
 * mitup.ru
 */

namespace Mitup\Ai\Helper;

use \Bitrix\Main\Application;

define("LOG_MITUP_AI", "/bitrix/modules/mitup.ai/logs/mitup.ai.log.txt");

class LogHelper
{
    /**
     * Maximum log file size in bytes (default 50 MB)
     */
    const MAX_LOG_SIZE = 52428800; // 50 * 1024 * 1024

    /**
     * Number of lines to keep during rotation (last entries)
     */
    const KEEP_LINES = 1000;

    /**
     * Writes a message to log with file size checking
     * 
     * @param string $message Message to write
     * @param string $logFile Path to log file
     * @param int $maxSize Maximum file size in bytes
     * @param int $keepLines Number of lines to keep during rotation
     */
    public static function writeLog(string $message, string $logFile = LOG_MITUP_AI, int $maxSize = self::MAX_LOG_SIZE, int $keepLines = self::KEEP_LINES): void
    {
        $fullPath = Application::getDocumentRoot() . $logFile;
        
        // Ensure directory exists
        self::ensureDirectoryExists($fullPath);
        
        // Check file size before writing
        if (file_exists($fullPath) && filesize($fullPath) > $maxSize) {
            self::rotateLog($fullPath, $keepLines);
        }
        
        // Write message with timestamp
        $timestamp = date('Y-m-d H:i:s');
        $logEntry = "[{$timestamp}] {$message}" . PHP_EOL;
        
        file_put_contents($fullPath, $logEntry, FILE_APPEND | LOCK_EX);
    }

    /**
     * Performs log file rotation, keeping only the last entries
     * 
     * @param string $logFile Full path to log file
     * @param int $keepLines Number of lines to keep
     */
    private static function rotateLog(string $logFile, int $keepLines): void
    {
        if (!file_exists($logFile)) {
            return;
        }

        // Read file line by line (efficient for large files)
        $lines = [];
        $handle = fopen($logFile, 'r');
        
        if ($handle) {
            while (($line = fgets($handle)) !== false) {
                $lines[] = $line;
                
                // If too many lines accumulated in memory, remove old ones
                if (count($lines) > $keepLines + 100) {
                    $lines = array_slice($lines, -$keepLines);
                }
            }
            fclose($handle);
            
            // Keep only the last entries
            $linesToKeep = array_slice($lines, -$keepLines);
            
            // Add rotation header
            $rotationHeader = "[" . date('Y-m-d H:i:s') . "] === LOG ROTATED: Keeping last {$keepLines} entries ===" . PHP_EOL;
            array_unshift($linesToKeep, $rotationHeader);
            
            // Rewrite the file
            file_put_contents($logFile, implode('', $linesToKeep), LOCK_EX);
        }
    }

    /**
     * Alternative method: creates archive of old log
     * 
     * @param string $logFile Path to log file
     * @param int $maxSize Maximum file size
     */
    public static function rotateLogWithArchive(string $logFile = LOG_MITUP_AI, int $maxSize = self::MAX_LOG_SIZE): void
    {
        $fullPath = Application::getDocumentRoot() . $logFile;
        
        // Ensure directory exists
        self::ensureDirectoryExists($fullPath);
        
        if (!file_exists($fullPath) || filesize($fullPath) <= $maxSize) {
            return;
        }
        
        // Create archive file name
        $pathInfo = pathinfo($fullPath);
        $archiveName = $pathInfo['dirname'] . '/' . $pathInfo['filename'] . '_' . date('Y-m-d_H-i-s') . '.log';
        
        // Move current log to archive
        rename($fullPath, $archiveName);
        
        // Create new log file with header
        $newLogHeader = "[" . date('Y-m-d H:i:s') . "] === NEW LOG FILE STARTED (Previous archived to: " . basename($archiveName) . ") ===" . PHP_EOL;
        file_put_contents($fullPath, $newLogHeader, LOCK_EX);
    }

    /**
     * Gets information about log file
     * 
     * @param string $logFile Path to log file
     * @return array File information
     */
    public static function getLogInfo(string $logFile = LOG_MITUP_AI): array
    {
        $fullPath = Application::getDocumentRoot() . $logFile;
        
        if (!file_exists($fullPath)) {
            return [
                'exists' => false,
                'size' => 0,
                'size_mb' => 0,
                'lines' => 0,
                'last_modified' => null
            ];
        }
        
        $size = filesize($fullPath);
        $lines = 0;
        
        // Count number of lines
        $handle = fopen($fullPath, 'r');
        if ($handle) {
            while (fgets($handle) !== false) {
                $lines++;
            }
            fclose($handle);
        }
        
        return [
            'exists' => true,
            'size' => $size,
            'size_mb' => round($size / 1024 / 1024, 2),
            'lines' => $lines,
            'last_modified' => filemtime($fullPath)
        ];
    }

    /**
     * Clears log file completely
     * 
     * @param string $logFile Path to log file
     */
    public static function clearLog(string $logFile = LOG_MITUP_AI): void
    {
        $fullPath = Application::getDocumentRoot() . $logFile;
        
        // Ensure directory exists
        self::ensureDirectoryExists($fullPath);
        
        $clearHeader = "[" . date('Y-m-d H:i:s') . "] === LOG CLEARED ===" . PHP_EOL;
        file_put_contents($fullPath, $clearHeader, LOCK_EX);
    }

    /**
     * Ensures that the directory for the log file exists
     * 
     * @param string $filePath Full path to the log file
     */
    private static function ensureDirectoryExists(string $filePath): void
    {
        $directory = dirname($filePath);
        
        if (!is_dir($directory)) {
            // Create directory recursively with proper permissions
            if (!mkdir($directory, 0755, true)) {
                error_log("LogHelper: Failed to create directory: {$directory}");
                return;
            }
            
            // Set proper permissions
            chmod($directory, 0755);
        }
    }
}
?>

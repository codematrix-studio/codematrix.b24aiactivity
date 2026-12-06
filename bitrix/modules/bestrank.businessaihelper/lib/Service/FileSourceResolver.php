<?php

namespace Bestrank\BusinessAiHelper\Service;

use Bitrix\Disk\File;
use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\SystemException;

class FileSourceResolver
{
    public const TYPE_FILE = 'file';
    public const TYPE_DISK = 'disk';

    /**
     * @return array{
     *     filePath: string,
     *     originalName: string,
     *     fileDiskName: ?string,
     *     fileSize: int
     * }
     * @throws \Exception
     */
    public static function resolveForParser(int $sourceId, string $sourceType): array
    {
        $sourceType = self::normalizeSourceType($sourceType);
        $diskObject = null;
        $fileId = 0;
        $displayName = null;

        if ($sourceType === self::TYPE_DISK) {
            if (!Loader::includeModule('disk')) {
                throw new \Exception(self::buildParserNotFoundMessage($sourceId, $sourceType, $displayName));
            }

            $diskObject = \Bitrix\Disk\Internals\ObjectTable::query()
                ->where('ID', $sourceId)
                ->setSelect(['NAME', 'FILE_ID'])
                ->fetch();

            if (is_array($diskObject)) {
                $displayName = (string)($diskObject['NAME'] ?? '');
                if (!empty($diskObject['FILE_ID'])) {
                    $fileId = (int)$diskObject['FILE_ID'];
                }
            }
        } else {
            $fileId = $sourceId;
        }

        if ($fileId <= 0) {
            throw new \Exception(self::buildParserNotFoundMessage($sourceId, $sourceType, $displayName));
        }

        $arFile = \CFile::GetByID($fileId)->Fetch();
        if (!$arFile) {
            throw new \Exception(self::buildParserNotFoundMessage($sourceId, $sourceType, $displayName));
        }

        if ($displayName === null || $displayName === '') {
            $displayName = (string)($arFile['ORIGINAL_NAME'] ?? '');
        }

        $filePath = Application::getDocumentRoot() . (string)$arFile['SRC'];
        if (!file_exists($filePath)) {
            $label = self::formatNotFoundLabel($sourceId, $sourceType, $displayName);
            if ($filePath !== '') {
                $pathSuffix = Loc::getMessage(
                    'BR_BAH_FILE_SOURCE_ERROR_FILE_PATH_SUFFIX',
                    ['#PATH#' => $filePath],
                );
                if ($pathSuffix !== null && $pathSuffix !== '') {
                    $label .= $pathSuffix;
                }
            }
            throw new \Exception(self::buildParserNotFoundMessage($sourceId, $sourceType, $displayName, $label));
        }

        return [
            'filePath' => $filePath,
            'originalName' => (string)$arFile['ORIGINAL_NAME'],
            'fileDiskName' => is_array($diskObject) ? ($diskObject['NAME'] ?? null) : null,
            'fileSize' => (int)($arFile['FILE_SIZE'] ?? 0),
        ];
    }

    /**
     * @return array{
     *     path: string,
     *     file_type: string,
     *     height: int,
     *     width: int,
     *     size: int,
     *     name: string,
     *     ext: string
     * }
     * @throws SystemException
     */
    public static function resolveForOcr(int|string $sourceId, string $sourceType): array
    {
        $sourceType = self::normalizeSourceType($sourceType);
        $displayName = null;
        $fileArr = null;

        switch ($sourceType) {
            case self::TYPE_FILE:
                $fileArr = \CFile::GetFileArray($sourceId);
                break;
            case self::TYPE_DISK:
                if (!Loader::includeModule('disk')) {
                    throw new SystemException(self::buildOcrNotFoundMessage($sourceId, $sourceType, $displayName));
                }
                $file = File::getById((int)$sourceId);
                if ($file) {
                    $displayName = $file->getName();
                    $fileArr = $file->getFile();
                }
                break;
            default:
                throw new SystemException(self::buildOcrNotFoundMessage($sourceId, $sourceType, $displayName));
        }

        if (!is_array($fileArr) || empty($fileArr['SRC'])) {
            throw new SystemException(self::buildOcrNotFoundMessage($sourceId, $sourceType, $displayName));
        }

        if ($displayName === null || $displayName === '') {
            $displayName = (string)($fileArr['ORIGINAL_NAME'] ?? '');
        }

        $path = Application::getDocumentRoot() . (string)$fileArr['SRC'];
        if (!is_file($path) || !is_readable($path)) {
            throw new SystemException(self::buildOcrNotFoundMessage($sourceId, $sourceType, $displayName));
        }

        return [
            'path' => $path,
            'file_type' => (string)($fileArr['CONTENT_TYPE'] ?? ''),
            'height' => (int)($fileArr['HEIGHT'] ?? 0),
            'width' => (int)($fileArr['WIDTH'] ?? 0),
            'size' => (int)($fileArr['FILE_SIZE'] ?? 0),
            'name' => (string)($fileArr['ORIGINAL_NAME'] ?? basename($path)),
            'ext' => mb_strtolower(pathinfo((string)($fileArr['ORIGINAL_NAME'] ?? $path), PATHINFO_EXTENSION)),
        ];
    }

    private static function formatNotFoundLabel(
        int|string $sourceId,
        string $sourceType,
        ?string $displayName = null,
    ): string {
        $label = (string)$sourceId;
        if ($displayName !== null && $displayName !== '') {
            $label .= ' (' . $displayName . ')';
        }

        return $label;
    }

    private static function buildParserNotFoundMessage(
        int|string $sourceId,
        string $sourceType,
        ?string $displayName = null,
        ?string $overrideLabel = null,
    ): string {
        Loc::loadMessages(dirname(__DIR__) . '/Parser/Parser.php');
        $label = $overrideLabel ?? self::formatNotFoundLabel($sourceId, $sourceType, $displayName);

        return self::resolveNotFoundMessage('BR_BAH_PARSER_ERROR_FILE_NOT_FOUND', $label);
    }

    public static function buildOcrNotFoundMessage(
        int|string $sourceId,
        string $sourceType,
        ?string $displayName = null,
    ): string {
        Loc::loadMessages(dirname(__DIR__) . '/OCR/OCR.php');
        $label = self::formatNotFoundLabel($sourceId, $sourceType, $displayName);

        return self::resolveNotFoundMessage('BR_BAH_OCR_ERROR_FILE_NOT_FOUND', $label);
    }

    private static function resolveNotFoundMessage(string $messageCode, string $label): string
    {
        $message = Loc::getMessage(
            $messageCode,
            ['#FILE#' => $label],
        );

        if ($message !== null && $message !== '') {
            return $message;
        }

        return (string)Loc::getMessage(
            'BR_BAH_FILE_SOURCE_ERROR_FILE_NOT_FOUND',
            ['#FILE#' => $label],
        );
    }

    private static function normalizeSourceType(string $sourceType): string
    {
        $sourceType = trim(mb_strtolower($sourceType));

        return in_array($sourceType, [self::TYPE_FILE, self::TYPE_DISK], true)
            ? $sourceType
            : self::TYPE_FILE;
    }
}

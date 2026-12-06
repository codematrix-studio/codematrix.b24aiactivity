<?php


namespace Despi\Aiconnector\Main\Iblock\Element;

use Bitrix\Main\Loader;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\WriteMode;
use Despi\Aiconnector\Main\Iblock\PreviousValue;
use Despi\Aiconnector\Main\Iblock\ValueFormatter;
use Despi\Aiconnector\Main\Iblock\WriteResult;
use Despi\Aiconnector\Main\Image\ImageSnapshotService;
use Despi\Aiconnector\Main\Image\ImageSnapshotterInterface;
use Despi\Aiconnector\Main\Image\ImageStepValue;
use Despi\Aiconnector\Main\Image\ModuleFileException;
use Despi\Aiconnector\Main\Image\ModuleFileStore;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class ImageWriter
{
    private const PREVIEW = 'PREVIEW_PICTURE';
    private const DETAIL = 'DETAIL_PICTURE';

    private readonly ImageSnapshotterInterface $snapshotter;

    
    private array $tempFiles = [];

    
    private array $captured = [];

    public function __construct(
        ?ImageSnapshotterInterface $snapshotter = null,
        private readonly ?ModuleFileStore $files = null,
        private readonly PropertyRegistry $properties = new PropertyRegistry(),
        private readonly ElementReader $reader = new ElementReader(),
    ) {
        $this->snapshotter = $snapshotter ?? new ImageSnapshotService();
    }

    





    public function writeField(int $iblockId, int $elementId, string $fieldId, string $value, WriteMode $mode, bool $rollback = false): WriteResult
    {
        Loader::includeModule('iblock');

        if (!StandardFields::isFile($fieldId)) {
            return WriteResult::fail(null, LangMsg::get('IBLOCK_GATEWAY_ELEMENT_FIELD_NOT_WRITABLE', ['#FIELD#' => $fieldId]));
        }

        return $this->guarded(
            $fieldId,
            fn(): WriteResult => $this->doWriteField($iblockId, $elementId, $fieldId, $value, $mode, $rollback),
        );
    }

    private function doWriteField(int $iblockId, int $elementId, string $fieldId, string $value, WriteMode $mode, bool $rollback): WriteResult
    {
        $marker = PreviousValue::decodeImageWrite($value);
        if ($marker !== null) {
            return $rollback ? $this->rollbackField($iblockId, $elementId, $fieldId, $marker) : $this->invalidValue();
        }

        $fileIds = $this->resolveModuleFiles($value);
        if ($fileIds === null) {
            return $this->invalidValue();
        }

        if ($mode === WriteMode::Append) {
            return WriteResult::fail(
                null,
                LangMsg::get('IBLOCK_GATEWAY_ELEMENT_APPEND_NOT_SUPPORTED_FIELD', ['#FIELD#' => $fieldId]),
            );
        }

        $current = $this->fieldFileIds($iblockId, $elementId, $fieldId);
        if ($mode === WriteMode::OnlyIfEmpty && $current !== []) {
            return WriteResult::ok(PreviousValue::encodeImageWrite(0, []), null, ImageStepValue::encode($current));
        }

        $snapshotId = $this->capture($iblockId, $elementId, $fieldId, $mode, $current);

        return $this->replaceField($iblockId, $elementId, $fieldId, $fileIds[0], $current, $snapshotId);
    }

    




    public function writeProperty(int $iblockId, int $elementId, array $propertyMeta, string $value, WriteMode $mode, bool $rollback = false): WriteResult
    {
        Loader::includeModule('iblock');

        return $this->guarded(
            $this->propertyIdent($propertyMeta),
            fn(): WriteResult => $this->doWriteProperty($iblockId, $elementId, $propertyMeta, $value, $mode, $rollback),
        );
    }

    


    private function doWriteProperty(int $iblockId, int $elementId, array $propertyMeta, string $value, WriteMode $mode, bool $rollback): WriteResult
    {
        $marker = PreviousValue::decodeImageWrite($value);
        if ($marker !== null) {
            return $rollback ? $this->rollbackProperty($iblockId, $elementId, $propertyMeta, $marker) : $this->invalidValue();
        }

        $fileIds = $this->resolveModuleFiles($value);
        if ($fileIds === null) {
            return $this->invalidValue();
        }

        $multiple = $this->isMultiple($propertyMeta);
        if ($mode === WriteMode::Append && !$multiple) {
            return WriteResult::fail(
                null,
                LangMsg::get('IBLOCK_GATEWAY_ELEMENT_APPEND_NOT_SUPPORTED_PROPERTY', ['#IDENT#' => $this->propertyIdent($propertyMeta)]),
            );
        }

        $current = $this->propertyFileIds($iblockId, $elementId, $propertyMeta);
        if ($mode === WriteMode::OnlyIfEmpty && $current !== []) {
            return WriteResult::ok(PreviousValue::encodeImageWrite(0, []), null, ImageStepValue::encode($current));
        }

        $snapshotId = 0;
        if ($mode === WriteMode::Overwrite) {
            $snapshotId = $this->capture($iblockId, $elementId, $this->snapshotField($propertyMeta), $mode, $current);
        }

        $arrays = $this->fileArrays($multiple ? $fileIds : [$fileIds[0]]);
        if ($arrays === null) {
            return $this->invalidValue();
        }

        $key = $this->propertyKey($propertyMeta);
        if ($mode === WriteMode::Append) {
            
            $append = [];
            foreach ($arrays as $index => $array) {
                $append['n' . $index] = ['VALUE' => $array];
            }
            \CIBlockElement::SetPropertyValues($elementId, $iblockId, $append, $key);
        } else {
            
            \CIBlockElement::SetPropertyValuesEx($elementId, $iblockId, [$key => $multiple ? $arrays : $arrays[0]]);
        }

        $after = $this->propertyFileIds($iblockId, $elementId, $propertyMeta);
        $added = array_values(array_diff($after, $current));
        if ($added === []) {
            return $this->writeFailed($this->propertyIdent($propertyMeta));
        }

        return WriteResult::ok(PreviousValue::encodeImageWrite($snapshotId, $added), null, ImageStepValue::encode($after));
    }

    






    private function guarded(string $target, \Closure $write): WriteResult
    {
        $this->captured = [];
        try {
            $result = $write();
        } catch (ModuleFileException $e) {
            $result = WriteResult::fail(null, LangMsg::get('IBLOCK_GATEWAY_ELEMENT_FILE_SNAPSHOT_FAILED', [
                '#FIELD#' => $target,
                '#ERROR#' => $e->getMessage(),
            ]));
        } catch (\Throwable $e) {
            $this->discardCaptured();
            throw $e;
        } finally {
            $this->dropTempFiles();
        }

        if (!$result->success) {
            $this->discardCaptured();
        }
        $this->captured = [];

        return $result;
    }

    





    private function capture(int $iblockId, int $elementId, string $targetField, WriteMode $mode, array $current): int
    {
        $snapshotId = $this->snapshotter->captureBefore(EntityType::IblockElement, $iblockId, $elementId, $targetField, $mode, $current);
        if ($snapshotId > 0) {
            $this->captured[] = $snapshotId;
        }

        return $snapshotId;
    }

    private function discardCaptured(): void
    {
        foreach ($this->captured as $snapshotId) {
            try {
                $this->snapshotter->discard($snapshotId);
            } catch (\Throwable $e) {
                unset($e);
            }
        }
        $this->captured = [];
    }

    






    private function replaceField(int $iblockId, int $elementId, string $fieldId, int $fileId, array $current, int $snapshotId): WriteResult
    {
        $previewBefore = [];
        $previewFollows = $fieldId === self::DETAIL && $this->previewFollowsDetail($iblockId, $elementId);
        if ($previewFollows) {
            $previewBefore = $this->fieldFileIds($iblockId, $elementId, self::PREVIEW);
            $this->capture($iblockId, $elementId, self::PREVIEW, WriteMode::Overwrite, $previewBefore);
        }

        $arrays = $this->fileArrays([$fileId]);
        if ($arrays === null) {
            return $this->invalidValue();
        }

        $element = new \CIBlockElement();
        
        
        if (!$element->Update($elementId, [$fieldId => $arrays[0]], false, true, true)) {
            $error = ValueFormatter::asString($element->LAST_ERROR);
            return $error !== '' ? WriteResult::fail(null, $error) : $this->writeFailed($fieldId);
        }

        $after = $this->fieldFileIds($iblockId, $elementId, $fieldId);
        $added = array_values(array_diff($after, $current));
        if ($added === []) {
            return $this->writeFailed($fieldId);
        }
        if ($previewFollows) {
            $added = array_merge($added, array_values(array_diff($this->fieldFileIds($iblockId, $elementId, self::PREVIEW), $previewBefore)));
        }

        return WriteResult::ok(
            PreviousValue::encodeImageWrite($snapshotId, $added),
            null,
            ImageStepValue::encode($after),
        );
    }

    







    private function rollbackField(int $iblockId, int $elementId, string $fieldId, array $marker): WriteResult
    {
        $current = $this->fieldFileIds($iblockId, $elementId, $fieldId);
        $snapshotFiles = $marker['snapshotId'] > 0 ? $this->snapshotter->filesOf($marker['snapshotId']) : null;
        $previewAdded = $fieldId === self::DETAIL && $this->previewHoldsAdded($iblockId, $elementId, $marker['addedFileIds']);

        if ($snapshotFiles !== null) {
            if ($snapshotFiles !== [] && !$this->filesExist($snapshotFiles)) {
                return $this->invalidValue();
            }
            $snapshotId = $this->capture($iblockId, $elementId, $fieldId, WriteMode::Overwrite, $current);
            if ($snapshotFiles === []) {
                $toClear = $current === [] ? [] : [$fieldId];
                if ($previewAdded) {
                    $toClear[] = self::PREVIEW;
                }
                $failed = $this->clearFields($iblockId, $elementId, $toClear);
                return $failed ?? WriteResult::ok(PreviousValue::encodeImageWrite($snapshotId, []), null, '');
            }
            if ($previewAdded) {
                $failed = $this->clearFields($iblockId, $elementId, [self::PREVIEW]);
                if ($failed !== null) {
                    return $failed;
                }
            }

            return $this->replaceField($iblockId, $elementId, $fieldId, $snapshotFiles[0], $current, $snapshotId);
        }

        $toClear = [];
        if ($current !== [] && in_array($current[0], $marker['addedFileIds'], true)) {
            $toClear[] = $fieldId;
        }
        if ($previewAdded) {
            $toClear[] = self::PREVIEW;
        }
        $failed = $this->clearFields($iblockId, $elementId, $toClear);
        if ($failed !== null) {
            return $failed;
        }

        $after = $this->fieldFileIds($iblockId, $elementId, $fieldId);

        return WriteResult::ok(PreviousValue::encodeImageWrite(0, []), null, $after === [] ? '' : ImageStepValue::encode($after));
    }

    




    private function previewHoldsAdded(int $iblockId, int $elementId, array $addedFileIds): bool
    {
        if ($addedFileIds === []) {
            return false;
        }
        $preview = $this->fieldFileIds($iblockId, $elementId, self::PREVIEW);

        return $preview !== [] && in_array($preview[0], $addedFileIds, true);
    }

    






    private function rollbackProperty(int $iblockId, int $elementId, array $propertyMeta, array $marker): WriteResult
    {
        $multiple = $this->isMultiple($propertyMeta);
        $key = $this->propertyKey($propertyMeta);
        $ident = $this->propertyIdent($propertyMeta);
        $current = $this->propertyFileIds($iblockId, $elementId, $propertyMeta);
        $snapshotFiles = $marker['snapshotId'] > 0 ? $this->snapshotter->filesOf($marker['snapshotId']) : null;

        if ($snapshotFiles !== null) {
            $snapshotId = $this->capture($iblockId, $elementId, $this->snapshotField($propertyMeta), WriteMode::Overwrite, $current);
            if ($snapshotFiles === []) {
                if ($current !== []) {
                    \CIBlockElement::SetPropertyValuesEx($elementId, $iblockId, [$key => ['del' => 'Y']]);
                    if ($this->propertyFileIds($iblockId, $elementId, $propertyMeta) !== []) {
                        return $this->writeFailed($ident);
                    }
                }
                return WriteResult::ok(PreviousValue::encodeImageWrite($snapshotId, []), null, '');
            }
            $arrays = $this->filesExist($snapshotFiles) ? $this->fileArrays($multiple ? $snapshotFiles : [$snapshotFiles[0]]) : null;
            if ($arrays === null) {
                return $this->invalidValue();
            }
            \CIBlockElement::SetPropertyValuesEx($elementId, $iblockId, [$key => $multiple ? $arrays : $arrays[0]]);
            $after = $this->propertyFileIds($iblockId, $elementId, $propertyMeta);
            $added = array_values(array_diff($after, $current));
            if ($added === []) {
                return $this->writeFailed($ident);
            }

            return WriteResult::ok(PreviousValue::encodeImageWrite($snapshotId, $added), null, ImageStepValue::encode($after));
        }

        $removed = [];
        if ($multiple) {
            $delete = [];
            foreach ($this->propertyValueIds($iblockId, $elementId, $propertyMeta) as $valueId => $fileId) {
                if (in_array($fileId, $marker['addedFileIds'], true)) {
                    $delete[$valueId] = ['VALUE' => ['del' => 'Y']];
                    $removed[] = $fileId;
                }
            }
            if ($delete !== []) {
                \CIBlockElement::SetPropertyValues($elementId, $iblockId, $delete, $key);
            }
        } elseif ($current !== [] && in_array($current[0], $marker['addedFileIds'], true)) {
            \CIBlockElement::SetPropertyValuesEx($elementId, $iblockId, [$key => ['del' => 'Y']]);
            $removed[] = $current[0];
        }

        $after = $this->propertyFileIds($iblockId, $elementId, $propertyMeta);
        if (array_intersect($removed, $after) !== []) {
            return $this->writeFailed($ident);
        }

        return WriteResult::ok(PreviousValue::encodeImageWrite(0, []), null, $after === [] ? '' : ImageStepValue::encode($after));
    }

    




    private function clearFields(int $iblockId, int $elementId, array $fieldIds): ?WriteResult
    {
        if ($fieldIds === []) {
            return null;
        }

        $fields = [];
        foreach ($fieldIds as $fieldId) {
            $fields[$fieldId] = ['del' => 'Y'];
        }
        $element = new \CIBlockElement();
        if (!$element->Update($elementId, $fields)) {
            $error = ValueFormatter::asString($element->LAST_ERROR);
            return $error !== '' ? WriteResult::fail(null, $error) : $this->writeFailed(implode(', ', $fieldIds));
        }

        foreach ($fieldIds as $fieldId) {
            if ($this->fieldFileIds($iblockId, $elementId, $fieldId) !== []) {
                return $this->writeFailed($fieldId);
            }
        }

        return null;
    }

    



    private function previewFollowsDetail(int $iblockId, int $elementId): bool
    {
        $fields = \CIBlock::GetFields($iblockId);
        $preview = is_array($fields) ? ($fields[self::PREVIEW] ?? null) : null;
        $default = is_array($preview) && is_array($preview['DEFAULT_VALUE'] ?? null) ? $preview['DEFAULT_VALUE'] : [];
        if (($default['FROM_DETAIL'] ?? 'N') !== 'Y') {
            return false;
        }

        return ($default['UPDATE_WITH_DETAIL'] ?? 'N') === 'Y'
            || $this->fieldFileIds($iblockId, $elementId, self::PREVIEW) === [];
    }

    




    private function resolveModuleFiles(string $value): ?array
    {
        $ids = ImageStepValue::decode($value);
        if ($ids === null || $ids === []) {
            return null;
        }

        foreach ($ids as $id) {
            if (!$this->isModuleFile($id)) {
                return null;
            }
        }

        return $ids;
    }

    private function isModuleFile(int $fileId): bool
    {
        return $this->files !== null ? $this->files::isModuleFile($fileId) : ModuleFileStore::isModuleFile($fileId);
    }

    


    private function filesExist(array $fileIds): bool
    {
        foreach ($fileIds as $fileId) {
            if (!is_array(\CFile::GetFileArray($fileId))) {
                return false;
            }
        }

        return true;
    }

    








    private function fileArrays(array $fileIds): ?array
    {
        $arrays = [];
        foreach ($fileIds as $fileId) {
            $array = \CFile::MakeFileArray($fileId);
            $source = is_array($array) ? ($array['tmp_name'] ?? null) : null;
            if (!is_array($array) || !is_string($source) || $source === '' || !is_file($source)) {
                return null;
            }

            $copy = \CTempFile::GetFileName(basename($source));
            $directory = dirname($copy);
            if (!is_dir($directory)) {
                \Bitrix\Main\IO\Directory::createDirectory($directory);
            }
            if (!copy($source, $copy)) {
                return null;
            }
            $this->tempFiles[] = $copy;

            
            $array['tmp_name'] = $copy;
            $arrays[] = $array;
        }

        return $arrays === [] ? null : $arrays;
    }

    private function dropTempFiles(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->tempFiles = [];
    }

    


    private function fieldFileIds(int $iblockId, int $elementId, string $fieldId): array
    {
        return self::ids([$this->reader->readCurrentField($iblockId, $elementId, $fieldId)]);
    }

    



    private function propertyFileIds(int $iblockId, int $elementId, array $propertyMeta): array
    {
        $raw = $this->reader->readCurrentProperty($iblockId, $elementId, $propertyMeta);

        return self::ids(is_array($raw) ? $raw : [$raw]);
    }

    





    private function propertyValueIds(int $iblockId, int $elementId, array $propertyMeta): array
    {
        $result = [];
        $rs = \CIBlockElement::GetProperty($iblockId, $elementId, [], ['ID' => ValueFormatter::asInt($propertyMeta['ID'] ?? null)]);
        while ($row = $rs->Fetch()) {
            $valueId = $row['PROPERTY_VALUE_ID'] ?? null;
            $fileId = ValueFormatter::asInt($row['VALUE'] ?? null);
            if ((is_int($valueId) || is_string($valueId)) && $fileId > 0) {
                $result[$valueId] = $fileId;
            }
        }

        return $result;
    }

    



    private static function ids(array $values): array
    {
        $result = [];
        foreach ($values as $value) {
            $id = ValueFormatter::asInt($value);
            if ($id > 0 && !in_array($id, $result, true)) {
                $result[] = $id;
            }
        }

        return $result;
    }

    


    private function isMultiple(array $propertyMeta): bool
    {
        return ValueFormatter::asString($propertyMeta['MULTIPLE'] ?? null, 'N') === 'Y';
    }

    




    private function propertyKey(array $propertyMeta): int|string
    {
        $code = ValueFormatter::asString($propertyMeta['CODE'] ?? null);

        return $code !== '' ? $code : ValueFormatter::asInt($propertyMeta['ID'] ?? null);
    }

    


    private function propertyIdent(array $propertyMeta): string
    {
        return (string) $this->propertyKey($propertyMeta);
    }

    




    private function snapshotField(array $propertyMeta): string
    {
        return (string) ValueFormatter::asInt($propertyMeta['ID'] ?? null);
    }

    private function invalidValue(): WriteResult
    {
        return WriteResult::fail(null, LangMsg::get('IBLOCK_GATEWAY_ELEMENT_FILE_VALUE_INVALID'));
    }

    private function writeFailed(string $target): WriteResult
    {
        return WriteResult::fail(null, LangMsg::get('IBLOCK_GATEWAY_ELEMENT_FILE_WRITE_FAILED', ['#FIELD#' => $target]));
    }

    





    public function currentFileIds(int $iblockId, int $elementId, string $targetField): array
    {
        Loader::includeModule('iblock');

        if (StandardFields::isFile($targetField)) {
            return $this->fieldFileIds($iblockId, $elementId, $targetField);
        }

        $meta = $this->properties->findByIdent($iblockId, $targetField);
        if ($meta === null || ValueFormatter::asString($meta['PROPERTY_TYPE'] ?? null) !== 'F') {
            return [];
        }

        return $this->propertyFileIds($iblockId, $elementId, $meta);
    }
}

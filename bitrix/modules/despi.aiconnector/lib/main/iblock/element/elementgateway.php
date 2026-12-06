<?php


namespace Despi\Aiconnector\Main\Iblock\Element;

use Despi\Aiconnector\Main\Enum\IblockFieldTypes;
use Despi\Aiconnector\Main\Enum\TargetTextType;
use Despi\Aiconnector\Main\Enum\WriteMode;
use Despi\Aiconnector\Main\Iblock\EntityGatewayInterface;
use Despi\Aiconnector\Main\Iblock\FieldDescriptor;
use Despi\Aiconnector\Main\Iblock\LinkedValuesReader;
use Despi\Aiconnector\Main\Iblock\ValueFormatter;
use Despi\Aiconnector\Main\Iblock\WriteResult;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class ElementGateway implements EntityGatewayInterface
{
    private readonly PropertyRegistry $properties;
    private readonly ElementReader $reader;
    private readonly ElementWriter $writer;
    private readonly LinkedValuesReader $linked;

    public function __construct(
        ?PropertyRegistry $properties = null,
        ?ElementReader $reader = null,
        ?ElementWriter $writer = null,
        ?LinkedValuesReader $linked = null,
    ) {
        $this->properties = $properties ?? new PropertyRegistry();
        $this->linked = $linked ?? new LinkedValuesReader();
        $this->reader = $reader ?? new ElementReader($this->properties, $this->linked);
        $this->writer = $writer ?? new ElementWriter($this->properties, $this->reader);
    }

    




    public function getFields(int $iblockId): array
    {
        return $this->reader->listFields($iblockId);
    }

    public function getSnapshot(int $iblockId, int $elementId): ?ElementSnapshot
    {
        return $this->reader->readSnapshot($iblockId, $elementId);
    }

    



    public function getSnapshotsBatch(int $iblockId, array $elementIds): array
    {
        return $this->reader->readSnapshotsBatch($iblockId, $elementIds);
    }

    public function setField(
        int $iblockId,
        int $elementId,
        string $fieldId,
        mixed $value,
        WriteMode $mode,
        TargetTextType $textType = TargetTextType::Auto,
        bool $sanitizeHtml = true,
    ): WriteResult {
        return $this->writer->setField($iblockId, $elementId, $fieldId, $value, $mode, $textType, $sanitizeHtml);
    }

    public function setProperty(
        int $iblockId,
        int $elementId,
        string $propertyIdent,
        mixed $value,
        WriteMode $mode,
        TargetTextType $textType = TargetTextType::Auto,
        bool $sanitizeHtml = true,
    ): WriteResult {
        return $this->writer->setProperty($iblockId, $elementId, $propertyIdent, $value, $mode, $textType, $sanitizeHtml);
    }

    








    public function setEntityValue(
        int $iblockId,
        int $elementId,
        string $targetField,
        mixed $value,
        WriteMode $mode,
        TargetTextType $textType = TargetTextType::Auto,
        bool $sanitizeHtml = true,
    ): WriteResult {
        if (SeoFields::isSeo($targetField) || StandardFields::isWritable($targetField) || StandardFields::isFile($targetField)) {
            return $this->writer->setField($iblockId, $elementId, $targetField, $value, $mode, $textType, $sanitizeHtml);
        }
        return $this->writer->setProperty($iblockId, $elementId, $targetField, $value, $mode, $textType, $sanitizeHtml);
    }

    





    public function getImageFileIds(int $iblockId, int $elementId, string $targetField): array
    {
        return (new ImageWriter(null, null, $this->properties, $this->reader))->currentFileIds($iblockId, $elementId, $targetField);
    }

    




    public function getLinkedValues(int $iblockId, string $propertyIdent, int $limit, int $offset): array
    {
        $meta = $this->properties->findByIdent($iblockId, $propertyIdent);
        if ($meta === null) {
            throw new \RuntimeException(
                LangMsg::get('IBLOCK_GATEWAY_ELEMENT_PROPERTY_NOT_FOUND', ['#IDENT#' => $propertyIdent]),
            );
        }

        $type = $this->reader->resolvePropertyType($meta);

        return match ($type) {
            IblockFieldTypes::List => $this->linked->fetchEnumValues(ValueFormatter::asInt($meta['ID'] ?? null), $limit, $offset),
            IblockFieldTypes::IblockElementBinding => $this->linked->fetchIblockElements(
                ValueFormatter::asInt($meta['LINK_IBLOCK_ID'] ?? null),
                $limit,
                $offset,
            ),
            IblockFieldTypes::HlblockElementBinding => $this->linked->fetchHlblockDirectoryByTableName(
                $this->extractDirectoryTableName($meta),
                $limit,
                $offset,
            ),
            default => throw new \RuntimeException(
                LangMsg::get('IBLOCK_GATEWAY_ELEMENT_PROPERTY_NOT_LINKED', ['#IDENT#' => $propertyIdent]),
            ),
        };
    }

    public function resolveLinkedValue(int $iblockId, string $propertyIdent, int|string $value): ?string
    {
        $meta = $this->properties->findByIdent($iblockId, $propertyIdent);
        if ($meta === null) {
            return null;
        }

        $type = $this->reader->resolvePropertyType($meta);

        return match ($type) {
            IblockFieldTypes::List => $this->linked->resolveEnumValue(ValueFormatter::asInt($meta['ID'] ?? null), $value),
            IblockFieldTypes::IblockElementBinding => $this->linked->resolveIblockElementValue($value),
            IblockFieldTypes::HlblockElementBinding => $this->linked->resolveHlblockDirectoryValueByTableName(
                $this->extractDirectoryTableName($meta),
                $value,
            ),
            default => null,
        };
    }

    


    private function extractDirectoryTableName(array $meta): string
    {
        $settings = $meta['USER_TYPE_SETTINGS_LIST'] ?? $meta['USER_TYPE_SETTINGS'] ?? [];
        if (is_string($settings)) {
            $settings = unserialize($settings, ['allowed_classes' => false]);
            if (!is_array($settings)) {
                $settings = [];
            }
        }
        if (!is_array($settings)) {
            return '';
        }
        $table = $settings['TABLE_NAME'] ?? '';
        return is_string($table) ? $table : '';
    }
}

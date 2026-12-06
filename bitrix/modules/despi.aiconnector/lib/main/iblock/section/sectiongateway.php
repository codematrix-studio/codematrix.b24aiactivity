<?php


namespace Despi\Aiconnector\Main\Iblock\Section;

use Despi\Aiconnector\Main\Enum\IblockFieldTypes;
use Despi\Aiconnector\Main\Enum\TargetTextType;
use Despi\Aiconnector\Main\Enum\WriteMode;
use Despi\Aiconnector\Main\Iblock\EntityGatewayInterface;
use Despi\Aiconnector\Main\Iblock\FieldDescriptor;
use Despi\Aiconnector\Main\Iblock\LinkedValuesReader;
use Despi\Aiconnector\Main\Iblock\ValueFormatter;
use Despi\Aiconnector\Main\Iblock\WriteResult;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class SectionGateway implements EntityGatewayInterface
{
    private readonly UserFieldRegistry $userFields;
    private readonly SectionReader $reader;
    private readonly SectionWriter $writer;
    private readonly LinkedValuesReader $linked;

    public function __construct(
        ?UserFieldRegistry $userFields = null,
        ?SectionReader $reader = null,
        ?SectionWriter $writer = null,
        ?LinkedValuesReader $linked = null,
    ) {
        $this->userFields = $userFields ?? new UserFieldRegistry();
        $this->linked = $linked ?? new LinkedValuesReader();
        $this->reader = $reader ?? new SectionReader($this->userFields, $this->linked);
        $this->writer = $writer ?? new SectionWriter($this->userFields, $this->reader);
    }

    


    public function getFields(int $iblockId): array
    {
        return $this->reader->listFields($iblockId);
    }

    public function getSnapshot(int $iblockId, int $sectionId): ?SectionSnapshot
    {
        return $this->reader->readSnapshot($iblockId, $sectionId);
    }

    



    public function getSnapshotsBatch(int $iblockId, array $sectionIds): array
    {
        return $this->reader->readSnapshotsBatch($iblockId, $sectionIds);
    }

    public function setField(
        int $iblockId,
        int $sectionId,
        string $fieldId,
        mixed $value,
        WriteMode $mode,
        TargetTextType $textType = TargetTextType::Auto,
        bool $sanitizeHtml = true,
    ): WriteResult {
        return $this->writer->setField($iblockId, $sectionId, $fieldId, $value, $mode, $textType, $sanitizeHtml);
    }

    public function setUserField(
        int $iblockId,
        int $sectionId,
        string $userFieldIdent,
        mixed $value,
        WriteMode $mode,
        TargetTextType $textType = TargetTextType::Auto,
    ): WriteResult {
        return $this->writer->setUserField($iblockId, $sectionId, $userFieldIdent, $value, $mode, $textType);
    }

    










    public function setEntityValue(
        int $iblockId,
        int $sectionId,
        string $targetField,
        mixed $value,
        WriteMode $mode,
        TargetTextType $textType = TargetTextType::Auto,
        bool $sanitizeHtml = true,
    ): WriteResult {
        if (SeoFields::isSeo($targetField) || StandardFields::isStandard($targetField)) {
            return $this->writer->setField($iblockId, $sectionId, $targetField, $value, $mode, $textType, $sanitizeHtml);
        }
        return $this->writer->setUserField($iblockId, $sectionId, $targetField, $value, $mode, $textType);
    }

    




    public function getLinkedValues(int $iblockId, string $userFieldIdent, int $limit, int $offset): array
    {
        $meta = $this->userFields->findByIdent($iblockId, $userFieldIdent);
        if ($meta === null) {
            throw new \RuntimeException(
                LangMsg::get('IBLOCK_GATEWAY_SECTION_USER_FIELD_NOT_FOUND', ['#IDENT#' => $userFieldIdent]),
            );
        }

        $type = $this->reader->resolveUserFieldType($meta);
        $userTypeId = ValueFormatter::asString($meta['USER_TYPE_ID'] ?? null);

        if ($type === IblockFieldTypes::List) {
            return $this->linked->fetchUfEnumValues(ValueFormatter::asInt($meta['ID'] ?? null), $limit, $offset);
        }

        if ($type === IblockFieldTypes::IblockElementBinding) {
            $linkIblockId = $this->extractLinkIblockId($meta);
            if ($userTypeId === 'iblock_section') {
                return $this->linked->fetchIblockSections($linkIblockId, $limit, $offset);
            }
            return $this->linked->fetchIblockElements($linkIblockId, $limit, $offset);
        }

        if ($type === IblockFieldTypes::HlblockElementBinding) {
            $hlblockId = $this->extractHlblockId($meta);
            return $this->linked->fetchHlblockDirectoryById($hlblockId, $limit, $offset);
        }

        throw new \RuntimeException(
            LangMsg::get('IBLOCK_GATEWAY_SECTION_USER_FIELD_NOT_LINKED', ['#IDENT#' => $userFieldIdent]),
        );
    }

    public function resolveLinkedValue(int $iblockId, string $userFieldIdent, int|string $value): ?string
    {
        $meta = $this->userFields->findByIdent($iblockId, $userFieldIdent);
        if ($meta === null) {
            return null;
        }

        $type = $this->reader->resolveUserFieldType($meta);
        $userTypeId = ValueFormatter::asString($meta['USER_TYPE_ID'] ?? null);

        if ($type === IblockFieldTypes::List) {
            return $this->linked->resolveUfEnumValue($value);
        }

        if ($type === IblockFieldTypes::IblockElementBinding) {
            return $userTypeId === 'iblock_section'
                ? $this->linked->resolveIblockSectionValue($value)
                : $this->linked->resolveIblockElementValue($value);
        }

        if ($type === IblockFieldTypes::HlblockElementBinding) {
            $hlblockId = $this->extractHlblockId($meta);
            return $this->linked->resolveHlblockDirectoryValueById($hlblockId, $value);
        }

        return null;
    }

    


    private function extractLinkIblockId(array $meta): int
    {
        $settings = $meta['SETTINGS'] ?? [];
        if (is_array($settings)) {
            $id = $settings['IBLOCK_ID'] ?? 0;
            if (is_numeric($id)) {
                return (int) $id;
            }
        }
        return 0;
    }

    


    private function extractHlblockId(array $meta): int
    {
        $settings = $meta['SETTINGS'] ?? [];
        if (is_array($settings)) {
            $id = $settings['HLBLOCK_ID'] ?? $settings['HLFIELD_ID'] ?? 0;
            if (is_numeric($id)) {
                return (int) $id;
            }
        }
        return 0;
    }
}

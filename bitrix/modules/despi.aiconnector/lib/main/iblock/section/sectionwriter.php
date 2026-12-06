<?php


namespace Despi\Aiconnector\Main\Iblock\Section;

use Bitrix\Main\Loader;
use Despi\Aiconnector\Main\Enum\IblockFieldTypes;
use Despi\Aiconnector\Main\Enum\TargetTextType;
use Despi\Aiconnector\Main\Enum\WriteMode;
use Despi\Aiconnector\Main\Iblock\HtmlTextComposer;
use Despi\Aiconnector\Main\Iblock\ValueFormatter;
use Despi\Aiconnector\Main\Iblock\WriteResult;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class SectionWriter
{
    public function __construct(
        private readonly UserFieldRegistry $userFields = new UserFieldRegistry(),
        private readonly SectionReader $reader = new SectionReader(),
    ) {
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
        Loader::includeModule('iblock');

        if (SeoFields::isSeo($fieldId)) {
            return $this->setSeoField($iblockId, $sectionId, $fieldId, $value, $mode);
        }

        if (StandardFields::isFile($fieldId)) {
            return WriteResult::fail(null, LangMsg::get('IBLOCK_GATEWAY_SECTION_FILE_WRITE_NOT_SUPPORTED'));
        }

        if (!StandardFields::isWritable($fieldId)) {
            return WriteResult::fail(
                null,
                LangMsg::get('IBLOCK_GATEWAY_SECTION_FIELD_NOT_WRITABLE', ['#FIELD#' => $fieldId]),
            );
        }

        if ($mode === WriteMode::Append && !StandardFields::isAppendable($fieldId)) {
            return WriteResult::fail(
                null,
                LangMsg::get('IBLOCK_GATEWAY_SECTION_APPEND_NOT_SUPPORTED_FIELD', ['#FIELD#' => $fieldId]),
            );
        }

        $previousValue = $this->reader->readCurrentField($iblockId, $sectionId, $fieldId);
        $previousTextType = StandardFields::isText($fieldId)
            ? $this->normalizeTextType($this->reader->readCurrentField($iblockId, $sectionId, $fieldId . '_TYPE'))
            : '';
        $stringValue = ValueFormatter::asString($value);
        $separator = StandardFields::appendSeparator($fieldId);
        $merge = fn (string $newValue, mixed $previous): ?string => $this->applyWriteMode($newValue, $previous, $mode, $separator);

        if (StandardFields::isText($fieldId)) {
            
            $prepared = HtmlTextComposer::compose($stringValue, $previousValue, $previousTextType, $merge, $textType, $sanitizeHtml);
            if ($prepared === null) {
                return WriteResult::ok($previousValue, $previousTextType);
            }
            $fields = [$fieldId => $prepared['value'], $fieldId . '_TYPE' => $prepared['type']];
        } else {
            $finalValue = $merge($stringValue, $previousValue);
            if ($finalValue === null) {
                return WriteResult::ok($previousValue, $previousTextType);
            }
            $fields = [$fieldId => $finalValue];
        }

        $section = new \CIBlockSection();
        $ok = $section->Update($sectionId, $fields);
        if (!$ok) {
            return WriteResult::fail($previousValue, ValueFormatter::asString($section->LAST_ERROR), $previousTextType);
        }

        return WriteResult::ok($previousValue, $previousTextType);
    }

    


    private function normalizeTextType(mixed $stored): string
    {
        $value = is_string($stored) ? strtolower(trim($stored)) : '';
        return $value === 'html' ? 'html' : 'text';
    }

    



    private function setSeoField(
        int $iblockId,
        int $sectionId,
        string $fieldId,
        mixed $value,
        WriteMode $mode,
    ): WriteResult {
        $previousValue = $this->reader->readCurrentSeoTemplate($iblockId, $sectionId, $fieldId);
        $stringValue = ValueFormatter::asString($value);

        $finalValue = $this->applyWriteMode($stringValue, $previousValue, $mode, SeoFields::appendSeparator($fieldId));
        if ($finalValue === null) {
            return WriteResult::ok($previousValue, '');
        }

        $templates = new \Bitrix\Iblock\InheritedProperty\SectionTemplates($iblockId, $sectionId);
        $templates->set([$fieldId => $finalValue]);

        return WriteResult::ok($previousValue, '');
    }

    public function setUserField(
        int $iblockId,
        int $sectionId,
        string $userFieldIdent,
        mixed $value,
        WriteMode $mode,
        TargetTextType $textType = TargetTextType::Auto,
    ): WriteResult {
        unset($textType);
        Loader::includeModule('iblock');

        $meta = $this->userFields->findByIdent($iblockId, $userFieldIdent);
        if ($meta === null) {
            return WriteResult::fail(
                null,
                LangMsg::get('IBLOCK_GATEWAY_SECTION_USER_FIELD_NOT_FOUND', ['#IDENT#' => $userFieldIdent]),
            );
        }

        $type = $this->reader->resolveUserFieldType($meta);
        if ($type === IblockFieldTypes::File || $type === IblockFieldTypes::FileMultiple) {
            return WriteResult::fail(null, LangMsg::get('IBLOCK_GATEWAY_SECTION_FILE_WRITE_NOT_SUPPORTED'));
        }

        $fieldName = ValueFormatter::asString($meta['FIELD_NAME'] ?? null);
        if ($fieldName === '') {
            return WriteResult::fail(
                null,
                LangMsg::get('IBLOCK_GATEWAY_SECTION_USER_FIELD_NOT_FOUND', ['#IDENT#' => $userFieldIdent]),
            );
        }

        if ($mode === WriteMode::Append && !$this->isUserFieldAppendable($meta, $type)) {
            return WriteResult::fail(
                null,
                LangMsg::get('IBLOCK_GATEWAY_SECTION_APPEND_NOT_SUPPORTED_USER_FIELD', ['#IDENT#' => $userFieldIdent]),
            );
        }

        $previousValue = $this->reader->readCurrentUserField($iblockId, $sectionId, $fieldName);

        if (is_array($value)) {
            
            
            $section = new \CIBlockSection();
            $ok = $section->Update($sectionId, [$fieldName => array_values($value)]);
            if (!$ok) {
                return WriteResult::fail($previousValue, ValueFormatter::asString($section->LAST_ERROR));
            }

            return WriteResult::ok($previousValue, '');
        }

        $stringValue = ValueFormatter::asString($value);

        $finalValue = $this->applyWriteMode($stringValue, $previousValue, $mode, ' ');
        if ($finalValue === null) {
            return WriteResult::ok($previousValue, '');
        }

        $casted = $this->castValue($finalValue, $meta, $type);
        if (ValueFormatter::asString($meta['MULTIPLE'] ?? null) === 'Y' && !is_array($casted)) {
            
            
            $casted = [$casted];
        }

        $section = new \CIBlockSection();
        $ok = $section->Update($sectionId, [$fieldName => $casted]);
        if (!$ok) {
            return WriteResult::fail($previousValue, ValueFormatter::asString($section->LAST_ERROR));
        }

        return WriteResult::ok($previousValue, '');
    }

    


    private function castValue(string $value, array $meta, ?IblockFieldTypes $type): mixed
    {
        if ($type === IblockFieldTypes::Double) {
            return is_numeric($value) ? $value + 0 : $value;
        }

        if ($type === IblockFieldTypes::Integer) {
            return is_numeric($value) ? (int) $value : $value;
        }

        if ($type === IblockFieldTypes::Date) {
            return $this->castDateValue($value, false);
        }

        if ($type === IblockFieldTypes::DateTime) {
            return $this->castDateValue($value, true);
        }

        if ($type === IblockFieldTypes::Boolean) {
            $lc = strtolower($value);
            if ($lc === '1' || $lc === 'y' || $lc === 'true') {
                return 1;
            }
            if ($lc === '0' || $lc === 'n' || $lc === 'false' || $lc === '') {
                return 0;
            }
            return $value;
        }

        if ($type === IblockFieldTypes::List) {
            $userFieldId = ValueFormatter::asInt($meta['ID'] ?? null);
            return $this->resolveUfEnumValue($userFieldId, $value);
        }

        return $value;
    }

    






    private function castDateValue(string $value, bool $withTime): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        $formats = $withTime
            ? ['Y-m-d H:i:s', 'Y-m-d\TH:i:s', 'd.m.Y H:i:s', 'Y-m-d', 'd.m.Y']
            : ['Y-m-d', 'd.m.Y', 'Y-m-d H:i:s', 'd.m.Y H:i:s'];

        foreach ($formats as $format) {
            try {
                $date = $withTime
                    ? new \Bitrix\Main\Type\DateTime($value, $format)
                    : new \Bitrix\Main\Type\Date($value, $format);
                return (string) $date;
            } catch (\Throwable) {
                
            }
        }

        return $value;
    }

    private function resolveUfEnumValue(int $userFieldId, string $value): mixed
    {
        $rs = \CUserFieldEnum::GetList(
            [],
            ['USER_FIELD_ID' => $userFieldId, 'VALUE' => $value],
        );
        $row = $rs->Fetch();
        if (is_array($row) && isset($row['ID'])) {
            return $row['ID'];
        }
        return $value;
    }

    private function applyWriteMode(string $value, mixed $previousValue, WriteMode $mode, string $appendSeparator = ''): ?string
    {
        $prevStr = is_string($previousValue) ? $previousValue : '';

        return match ($mode) {
            WriteMode::Overwrite => $value,
            WriteMode::Append => $prevStr === '' ? $value : $prevStr . $appendSeparator . $value,
            WriteMode::OnlyIfEmpty => $this->isEmptyPrevious($previousValue) ? $value : null,
        };
    }

    




    private function isEmptyPrevious(mixed $previousValue): bool
    {
        if (is_array($previousValue)) {
            foreach ($previousValue as $item) {
                if (!$this->isEmptyPrevious($item)) {
                    return false;
                }
            }
            return true;
        }

        if ($previousValue instanceof \Stringable) {
            return (string) $previousValue === '';
        }

        return ValueFormatter::toString($previousValue) === '';
    }

    





    private function isUserFieldAppendable(array $meta, ?IblockFieldTypes $type): bool
    {
        if ($type !== IblockFieldTypes::String) {
            return false;
        }
        $multiple = isset($meta['MULTIPLE']) && is_string($meta['MULTIPLE']) ? $meta['MULTIPLE'] : '';
        return $multiple !== 'Y';
    }
}

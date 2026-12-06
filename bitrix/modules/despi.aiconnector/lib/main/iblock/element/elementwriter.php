<?php


namespace Despi\Aiconnector\Main\Iblock\Element;

use Bitrix\Main\Loader;
use Despi\Aiconnector\Main\Enum\IblockFieldTypes;
use Despi\Aiconnector\Main\Enum\TargetTextType;
use Despi\Aiconnector\Main\Enum\WriteMode;
use Despi\Aiconnector\Main\Iblock\HtmlTextComposer;
use Despi\Aiconnector\Main\Iblock\ValueFormatter;
use Despi\Aiconnector\Main\Iblock\WriteResult;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class ElementWriter
{
    private readonly ImageWriter $images;

    public function __construct(
        private readonly PropertyRegistry $properties = new PropertyRegistry(),
        private readonly ElementReader $reader = new ElementReader(),
        ?ImageWriter $images = null,
    ) {
        $this->images = $images ?? new ImageWriter(null, null, $this->properties, $this->reader);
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
        Loader::includeModule('iblock');

        if (SeoFields::isSeo($fieldId)) {
            return $this->setSeoField($iblockId, $elementId, $fieldId, $value, $mode);
        }

        if (StandardFields::isFile($fieldId)) {
            
            return $this->images->writeField($iblockId, $elementId, $fieldId, ValueFormatter::asString($value), $mode, !$sanitizeHtml);
        }

        if (!StandardFields::isWritable($fieldId)) {
            return WriteResult::fail(
                null,
                LangMsg::get('IBLOCK_GATEWAY_ELEMENT_FIELD_NOT_WRITABLE', ['#FIELD#' => $fieldId]),
            );
        }

        if ($mode === WriteMode::Append && !StandardFields::isAppendable($fieldId)) {
            return WriteResult::fail(
                null,
                LangMsg::get('IBLOCK_GATEWAY_ELEMENT_APPEND_NOT_SUPPORTED_FIELD', ['#FIELD#' => $fieldId]),
            );
        }

        $previousValue = $this->reader->readCurrentField($iblockId, $elementId, $fieldId);
        $previousTextType = StandardFields::isText($fieldId)
            ? $this->normalizeTextType($this->reader->readCurrentField($iblockId, $elementId, $fieldId . '_TYPE'))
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

        $element = new \CIBlockElement();
        $ok = $element->Update($elementId, $fields);
        if (!$ok) {
            return WriteResult::fail($previousValue, ValueFormatter::asString($element->LAST_ERROR), $previousTextType);
        }

        return WriteResult::ok($previousValue, $previousTextType);
    }

    



    private function setSeoField(
        int $iblockId,
        int $elementId,
        string $fieldId,
        mixed $value,
        WriteMode $mode,
    ): WriteResult {
        $previousValue = $this->reader->readCurrentSeoTemplate($iblockId, $elementId, $fieldId);
        $stringValue = ValueFormatter::asString($value);

        $finalValue = $this->applyWriteMode($stringValue, $previousValue, $mode, SeoFields::appendSeparator($fieldId));
        if ($finalValue === null) {
            return WriteResult::ok($previousValue, '');
        }

        $templates = new \Bitrix\Iblock\InheritedProperty\ElementTemplates($iblockId, $elementId);
        $templates->set([$fieldId => $finalValue]);

        return WriteResult::ok($previousValue, '');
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
        Loader::includeModule('iblock');

        $meta = $this->properties->findByIdent($iblockId, $propertyIdent);
        if ($meta === null) {
            return WriteResult::fail(
                null,
                LangMsg::get('IBLOCK_GATEWAY_ELEMENT_PROPERTY_NOT_FOUND', ['#IDENT#' => $propertyIdent]),
            );
        }

        $type = $this->reader->resolvePropertyType($meta);
        if ($type === IblockFieldTypes::File || $type === IblockFieldTypes::FileMultiple) {
            return $this->images->writeProperty($iblockId, $elementId, $meta, ValueFormatter::asString($value), $mode, !$sanitizeHtml);
        }

        if ($mode === WriteMode::Append && !$this->isPropertyAppendable($meta, $type)) {
            return WriteResult::fail(
                null,
                LangMsg::get('IBLOCK_GATEWAY_ELEMENT_APPEND_NOT_SUPPORTED_PROPERTY', ['#IDENT#' => $propertyIdent]),
            );
        }

        $isHtml = $this->isHtmlProperty($meta);
        if ($isHtml && $this->isMultipleProperty($meta)) {
            
            
            $previousValue = HtmlPropertyValue::listFromRaw(
                $this->reader->readCurrentProperty($iblockId, $elementId, $meta),
            );
            $previousTextType = '';
        } elseif ($isHtml) {
            
            
            $html = $this->reader->readCurrentHtmlProperty($iblockId, $elementId, $meta);
            $previousValue = $html === null ? null : $html['text'];
            $previousTextType = $html === null ? 'text' : $html['type'];
        } else {
            $previousValue = $this->reader->readCurrentProperty($iblockId, $elementId, $meta);
            $previousTextType = '';
        }

        if (is_array($value)) {
            
            
            
            
            $values = $isHtml ? $this->htmlValuesForWrite($value) : array_values($value);
            $key = $this->propertyKeyForWrite($meta);
            \CIBlockElement::SetPropertyValuesEx($elementId, $iblockId, [$key => $values]);

            return WriteResult::ok($previousValue, $previousTextType);
        }

        $stringValue = ValueFormatter::asString($value);
        $separator = $this->resolvePropertyAppendSeparator($meta);
        $merge = fn (string $newValue, mixed $previous): ?string => $this->applyWriteMode($newValue, $previous, $mode, $separator);

        if ($isHtml) {
            
            $prepared = HtmlTextComposer::compose($stringValue, $previousValue, $previousTextType, $merge, $textType, $sanitizeHtml);
            if ($prepared === null) {
                return WriteResult::ok($previousValue, $previousTextType);
            }
            
            
            
            $casted = ['VALUE' => ['TEXT' => $prepared['value'], 'TYPE' => strtoupper($prepared['type'])]];
        } else {
            $finalValue = $merge($stringValue, $previousValue);
            if ($finalValue === null) {
                return WriteResult::ok($previousValue, $previousTextType);
            }
            $casted = $this->castValue($finalValue, $meta, $type);
        }

        $key = $this->propertyKeyForWrite($meta);

        \CIBlockElement::SetPropertyValuesEx($elementId, $iblockId, [$key => $casted]);

        return WriteResult::ok($previousValue, $previousTextType);
    }

    


    private function isHtmlProperty(array $meta): bool
    {
        $userType = isset($meta['USER_TYPE']) && is_string($meta['USER_TYPE']) ? $meta['USER_TYPE'] : '';
        return $userType === 'HTML';
    }

    


    private function isMultipleProperty(array $meta): bool
    {
        return ValueFormatter::asString($meta['MULTIPLE'] ?? null, 'N') === 'Y';
    }

    






    private function htmlValuesForWrite(array $values): array
    {
        $result = [];
        foreach (HtmlPropertyValue::listFromRaw(array_values($values)) as $pair) {
            $result[] = ['VALUE' => $pair];
        }

        return $result;
    }

    




    private function normalizeTextType(mixed $stored): string
    {
        return HtmlPropertyValue::normalizeType($stored);
    }

    


    private function propertyKeyForWrite(array $meta): int|string
    {
        $code = isset($meta['CODE']) && is_string($meta['CODE']) ? $meta['CODE'] : '';
        if ($code !== '') {
            return $code;
        }
        return ValueFormatter::asInt($meta['ID'] ?? null);
    }

    


    private function castValue(string $value, array $meta, ?IblockFieldTypes $type): mixed
    {
        if ($type === IblockFieldTypes::Double) {
            return is_numeric($value) ? $value + 0 : $value;
        }

        if ($type === IblockFieldTypes::List) {
            $propertyId = ValueFormatter::asInt($meta['ID'] ?? null);
            return $this->resolveListValue($propertyId, $value);
        }

        return $value;
    }

    private function resolveListValue(int $propertyId, string $value): mixed
    {
        $rs = \CIBlockPropertyEnum::GetList(
            [],
            ['PROPERTY_ID' => $propertyId, 'VALUE' => $value],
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

    





    private function isPropertyAppendable(array $meta, ?IblockFieldTypes $type): bool
    {
        if ($type !== IblockFieldTypes::String) {
            return false;
        }
        $multiple = isset($meta['MULTIPLE']) && is_string($meta['MULTIPLE']) ? $meta['MULTIPLE'] : '';
        return $multiple !== 'Y';
    }

    





    private function resolvePropertyAppendSeparator(array $meta): string
    {
        $userType = isset($meta['USER_TYPE']) && is_string($meta['USER_TYPE']) ? $meta['USER_TYPE'] : '';
        return $userType === 'HTML' ? "\n" : ' ';
    }
}

<?php
namespace Mitup\Ai\Service\TaskProcessor;

use Mitup\Ai\Helper\SourceFieldHelper;

class EmptyFieldChecker
{
    /**
     * Check if field is empty for element
     * @param int $elementId Element ID
     * @param int $iblockId IBlock ID
     * @param string $fieldCode Field code
     * @return array ['isEmpty' => bool, 'value' => string]
     */
    public static function checkElementField(int $elementId, int $iblockId, string $fieldCode): array
    {
        $fieldValue = '';
        $propertyCodes = [];

        // Код поля приходит из задачи (ранее — из запроса), поэтому до подстановки в $arSelect
        // сверяем его с белым списком полей инфоблока. Неизвестный код считаем «не пустым»,
        // чтобы не перезаписывать непроверяемое поле.
        if (!SourceFieldHelper::isAllowedSourceCode($fieldCode, 'E', $iblockId)) {
            return ['isEmpty' => false, 'value' => ''];
        }
        
        $propsCheck = \CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId]);
        while ($prop = $propsCheck->Fetch()) {
            $propertyCodes[] = $prop['CODE'];
        }
        
        $selectFields = ['ID', 'IBLOCK_ID'];
        if (!in_array($fieldCode, ['ELEMENT_META_TITLE', 'ELEMENT_META_DESCRIPTION']) && !in_array($fieldCode, $propertyCodes)) {
            $selectFields[] = $fieldCode;
        }

        // UF-поля возвращаются ядром только при наличии 'UF_*' в выборке
        $selectFields = SourceFieldHelper::withUserFieldsSelect($selectFields, [$fieldCode]);
        
        $res = \CIBlockElement::GetList([], [
            'IBLOCK_ID' => $iblockId,
            'ID' => $elementId,
            'SHOW_NEW' => 'Y',
            'CHECK_PERMISSIONS' => 'N'
        ], false, false, $selectFields);
        
        if ($el = $res->GetNextElement()) {
            $fields = $el->GetFields();
            $props = $el->GetProperties();
            
            if (array_key_exists($fieldCode, $fields)) {
                $fieldValue = (string)($fields[$fieldCode] ?? '');
            } elseif (isset($props[$fieldCode])) {
                $prop = $props[$fieldCode];
                if (isset($prop['PROPERTY_TYPE']) && $prop['PROPERTY_TYPE'] === 'L') {
                    if (isset($prop['VALUE_ENUM']) && !empty($prop['VALUE_ENUM'])) {
                        $propValue = $prop['VALUE_ENUM'];
                    } else {
                        // Fallback: convert ID(s) to text via GetPropertyEnum
                        $enumIds = is_array($prop['VALUE']) ? $prop['VALUE'] : [$prop['VALUE']];
                        $enumTexts = [];
                        foreach ($enumIds as $enumId) {
                            if (empty($enumId)) continue;
                            $enumRes = \CIBlockPropertyEnum::GetList([], ['ID' => $enumId]);
                            if ($enum = $enumRes->Fetch()) {
                                $enumTexts[] = $enum['VALUE'];
                            }
                        }
                        $propValue = !empty($enumTexts) ? (count($enumTexts) === 1 ? $enumTexts[0] : $enumTexts) : '';
                    }
                } else {
                    $propValue = $prop['VALUE'] ?? '';
                }
                
                // Handle arrays (multiple values) - join with comma for checking
                if (is_array($propValue)) {
                    $fieldValue = !empty($propValue) ? implode(', ', array_map('trim', array_filter($propValue))) : '';
                } else {
                    $fieldValue = (string)$propValue;
                }
            } elseif (in_array($fieldCode, ['ELEMENT_META_TITLE', 'ELEMENT_META_DESCRIPTION'])) {
                $ipropValues = new \Bitrix\Iblock\InheritedProperty\ElementValues($iblockId, $elementId);
                $seo = $ipropValues->getValues();
                $fieldValue = (string)($seo[$fieldCode] ?? '');
            }
        }
        
        $fieldValueStripped = trim(strip_tags($fieldValue));
        $isEmpty = ($fieldValueStripped === '' && !($fieldValue !== '' && preg_match('/\/bitrix\/modules\/mitup\.ai\/uploads\//', $fieldValue)));
        
        return ['isEmpty' => $isEmpty, 'value' => $fieldValue];
    }

    /**
     * Check if field is empty for section
     * @param int $sectionId Section ID
     * @param int $iblockId IBlock ID (если 0 — определяется по разделу)
     * @param string $fieldCode Field code
     * @return array ['isEmpty' => bool, 'value' => string]
     */
    public static function checkSectionField(int $sectionId, int $iblockId, string $fieldCode): array
    {
        $fieldValue = '';

        if ($iblockId <= 0) {
            $rsSectionInfo = \CIBlockSection::GetList([], ['ID' => $sectionId], false, ['ID', 'IBLOCK_ID']);
            $sectionInfo = $rsSectionInfo->GetNext();
            $iblockId = (int)($sectionInfo['IBLOCK_ID'] ?? 0);
        }

        // Тот же белый список, что и для элементов: не пускаем произвольный код поля в $arSelect.
        if (!SourceFieldHelper::isAllowedSourceCode($fieldCode, 'S', $iblockId)) {
            return ['isEmpty' => false, 'value' => ''];
        }
        
        $selectFields = ['ID', 'IBLOCK_ID'];
        if (!in_array($fieldCode, ['SECTION_META_TITLE', 'SECTION_META_DESCRIPTION'])) {
            $selectFields[] = $fieldCode;
        }

        // UF-поля возвращаются ядром только при наличии 'UF_*' в выборке
        $selectFields = SourceFieldHelper::withUserFieldsSelect($selectFields, [$fieldCode]);
        
        $res = \CIBlockSection::GetList([], ['ID' => $sectionId], false, $selectFields);
        
        if ($sec = $res->GetNext()) {
            if (array_key_exists($fieldCode, $sec)) {
                $fieldValue = (string)($sec[$fieldCode] ?? '');
            } elseif (in_array($fieldCode, ['SECTION_META_TITLE', 'SECTION_META_DESCRIPTION'])) {
                $ipropValues = new \Bitrix\Iblock\InheritedProperty\SectionValues($sec['IBLOCK_ID'], $sectionId);
                $seo = $ipropValues->getValues();
                $fieldValue = (string)($seo[$fieldCode] ?? '');
            }
        }
        
        $fieldValueStripped = trim(strip_tags($fieldValue));
        $isEmpty = ($fieldValueStripped === '' && !($fieldValue !== '' && preg_match('/\/bitrix\/modules\/mitup\.ai\/uploads\//', $fieldValue)));
        
        return ['isEmpty' => $isEmpty, 'value' => $fieldValue];
    }
}

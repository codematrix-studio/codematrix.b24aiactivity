<?php
namespace Mitup\Ai\Service\TaskProcessor;

use Mitup\Ai\Helper\SourceFieldHelper;
use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

class SourceDataProcessor
{
    /**
     * Get data from sources for element
     * @param int $elementId Element ID
     * @param int $iblockId IBlock ID
     * @param array $sources Array of source field codes
     * @return array ['sourceResults' => [], 'hasEmptyFields' => [], 'element' => null]
     */
    public static function getElementSources(int $elementId, int $iblockId, array $sources, bool $checkPermissions = false): array
    {
        $sourceResults = [];
        $hasEmptyFields = [];
        $element = null;

        if (empty($sources)) {
            return ['sourceResults' => [], 'hasEmptyFields' => [], 'element' => null];
        }

        $selectFields = SourceFieldHelper::withUserFieldsSelect(
            array_merge(
                ['ID', 'IBLOCK_ID'],
                SourceFieldHelper::filterSourceCodes($sources, 'E', $iblockId)
            ),
            $sources
        );

        $filter = [
            'IBLOCK_ID' => $iblockId,
            'ID' => $elementId,
            'SHOW_NEW' => 'Y',
        ];
        if ($checkPermissions) {
            $filter['CHECK_PERMISSIONS'] = 'Y';
            $filter['MIN_PERMISSION'] = 'R';
        } else {
            $filter['CHECK_PERMISSIONS'] = 'N';
        }

        $res = \CIBlockElement::GetList([], $filter, false, false, $selectFields);

        if ($element = $res->GetNextElement()) {
            $fields = $element->GetFields();
            $props = $element->GetProperties();
            
            foreach ($sources as $sourceField) {
                $value = null;
                
                // Check regular fields first
                if (array_key_exists($sourceField, $fields)) {
                    $value = $fields[$sourceField];
                }
                // Пользовательские поля элемента (значение из USER_FIELD_MANAGER)
                elseif (strpos($sourceField, 'UF_') === 0) {
                    $value = SourceFieldHelper::getUserFieldValue('E', (int)$fields['IBLOCK_ID'], (int)$fields['ID'], $sourceField);
                } elseif (isset($props[$sourceField])) {
                    $prop = $props[$sourceField];
                    // For list properties (L), use VALUE_ENUM (text) instead of VALUE (ID)
                    if (isset($prop['PROPERTY_TYPE']) && $prop['PROPERTY_TYPE'] === 'L') {
                        if (isset($prop['VALUE_ENUM']) && !empty($prop['VALUE_ENUM'])) {
                            $value = $prop['VALUE_ENUM'];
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
                            $value = !empty($enumTexts) ? (count($enumTexts) === 1 ? $enumTexts[0] : $enumTexts) : '';
                        }
                    } else {
                        $value = $prop['VALUE'];
                    }
                } else {
                    $iprop = new \Bitrix\Iblock\InheritedProperty\ElementValues(
                        $fields["IBLOCK_ID"],
                        $fields["ID"]
                    );
                    $meta = $iprop->getValues();

                    if (isset($meta[$sourceField])) {
                        $value = $meta[$sourceField];
                    }
                }
                
                // Handle arrays (multiple values) - join with comma
                if (is_array($value)) {
                    $value = !empty($value) ? implode(', ', array_map('trim', array_filter($value))) : '';
                } else {
                    $value = (string)$value;
                }
                
                if (empty($value)) {
                    $hasEmptyFields[] = $sourceField;
                } else {
                    $sourceResults[$sourceField] = $value;
                }
            }
        }

        return [
            'sourceResults' => $sourceResults,
            'hasEmptyFields' => $hasEmptyFields,
            'element' => $element
        ];
    }

    /**
     * Get data from sources for section
     * @param int $sectionId Section ID
     * @param array $sources Array of source field codes
     * @return array ['sourceResults' => [], 'hasEmptyFields' => [], 'section' => null]
     */
    public static function getSectionSources(int $sectionId, array $sources, bool $checkPermissions = false): array
    {
        $sourceResults = [];
        $hasEmptyFields = [];
        $section = null;

        if (empty($sources)) {
            return ['sourceResults' => [], 'hasEmptyFields' => [], 'section' => null];
        }

        // IBLOCK_ID нужен для белого списка кодов полей (защита от подстановки строк в $arSelect)
        $sectionIblockId = 0;
        $sectionInfo = \CIBlockSection::GetList([], ['ID' => $sectionId], false, ['ID', 'IBLOCK_ID'])->Fetch();
        if ($sectionInfo) {
            $sectionIblockId = (int)$sectionInfo['IBLOCK_ID'];
        }

        $selectFields = SourceFieldHelper::withUserFieldsSelect(
            array_merge(
                ['ID', 'IBLOCK_ID'],
                SourceFieldHelper::filterSourceCodes($sources, 'S', $sectionIblockId)
            ),
            $sources
        );

        $filter = ['ID' => $sectionId];
        if ($checkPermissions) {
            $filter['CHECK_PERMISSIONS'] = 'Y';
            $filter['MIN_PERMISSION'] = 'R';
        }

        $res = \CIBlockSection::GetList([], $filter, false, $selectFields);

        if ($section = $res->GetNext()) {
            foreach ($sources as $sourceField) {
                $value = null;
                
                if (array_key_exists($sourceField, $section)) {
                    $value = $section[$sourceField];
                }
                // Пользовательские поля раздела (значение из USER_FIELD_MANAGER)
                elseif (strpos($sourceField, 'UF_') === 0) {
                    $value = SourceFieldHelper::getUserFieldValue('S', (int)$section['IBLOCK_ID'], (int)$section['ID'], $sourceField);
                } else {
                    $iprop = new \Bitrix\Iblock\InheritedProperty\SectionValues(
                        $section["IBLOCK_ID"],
                        $section["ID"]
                    );
                    $meta = $iprop->getValues();

                    if (isset($meta[$sourceField])) {
                        $value = $meta[$sourceField];
                    }
                }
                
                // Handle arrays (multiple values) - join with comma
                if (is_array($value)) {
                    $value = !empty($value) ? implode(', ', array_map('trim', array_filter($value))) : '';
                } else {
                    $value = (string)$value;
                }
                
                if (empty($value)) {
                    $hasEmptyFields[] = $sourceField;
                } else {
                    $sourceResults[$sourceField] = $value;
                }
            }
        }

        return [
            'sourceResults' => $sourceResults,
            'hasEmptyFields' => $hasEmptyFields,
            'section' => $section
        ];
    }

    /**
     * Generate error message for empty fields
     * @param array $hasEmptyFields Array of empty field codes
     * @param string $type Type (E or S)
     * @param int $elementId Element/section ID
     * @return string Error message
     */
    public static function getEmptyFieldsErrorMessage(array $hasEmptyFields, string $type, int $elementId): string
    {
        if (empty($hasEmptyFields)) {
            return '';
        }

        if ($type === 'S') {
            $fields = SourceFieldHelper::getFields([$elementId], []);
        } else {
            $fields = SourceFieldHelper::getFields([], [$elementId]);
        }
        
        $emptyFieldLabels = [];
        foreach ($hasEmptyFields as $emptyField) {
            $emptyFieldLabels[] = (!empty($fields[$emptyField]) ? $fields[$emptyField] : $emptyField);
        }
        
        return Loc::getMessage('MITUP_AI_MODAL_ERROR_EMPTY_FIELDS') . implode(', ', $emptyFieldLabels);
    }
}

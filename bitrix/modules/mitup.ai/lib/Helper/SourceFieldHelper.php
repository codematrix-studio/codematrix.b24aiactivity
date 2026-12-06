<?php
namespace Mitup\Ai\Helper;

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;

Loader::includeModule("iblock");
Loc::loadMessages(__FILE__);

/**
 * Class SourceFieldHelper
 * Provides helper methods to retrieve fields and properties for iblock elements and sections for MitupAI.
 */
class SourceFieldHelper
{
    /**
     * Returns fields for given section or element IDs.
     * @param array $sectionIds Array of section IDs
     * @param array $elementIds Array of element IDs
     * @return array|string Array of fields or empty string if none
     */
    public static function getFields($sectionIds = [], $elementIds = [])
    {   
        if (!empty($sectionIds)) {
            return self::getSectionFields($sectionIds);
        }
        
        if (!empty($elementIds)) {
            return self::getElementFields($elementIds);
        }

        return '';
    }

    /**
     * Returns ALL fields (including image fields) for given section or element IDs.
     * Used for setValue operations where we need all available fields.
     * @param array $sectionIds Array of section IDs
     * @param array $elementIds Array of element IDs
     * @return array|string Array of fields or empty string if none
     */
    public static function getAllFields($sectionIds = [], $elementIds = [])
    {   
        if (!empty($sectionIds)) {
            return self::getAllSectionFields($sectionIds);
        }
        
        if (!empty($elementIds)) {
            return self::getAllElementFields($elementIds);
        }

        return '';
    }

    /**
     * Returns fields separated by type (text/image) for given section or element IDs.
     * @param array $sectionIds Array of section IDs
     * @param array $elementIds Array of element IDs
     * @return array Array with 'text' and 'image' keys containing field arrays
     */
    public static function getFieldsByType($sectionIds = [], $elementIds = [])
    {
        $allFields = [];
        $iblockId = 0;

        if (!empty($sectionIds)) {
            $allFields = self::getAllSectionFields($sectionIds);
            $firstSectionId = reset($sectionIds);
            $rsSection = \CIBlockSection::GetList([], ['ID' => $firstSectionId], false, ['ID', 'IBLOCK_ID']);
            $section = $rsSection->GetNext();
            $iblockId = $section['IBLOCK_ID'] ?? 0;
        } elseif (!empty($elementIds)) {
            $allFields = self::getAllElementFields($elementIds);
            $firstElementId = reset($elementIds);
            $rsElement = \CIBlockElement::GetByID($firstElementId);
            $element = $rsElement->GetNext();
            $iblockId = $element['IBLOCK_ID'] ?? 0;
        }

        $result = [
            'text' => [],
            'image' => []
        ];

        // Get property types for file detection
        $filePropertyCodes = [];
        $fileUfCodes = [];
        if ($iblockId > 0) {
            // Get file properties
            $props = \CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId]);
            while ($prop = $props->Fetch()) {
                if (($prop['PROPERTY_TYPE'] ?? '') === 'F') {
                    $filePropertyCodes[] = $prop['CODE'];
                }
            }
            
            // Get file user fields
            if (!empty($sectionIds)) {
                $entity = 'IBLOCK_' . $iblockId . '_SECTION';
                $sectionId = reset($sectionIds);
            } else {
                $entity = 'IBLOCK_' . $iblockId . '_ELEMENT';
                $sectionId = 0;
            }
            global $USER_FIELD_MANAGER;
            if (is_object($USER_FIELD_MANAGER)) {
                $ufs = $USER_FIELD_MANAGER->GetUserFields($entity, $sectionId);
                foreach ($ufs as $ufCode => $uf) {
                    if (($uf['USER_TYPE_ID'] ?? '') === 'file') {
                        $fileUfCodes[] = $ufCode;
                    }
                }
            }
        }

        foreach ($allFields as $code => $label) {
            // Check if it's a file property or file user field
            $isFileField = in_array($code, $filePropertyCodes) || in_array($code, $fileUfCodes);
            
            // Determine the type of field by its code or type
            if (self::isImageField($code) || $isFileField) {
                $result['image'][$code] = $label;
            } else {
                $result['text'][$code] = $label;
            }
        }

        return $result;
    }

    /**
     * Штатные поля элемента, которые допустимо использовать как источники.
     * @var array<int, string>
     */
    private const STANDARD_ELEMENT_SOURCE_CODES = [
        'NAME',
        'CODE',
        'XML_ID',
        'TAGS',
        'SORT',
        'ACTIVE',
        'PREVIEW_TEXT',
        'PREVIEW_TEXT_TYPE',
        'DETAIL_TEXT',
        'DETAIL_TEXT_TYPE',
        'PREVIEW_PICTURE',
        'DETAIL_PICTURE',
        'DATE_ACTIVE_FROM',
        'DATE_ACTIVE_TO',
        'DATE_CREATE',
        'TIMESTAMP_X',
        'IBLOCK_ID',
        'IBLOCK_SECTION_ID',
        'SECTION_ID',
        'ELEMENT_META_TITLE',
        'ELEMENT_META_DESCRIPTION',
    ];

    /**
     * Штатные поля раздела, которые допустимо использовать как источники.
     * @var array<int, string>
     */
    private const STANDARD_SECTION_SOURCE_CODES = [
        'NAME',
        'CODE',
        'XML_ID',
        'SORT',
        'ACTIVE',
        'DESCRIPTION',
        'DESCRIPTION_TYPE',
        'PICTURE',
        'DETAIL_PICTURE',
        'DATE_CREATE',
        'TIMESTAMP_X',
        'IBLOCK_ID',
        'DEPTH_LEVEL',
        'LEFT_MARGIN',
        'RIGHT_MARGIN',
        'SECTION_META_TITLE',
        'SECTION_META_DESCRIPTION',
    ];

    /**
     * Кеш белых списков на время запроса: "E:12" => [коды полей].
     * @var array<string, array<int, string>>
     */
    private static array $allowedSourceCodesCache = [];

    /**
     * Возвращает белый список кодов полей-источников, реально существующих в инфоблоке.
     *
     * В список входят штатные поля элемента/раздела, свойства инфоблока, пользовательские
     * поля и SEO-поля. Метод нужно применять перед передачей кодов из запроса в Bitrix API
     * (в частности в $arSelect), чтобы исключить подстановку произвольных строк в SQL.
     *
     * @param string $type E|S
     * @param int $iblockId IBlock ID
     * @return array<int, string>
     */
    public static function getAllowedSourceCodes(string $type, int $iblockId): array
    {
        $type = ($type === 'S') ? 'S' : 'E';
        if ($iblockId <= 0) {
            return [];
        }

        $cacheKey = $type . ':' . $iblockId;
        if (isset(self::$allowedSourceCodesCache[$cacheKey])) {
            return self::$allowedSourceCodesCache[$cacheKey];
        }

        $codes = $type === 'S'
            ? self::STANDARD_SECTION_SOURCE_CODES
            : self::STANDARD_ELEMENT_SOURCE_CODES;

        if ($type === 'E') {
            $properties = \CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId]);
            while ($property = $properties->Fetch()) {
                if (!empty($property['CODE'])) {
                    $codes[] = (string)$property['CODE'];
                }
            }

            $userFieldCodes = self::getUserFieldCodes('IBLOCK_' . $iblockId . '_ELEMENT');
        } else {
            $userFieldCodes = self::getUserFieldCodes('IBLOCK_' . $iblockId . '_SECTION');
        }

        $codes = array_values(array_unique(array_merge($codes, $userFieldCodes)));

        return self::$allowedSourceCodesCache[$cacheKey] = $codes;
    }

    /**
     * Фильтрует коды полей, оставляя только существующие в инфоблоке.
     *
     * @param array<int, mixed> $sourceCodes Коды из запроса или из сохранённых данных
     * @param string $type E|S
     * @param int $iblockId IBlock ID
     * @return array<int, string>
     */
    public static function filterSourceCodes(array $sourceCodes, string $type, int $iblockId): array
    {
        $allowed = self::getAllowedSourceCodes($type, $iblockId);
        if (empty($allowed)) {
            return [];
        }

        $result = [];
        foreach ($sourceCodes as $code) {
            if (!is_scalar($code)) {
                continue;
            }
            $code = trim((string)$code);
            if ($code === '' || !preg_match('/^[A-Za-z0-9_]{1,50}$/', $code)) {
                continue;
            }
            if (in_array($code, $allowed, true)) {
                $result[] = $code;
            }
        }

        return array_values(array_unique($result));
    }

    /**
     * Дополняет список полей выборки литералом 'UF_*', если среди источников есть
     * пользовательские поля (UF_*).
     *
     * CIBlockSection::GetList() и CIBlockElement::GetList() возвращают значения
     * пользовательских полей только при наличии 'UF_*' в $arSelect. Если передать
     * конкретный код (например UF_TEST_STRING), ядро его игнорирует и значение
     * читается как пустое, хотя поле заполнено.
     *
     * @param array<int, string> $selectFields Подготовленный список полей выборки
     * @param array<int, mixed> $sourceCodes Коды источников (как пришли из запроса или из JSON_DATA)
     * @return array<int, string>
     */
    public static function withUserFieldsSelect(array $selectFields, array $sourceCodes): array
    {
        foreach ($sourceCodes as $code) {
            if (!is_scalar($code)) {
                continue;
            }
            if (strpos(trim((string)$code), 'UF_') !== 0) {
                continue;
            }

            if (!in_array('UF_*', $selectFields, true)) {
                $selectFields[] = 'UF_*';
            }
            break;
        }

        return $selectFields;
    }

    /**
     * Значение пользовательского поля элемента/раздела напрямую из USER_FIELD_MANAGER.
     *
     * Страховка на случай, если ядро не вернуло UF в выборке: CIBlockSection::GetList()
     * и CIBlockElement::GetList() отдают значения UF-полей только при наличии 'UF_*' в $arSelect.
     *
     * @param string $type E|S
     * @param int $iblockId IBlock ID
     * @param int $entityId ID элемента или раздела
     * @param string $code Код пользовательского поля (UF_*)
     * @return mixed Значение поля либо null, если поле не найдено
     */
    public static function getUserFieldValue(string $type, int $iblockId, int $entityId, string $code)
    {
        global $USER_FIELD_MANAGER;

        if ($iblockId <= 0 || $entityId <= 0 || !is_object($USER_FIELD_MANAGER)) {
            return null;
        }

        $entity = 'IBLOCK_' . $iblockId . '_' . ($type === 'S' ? 'SECTION' : 'ELEMENT');
        $userFields = $USER_FIELD_MANAGER->GetUserFields($entity, $entityId);
        if (!is_array($userFields) || !isset($userFields[$code]['VALUE'])) {
            return null;
        }

        return $userFields[$code]['VALUE'];
    }

    /**
     * Проверяет, что код поля существует в инфоблоке и допустим как источник.
     *
     * @param string $code Код поля
     * @param string $type E|S
     * @param int $iblockId IBlock ID
     */
    public static function isAllowedSourceCode(string $code, string $type, int $iblockId): bool
    {
        return in_array($code, self::getAllowedSourceCodes($type, $iblockId), true);
    }

    /**
     * Возвращает коды пользовательских полей (UF_*) для сущности.
     *
     * @param string $entity Идентификатор сущности, например IBLOCK_5_ELEMENT
     * @return array<int, string>
     */
    private static function getUserFieldCodes(string $entity): array
    {
        global $USER_FIELD_MANAGER;

        if (!is_object($USER_FIELD_MANAGER)) {
            return [];
        }

        $userFields = $USER_FIELD_MANAGER->GetUserFields($entity);
        if (!is_array($userFields)) {
            return [];
        }

        $codes = [];
        foreach (array_keys($userFields) as $code) {
            if ($code !== '') {
                $codes[] = (string)$code;
            }
        }

        return $codes;
    }

    /**
     * Determines if a field is an image field based on its code.
     * @param string $fieldCode Field code
     * @return bool True if field is for images
     */
    private static function isImageField($fieldCode)
    {
        $imageFieldPatterns = [
            'PICTURE',
            'PREVIEW_PICTURE', 
            'DETAIL_PICTURE',
            'IMAGE',
            'PHOTO',
            'GALLERY',
            'FILES'
        ];

        foreach ($imageFieldPatterns as $pattern) {
            if (stripos($fieldCode, $pattern) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns fields for iblock elements.
     * @param array $elementIds Array of element IDs
     * @return array Array with [filled, notFilled] fields
     */
    protected static function getElementFields($elementIds)
    {
        $notFilled = [];

        foreach ($elementIds as $elementId) {
            $properties = self::getElementProperties($elementId);

            $rsElement = \CIBlockElement::GetByID($elementId);
            $element = $rsElement->GetNextElement();
            $fields = [];
            $props = [];
            if ($element) {
                $fields = $element->GetFields();
                $props = $element->GetProperties();

                $ipropValues = new \Bitrix\Iblock\InheritedProperty\ElementValues($fields['IBLOCK_ID'], $elementId);
                $seo = $ipropValues->getValues();
                $fields['ELEMENT_META_TITLE'] = $seo['ELEMENT_META_TITLE'] ?? '';
                $fields['ELEMENT_META_DESCRIPTION'] = $seo['ELEMENT_META_DESCRIPTION'] ?? '';
            }

            foreach (self::getStandardElementFields() as $code => $label) {
                // Exclude image fields from data sources for generation
                if (self::isImageField($code)) {
                    continue;
                }
                // Show only text fields
                $notFilled[$code] = $label;
            }

            foreach ($properties as $code => $label) {
                $type = '';
                $userType = '';
                if (isset($props[$code])) {
                    $type = $props[$code]['PROPERTY_TYPE'] ?? '';
                    $userType = $props[$code]['USER_TYPE'] ?? '';
                } else {
                    $iblockProperty = \CIBlockProperty::GetList([], ['CODE' => $code])->Fetch();
                    if ($iblockProperty) {
                        $type = $iblockProperty['PROPERTY_TYPE'];
                        $userType = $iblockProperty['USER_TYPE'] ?? '';
                    }
                }
                
                // Exclude image fields and file fields from data sources for generation
                if (self::isImageField($code) || 
                    $type === 'F' || 
                    $userType === 'file' || 
                    stripos($code, 'FILE') !== false){
                    continue;
                }
                
                // Include only text fields
                if ($type === 'S' || $type === 'T' || $type === 'L') {
                    $notFilled[$code] = $label;
                }
            }
        }

        return $notFilled;
    }


    /**
     * Returns fields for iblock sections.
     * @param array $sectionIds Array of section IDs
     * @return array Array with [filled, notFilled] fields
     */
    protected static function getSectionFields($sectionIds)
    {
        $notFilled = [];

        foreach ($sectionIds as $sectionId) {
            $properties = self::getSectionProperties($sectionId);

            $rsSection = \CIBlockSection::GetList([], ['ID' => $sectionId], false, ['*', 'UF_*']);
            $section = $rsSection->GetNext();

            $ipropValues = new \Bitrix\Iblock\InheritedProperty\SectionValues($section['IBLOCK_ID'], $sectionId);
            $seo = $ipropValues->getValues();
            $section['SECTION_META_TITLE'] = $seo['SECTION_META_TITLE'] ?? '';
            $section['SECTION_META_DESCRIPTION'] = $seo['SECTION_META_DESCRIPTION'] ?? '';

            foreach (self::getStandardSectionFields() as $code => $label) {
                // Exclude image fields from data sources for generation
                if (self::isImageField($code)) {
                    continue;
                }
                // Show only text fields
                if (isset($section[$code]) && is_string($section[$code])) {
                    $notFilled[$code] = $label;
                }
            }

            global $USER_FIELD_MANAGER;
            $userFields = $USER_FIELD_MANAGER->GetUserFields('IBLOCK_' . $section['IBLOCK_ID'] . '_SECTION', $section['ID']);

            foreach ($properties as $code => $propertyInfo) {
                if (!is_array($propertyInfo) || !isset($propertyInfo['LABEL'], $propertyInfo['TYPE'])) {
                    continue;
                }

                $label = $propertyInfo['LABEL'];
                $type = $propertyInfo['TYPE'];
                $value = $section[$code] ?? null;
                if ($value === null && isset($userFields[$code]['VALUE'])) {
                    $value = $userFields[$code]['VALUE'];
                }

                if ((strpos($code, 'UF_') === 0 || $code === 'SECTION_META_TITLE' || $code === 'SECTION_META_DESCRIPTION') && 
                    ($type === 'string' || $type === 'text' || $type === 'enumeration') && 
                    $type !== 'file' && 
                    stripos($code, 'FILE') === false && 
                    stripos($label, 'файл') === false &&
                    stripos($label, 'Файл') === false) {
                    $notFilled[$code] = $label;
                }
            }
        }

        return $notFilled;
    }

    /**
     * Returns ALL fields for iblock elements (including image fields).
     * @param array $elementIds Array of element IDs
     * @return array Array with all fields
     */
    protected static function getAllElementFields($elementIds)
    {
        $allFields = [];

        foreach ($elementIds as $elementId) {
            $properties = self::getElementProperties($elementId);

            $rsElement = \CIBlockElement::GetByID($elementId);
            $element = $rsElement->GetNextElement();
            $fields = [];
            $props = [];
            if ($element) {
                $fields = $element->GetFields();
                $props = $element->GetProperties();

                $ipropValues = new \Bitrix\Iblock\InheritedProperty\ElementValues($fields['IBLOCK_ID'], $elementId);
                $seo = $ipropValues->getValues();
                $fields['ELEMENT_META_TITLE'] = $seo['ELEMENT_META_TITLE'] ?? '';
                $fields['ELEMENT_META_DESCRIPTION'] = $seo['ELEMENT_META_DESCRIPTION'] ?? '';
            }

            $allFields = [];
            $iblockId = $fields['IBLOCK_ID'] ?? 0;

            // Add ALL standard fields (including image fields)
            foreach (self::getStandardElementFields() as $code => $label) {
                $allFields[$code] = $label;
            }

            foreach ($properties as $code => $label) {
                $type = '';
                $userType = '';
                $isMultiple = false;
                if (isset($props[$code])) {
                    $type = $props[$code]['PROPERTY_TYPE'] ?? '';
                    $userType = $props[$code]['USER_TYPE'] ?? '';
                }
                
                // Get property info to check MULTIPLE flag
                if ($iblockId > 0) {
                    $iblockProperty = \CIBlockProperty::GetList([], ['CODE' => $code, 'IBLOCK_ID' => $iblockId])->Fetch();
                    if ($iblockProperty) {
                        if (empty($type)) {
                            $type = $iblockProperty['PROPERTY_TYPE'];
                            $userType = $iblockProperty['USER_TYPE'] ?? '';
                        }
                        $isMultiple = (($iblockProperty['MULTIPLE'] ?? 'N') === 'Y');
                    }
                }
                
                // Exclude multiple properties (they are for sources only, not for saving results)
                if ($isMultiple) {
                    continue;
                }
                
                // Include file fields (type F) for image fields
                if ($type === 'F' || $userType === 'file') {
                    $allFields[$code] = $label;
                    continue;
                }
                
                // Exclude image field codes from text properties (they are already in standard fields)
                if (self::isImageField($code) || stripos($code, 'FILE') !== false) {
                    continue;
                }
                
                // Include only text fields (exclude list fields - they are for sources only)
                if ($type === 'S' || $type === 'T') {
                    $allFields[$code] = $label;
                }
            }
            
            // Add user file fields (UF_*)
            if ($iblockId <= 0) {
                $rsElement = \CIBlockElement::GetByID($elementId);
                $elData = $rsElement->GetNext();
                $iblockId = $elData['IBLOCK_ID'] ?? 0;
            }
            
            if ($iblockId > 0) {
                global $USER_FIELD_MANAGER;
                if (is_object($USER_FIELD_MANAGER)) {
                    $entity = 'IBLOCK_' . $iblockId . '_ELEMENT';
                    $ufs = $USER_FIELD_MANAGER->GetUserFields($entity, $elementId);
                    foreach ($ufs as $ufCode => $uf) {
                        // Exclude multiple user fields (they are for sources only, not for saving results)
                        $isUfMultiple = (($uf['MULTIPLE'] ?? 'N') === 'Y');
                        if ($isUfMultiple) {
                            continue;
                        }
                        
                        if (($uf['USER_TYPE_ID'] ?? '') === 'file') {
                            $ufLabel = $uf['LIST_COLUMN_LABEL'] ?? $uf['EDIT_FORM_LABEL'] ?? $ufCode;
                            $allFields[$ufCode] = $ufLabel . ' (' . $ufCode . ')';
                        }
                    }
                }
            }
        }

        return $allFields;
    }

    /**
     * Returns ALL fields for iblock sections (including image fields).
     * @param array $sectionIds Array of section IDs
     * @return array Array with all fields
     */
    protected static function getAllSectionFields($sectionIds)
    {
        $allFields = [];

        foreach ($sectionIds as $sectionId) {
            $properties = self::getSectionProperties($sectionId);

            $rsSection = \CIBlockSection::GetList([], ['ID' => $sectionId], false, ['*', 'UF_*']);
            $section = $rsSection->GetNext();

            $ipropValues = new \Bitrix\Iblock\InheritedProperty\SectionValues($section['IBLOCK_ID'], $sectionId);
            $seo = $ipropValues->getValues();
            $section['SECTION_META_TITLE'] = $seo['SECTION_META_TITLE'] ?? '';
            $section['SECTION_META_DESCRIPTION'] = $seo['SECTION_META_DESCRIPTION'] ?? '';

            // Add ALL standard fields for sections
            foreach (self::getStandardSectionFields() as $code => $label) {
                $allFields[$code] = $label;
            }

            global $USER_FIELD_MANAGER;
            $userFields = $USER_FIELD_MANAGER->GetUserFields('IBLOCK_' . $section['IBLOCK_ID'] . '_SECTION', $section['ID']);

            foreach ($properties as $code => $propertyInfo) {
                if (!is_array($propertyInfo) || !isset($propertyInfo['LABEL'], $propertyInfo['TYPE'])) {
                    continue;
                }

                $label = $propertyInfo['LABEL'];
                $type = $propertyInfo['TYPE'];
                $value = $section[$code] ?? null;
                if ($value === null && isset($userFields[$code]['VALUE'])) {
                    $value = $userFields[$code]['VALUE'];
                }

                // Exclude multiple user fields (they are for sources only, not for saving results)
                if (strpos($code, 'UF_') === 0 && isset($userFields[$code])) {
                    $isUfMultiple = (($userFields[$code]['MULTIPLE'] ?? 'N') === 'Y');
                    if ($isUfMultiple) {
                        continue;
                    }
                }

                // Include file user fields for image fields
                if (strpos($code, 'UF_') === 0 && $type === 'file') {
                    $allFields[$code] = $label;
                    continue;
                }

                // Include text user fields and SEO fields (exclude list fields - they are for sources only)
                if ((strpos($code, 'UF_') === 0 || $code === 'SECTION_META_TITLE' || $code === 'SECTION_META_DESCRIPTION') && 
                    ($type === 'string' || $type === 'text') && 
                    $type !== 'file' && 
                    stripos($code, 'FILE') === false) {
                    $allFields[$code] = $label;
                }
            }
        }

        return $allFields;
    }

    /**
     * Returns standard and additional fields for an element.
     * @param int $elementId Element ID
     * @return array Array of field codes => labels
     */
    protected static function getElementProperties($elementId)
    {
        $elementFields = self::getStandardElementFields();

        $properties = self::getPropertiesByElement($elementId);

        return array_merge($elementFields, $properties);
    }

    /**
     * Returns standard fields for an element.
     * @return array Array of field codes => labels
     */
    protected static function getStandardElementFields()
    {
        return [
            'NAME' => Loc::getMessage('MITUP_AI_FIELD_NAME'),
            'PREVIEW_TEXT' => Loc::getMessage('MITUP_AI_FIELD_PREVIEW_TEXT'),
            'DETAIL_TEXT' => Loc::getMessage('MITUP_AI_FIELD_DETAIL_TEXT'),
            'PREVIEW_PICTURE' => Loc::getMessage('MITUP_AI_FIELD_PREVIEW_PICTURE'),
            'DETAIL_PICTURE' => Loc::getMessage('MITUP_AI_FIELD_DETAIL_PICTURE'),
            'ELEMENT_META_TITLE' => Loc::getMessage('MITUP_AI_FIELD_ELEMENT_META_TITLE'),
            'ELEMENT_META_DESCRIPTION' => Loc::getMessage('MITUP_AI_FIELD_ELEMENT_META_DESCRIPTION'),
        ];
    }

    /**
     * Returns properties for an element by its ID.
     * @param int $elementId Element ID
     * @return array Array of property codes => labels
     */
    protected static function getPropertiesByElement($elementId)
    {
        $properties = [];
        
        $rsElement = \CIBlockElement::GetByID($elementId);
        if ($element = $rsElement->GetNext()) {
            $propertyList = \CIBlockElement::GetProperty($element['IBLOCK_ID'], $elementId);
            while ($property = $propertyList->Fetch()) {
                if (empty($property['CODE'])) {
                    continue;
                }
                $formattedName = $property['NAME'] . ' (' . $property['CODE'] . ')';
                $properties[$property['CODE']] = $formattedName;
            }
            $properties['ELEMENT_META_TITLE'] = Loc::getMessage('MITUP_AI_FIELD_ELEMENT_META_TITLE');
            $properties['ELEMENT_META_DESCRIPTION'] = Loc::getMessage('MITUP_AI_FIELD_ELEMENT_META_DESCRIPTION');
        }

        return $properties;
    }

    /**
     * Returns standard and additional fields for a section.
     * @param int $sectionId Section ID
     * @return array Array of field codes => labels
     */
    protected static function getSectionProperties($sectionId)
    {
        $sectionFields = self::getStandardSectionFields();

        $properties = self::getPropertiesBySection($sectionId);

        return array_merge($sectionFields, $properties);
    }

    /**
     * Returns standard fields for a section.
     * @return array Array of field codes => labels
     */
    protected static function getStandardSectionFields()
    {
        return [
            'NAME' => Loc::getMessage('MITUP_AI_FIELD_NAME'),
            'DESCRIPTION' => Loc::getMessage('MITUP_AI_FIELD_SECTION_DESCRIPTION'),
            'PICTURE' => Loc::getMessage('MITUP_AI_FIELD_PREVIEW_PICTURE'),
            'DETAIL_PICTURE' => Loc::getMessage('MITUP_AI_FIELD_DETAIL_PICTURE'),
        ];
    }

    /**
     * Returns properties for a section by its ID.
     * @param int $sectionId Section ID
     * @return array Array of property codes => [label, type]
     */
    protected static function getPropertiesBySection($sectionId)
    {
        $properties = [];

        $rsSection = \CIBlockSection::GetList([], ['ID' => $sectionId], false, ['ID', 'IBLOCK_ID']);
        if ($section = $rsSection->GetNext()) {
            $iblockId = $section['IBLOCK_ID'];

            global $USER_FIELD_MANAGER, $DB;
            $arUserFields = $USER_FIELD_MANAGER->GetUserFields('IBLOCK_'.$iblockId.'_SECTION', $sectionId);

            foreach ($arUserFields as $code => $field) {
                if (empty($code)) {
                    continue;
                }
                $label = '';
                
                $userFieldId = $field['ID'] ?? 0;
                if ($userFieldId) {
                    $strSql = "SELECT EDIT_FORM_LABEL FROM b_user_field_lang WHERE USER_FIELD_ID = '".(int)$userFieldId."' AND LANGUAGE_ID = 'ru' LIMIT 1";
                    $res = $DB->Query($strSql);
                    if ($arLang = $res->Fetch()) {
                        $label = $arLang['EDIT_FORM_LABEL'];
                    }
                }

                $label = $label ?: $code;
                $label = $label . ' (' . $code . ')';
                $type = $field['USER_TYPE_ID'];
                $properties[$code] = [
                    'LABEL' => $label,
                    'TYPE' => $type
                ];
            }

            $properties['SECTION_META_TITLE'] = [
                'LABEL' => Loc::getMessage('MITUP_AI_FIELD_SECTION_META_TITLE'),
                'TYPE' => 'string'
            ];
            $properties['SECTION_META_DESCRIPTION'] = [
                'LABEL' => Loc::getMessage('MITUP_AI_FIELD_SECTION_META_DESCRIPTION'),
                'TYPE' => 'string'
            ];
        }

        return $properties;
    }
}

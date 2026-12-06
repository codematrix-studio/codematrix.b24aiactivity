<?php
namespace Mitup\Ai\Service\TaskProcessor;

use Bitrix\Main\Localization\Loc;
use Mitup\Ai\Helper\LogHelper;
use Mitup\Ai\Helper\SourceFieldHelper;
use Mitup\Ai\Helper\EmojiParser\Emoji as UnicodeEmojiParser;

Loc::loadMessages(__FILE__);

class AutoSetHandler
{
    /**
     * Auto-set text value
     * @param string $value Processed value
     * @param string $fieldCode Field code
     * @param int $iblockId IBlock ID
     * @param int $elementId Element ID (if type E)
     * @param int $sectionId Section ID (if type S)
     * @param bool $isHtml HTML format flag
     * @param int $taskId Task ID
     * @return bool Success status
     */
    public static function setTextValue(
        string $value,
        string $fieldCode,
        int $iblockId,
        int $elementId,
        int $sectionId,
        bool $isHtml,
        int $taskId
    ): bool {
        $propertyCodes = [];
        $properties = \CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId]);
        while ($prop = $properties->Fetch()) {
            $propertyCodes[] = $prop['CODE'];
        }
        
        $isProperty = in_array($fieldCode, $propertyCodes);
        
        // SEO fields
        if (
            ($elementId > 0 && in_array($fieldCode, ['ELEMENT_META_TITLE', 'ELEMENT_META_DESCRIPTION'])) ||
            ($sectionId > 0 && in_array($fieldCode, ['SECTION_META_TITLE', 'SECTION_META_DESCRIPTION']))
        ) {
            return self::setSeoField($value, $fieldCode, $elementId, $sectionId, $taskId);
        }

        // Код поля приходит из задания (AUTO_SET_FIELD) и используется ключом в
        // $updateData, поэтому должен существовать в инфоблоке. Иначе запись
        // позволяла бы менять служебные поля (ACTIVE, SORT, CODE, XML_ID и т.п.).
        $sourceType = $elementId > 0 ? 'E' : 'S';
        if (!SourceFieldHelper::isAllowedSourceCode($fieldCode, $sourceType, $iblockId)) {
            LogHelper::writeLog("[MitupAI.AutoSetHandler] Field code '{$fieldCode}' is not allowed for iblock {$iblockId} ({$sourceType}), task ID: {$taskId}");
            return false;
        }
        
        // Element
        if ($elementId > 0) {
            return self::setElementTextValue($value, $fieldCode, $iblockId, $elementId, $isProperty, $isHtml, $taskId);
        }
        
        // Section
        if ($sectionId > 0) {
            return self::setSectionTextValue($value, $fieldCode, $iblockId, $sectionId, $isProperty, $isHtml, $taskId);
        }
        
        return false;
    }

    /**
     * Auto-set images
     * @param array $savedPaths Array of relative file paths
     * @param string $fieldCode Field code
     * @param int $iblockId IBlock ID
     * @param int $elementId Element ID (if type E)
     * @param int $sectionId Section ID (if type S)
     * @param string $elementName Element/section name for ALT/TITLE
     * @param int $taskId Task ID
     * @return bool Success status
     */
    public static function setImageValue(
        array $savedPaths,
        string $fieldCode,
        int $iblockId,
        int $elementId,
        int $sectionId,
        string $elementName,
        int $taskId
    ): bool {
        if (empty($savedPaths)) {
            return false;
        }
        
        $files = [];
        foreach ($savedPaths as $rel) {
            if ($rel === '') { continue; }
            $abs = \Mitup\Ai\Helper\MitupHelper::resolveModuleUploadPath($rel);
            if ($abs === null) { continue; }
            $fileArr = \CFile::MakeFileArray($abs);
            if (is_array($fileArr)) {
                $fileArr['MODULE_ID'] = 'mitup.ai';
                $files[] = $fileArr;
            }
        }
        
        if (empty($files)) {
            return false;
        }
        
        $propertyCodes = [];
        $propInfo = null;
        $properties = \CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId]);
        while ($prop = $properties->Fetch()) {
            $propertyCodes[] = $prop['CODE'];
            if ($prop['CODE'] === $fieldCode) {
                $propInfo = $prop;
            }
        }
        
        $isProperty = in_array($fieldCode, $propertyCodes, true);
        $isFileProperty = $isProperty && isset($propInfo['PROPERTY_TYPE']) && $propInfo['PROPERTY_TYPE'] === 'F';
        
        // Element
        if ($elementId > 0) {
            return self::setElementImageValue($files, $fieldCode, $iblockId, $elementId, $isFileProperty, $propInfo, $elementName, $taskId);
        }
        
        // Section
        if ($sectionId > 0) {
            return self::setSectionImageValue($files, $fieldCode, $iblockId, $sectionId, $isFileProperty, $propInfo, $elementName, $taskId);
        }
        
        return false;
    }

    /**
     * Set SEO field
     */
    private static function setSeoField(string $value, string $fieldCode, int $elementId, int $sectionId, int $taskId): bool
    {
        $valueWithEncodedEmoji = UnicodeEmojiParser::encodeText($value);
        $encodedValue = \Bitrix\Main\Text\HtmlFilter::encode($valueWithEncodedEmoji);
        
        if ($elementId > 0) {
            $el = new \CIBlockElement;
            $updateData = [];
            
            if ($fieldCode === 'ELEMENT_META_TITLE') {
                $updateData['IPROPERTY_TEMPLATES']['ELEMENT_META_TITLE'] = $encodedValue;
            }
            if ($fieldCode === 'ELEMENT_META_DESCRIPTION') {
                $updateData['IPROPERTY_TEMPLATES']['ELEMENT_META_DESCRIPTION'] = $encodedValue;
            }
            
            $success = $el->Update($elementId, $updateData);
            if ($success) {
                LogHelper::writeLog("[MitupAI.AutoSetHandler] Successfully set SEO template '{$fieldCode}' for element {$elementId}, task ID: {$taskId}");
                return true;
            } else {
                $error = $el->LAST_ERROR;
                LogHelper::writeLog("[MitupAI.AutoSetHandler] Error updating SEO field '{$fieldCode}' for element {$elementId}, task ID: {$taskId}: {$error}");
                return false;
            }
        } elseif ($sectionId > 0) {
            $bs = new \CIBlockSection;
            $updateData = [];
            
            if ($fieldCode === 'SECTION_META_TITLE') {
                $updateData['IPROPERTY_TEMPLATES']['SECTION_META_TITLE'] = $encodedValue;
            }
            if ($fieldCode === 'SECTION_META_DESCRIPTION') {
                $updateData['IPROPERTY_TEMPLATES']['SECTION_META_DESCRIPTION'] = $encodedValue;
            }
            
            $success = $bs->Update($sectionId, $updateData);
            if ($success) {
                LogHelper::writeLog("[MitupAI.AutoSetHandler] Successfully set SEO template '{$fieldCode}' for section {$sectionId}, task ID: {$taskId}");
                return true;
            } else {
                global $APPLICATION;
                $error = $APPLICATION->GetException();
                $errorText = $error ? $error->GetString() : Loc::getMessage('MITUP_AI_MODAL_ERROR_UNKNOWN_ERROR');
                LogHelper::writeLog("[MitupAI.AutoSetHandler] Error updating SEO field '{$fieldCode}' for section {$sectionId}, task ID: {$taskId}: {$errorText}");
                return false;
            }
        }
        
        return false;
    }

    /**
     * Set text value for element
     */
    private static function setElementTextValue(
        string $value,
        string $fieldCode,
        int $iblockId,
        int $elementId,
        bool $isProperty,
        bool $isHtml,
        int $taskId
    ): bool {
        $el = new \CIBlockElement;
        
        if ($isProperty) {
            $decodedValue = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            // Эмодзи кодируем в HTML-сущности перед записью в свойство
            $decodedValue = UnicodeEmojiParser::encodeText($decodedValue);
            $el->SetPropertyValuesEx($elementId, $iblockId, [
                $fieldCode => $decodedValue,
            ]);
            $checkProps = \CIBlockElement::GetProperty($iblockId, $elementId, [], ['CODE' => $fieldCode]);
            $checkValue = $checkProps->Fetch();
            if ($checkValue && !empty($checkValue['VALUE'])) {
                LogHelper::writeLog("[MitupAI.AutoSetHandler] Successfully set property '{$fieldCode}' for element {$elementId}, task ID: {$taskId}");
                return true;
            } else {
                LogHelper::writeLog("[MitupAI.AutoSetHandler] Failed to set property '{$fieldCode}' for element {$elementId}, task ID: {$taskId} - " . Loc::getMessage('MITUP_AI_MODAL_ERROR_VALUE_NOT_FOUND'));
                return false;
            }
        } else {
            $updateData = [];
            
            $isHtmlField = in_array($fieldCode, ['PREVIEW_TEXT', 'DETAIL_TEXT']);
            
            if ($isHtmlField && $isHtml) {
                // Ответ AI API недоверенный: прогоняем HTML через Parsedown в safe-mode,
                // иначе <script>/<img onerror=...> сохранится в HTML-поле инфоблока
                // и исполнится в браузере контент-редактора (stored XSS).
                $encodedValue = UnicodeEmojiParser::encodeText(ResultProcessor::processTextResult($value, true));
                if ($fieldCode === 'PREVIEW_TEXT') {
                    $updateData['PREVIEW_TEXT'] = $encodedValue;
                    $updateData['PREVIEW_TEXT_TYPE'] = 'html';
                } elseif ($fieldCode === 'DETAIL_TEXT') {
                    $updateData['DETAIL_TEXT'] = $encodedValue;
                    $updateData['DETAIL_TEXT_TYPE'] = 'html';
                } else {
                    $updateData[$fieldCode] = $encodedValue;
                }
            } else {
                // Decode HTML entities and save as plain text
                $decodedValue = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                // Эмодзи кодируем в HTML-сущности перед записью
                $decodedValue = UnicodeEmojiParser::encodeText($decodedValue);
                if ($fieldCode === 'PREVIEW_TEXT') {
                    $updateData['PREVIEW_TEXT'] = $decodedValue;
                    $updateData['PREVIEW_TEXT_TYPE'] = 'text';
                } elseif ($fieldCode === 'DETAIL_TEXT') {
                    $updateData['DETAIL_TEXT'] = $decodedValue;
                    $updateData['DETAIL_TEXT_TYPE'] = 'text';
                } else {
                    $updateData[$fieldCode] = $decodedValue;
                }
            }
            
            $success = $el->Update($elementId, $updateData);
            if ($success) {
                LogHelper::writeLog("[MitupAI.AutoSetHandler] Successfully updated field '{$fieldCode}' for element {$elementId}, task ID: {$taskId}");
                return true;
            } else {
                $error = $el->LAST_ERROR;
                LogHelper::writeLog("[MitupAI.AutoSetHandler] Error updating field '{$fieldCode}' for element {$elementId}, task ID: {$taskId}: {$error}");
                return false;
            }
        }
    }

    /**
     * Set text value for section
     */
    private static function setSectionTextValue(
        string $value,
        string $fieldCode,
        int $iblockId,
        int $sectionId,
        bool $isProperty,
        bool $isHtml,
        int $taskId
    ): bool {
        $bs = new \CIBlockSection;
        
        if ($isProperty) {
            $decodedValue = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            // Эмодзи кодируем в HTML-сущности перед записью в шаблон свойства
            $decodedValue = UnicodeEmojiParser::encodeText($decodedValue);
            $updateData = [
                'IPROPERTY_TEMPLATES' => [
                    $fieldCode => $decodedValue
                ]
            ];
            
            $success = $bs->Update($sectionId, $updateData);
            if ($success) {
                LogHelper::writeLog("[MitupAI.AutoSetHandler] Successfully set property template '{$fieldCode}' for section {$sectionId}, task ID: {$taskId}");
                return true;
            } else {
                global $APPLICATION;
                $error = $APPLICATION->GetException();
                $errorText = $error ? $error->GetString() : Loc::getMessage('MITUP_AI_MODAL_ERROR_UNKNOWN_ERROR');
                LogHelper::writeLog("[MitupAI.AutoSetHandler] Error updating property '{$fieldCode}' for section {$sectionId}, task ID: {$taskId}: {$errorText}");
                return false;
            }
        } else {
            $updateData = [];
            
            $isHtmlField = in_array($fieldCode, ['DESCRIPTION']);
            
            if ($isHtmlField && $isHtml) {
                // Ответ AI API недоверенный: см. комментарий в setElementTextValue()
                $encodedValue = UnicodeEmojiParser::encodeText(ResultProcessor::processTextResult($value, true));
                if ($fieldCode === 'DESCRIPTION') {
                    $updateData['DESCRIPTION'] = $encodedValue;
                    $updateData['DESCRIPTION_TYPE'] = 'html';
                } else {
                    $updateData[$fieldCode] = $encodedValue;
                }
            } else {
                // Decode HTML entities and save as plain text
                $decodedValue = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $decodedValue = UnicodeEmojiParser::encodeText($decodedValue);
                if ($fieldCode === 'DESCRIPTION') {
                    $updateData['DESCRIPTION'] = $decodedValue;
                    $updateData['DESCRIPTION_TYPE'] = 'text';
                } else {
                    $updateData[$fieldCode] = $decodedValue;
                }
            }

            $success = $bs->Update($sectionId, $updateData);
            if ($success) {
                LogHelper::writeLog("[MitupAI.AutoSetHandler] Successfully updated field '{$fieldCode}' for section {$sectionId}, task ID: {$taskId}");
                return true;
            } else {
                global $APPLICATION;
                $error = $APPLICATION->GetException();
                $errorText = $error ? $error->GetString() : Loc::getMessage('MITUP_AI_MODAL_ERROR_UNKNOWN_ERROR');
                LogHelper::writeLog("[MitupAI.AutoSetHandler] Error updating section {$sectionId}, field '{$fieldCode}', task ID: {$taskId}: {$errorText}");
                return false;
            }
        }
    }

    /**
     * Set image for element
     */
    private static function setElementImageValue(
        array $files,
        string $fieldCode,
        int $iblockId,
        int $elementId,
        bool $isFileProperty,
        ?array $propInfo,
        string $elementName,
        int $taskId
    ): bool {
        $el = new \CIBlockElement;
        
        // Standard image fields
        if (in_array($fieldCode, ['PREVIEW_PICTURE', 'DETAIL_PICTURE'], true)) {
            $updateData = [];
            if ($fieldCode === 'PREVIEW_PICTURE') {
                $updateData['PREVIEW_PICTURE'] = $files[0];
                $updateData['PREVIEW_PICTURE']['description'] = $elementName;
            } elseif ($fieldCode === 'DETAIL_PICTURE') {
                $updateData['DETAIL_PICTURE'] = $files[0];
                $updateData['DETAIL_PICTURE']['description'] = $elementName;
            }
            LogHelper::writeLog("[MitupAI.AutoSetHandler] Attempting to set image field '{$fieldCode}' for element {$elementId}, task ID: {$taskId}");
            $success = $el->Update($elementId, $updateData);
            if ($success) {
                LogHelper::writeLog("[MitupAI.AutoSetHandler] Successfully set image field '{$fieldCode}' for element {$elementId}, task ID: {$taskId}");
                return true;
            } else {
                $error = $el->LAST_ERROR;
                LogHelper::writeLog("[MitupAI.AutoSetHandler] Error setting image field '{$fieldCode}' for element {$elementId}, task ID: {$taskId}: {$error}");
                return false;
            }
        }
        
        // File property type
        if ($isFileProperty) {
            $isMultiple = (($propInfo['MULTIPLE'] ?? 'N') === 'Y');
            $value = $isMultiple ? $files : $files[0];
            LogHelper::writeLog("[MitupAI.AutoSetHandler] Attempting to set file property '{$fieldCode}' for element {$elementId}, task ID: {$taskId}");
            $el->SetPropertyValuesEx($elementId, $iblockId, [
                $fieldCode => $value,
            ]);
            $checkProps = \CIBlockElement::GetProperty($iblockId, $elementId, [], ['CODE' => $fieldCode]);
            $checkValue = $checkProps->Fetch();
            if ($checkValue && !empty($checkValue['VALUE'])) {
                LogHelper::writeLog("[MitupAI.AutoSetHandler] Successfully set file property '{$fieldCode}' for element {$elementId}, task ID: {$taskId}");
                
                if ($elementName !== '') {
                    $props = \CIBlockElement::GetProperty($iblockId, $elementId, [], ['CODE' => $fieldCode]);
                    while ($prop = $props->Fetch()) {
                        $fileId = (int)($prop['VALUE'] ?? 0);
                        if ($fileId > 0) {
                            \CFile::UpdateDesc($fileId, $elementName);
                            LogHelper::writeLog("[MitupAI.AutoSetHandler] Successfully set description for file ID {$fileId} in property '{$fieldCode}' element {$elementId}, task ID: {$taskId}");
                        }
                    }
                }
                return true;
            } else {
                LogHelper::writeLog("[MitupAI.AutoSetHandler] Failed to set file property '{$fieldCode}' for element {$elementId}, task ID: {$taskId} - " . Loc::getMessage('MITUP_AI_MODAL_ERROR_VALUE_NOT_FOUND'));
                return false;
            }
        }
        
        // User fields (UF_*)
        if (strpos($fieldCode, 'UF_') === 0) {
            global $USER_FIELD_MANAGER;
            if (is_object($USER_FIELD_MANAGER)) {
                $entity = 'IBLOCK_' . $iblockId . '_ELEMENT';
                $ufs = $USER_FIELD_MANAGER->GetUserFields($entity, $elementId);
                $uf = $ufs[$fieldCode] ?? null;
                if ($uf && (($uf['USER_TYPE_ID'] ?? '') === 'file')) {
                    $isMultipleUf = (($uf['MULTIPLE'] ?? 'N') === 'Y');
                    $value = $isMultipleUf ? $files : $files[0];
                    LogHelper::writeLog("[MitupAI.AutoSetHandler] Attempting to set UF file field '{$fieldCode}' for element {$elementId}, task ID: {$taskId}");
                    $USER_FIELD_MANAGER->Update($entity, $elementId, [$fieldCode => $value]);
                    LogHelper::writeLog("[MitupAI.AutoSetHandler] Successfully set UF file field '{$fieldCode}' for element {$elementId}, task ID: {$taskId}");
                    
                    if ($elementName !== '') {
                        $ufData = $USER_FIELD_MANAGER->GetUserFieldValue($entity, $elementId, $fieldCode);
                        if ($isMultipleUf && is_array($ufData)) {
                            foreach ($ufData as $fileId) {
                                $fileId = (int)$fileId;
                                if ($fileId > 0) {
                                    \CFile::UpdateDesc($fileId, $elementName);
                                    LogHelper::writeLog("[MitupAI.AutoSetHandler] Successfully set description for file ID {$fileId} in UF field '{$fieldCode}' element {$elementId}, task ID: {$taskId}");
                                }
                            }
                        } elseif (!empty($ufData)) {
                            $fileId = (int)$ufData;
                            if ($fileId > 0) {
                                \CFile::UpdateDesc($fileId, $elementName);
                                LogHelper::writeLog("[MitupAI.AutoSetHandler] Successfully set description for file ID {$fileId} in UF field '{$fieldCode}' element {$elementId}, task ID: {$taskId}");
                            }
                        }
                    }
                    return true;
                } else {
                    LogHelper::writeLog("[MitupAI.AutoSetHandler] " . Loc::getMessage('MITUP_AI_MODAL_ERROR_FIELD_NOT_FOUND') . " '{$fieldCode}' for element {$elementId}, task ID: {$taskId}");
                    return false;
                }
            } else {
                LogHelper::writeLog("[MitupAI.AutoSetHandler] " . Loc::getMessage('MITUP_AI_MODAL_ERROR_USER_FIELD_MANAGER_NOT_AVAILABLE') . " for element {$elementId}, task ID: {$taskId}");
                return false;
            }
        }
        
        LogHelper::writeLog("[MitupAI.AutoSetHandler] " . Loc::getMessage('MITUP_AI_MODAL_ERROR_UNKNOWN_FIELD_TYPE') . " '{$fieldCode}' for element {$elementId}, task ID: {$taskId}");
        return false;
    }

    /**
     * Set image for section
     */
    private static function setSectionImageValue(
        array $files,
        string $fieldCode,
        int $iblockId,
        int $sectionId,
        bool $isFileProperty,
        ?array $propInfo,
        string $elementName,
        int $taskId
    ): bool {
        // Standard image fields
        if (in_array($fieldCode, ['PICTURE', 'PREVIEW_PICTURE', 'DETAIL_PICTURE'])) {
            $bs = new \CIBlockSection;
            $updateData = [];
            if ($fieldCode === 'PICTURE') {
                $updateData['PICTURE'] = $files[0];
                $updateData['PICTURE']['description'] = $elementName;
            } elseif ($fieldCode === 'PREVIEW_PICTURE') {
                $updateData['PREVIEW_PICTURE'] = $files[0];
                $updateData['PREVIEW_PICTURE']['description'] = $elementName;
            } elseif ($fieldCode === 'DETAIL_PICTURE') {
                $updateData['DETAIL_PICTURE'] = $files[0];
                $updateData['DETAIL_PICTURE']['description'] = $elementName;
            }
            LogHelper::writeLog("[MitupAI.AutoSetHandler] Attempting to set image field '{$fieldCode}' for section {$sectionId}, task ID: {$taskId}");
            $success = $bs->Update($sectionId, $updateData);
            if ($success) {
                LogHelper::writeLog("[MitupAI.AutoSetHandler] Successfully set image field '{$fieldCode}' for section {$sectionId}, task ID: {$taskId}");
                
                if ($elementName !== '') {
                    $res = \CIBlockSection::GetList([], ['ID' => $sectionId], false, ['ID', $fieldCode]);
                    if ($secData = $res->Fetch()) {
                        $fileId = (int)($secData[$fieldCode] ?? 0);
                        if ($fileId > 0) {
                            \CFile::UpdateDesc($fileId, $elementName);
                            LogHelper::writeLog("[MitupAI.AutoSetHandler] Successfully set description for file ID {$fileId} in field '{$fieldCode}' section {$sectionId}, task ID: {$taskId}");
                        }
                    }
                }
                return true;
            } else {
                global $APPLICATION;
                $error = $APPLICATION->GetException();
                $errorText = $error ? $error->GetString() : Loc::getMessage('MITUP_AI_MODAL_ERROR_UNKNOWN_ERROR');
                LogHelper::writeLog("[MitupAI.AutoSetHandler] Error setting image field '{$fieldCode}' for section {$sectionId}, task ID: {$taskId}: {$errorText}");
                return false;
            }
        }
        
        // User fields (UF_*)
        if (strpos($fieldCode, 'UF_') === 0) {
            global $USER_FIELD_MANAGER;
            if (is_object($USER_FIELD_MANAGER)) {
                $entity = 'IBLOCK_' . $iblockId . '_SECTION';
                $ufs = $USER_FIELD_MANAGER->GetUserFields($entity, $sectionId);
                $uf = $ufs[$fieldCode] ?? null;
                if ($uf && (($uf['USER_TYPE_ID'] ?? '') === 'file')) {
                    $isMultipleUf = (($uf['MULTIPLE'] ?? 'N') === 'Y');
                    $value = $isMultipleUf ? $files : $files[0];
                    LogHelper::writeLog("[MitupAI.AutoSetHandler] Attempting to set UF file field '{$fieldCode}' for section {$sectionId}, task ID: {$taskId}");
                    $USER_FIELD_MANAGER->Update($entity, $sectionId, [$fieldCode => $value]);
                    LogHelper::writeLog("[MitupAI.AutoSetHandler] Successfully set UF file field '{$fieldCode}' for section {$sectionId}, task ID: {$taskId}");
                    
                    if ($elementName !== '') {
                        $ufData = $USER_FIELD_MANAGER->GetUserFieldValue($entity, $sectionId, $fieldCode);
                        if ($isMultipleUf && is_array($ufData)) {
                            foreach ($ufData as $fileId) {
                                $fileId = (int)$fileId;
                                if ($fileId > 0) {
                                    \CFile::UpdateDesc($fileId, $elementName);
                                    LogHelper::writeLog("[MitupAI.AutoSetHandler] Successfully set description for file ID {$fileId} in UF field '{$fieldCode}' section {$sectionId}, task ID: {$taskId}");
                                }
                            }
                        } elseif (!empty($ufData)) {
                            $fileId = (int)$ufData;
                            if ($fileId > 0) {
                                \CFile::UpdateDesc($fileId, $elementName);
                                LogHelper::writeLog("[MitupAI.AutoSetHandler] Successfully set description for file ID {$fileId} in UF field '{$fieldCode}' section {$sectionId}, task ID: {$taskId}");
                            }
                        }
                    }
                    return true;
                } else {
                    LogHelper::writeLog("[MitupAI.AutoSetHandler] " . Loc::getMessage('MITUP_AI_MODAL_ERROR_FIELD_NOT_FOUND') . " '{$fieldCode}' for section {$sectionId}, task ID: {$taskId}");
                    return false;
                }
            } else {
                LogHelper::writeLog("[MitupAI.AutoSetHandler] " . Loc::getMessage('MITUP_AI_MODAL_ERROR_USER_FIELD_MANAGER_NOT_AVAILABLE') . " for section {$sectionId}, task ID: {$taskId}");
                return false;
            }
        }
        
        LogHelper::writeLog("[MitupAI.AutoSetHandler] " . Loc::getMessage('MITUP_AI_MODAL_ERROR_UNKNOWN_FIELD_TYPE') . " '{$fieldCode}' for section {$sectionId}, task ID: {$taskId}");
        return false;
    }

    /**
     * Get element/section name for ALT/TITLE
     */
    public static function getElementName(int $elementId, int $sectionId, bool $isSection): string
    {
        if (!$isSection && $elementId > 0) {
            $element = \CIBlockElement::GetByID($elementId)->GetNextElement();
            if ($element) {
                $fields = $element->GetFields();
                return (string)($fields['NAME'] ?? '');
            }
        } elseif ($isSection && $sectionId > 0) {
            $section = \CIBlockSection::GetByID($sectionId)->GetNext();
            if ($section) {
                return (string)($section['NAME'] ?? '');
            }
        }
        
        return '';
    }
}

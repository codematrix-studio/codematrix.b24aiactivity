<?php


namespace Despi\Aiconnector\Main\Iblock\Element;

use Despi\Aiconnector\Main\Enum\IblockFieldTypes;
use Despi\Aiconnector\Main\Iblock\FieldDescriptor;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class StandardFields
{
    





    private const WRITABLE = [
        'NAME',
        'CODE',
        'XML_ID',
        'TAGS',
        'PREVIEW_TEXT',
        'PREVIEW_TEXT_TYPE',
        'DETAIL_TEXT',
        'DETAIL_TEXT_TYPE',
        'SORT',
        'ACTIVE',
        'ACTIVE_FROM',
        'ACTIVE_TO',
    ];
    private const TEXT_FIELDS = ['PREVIEW_TEXT', 'DETAIL_TEXT'];
    private const FILE_FIELDS = ['PREVIEW_PICTURE', 'DETAIL_PICTURE'];
    private const APPENDABLE = ['NAME', 'CODE', 'XML_ID', 'TAGS', 'PREVIEW_TEXT', 'DETAIL_TEXT'];
    private const APPEND_NEWLINE = ['PREVIEW_TEXT', 'DETAIL_TEXT'];

    




    public static function all(): array
    {
        $appendable = ['appendable' => true];
        $htmlText = ['appendable' => true, 'is_html_text' => true];
        return [
            new FieldDescriptor('ID', LangMsg::get('IBLOCK_GATEWAY_ELEMENT_FIELD_ID'), IblockFieldTypes::Integer, false, true),
            new FieldDescriptor('NAME', LangMsg::get('IBLOCK_GATEWAY_ELEMENT_FIELD_NAME'), IblockFieldTypes::String, false, extraFields: $appendable),
            new FieldDescriptor('CODE', LangMsg::get('IBLOCK_GATEWAY_ELEMENT_FIELD_CODE'), IblockFieldTypes::String, false, extraFields: $appendable),
            new FieldDescriptor('XML_ID', LangMsg::get('IBLOCK_GATEWAY_ELEMENT_FIELD_XML_ID'), IblockFieldTypes::String, false, extraFields: $appendable),
            new FieldDescriptor('TAGS', LangMsg::get('IBLOCK_GATEWAY_ELEMENT_FIELD_TAGS'), IblockFieldTypes::String, false, extraFields: $appendable),
            new FieldDescriptor('SORT', LangMsg::get('IBLOCK_GATEWAY_ELEMENT_FIELD_SORT'), IblockFieldTypes::Integer, false),
            
            
            
            new FieldDescriptor('PREVIEW_TEXT', LangMsg::get('IBLOCK_GATEWAY_ELEMENT_FIELD_PREVIEW_TEXT'), IblockFieldTypes::String, false, extraFields: $htmlText),
            
            new FieldDescriptor('DETAIL_TEXT', LangMsg::get('IBLOCK_GATEWAY_ELEMENT_FIELD_DETAIL_TEXT'), IblockFieldTypes::String, false, extraFields: $htmlText),
            
            new FieldDescriptor('PREVIEW_PICTURE', LangMsg::get('IBLOCK_GATEWAY_ELEMENT_FIELD_PREVIEW_PICTURE'), IblockFieldTypes::File, false, false, true),
            new FieldDescriptor('DETAIL_PICTURE', LangMsg::get('IBLOCK_GATEWAY_ELEMENT_FIELD_DETAIL_PICTURE'), IblockFieldTypes::File, false, false, true),
            
            
            
            
            
            
            
        ];
    }

    




    public static function writable(): array
    {
        return self::WRITABLE;
    }

    public static function isWritable(string $fieldId): bool
    {
        return in_array($fieldId, self::WRITABLE, true);
    }

    public static function isText(string $fieldId): bool
    {
        return in_array($fieldId, self::TEXT_FIELDS, true);
    }

    public static function isFile(string $fieldId): bool
    {
        return in_array($fieldId, self::FILE_FIELDS, true);
    }

    public static function isStandard(string $fieldId): bool
    {
        foreach (self::all() as $descriptor) {
            if ($descriptor->id === $fieldId) {
                return true;
            }
        }
        return false;
    }

    



    public static function isAppendable(string $fieldId): bool
    {
        return in_array($fieldId, self::APPENDABLE, true);
    }

    



    public static function appendSeparator(string $fieldId): string
    {
        return in_array($fieldId, self::APPEND_NEWLINE, true) ? "\n" : ' ';
    }
}

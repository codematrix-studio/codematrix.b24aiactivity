<?php


namespace Despi\Aiconnector\Main\Iblock\Section;

use Despi\Aiconnector\Main\Enum\IblockFieldTypes;
use Despi\Aiconnector\Main\Iblock\FieldDescriptor;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class StandardFields
{
    private const WRITABLE = ['NAME', 'CODE', 'DESCRIPTION'];
    private const TEXT_FIELDS = ['DESCRIPTION'];
    private const FILE_FIELDS = ['PICTURE', 'DETAIL_PICTURE'];
    private const APPENDABLE = ['NAME', 'CODE', 'DESCRIPTION'];
    private const APPEND_NEWLINE = ['DESCRIPTION'];

    


    public static function all(): array
    {
        $appendable = ['appendable' => true];
        $htmlText = ['appendable' => true, 'is_html_text' => true];
        return [
            new FieldDescriptor('ID', LangMsg::get('IBLOCK_GATEWAY_SECTION_FIELD_ID'), IblockFieldTypes::Integer, false, true),
            new FieldDescriptor('NAME', LangMsg::get('IBLOCK_GATEWAY_SECTION_FIELD_NAME'), IblockFieldTypes::String, false, extraFields: $appendable),
            new FieldDescriptor('CODE', LangMsg::get('IBLOCK_GATEWAY_SECTION_FIELD_CODE'), IblockFieldTypes::String, false, extraFields: $appendable),
            new FieldDescriptor('XML_ID', LangMsg::get('IBLOCK_GATEWAY_SECTION_FIELD_XML_ID'), IblockFieldTypes::String, false),
            new FieldDescriptor('DESCRIPTION', LangMsg::get('IBLOCK_GATEWAY_SECTION_FIELD_DESCRIPTION'), IblockFieldTypes::String, false, extraFields: $htmlText),
            new FieldDescriptor('SORT', LangMsg::get('IBLOCK_GATEWAY_SECTION_FIELD_SORT'), IblockFieldTypes::Integer, false),
            new FieldDescriptor('ACTIVE', LangMsg::get('IBLOCK_GATEWAY_SECTION_FIELD_ACTIVE'), IblockFieldTypes::String, false),
            new FieldDescriptor('IBLOCK_SECTION_ID', LangMsg::get('IBLOCK_GATEWAY_SECTION_FIELD_PARENT'), IblockFieldTypes::Integer, false),
            new FieldDescriptor('DEPTH_LEVEL', LangMsg::get('IBLOCK_GATEWAY_SECTION_FIELD_DEPTH_LEVEL'), IblockFieldTypes::Integer, false, true),
            new FieldDescriptor('DATE_CREATE', LangMsg::get('IBLOCK_GATEWAY_SECTION_FIELD_DATE_CREATE'), IblockFieldTypes::DateTime, false, true),
            new FieldDescriptor('PICTURE', LangMsg::get('IBLOCK_GATEWAY_SECTION_FIELD_PICTURE'), IblockFieldTypes::File, false, false, true),
            new FieldDescriptor('DETAIL_PICTURE', LangMsg::get('IBLOCK_GATEWAY_SECTION_FIELD_DETAIL_PICTURE'), IblockFieldTypes::File, false, false, true),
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

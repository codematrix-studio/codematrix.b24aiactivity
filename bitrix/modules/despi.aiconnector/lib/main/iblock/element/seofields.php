<?php


namespace Despi\Aiconnector\Main\Iblock\Element;

use Despi\Aiconnector\Main\Enum\IblockFieldPlace;
use Despi\Aiconnector\Main\Enum\IblockFieldTypes;
use Despi\Aiconnector\Main\Iblock\FieldDescriptor;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class SeoFields
{
    


    private const FIELDS = [
        'ELEMENT_META_TITLE'                  => 'IBLOCK_GATEWAY_ELEMENT_SEO_META_TITLE',
        'ELEMENT_META_KEYWORDS'               => 'IBLOCK_GATEWAY_ELEMENT_SEO_META_KEYWORDS',
        'ELEMENT_META_DESCRIPTION'            => 'IBLOCK_GATEWAY_ELEMENT_SEO_META_DESCRIPTION',
        'ELEMENT_PAGE_TITLE'                  => 'IBLOCK_GATEWAY_ELEMENT_SEO_PAGE_TITLE',
        'ELEMENT_PREVIEW_PICTURE_FILE_ALT'    => 'IBLOCK_GATEWAY_ELEMENT_SEO_PREVIEW_PICTURE_FILE_ALT',
        'ELEMENT_PREVIEW_PICTURE_FILE_TITLE'  => 'IBLOCK_GATEWAY_ELEMENT_SEO_PREVIEW_PICTURE_FILE_TITLE',
        'ELEMENT_DETAIL_PICTURE_FILE_ALT'     => 'IBLOCK_GATEWAY_ELEMENT_SEO_DETAIL_PICTURE_FILE_ALT',
        'ELEMENT_DETAIL_PICTURE_FILE_TITLE'   => 'IBLOCK_GATEWAY_ELEMENT_SEO_DETAIL_PICTURE_FILE_TITLE',
    ];

    




    public static function all(): array
    {
        $result = [];
        foreach (self::FIELDS as $id => $langKey) {
            $result[] = new FieldDescriptor(
                id: $id,
                name: LangMsg::get($langKey),
                type: IblockFieldTypes::String,
                isAttribute: false,
                isReadOnly: false,
                place: IblockFieldPlace::Seo,
                extraFields: ['appendable' => true],
            );
        }
        return $result;
    }

    


    public static function ids(): array
    {
        return array_keys(self::FIELDS);
    }

    public static function isSeo(string $fieldId): bool
    {
        return array_key_exists($fieldId, self::FIELDS);
    }

    


    public static function appendSeparator(string $fieldId): string
    {
        unset($fieldId);
        return ' ';
    }
}

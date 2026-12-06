<?php


namespace Despi\Aiconnector\Main\Prompt;

use Despi\Aiconnector\Main\Prompt\Placeholder\ModernPlaceholderResolver;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class PromptPlaceholderRegistry
{
    public const KIND_FIELD_NAME = 'field_name';
    public const KIND_SEO_KEY = 'seo_key';
    public const KIND_PROPERTY_ID = 'property_id';
    public const KIND_USERFIELD_IDENT = 'userfield_ident';
    public const KIND_SECTION_KEY = 'section_key';
    public const KIND_STEP_INDEX = 'step_index';
    public const KIND_IMAGE_SOURCE = 'image_source';
    public const KIND_STATIC_INDEX = 'static_index';

    




    public static function knownTypes(): array
    {
        return [
            ModernPlaceholderResolver::TYPE_FIELD,
            ModernPlaceholderResolver::TYPE_SEO,
            ModernPlaceholderResolver::TYPE_PROPERTY,
            ModernPlaceholderResolver::TYPE_USERFIELD,
            ModernPlaceholderResolver::TYPE_SECTION,
            ModernPlaceholderResolver::TYPE_STEP,
            ModernPlaceholderResolver::TYPE_IMAGE,
        ];
    }

    








    public static function getSchemas(): array
    {
        return [
            'syntax' => '{{type:key}}',
            'placeholders' => [
                self::schemaField(),
                self::schemaSeo(),
                self::schemaProperty(),
                self::schemaUserfield(),
                self::schemaSection(),
                self::schemaStep(),
                self::schemaImage(),
            ],
            'blocks' => [
                self::schemaIfBlock(),
            ],
        ];
    }

    


    private static function schemaField(): array
    {
        return [
            'type' => ModernPlaceholderResolver::TYPE_FIELD,
            'name' => LangMsg::get('PROMPT_PLACEHOLDER_FIELD_NAME'),
            'description' => LangMsg::get('PROMPT_PLACEHOLDER_FIELD_DESCRIPTION'),
            'key_kind' => self::KIND_FIELD_NAME,
            'key_case' => 'upper',
            'syntax' => '{{field:KEY}}',
            'examples' => ['{{field:NAME}}', '{{field:PREVIEW_TEXT}}', '{{field:CODE}}'],
        ];
    }

    


    private static function schemaSeo(): array
    {
        return [
            'type' => ModernPlaceholderResolver::TYPE_SEO,
            'name' => LangMsg::get('PROMPT_PLACEHOLDER_SEO_NAME'),
            'description' => LangMsg::get('PROMPT_PLACEHOLDER_SEO_DESCRIPTION'),
            'key_kind' => self::KIND_SEO_KEY,
            'key_case' => 'upper',
            'syntax' => '{{seo:KEY}}',
            'examples' => [
                '{{seo:ELEMENT_META_TITLE}}',
                '{{seo:ELEMENT_META_DESCRIPTION}}',
                '{{seo:ELEMENT_PAGE_TITLE}}',
            ],
        ];
    }

    


    private static function schemaProperty(): array
    {
        return [
            'type' => ModernPlaceholderResolver::TYPE_PROPERTY,
            'name' => LangMsg::get('PROMPT_PLACEHOLDER_PROPERTY_NAME'),
            'description' => LangMsg::get('PROMPT_PLACEHOLDER_PROPERTY_DESCRIPTION'),
            'key_kind' => self::KIND_PROPERTY_ID,
            'key_case' => 'upper',
            'syntax' => '{{property:ID}}',
            'examples' => ['{{property:42}}', '{{property:57}}'],
        ];
    }

    


    private static function schemaUserfield(): array
    {
        return [
            'type' => ModernPlaceholderResolver::TYPE_USERFIELD,
            'name' => LangMsg::get('PROMPT_PLACEHOLDER_USERFIELD_NAME'),
            'description' => LangMsg::get('PROMPT_PLACEHOLDER_USERFIELD_DESCRIPTION'),
            'key_kind' => self::KIND_USERFIELD_IDENT,
            'key_case' => 'upper',
            'syntax' => '{{userfield:KEY}}',
            'examples' => ['{{userfield:UF_STRING_ATTR}}', '{{userfield:UF_INT_ATTR}}'],
        ];
    }

    


    private static function schemaSection(): array
    {
        return [
            'type' => ModernPlaceholderResolver::TYPE_SECTION,
            'name' => LangMsg::get('PROMPT_PLACEHOLDER_SECTION_NAME'),
            'description' => LangMsg::get('PROMPT_PLACEHOLDER_SECTION_DESCRIPTION'),
            'key_kind' => self::KIND_SECTION_KEY,
            'key_case' => 'upper',
            'syntax' => '{{section:KEY}}',
            'examples' => ['{{section:NAME}}', '{{section:CODE}}', '{{section:ID}}'],
        ];
    }

    


    private static function schemaStep(): array
    {
        return [
            'type' => ModernPlaceholderResolver::TYPE_STEP,
            'name' => LangMsg::get('PROMPT_PLACEHOLDER_STEP_NAME'),
            'description' => LangMsg::get('PROMPT_PLACEHOLDER_STEP_DESCRIPTION'),
            'key_kind' => self::KIND_STEP_INDEX,
            'key_case' => 'upper',
            'syntax' => '{{step:N}}',
            'examples' => ['{{step:1}}', '{{step:2}}'],
        ];
    }

    





    private static function schemaImage(): array
    {
        return [
            'type' => ModernPlaceholderResolver::TYPE_IMAGE,
            'name' => LangMsg::get('PROMPT_PLACEHOLDER_IMAGE_NAME'),
            'description' => LangMsg::get('PROMPT_PLACEHOLDER_IMAGE_DESCRIPTION'),
            'key_kind' => self::KIND_IMAGE_SOURCE,
            'key_case' => 'upper',
            'syntax' => '{{image:SOURCE}}',
            'examples' => [
                '{{image:PREVIEW_PICTURE}}',
                '{{image:DETAIL_PICTURE}}',
                '{{image:prop:42}}',
                '{{image:static:1}}',
            ],
            'sources' => [
                [
                    'key' => 'PREVIEW_PICTURE',
                    'name' => LangMsg::get('PROMPT_PLACEHOLDER_IMAGE_SOURCE_PREVIEW_PICTURE'),
                ],
                [
                    'key' => 'DETAIL_PICTURE',
                    'name' => LangMsg::get('PROMPT_PLACEHOLDER_IMAGE_SOURCE_DETAIL_PICTURE'),
                ],
                [
                    'key_pattern' => ModernPlaceholderResolver::IMAGE_PROP_PREFIX . ':<ID>',
                    'key_kind' => self::KIND_PROPERTY_ID,
                    'file_only' => true,
                    'name' => LangMsg::get('PROMPT_PLACEHOLDER_IMAGE_SOURCE_PROPERTY'),
                ],
                [
                    'key_pattern' => ModernPlaceholderResolver::IMAGE_STATIC_PREFIX . ':<N>',
                    'key_kind' => self::KIND_STATIC_INDEX,
                    'name' => LangMsg::get('PROMPT_PLACEHOLDER_IMAGE_SOURCE_STATIC'),
                ],
            ],
            'entity_types' => ['iblock_element'],
            'max_per_placeholder' => PromptImageData::MAX_IMAGES_PER_PLACEHOLDER,
            'system_prompt' => false,
        ];
    }

    


    private static function schemaIfBlock(): array
    {
        return [
            'tag' => 'IF',
            'name' => LangMsg::get('PROMPT_BLOCK_IF_NAME'),
            'description' => LangMsg::get('PROMPT_BLOCK_IF_DESCRIPTION'),
            'syntax' => '{IF {{type:key}}}...{/IF}',
            'examples' => [
                LangMsg::get('PROMPT_BLOCK_IF_EXAMPLE_PROPERTY'),
                LangMsg::get('PROMPT_BLOCK_IF_EXAMPLE_STEP'),
            ],
            'nesting' => true,
        ];
    }
}

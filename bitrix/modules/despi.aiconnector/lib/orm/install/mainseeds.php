<?php


namespace Despi\Aiconnector\Orm\Install;

use Bitrix\Main\Type\DateTime;
use Despi\Aiconnector\Main\PromptCollection\PromptCollectionTable;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class MainSeeds
{
    
    private const STARTER_PROMPTS = [
        ['key' => 'PRODUCT_WEB_RESEARCH',        'tag_keys' => ['STARTER_PROMPT_TAG_WEB_SEARCH', 'STARTER_PROMPT_TAG_PRODUCT']],
        ['key' => 'PRODUCT_DESCRIPTION_DETAILED','tag_keys' => ['STARTER_PROMPT_TAG_DESCRIPTION', 'STARTER_PROMPT_TAG_PRODUCT']],
        ['key' => 'PRODUCT_DESCRIPTION_PREVIEW', 'tag_keys' => ['STARTER_PROMPT_TAG_DESCRIPTION', 'STARTER_PROMPT_TAG_PRODUCT']],
        ['key' => 'BLOG_WEB_RESEARCH',           'tag_keys' => ['STARTER_PROMPT_TAG_WEB_SEARCH', 'STARTER_PROMPT_TAG_BLOG']],
        ['key' => 'BLOG_ARTICLE_FULL',           'tag_keys' => ['STARTER_PROMPT_TAG_DESCRIPTION', 'STARTER_PROMPT_TAG_BLOG']],
        ['key' => 'BLOG_ARTICLE_ANNOUNCE',       'tag_keys' => ['STARTER_PROMPT_TAG_DESCRIPTION', 'STARTER_PROMPT_TAG_BLOG']],
        ['key' => 'SEO_META_TITLE',              'tag_keys' => ['STARTER_PROMPT_TAG_SEO']],
        ['key' => 'SEO_META_KEYWORDS',           'tag_keys' => ['STARTER_PROMPT_TAG_SEO']],
        ['key' => 'SEO_META_DESCRIPTION',        'tag_keys' => ['STARTER_PROMPT_TAG_SEO']],
        ['key' => 'SEO_PAGE_TITLE',              'tag_keys' => ['STARTER_PROMPT_TAG_SEO']],
        ['key' => 'FORMAT_BITRIX_HTML',          'tag_keys' => ['STARTER_PROMPT_TAG_DESCRIPTION', 'STARTER_PROMPT_TAG_SYSTEM']],
        ['key' => 'FORMAT_PLAIN_TEXT',           'tag_keys' => ['STARTER_PROMPT_TAG_DESCRIPTION', 'STARTER_PROMPT_TAG_SYSTEM']],
    ];

    public static function seedDefaults(): void
    {
        self::seedStarterPrompts();
    }

    private static function seedStarterPrompts(): void
    {
        $now = new DateTime();

        foreach (self::STARTER_PROMPTS as $entry) {
            $tags = array_map(static fn(string $tagKey): string => LangMsg::get($tagKey), $entry['tag_keys']);
            self::insertStarterPrompt($entry['key'], $tags, $now);
        }
    }

    


    private static function insertStarterPrompt(string $key, array $tags, DateTime $now): void
    {
        $name = LangMsg::get('STARTER_PROMPT_' . $key . '_NAME');
        if ($name === '') {
            return;
        }

        $existing = PromptCollectionTable::getList([
            'select' => ['ID'],
            'filter' => ['=NAME' => $name],
            'limit' => 1,
        ])->fetch();

        if ($existing !== false) {
            return;
        }

        PromptCollectionTable::add([
            'NAME' => $name,
            'PURPOSE' => LangMsg::get('STARTER_PROMPT_' . $key . '_PURPOSE'),
            'PROMPT' => LangMsg::get('STARTER_PROMPT_' . $key . '_PROMPT'),
            'TAGS' => $tags,
            'CREATED_AT' => $now,
            'UPDATED_AT' => $now,
        ]);
    }
}

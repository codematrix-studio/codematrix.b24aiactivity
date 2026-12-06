<?php



namespace Despi\Aiconnector\Main\StepPreset;

use Despi\Aiconnector\Main\Enum\IblockFieldPlace;
use Despi\Aiconnector\Main\Enum\IblockFieldTypes;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Enum\TargetTextType;
use Despi\Aiconnector\Main\Enum\ValidationFailAction;
use Despi\Aiconnector\Main\Enum\WriteMode;
use Despi\Aiconnector\Main\Postprocessor\PostprocessorFactory;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Validator\FormatValidator;
use Despi\Aiconnector\Main\Validator\LanguageValidator;
use Despi\Aiconnector\Main\Validator\ValidatorFactory;






final class StepPresetRegistry
{
    public const PRODUCT_DESCRIPTION = 'product_description';
    public const WEB_FACTS = 'web_facts';
    public const SEO_META = 'seo_meta';
    public const TRANSLATE = 'translate';
    public const FILL_PROPERTY = 'fill_property';
    public const BLANK = 'blank';
    public const DESCRIBE_PHOTO = 'describe_photo';
    public const REMOVE_BACKGROUND = 'remove_background';
    public const BLANK_IMAGE = 'blank_image';

    
    private const PHOTO_FIELD = 'DETAIL_PICTURE';

    





    public static function all(): array
    {
        return [
            self::productDescription(),
            self::webFacts(),
            self::seoMeta(),
            self::translate(),
            self::fillProperty(),
            self::describePhoto(),
            self::blank(),
            self::removeBackground(),
            self::blankImage(),
        ];
    }

    





    public static function allWithCustom(): array
    {
        $presets = self::all();
        try {
            $custom = (new StepPresetCustomRepo())->listPresets();
        } catch (\Throwable) {
            $custom = [];
        }
        return array_merge($presets, $custom);
    }

    






    public static function sectionsOf(array $template): array
    {
        $defaults = self::defaultTemplate();
        $sections = [];
        foreach (StepPreset::SECTION_KEYS as $section => $keys) {
            foreach ($keys as $key) {
                if ($template[$key] !== $defaults[$key]) {
                    $sections[] = $section;
                    break;
                }
            }
        }
        return $sections;
    }

    public static function get(string $id): ?StepPreset
    {
        foreach (self::all() as $preset) {
            if ($preset->id === $id) {
                return $preset;
            }
        }
        return null;
    }

    




    public static function defaultTemplate(): array
    {
        return [
            'step_type' => StepType::Text->value,
            'user_prompt' => '',
            'system_prompt' => '',
            'web_search' => false,
            'web_search_config' => '{}',
            'postprocessors_json' => '[]',
            'validators_json' => '[]',
            'validation_action' => ValidationFailAction::Error->value,
            'write_mode' => WriteMode::Overwrite->value,
            'target_text_type' => TargetTextType::Auto->value,
        ];
    }

    private static function productDescription(): StepPreset
    {
        $id = self::PRODUCT_DESCRIPTION;
        return self::make(
            id: $id,
            chips: [
                self::chip($id, 'code_fence'),
                self::chip($id, 'language'),
                self::chip($id, 'html'),
                self::chip($id, 'target', StepPreset::TONE_TARGET),
            ],
            overrides: [
                'user_prompt' => self::text($id, 'USER_PROMPT'),
                'system_prompt' => self::text($id, 'SYSTEM_PROMPT'),
                'postprocessors_json' => self::json([
                    self::rule(PostprocessorFactory::TYPE_CODE_FENCE_STRIP, ['languages' => ['html', ''], 'stripOnlyFullWrap' => true]),
                    self::rule(PostprocessorFactory::TYPE_HTML_BODY_EXTRACT, ['triggerOnlyOnFullDocument' => true]),
                ]),
                'validators_json' => self::json([
                    self::rule(ValidatorFactory::TYPE_FORMAT, ['expectedFormat' => FormatValidator::FORMAT_HTML]),
                    self::rule(ValidatorFactory::TYPE_LANGUAGE, ['expectedLanguage' => LanguageValidator::LANG_RU]),
                ]),
                'validation_action' => ValidationFailAction::Error->value,
                'write_mode' => WriteMode::Overwrite->value,
                'target_text_type' => TargetTextType::Html->value,
            ],
            targetHint: self::hint(
                ids: ['DETAIL_TEXT', 'PREVIEW_TEXT', 'DESCRIPTION'],
                places: [IblockFieldPlace::Field->value, IblockFieldPlace::Property->value],
                types: [IblockFieldTypes::String->value],
                htmlOnly: true,
            ),
        );
    }

    private static function webFacts(): StepPreset
    {
        $id = self::WEB_FACTS;
        return self::make(
            id: $id,
            chips: [
                self::chip($id, 'web_search', StepPreset::TONE_WARN),
                self::chip($id, 'plain_text'),
            ],
            overrides: [
                'user_prompt' => self::text($id, 'USER_PROMPT'),
                'system_prompt' => self::text($id, 'SYSTEM_PROMPT'),
                'web_search' => true,
                'postprocessors_json' => self::json([
                    self::rule(PostprocessorFactory::TYPE_CODE_FENCE_STRIP, ['stripOnlyFullWrap' => true]),
                ]),
                
                'validators_json' => self::json([
                    self::rule(ValidatorFactory::TYPE_LENGTH, ['minChars' => 300]),
                ]),
                'validation_action' => ValidationFailAction::Error->value,
                'target_text_type' => TargetTextType::Text->value,
            ],
            targetHint: self::hint(
                ids: [],
                places: [IblockFieldPlace::Property->value],
                types: [IblockFieldTypes::String->value],
                htmlOnly: false,
            ),
        );
    }

    private static function seoMeta(): StepPreset
    {
        $id = self::SEO_META;
        return self::make(
            id: $id,
            chips: [
                self::chip($id, 'length'),
                self::chip($id, 'target', StepPreset::TONE_TARGET),
            ],
            overrides: [
                'user_prompt' => self::text($id, 'USER_PROMPT'),
                'system_prompt' => self::text($id, 'SYSTEM_PROMPT'),
                'validators_json' => self::json([
                    self::rule(ValidatorFactory::TYPE_LENGTH, ['minChars' => 120, 'maxChars' => 170]),
                    self::rule(ValidatorFactory::TYPE_FORMAT, ['expectedFormat' => FormatValidator::FORMAT_PLAIN_TEXT]),
                ]),
                'validation_action' => ValidationFailAction::Error->value,
                'target_text_type' => TargetTextType::Text->value,
            ],
            targetHint: self::hint(
                ids: ['ELEMENT_META_DESCRIPTION', 'SECTION_META_DESCRIPTION'],
                places: [IblockFieldPlace::Seo->value],
                types: [],
                htmlOnly: false,
            ),
        );
    }

    private static function translate(): StepPreset
    {
        $id = self::TRANSLATE;
        return self::make(
            id: $id,
            chips: [
                self::chip($id, 'language'),
                self::chip($id, 'html'),
            ],
            overrides: [
                'user_prompt' => self::text($id, 'USER_PROMPT'),
                'system_prompt' => self::text($id, 'SYSTEM_PROMPT'),
                'postprocessors_json' => self::json([
                    self::rule(PostprocessorFactory::TYPE_CODE_FENCE_STRIP, ['stripOnlyFullWrap' => true]),
                ]),
                'validators_json' => self::json([
                    self::rule(ValidatorFactory::TYPE_LANGUAGE, ['expectedLanguage' => LanguageValidator::LANG_EN]),
                    self::rule(ValidatorFactory::TYPE_FORMAT, ['expectedFormat' => FormatValidator::FORMAT_HTML]),
                ]),
                'validation_action' => ValidationFailAction::Error->value,
                'target_text_type' => TargetTextType::Html->value,
            ],
            targetHint: self::hint(
                ids: [],
                places: [IblockFieldPlace::Field->value, IblockFieldPlace::Property->value],
                types: [IblockFieldTypes::String->value],
                htmlOnly: true,
            ),
        );
    }

    private static function fillProperty(): StepPreset
    {
        $id = self::FILL_PROPERTY;
        
        
        $noData = self::text($id, 'NO_DATA');
        return self::make(
            id: $id,
            chips: [
                self::chip($id, 'only_if_empty'),
            ],
            overrides: [
                'user_prompt' => self::text($id, 'USER_PROMPT', ['#NO_DATA#' => $noData]),
                'system_prompt' => self::text($id, 'SYSTEM_PROMPT', ['#NO_DATA#' => $noData]),
                'postprocessors_json' => self::json([
                    self::rule(PostprocessorFactory::TYPE_CODE_FENCE_STRIP, ['stripOnlyFullWrap' => true]),
                ]),
                'validators_json' => self::json([
                    self::rule(ValidatorFactory::TYPE_CONTENT, ['forbiddenPhrases' => [$noData]]),
                    self::rule(ValidatorFactory::TYPE_FORMAT, ['expectedFormat' => FormatValidator::FORMAT_PLAIN_TEXT]),
                    self::rule(ValidatorFactory::TYPE_LENGTH, ['maxChars' => 255]),
                ]),
                'validation_action' => ValidationFailAction::Skip->value,
                'write_mode' => WriteMode::OnlyIfEmpty->value,
                'target_text_type' => TargetTextType::Text->value,
            ],
            targetHint: self::hint(
                ids: [],
                places: [IblockFieldPlace::Property->value],
                types: [IblockFieldTypes::String->value, IblockFieldTypes::List->value],
                htmlOnly: false,
            ),
        );
    }

    



    private static function describePhoto(): StepPreset
    {
        $id = self::DESCRIBE_PHOTO;
        return self::make(
            id: $id,
            chips: [
                self::chip($id, 'image'),
                self::chip($id, 'no_write'),
            ],
            overrides: [
                'user_prompt' => self::text($id, 'USER_PROMPT', ['#IMAGE#' => self::imagePlaceholder()]),
                'system_prompt' => self::text($id, 'SYSTEM_PROMPT'),
                'postprocessors_json' => self::json([
                    self::rule(PostprocessorFactory::TYPE_CODE_FENCE_STRIP, ['stripOnlyFullWrap' => true]),
                ]),
                'validation_action' => ValidationFailAction::Error->value,
                'target_text_type' => TargetTextType::Text->value,
                'no_write' => true,
            ],
            targetHint: self::hint(ids: [], places: [], types: [], htmlOnly: false),
        );
    }

    private static function blank(): StepPreset
    {
        return self::makeBlank(self::BLANK, StepType::Text);
    }

    


    private static function removeBackground(): StepPreset
    {
        $id = self::REMOVE_BACKGROUND;
        return self::make(
            id: $id,
            chips: [
                self::chip($id, 'image'),
                self::chip($id, 'target', StepPreset::TONE_TARGET),
            ],
            overrides: [
                'step_type' => StepType::Image->value,
                'user_prompt' => self::text($id, 'USER_PROMPT', ['#IMAGE#' => self::imagePlaceholder()]),
                'system_prompt' => self::text($id, 'SYSTEM_PROMPT'),
                'write_mode' => WriteMode::Overwrite->value,
            ],
            targetHint: self::hint(
                ids: [self::PHOTO_FIELD],
                places: [IblockFieldPlace::Field->value, IblockFieldPlace::Property->value],
                types: [IblockFieldTypes::File->value, IblockFieldTypes::FileMultiple->value],
                htmlOnly: false,
            ),
        );
    }

    private static function blankImage(): StepPreset
    {
        return self::makeBlank(self::BLANK_IMAGE, StepType::Image);
    }

    


    private static function makeBlank(string $id, StepType $stepType): StepPreset
    {
        $template = self::defaultTemplate();
        $template['step_type'] = $stepType->value;

        return new StepPreset(
            id: $id,
            name: self::text($id, 'NAME'),
            description: self::text($id, 'DESCRIPTION'),
            chips: [],
            isBlank: true,
            sections: [],
            template: $template,
            targetHint: self::hint(ids: [], places: [], types: [], htmlOnly: false),
        );
    }

    
    private static function imagePlaceholder(): string
    {
        return '{{image:' . self::PHOTO_FIELD . '}}';
    }

    






    private static function make(string $id, array $chips, array $overrides, array $targetHint): StepPreset
    {
        
        $template = array_replace(self::defaultTemplate(), $overrides);
        $sections = self::sectionsOf($template);

        return new StepPreset(
            id: $id,
            name: self::text($id, 'NAME'),
            description: self::text($id, 'DESCRIPTION'),
            chips: $chips,
            isBlank: false,
            sections: $sections,
            template: $template,
            targetHint: $targetHint,
        );
    }

    


    private static function chip(string $presetId, string $code, string $tone = StepPreset::TONE_NEUTRAL): array
    {
        return [
            'code' => $code,
            'label' => self::text($presetId, 'CHIP_' . strtoupper($code)),
            'tone' => $tone,
        ];
    }

    





    private static function hint(array $ids, array $places, array $types, bool $htmlOnly): array
    {
        return [
            'ids' => $ids,
            'places' => $places,
            'types' => $types,
            'html_only' => $htmlOnly,
        ];
    }

    



    private static function rule(string $type, array $params): array
    {
        return ['type' => $type, 'params' => $params];
    }

    


    private static function json(array $rules): string
    {
        return json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    


    private static function text(string $presetId, string $suffix, array $params = []): string
    {
        return LangMsg::get('STEP_PRESET_' . strtoupper($presetId) . '_' . $suffix, $params);
    }
}

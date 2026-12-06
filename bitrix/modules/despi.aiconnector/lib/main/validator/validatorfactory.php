<?php


namespace Despi\Aiconnector\Main\Validator;

use Despi\Aiconnector\Main\Services\Module\LangMsg;

class ValidatorFactory
{
    public const TYPE_LENGTH = 'length';
    public const TYPE_FORMAT = 'format';
    public const TYPE_LANGUAGE = 'language';
    public const TYPE_CONTENT = 'content';

    public const KIND_INT = 'int';
    public const KIND_BOOL = 'bool';
    public const KIND_ENUM = 'enum';
    public const KIND_STRING_LIST = 'string_list';
    public const KIND_REGEX_LIST = 'regex_list';

    





    public static function fromConfig(array $config): ?ValidatorInterface
    {
        $type = isset($config['type']) && is_string($config['type']) ? $config['type'] : '';
        $params = isset($config['params']) && is_array($config['params']) ? $config['params'] : [];

        return match ($type) {
            self::TYPE_LENGTH => new LengthValidator(
                minChars: self::nullableInt($params, 'minChars'),
                maxChars: self::nullableInt($params, 'maxChars'),
                minWords: self::nullableInt($params, 'minWords'),
                maxWords: self::nullableInt($params, 'maxWords'),
            ),
            self::TYPE_FORMAT => new FormatValidator(
                expectedFormat: self::stringOr($params, 'expectedFormat', FormatValidator::FORMAT_PLAIN_TEXT),
            ),
            self::TYPE_LANGUAGE => new LanguageValidator(
                expectedLanguage: self::stringOr($params, 'expectedLanguage', LanguageValidator::LANG_RU),
                minPercent: self::nullableInt($params, 'minPercent') ?? LanguageValidator::DEFAULT_MIN_PERCENT,
            ),
            self::TYPE_CONTENT => new ContentValidator(
                forbiddenPhrases: self::stringList($params, 'forbiddenPhrases'),
                requiredPhrases: self::stringList($params, 'requiredPhrases'),
                patterns: self::stringList($params, 'patterns'),
            ),
            default => null,
        };
    }

    




    public static function buildChain(array $configs): ValidatorChain
    {
        $validators = [];
        foreach ($configs as $config) {
            $validator = self::fromConfig($config);
            if ($validator !== null) {
                $validators[] = $validator;
            }
        }
        return new ValidatorChain($validators);
    }

    









    public static function findInvalidPattern(array $configs): ?string
    {
        foreach ($configs as $config) {
            if (!is_array($config) || ($config['type'] ?? null) !== self::TYPE_CONTENT) {
                continue;
            }
            $params = isset($config['params']) && is_array($config['params']) ? $config['params'] : [];
            foreach (self::normalizeStringList($params['patterns'] ?? null) as $pattern) {
                $problem = ContentValidator::checkPattern($pattern);
                if ($problem !== null) {
                    return $problem;
                }
            }
        }

        return null;
    }

    




    public static function getSchemas(): array
    {
        return [
            'validators' => [
                self::schemaLength(),
                self::schemaFormat(),
                self::schemaLanguage(),
                self::schemaContent(),
            ],
        ];
    }

    




    public static function knownTypes(): array
    {
        return [
            self::TYPE_LENGTH,
            self::TYPE_FORMAT,
            self::TYPE_LANGUAGE,
            self::TYPE_CONTENT,
        ];
    }

    


    private static function schemaLength(): array
    {
        return [
            'type' => self::TYPE_LENGTH,
            'name' => LangMsg::get('VALIDATOR_LENGTH_NAME'),
            'description' => LangMsg::get('VALIDATOR_LENGTH_DESCRIPTION'),
            'params' => [
                self::intNullable('minChars', 'VALIDATOR_LENGTH_PARAM_MIN_CHARS_NAME'),
                self::intNullable('maxChars', 'VALIDATOR_LENGTH_PARAM_MAX_CHARS_NAME'),
                self::intNullable('minWords', 'VALIDATOR_LENGTH_PARAM_MIN_WORDS_NAME'),
                self::intNullable('maxWords', 'VALIDATOR_LENGTH_PARAM_MAX_WORDS_NAME'),
            ],
        ];
    }

    


    private static function schemaFormat(): array
    {
        return [
            'type' => self::TYPE_FORMAT,
            'name' => LangMsg::get('VALIDATOR_FORMAT_NAME'),
            'description' => LangMsg::get('VALIDATOR_FORMAT_DESCRIPTION'),
            'params' => [
                [
                    'code' => 'expectedFormat',
                    'name' => LangMsg::get('VALIDATOR_FORMAT_PARAM_EXPECTED_FORMAT_NAME'),
                    'kind' => self::KIND_ENUM,
                    'default' => FormatValidator::FORMAT_PLAIN_TEXT,
                    'options' => [
                        [
                            'id' => FormatValidator::FORMAT_PLAIN_TEXT,
                            'name' => LangMsg::get('VALIDATOR_FORMAT_OPTION_PLAIN_TEXT_NAME'),
                        ],
                        [
                            'id' => FormatValidator::FORMAT_HTML,
                            'name' => LangMsg::get('VALIDATOR_FORMAT_OPTION_HTML_NAME'),
                        ],
                        [
                            'id' => FormatValidator::FORMAT_JSON,
                            'name' => LangMsg::get('VALIDATOR_FORMAT_OPTION_JSON_NAME'),
                        ],
                    ],
                ],
            ],
        ];
    }

    


    private static function schemaLanguage(): array
    {
        return [
            'type' => self::TYPE_LANGUAGE,
            'name' => LangMsg::get('VALIDATOR_LANGUAGE_NAME'),
            'description' => LangMsg::get('VALIDATOR_LANGUAGE_DESCRIPTION'),
            'params' => [
                [
                    'code' => 'expectedLanguage',
                    'name' => LangMsg::get('VALIDATOR_LANGUAGE_PARAM_EXPECTED_LANGUAGE_NAME'),
                    'kind' => self::KIND_ENUM,
                    'default' => LanguageValidator::LANG_RU,
                    'options' => [
                        [
                            'id' => LanguageValidator::LANG_RU,
                            'name' => LangMsg::get('VALIDATOR_LANGUAGE_OPTION_RU_NAME'),
                        ],
                        [
                            'id' => LanguageValidator::LANG_EN,
                            'name' => LangMsg::get('VALIDATOR_LANGUAGE_OPTION_EN_NAME'),
                        ],
                    ],
                ],
                [
                    'code' => 'minPercent',
                    'name' => LangMsg::get('VALIDATOR_LANGUAGE_PARAM_MIN_PERCENT_NAME'),
                    'kind' => self::KIND_INT,
                    'default' => LanguageValidator::DEFAULT_MIN_PERCENT,
                    'min' => 0,
                    'max' => 100,
                ],
            ],
        ];
    }

    


    private static function schemaContent(): array
    {
        return [
            'type' => self::TYPE_CONTENT,
            'name' => LangMsg::get('VALIDATOR_CONTENT_NAME'),
            'description' => LangMsg::get('VALIDATOR_CONTENT_DESCRIPTION'),
            'params' => [
                [
                    'code' => 'forbiddenPhrases',
                    'name' => LangMsg::get('VALIDATOR_CONTENT_PARAM_FORBIDDEN_PHRASES_NAME'),
                    'kind' => self::KIND_STRING_LIST,
                ],
                [
                    'code' => 'requiredPhrases',
                    'name' => LangMsg::get('VALIDATOR_CONTENT_PARAM_REQUIRED_PHRASES_NAME'),
                    'kind' => self::KIND_STRING_LIST,
                ],
                [
                    'code' => 'patterns',
                    'name' => LangMsg::get('VALIDATOR_CONTENT_PARAM_PATTERNS_NAME'),
                    'kind' => self::KIND_REGEX_LIST,
                ],
            ],
        ];
    }

    


    private static function intNullable(string $code, string $langId): array
    {
        return [
            'code' => $code,
            'name' => LangMsg::get($langId),
            'kind' => self::KIND_INT,
            'nullable' => true,
            'min' => 0,
        ];
    }

    


    private static function nullableInt(array $params, string $key): ?int
    {
        if (!array_key_exists($key, $params)) {
            return null;
        }
        $value = $params[$key];
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }
        if (is_float($value)) {
            return (int) $value;
        }
        return null;
    }

    


    private static function stringOr(array $params, string $key, string $default): string
    {
        $value = $params[$key] ?? null;
        if (is_string($value) && $value !== '') {
            return $value;
        }
        return $default;
    }

    



    private static function stringList(array $params, string $key): array
    {
        return self::normalizeStringList($params[$key] ?? null);
    }

    





    public static function normalizeStringList(mixed $value): array
    {
        if (is_string($value)) {
            $value = [$value];
        }
        if (!is_array($value)) {
            return [];
        }
        $result = [];
        foreach ($value as $item) {
            if (is_int($item) || is_float($item)) {
                $item = (string) $item;
            }
            if (is_string($item) && trim($item) !== '') {
                $result[] = $item;
            }
        }
        return $result;
    }
}

<?php



namespace Despi\Aiconnector\Main\Prompt\StepAssistant;

use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Enum\ProviderType;
use Despi\Aiconnector\Main\Enum\ReasoningEffort;
use Despi\Aiconnector\Main\Enum\ReasoningMode;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Enum\TargetTextType;
use Despi\Aiconnector\Main\Enum\ValidationFailAction;
use Despi\Aiconnector\Main\Enum\WriteMode;
use Despi\Aiconnector\Main\Postprocessor\PostprocessorFactory;
use Despi\Aiconnector\Main\Prompt\PromptAssistant;
use Despi\Aiconnector\Main\Provider\Deepseek\WebSearch\DeepseekWebSearchConfig;
use Despi\Aiconnector\Main\Provider\Openrouter\WebSearch\OpenrouterWebSearchEngine;
use Despi\Aiconnector\Main\Provider\Polza\WebSearch\PolzaWebSearchEngine;
use Despi\Aiconnector\Main\Provider\Yandex\WebSearch\YandexWebSearchConfig;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Validator\ValidatorFactory;






final class StepPatchSanitizer
{
    public const NAME_MAX_LENGTH = 120;
    public const PROMPT_MAX_LENGTH = 20000;
    public const MAX_RULES = 20;
    private const VALUE_PREVIEW_LENGTH = 60;
    private const DOMAINS_MAX = 50;
    private const SEARCH_PROMPT_MAX_LENGTH = 2000;

    
    public const ALLOWED_KEYS = [
        'name',
        'user_prompt',
        'system_prompt',
        'target_field',
        'no_write',
        'write_mode',
        'target_text_type',
        'requires_moderation',
        'web_search',
        'web_search_config',
        'reasoning_mode',
        'reasoning_config',
        'response_max_tokens',
        'validators_json',
        'postprocessors_json',
        'validation_action',
        'connection_timeout',
        'retry_count',
    ];

    
    public const IMAGE_ALLOWED_KEYS = [
        'name',
        'user_prompt',
        'system_prompt',
        'model_override',
        'image_count',
        'image_params_json',
        'target_field',
        'no_write',
        'write_mode',
        'requires_moderation',
        'connection_timeout',
        'retry_count',
    ];

    
    public const FORBIDDEN_KEYS = ['model_override', 'step_type', 'active', 'color', 'preset_id', 'static_images_json'];
    public const FORBIDDEN_PREFIX = 'image_';

    
    public const HIDDEN_VALIDATOR_PARAM_KINDS = [ValidatorFactory::KIND_REGEX_LIST];

    
    private const WEB_SEARCH_CONFIG_KEYS = [
        'engine' => 'engine',
        'maxResults' => 'int',
        'maxUses' => 'int',
        'searchPrompt' => 'string',
        'includeDomains' => 'domains',
        'excludeDomains' => 'domains',
    ];

    
    private const DEEPSEEK_WEB_SEARCH_CONFIG_KEYS = [
        'maxResults' => 'count',
        'minScore' => 'score',
        'needContent' => 'flag',
        'includeDomains' => 'domains',
        'excludeDomains' => 'domains',
        'language' => 'language',
    ];

    
    private const YANDEX_WEB_SEARCH_CONFIG_KEYS = [
        'maxResults' => 'yandex_count',
        'includeDomains' => 'domains',
        'excludeDomains' => 'domains',
        'region' => 'region',
    ];

    
    private const PROMPT_KEYS = ['user_prompt', 'system_prompt'];

    
    private const IF_BLOCK_PATTERN = '/\{IF\s+(\{\{\s*([a-z_][a-z_0-9]*)\s*:\s*([^}\s][^}]*?)\s*\}\})\s*\}((?:(?!\{IF\s).)*?)\{\/IF\}/si';

    public function __construct(
        private readonly PromptAssistant $promptAssistant = new PromptAssistant(),
        private readonly StepImagePatchSanitizer $imageSanitizer = new StepImagePatchSanitizer(),
    ) {}

    










    public function sanitize(
        array $rawPatch,
        array $context,
        string $providerType,
        string $model = '',
        array $currentStep = [],
        ?StepAssistantImageCatalog $imageCatalog = null,
    ): array {
        return $this->sanitizeWith(
            $rawPatch,
            StepAssistantContext::fromArray($context, $this->promptAssistant),
            $providerType,
            $model,
            $currentStep,
            $imageCatalog,
        );
    }

    






    public function sanitizeWith(
        array $rawPatch,
        StepAssistantContext $context,
        string $providerType,
        string $model = '',
        array $currentStep = [],
        ?StepAssistantImageCatalog $imageCatalog = null,
    ): array {
        $patch = [];
        $rejected = [];
        $removed = [];
        $allowedTokens = $this->allowedTokens($context, $currentStep);
        $webSearchSupported = self::supportsWebSearch($providerType);
        $textStep = self::isTextStep($currentStep);
        $allowedKeys = self::allowedKeys($currentStep);
        
        [$imageRaw, $rawPatch] = StepImagePatchSanitizer::split($rawPatch, !$textStep);

        foreach ($rawPatch as $rawKey => $value) {
            $key = is_string($rawKey) ? trim($rawKey) : (string) $rawKey;

            if (!in_array($key, $allowedKeys, true)) {
                $rejected[] = $this->reject($key, self::rejectReason($key, $textStep));
                continue;
            }

            $error = null;
            $clean = match ($key) {
                'name' => $this->cleanName($value, $error),
                'user_prompt', 'system_prompt' => $this->cleanPrompt($value, $allowedTokens, $context->placeholders === [], $removed, $error),
                'target_field' => $this->cleanTarget($value, $context, $error),
                'write_mode' => $this->cleanEnum($value, self::enumValues(WriteMode::cases()), $error),
                'target_text_type' => $this->cleanEnum($value, self::enumValues(TargetTextType::cases()), $error),
                'reasoning_mode' => $this->cleanEnum($value, self::enumValues(ReasoningMode::cases()), $error),
                'validation_action' => $this->cleanEnum($value, self::enumValues(ValidationFailAction::cases()), $error),
                'requires_moderation', 'no_write' => $this->cleanFlag($value, $error),
                'web_search' => $this->cleanWebSearch($value, $webSearchSupported, $model, $error),
                'web_search_config' => $this->cleanWebSearchConfig($value, $webSearchSupported, $providerType, $model, $error),
                'reasoning_config' => $this->cleanReasoningConfig($value, $error),
                'response_max_tokens' => $this->cleanResponseMaxTokens($value, $providerType, $error),
                'validators_json' => $this->cleanRules($value, ValidatorFactory::knownTypes(), self::validatorParamKinds(), 'STEP_ASSISTANT_REJECT_UNKNOWN_VALIDATOR', $error),
                'postprocessors_json' => $this->cleanRules($value, PostprocessorFactory::knownTypes(), [], 'STEP_ASSISTANT_REJECT_UNKNOWN_POSTPROCESSOR', $error),
                'connection_timeout' => $this->cleanInt($value, StepConfig::CONNECTION_TIMEOUT_MIN, StepConfig::CONNECTION_TIMEOUT_MAX, $error),
                
                default => $this->cleanInt($value, StepConfig::RETRY_COUNT_MIN, StepConfig::RETRY_COUNT_MAX, $error),
            };

            if ($clean === null) {
                $rejected[] = $this->reject($key, $error ?? $this->invalidValue($value));
                continue;
            }
            $patch[$key] = $clean;
        }

        $image = $this->imageSanitizer->clean($imageRaw, $imageCatalog, $currentStep);
        $patch += $image['patch'];
        foreach ($image['rejected'] as $key => $reason) {
            $rejected[] = $this->reject($key, $reason);
        }

        
        if (($patch['no_write'] ?? 0) === 1 && array_key_exists('target_field', $patch)) {
            unset($patch['target_field']);
            $rejected[] = $this->reject('target_field', LangMsg::get('STEP_ASSISTANT_REJECT_TARGET_NO_WRITE'));
        }

        $ordered = [];
        foreach ($allowedKeys as $key) {
            if (array_key_exists($key, $patch)) {
                $ordered[$key] = $patch[$key];
            }
        }

        return [
            'patch' => $ordered,
            'rejected' => $rejected,
            'removed_tokens' => array_values(array_unique($removed)),
        ];
    }

    


    public static function supportsWebSearch(string $providerType): bool
    {
        return in_array(ProviderType::tryFrom($providerType), [ProviderType::OpenRouter, ProviderType::Polza, ProviderType::DeepSeek, ProviderType::Yandex], true);
    }

    





    public static function isTextStep(array $step): bool
    {
        $raw = $step['step_type'] ?? null;
        $type = is_string($raw) ? StepType::tryFrom(strtolower(trim($raw))) : null;

        return ($type ?? StepType::Text) === StepType::Text;
    }

    


    public static function label(string $key): string
    {
        if (
            in_array($key, self::ALLOWED_KEYS, true)
            || in_array($key, self::IMAGE_ALLOWED_KEYS, true)
            || in_array($key, self::FORBIDDEN_KEYS, true)
        ) {
            $label = LangMsg::get('STEP_ASSISTANT_KEY_' . strtoupper($key));
            if ($label !== '') {
                return $label;
            }
        }
        if (str_starts_with($key, self::FORBIDDEN_PREFIX)) {
            return LangMsg::get('STEP_ASSISTANT_KEY_IMAGE');
        }

        return $key;
    }

    





    public static function allowedKeys(array $step): array
    {
        return self::isTextStep($step) ? self::ALLOWED_KEYS : self::IMAGE_ALLOWED_KEYS;
    }

    




    public static function validatorParams(): array
    {
        return array_map(static fn (array $kinds): array => array_keys($kinds), self::validatorParamKinds());
    }

    





    public static function assistantValidatorParams(array $schema): array
    {
        $result = [];
        foreach (is_array($schema['params'] ?? null) ? $schema['params'] : [] as $param) {
            if (!is_array($param) || !is_string($param['code'] ?? null)) {
                continue;
            }
            if (in_array($param['kind'] ?? null, self::HIDDEN_VALIDATOR_PARAM_KINDS, true)) {
                continue;
            }
            $result[] = $param;
        }

        return $result;
    }

    




    private static function validatorParamKinds(): array
    {
        $map = [];
        foreach (ValidatorFactory::getSchemas()['validators'] as $schema) {
            $type = $schema['type'] ?? null;
            if (!is_string($type)) {
                continue;
            }
            $kinds = [];
            foreach (self::assistantValidatorParams($schema) as $param) {
                $code = $param['code'] ?? null;
                if (is_string($code)) {
                    $kinds[$code] = is_string($param['kind'] ?? null) ? $param['kind'] : '';
                }
            }
            $map[$type] = $kinds;
        }

        return $map;
    }

    



    private static function enumValues(array $cases): array
    {
        return array_map(static fn (\BackedEnum $case): string => (string) $case->value, $cases);
    }

    


    private static function rejectReason(string $key, bool $textStep): string
    {
        return LangMsg::get(match (true) {
            !$textStep && in_array($key, self::ALLOWED_KEYS, true) => 'STEP_ASSISTANT_REJECT_TEXT_STEP_ONLY',
            self::isForbiddenKey($key) => 'STEP_ASSISTANT_REJECT_FORBIDDEN_KEY',
            default => 'STEP_ASSISTANT_REJECT_UNKNOWN_KEY',
        });
    }

    private static function isForbiddenKey(string $key): bool
    {
        return in_array($key, self::FORBIDDEN_KEYS, true) || str_starts_with($key, self::FORBIDDEN_PREFIX);
    }

    



    private function allowedTokens(StepAssistantContext $context, array $currentStep): array
    {
        $allowed = $this->promptAssistant->tokenSet($context->allowedPlaceholders);
        foreach (self::PROMPT_KEYS as $key) {
            $text = $currentStep[$key] ?? null;
            if (is_string($text) && $text !== '') {
                $allowed += $this->promptAssistant->tokenSet($this->promptAssistant->extractTokens($text));
            }
        }

        return $allowed;
    }

    private function cleanName(mixed $value, ?string &$error): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $name = trim($value);
        if ($name === '') {
            return null;
        }

        return mb_substr($name, 0, self::NAME_MAX_LENGTH);
    }

    







    private function cleanPrompt(mixed $value, array $allowed, bool $nothingSelected, array &$removed, ?string &$error): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        if (mb_strlen($value) > self::PROMPT_MAX_LENGTH) {
            $error = LangMsg::get('STEP_ASSISTANT_REJECT_TOO_LONG', ['#MAX#' => (string) self::PROMPT_MAX_LENGTH]);
            return null;
        }

        $source = trim($value);
        
        $text = (string) preg_replace('/\{\/IF\}\}(?!\})/i', '{/IF}', $source);
        $removedBefore = count($removed);
        $text = $this->stripConditionalBlocks($text, $allowed, $removed);
        $text = $this->promptAssistant->stripUnknownTokens($text, $allowed, $removed);
        if ($nothingSelected && count($removed) > $removedBefore) {
            $error = LangMsg::get('STEP_ASSISTANT_REJECT_NO_CONTEXT');
            return null;
        }
        if ($text === '' && $source !== '') {
            $error = LangMsg::get('STEP_ASSISTANT_REJECT_EMPTY_PROMPT');
            return null;
        }

        return $text;
    }

    






    private function stripConditionalBlocks(string $text, array $allowed, array &$removed): string
    {
        for ($i = 0; $i < 32; $i++) {
            $changed = false;
            $next = preg_replace_callback(
                self::IF_BLOCK_PATTERN,
                static function (array $m) use ($allowed, &$removed, &$changed): string {
                    $hash = strtolower($m[2]) . ':' . strtoupper(trim($m[3]));
                    if (isset($allowed[$hash])) {
                        return $m[0];
                    }
                    $removed[] = $m[1];
                    $changed = true;

                    return '';
                },
                $text,
            );
            if (!is_string($next) || !$changed) {
                break;
            }
            $text = $next;
        }

        return $text;
    }

    private function cleanTarget(mixed $value, StepAssistantContext $context, ?string &$error): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $id = trim((string) $value);
        if ($id === '') {
            return null;
        }

        $target = $context->findTarget($id);
        if ($target === null) {
            $error = LangMsg::get('STEP_ASSISTANT_REJECT_TARGET_UNKNOWN', ['#VALUE#' => self::preview($id)]);
            return null;
        }

        $chosen = $context->chosenTargetId();
        if ($chosen !== null && $chosen !== $target['id']) {
            $chosenTarget = $context->findTarget($chosen);
            $chosenName = $chosenTarget !== null && $chosenTarget['name'] !== '' ? $chosenTarget['name'] : $chosen;
            $error = LangMsg::get('STEP_ASSISTANT_REJECT_TARGET_NOT_CHOSEN', [
                '#VALUE#' => self::preview($target['name'] !== '' ? $target['name'] : $target['id']),
                '#CHOSEN#' => self::preview($chosenName),
            ]);
            return null;
        }

        return $target['id'];
    }

    


    private function cleanEnum(mixed $value, array $allowed, ?string &$error): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $normalized = strtolower(trim($value));

        return in_array($normalized, $allowed, true) ? $normalized : null;
    }

    private function cleanFlag(mixed $value, ?string &$error): ?int
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if (is_int($value) && ($value === 0 || $value === 1)) {
            return $value;
        }
        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            if (in_array($normalized, ['1', 'true', 'y', 'yes'], true)) {
                return 1;
            }
            if (in_array($normalized, ['0', 'false', 'n', 'no', ''], true)) {
                return 0;
            }
        }

        return null;
    }

    private function cleanWebSearch(mixed $value, bool $supported, string $model, ?string &$error): ?int
    {
        $flag = $this->cleanFlag($value, $error);
        if ($flag === 1 && !$supported) {
            $this->unsupportedWebSearch($model, $error);
            return null;
        }

        return $flag;
    }

    




    private function unsupportedWebSearch(string $model, ?string &$error): void
    {
        $error = LangMsg::get('STEP_ASSISTANT_REJECT_WEB_SEARCH_UNSUPPORTED', ['#MODEL#' => $model !== '' ? $model : '-']);
    }

    private function cleanWebSearchConfig(mixed $value, bool $supported, string $providerType, string $model, ?string &$error): ?string
    {
        if (!$supported) {
            $this->unsupportedWebSearch($model, $error);
            return null;
        }

        $config = $this->decodeObject($value);
        if ($config === null) {
            return null;
        }

        
        $keys = match (ProviderType::tryFrom($providerType)) {
            ProviderType::DeepSeek => self::DEEPSEEK_WEB_SEARCH_CONFIG_KEYS,
            ProviderType::Yandex => self::YANDEX_WEB_SEARCH_CONFIG_KEYS,
            default => self::WEB_SEARCH_CONFIG_KEYS,
        };

        $clean = [];
        foreach ($keys as $key => $kind) {
            if (!array_key_exists($key, $config)) {
                continue;
            }
            $item = $config[$key];
            $ignored = null;
            $normalized = match ($kind) {
                'engine' => $this->webSearchEngine($item, $providerType),
                'int' => $this->positiveInt($item),
                'count' => $this->cleanInt($item, DeepseekWebSearchConfig::MAX_RESULTS_MIN, DeepseekWebSearchConfig::MAX_RESULTS_MAX, $ignored),
                'yandex_count' => $this->cleanInt($item, YandexWebSearchConfig::MAX_RESULTS_MIN, YandexWebSearchConfig::MAX_RESULTS_MAX, $ignored),
                'region' => YandexWebSearchConfig::normalizeRegion($item),
                'score' => $this->searchScore($item),
                'flag' => $this->searchFlag($item),
                'language' => $this->searchLanguage($item),
                'string' => is_string($item) && trim($item) !== '' ? mb_substr(trim($item), 0, self::SEARCH_PROMPT_MAX_LENGTH) : null,
                
                default => $this->domains($item),
            };
            if ($normalized !== null) {
                $clean[$key] = $normalized;
            }
        }

        return $this->encodeObject($clean);
    }

    


    private function searchScore(mixed $value): ?float
    {
        if (!is_numeric($value)) {
            return null;
        }
        $score = (float) $value;
        if (!is_finite($score)) {
            return null;
        }

        return round(max(DeepseekWebSearchConfig::MIN_SCORE_MIN, min(DeepseekWebSearchConfig::MIN_SCORE_MAX, $score)), 2);
    }

    


    private function searchFlag(mixed $value): ?bool
    {
        $ignored = null;
        $flag = $this->cleanFlag($value, $ignored);

        return $flag === null ? null : $flag === 1;
    }

    


    private function searchLanguage(mixed $value): ?string
    {
        if (is_array($value)) {
            $codes = [];
            foreach ($value as $code) {
                if (is_string($code)) {
                    $codes[] = $code;
                }
            }
            $value = implode(',', $codes);
        }
        if (!is_string($value)) {
            return null;
        }
        $codes = DeepseekWebSearchConfig::normalizeLanguages($value);

        return $codes === [] ? null : implode(',', $codes);
    }

    private function webSearchEngine(mixed $value, string $providerType): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $engine = strtolower(trim($value));
        $valid = match (ProviderType::tryFrom($providerType)) {
            ProviderType::OpenRouter => OpenrouterWebSearchEngine::tryFrom($engine) !== null,
            ProviderType::Polza => PolzaWebSearchEngine::tryFrom($engine) !== null,
            default => false,
        };

        return $valid ? $engine : null;
    }

    


    private function domains(mixed $value): ?array
    {
        if (is_string($value)) {
            $value = preg_split('/[\s,;]+/', $value) ?: [];
        }
        if (!is_array($value)) {
            return null;
        }
        $domains = [];
        foreach ($value as $domain) {
            if (!is_string($domain)) {
                continue;
            }
            $domain = strtolower(trim($domain));
            if ($domain === '' || !preg_match('/^[a-z0-9*][a-z0-9.*\-\/]*$/', $domain)) {
                continue;
            }
            $domains[] = $domain;
            if (count($domains) >= self::DOMAINS_MAX) {
                break;
            }
        }

        return array_values(array_unique($domains));
    }

    private function cleanReasoningConfig(mixed $value, ?string &$error): ?string
    {
        $config = $this->decodeObject($value);
        if ($config === null) {
            return null;
        }

        $clean = [];
        $effort = $config['effort'] ?? null;
        if ($effort !== null) {
            $effort = is_string($effort) ? ReasoningEffort::tryFrom(strtolower(trim($effort))) : null;
            if ($effort === null) {
                $error = LangMsg::get('STEP_ASSISTANT_REJECT_INVALID_VALUE', ['#VALUE#' => self::preview($config['effort'])]);
                return null;
            }
            $clean['effort'] = $effort->value;
        }
        if (array_key_exists('maxTokens', $config)) {
            $maxTokens = $this->positiveInt($config['maxTokens']);
            if ($maxTokens !== null) {
                $clean['maxTokens'] = $maxTokens;
            }
        }

        return $this->encodeObject($clean);
    }

    






    private function cleanRules(mixed $value, array $knownTypes, array $paramKinds, string $unknownPhrase, ?string &$error): ?string
    {
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return '[]';
            }
            try {
                $value = json_decode($trimmed, true, 16, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return null;
            }
        }
        if (!is_array($value) || !array_is_list($value)) {
            return null;
        }

        $rules = [];
        foreach ($value as $item) {
            if (count($rules) >= self::MAX_RULES) {
                break;
            }
            if (!is_array($item)) {
                return null;
            }
            $type = is_string($item['type'] ?? null) ? strtolower(trim($item['type'])) : '';
            if (!in_array($type, $knownTypes, true)) {
                $error = LangMsg::get($unknownPhrase, ['#VALUE#' => self::preview($item['type'] ?? '')]);
                return null;
            }
            $params = $item['params'] ?? [];
            if (!is_array($params)) {
                return null;
            }
            $cleanParams = [];
            foreach ($params as $code => $param) {
                if (!is_string($code)) {
                    continue;
                }
                if ($paramKinds !== [] && !array_key_exists($code, $paramKinds[$type] ?? [])) {
                    continue;
                }
                if (($paramKinds[$type][$code] ?? null) === ValidatorFactory::KIND_STRING_LIST) {
                    $param = ValidatorFactory::normalizeStringList($param);
                }
                $cleanParams[$code] = $param;
            }
            $rules[] = ['type' => $type, 'params' => $cleanParams === [] ? new \stdClass() : $cleanParams];
        }

        return json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    



    private function cleanResponseMaxTokens(mixed $value, string $providerType, ?string &$error): ?int
    {
        if (ProviderType::tryFrom($providerType) !== ProviderType::Polza) {
            $error = LangMsg::get('STEP_ASSISTANT_REJECT_RESPONSE_MAX_TOKENS_POLZA_ONLY');
            return null;
        }
        if (is_float($value) && is_finite($value) && floor($value) === $value) {
            $value = (int) $value;
        }
        if (is_string($value) && preg_match('/^\s*-?\d+\s*$/', $value)) {
            $value = (int) trim($value);
        }
        if (!is_int($value)) {
            return null;
        }
        if ($value !== 0 && ($value < StepConfig::RESPONSE_MAX_TOKENS_MIN || $value > StepConfig::RESPONSE_MAX_TOKENS_MAX)) {
            $error = LangMsg::get('STEP_ASSISTANT_REJECT_RESPONSE_MAX_TOKENS_RANGE', [
                '#VALUE#' => (string) $value,
                '#MIN#' => (string) StepConfig::RESPONSE_MAX_TOKENS_MIN,
                '#MAX#' => (string) StepConfig::RESPONSE_MAX_TOKENS_MAX,
            ]);
            return null;
        }

        return $value;
    }

    private function cleanInt(mixed $value, int $min, int $max, ?string &$error): ?int
    {
        if (is_float($value) && is_finite($value)) {
            $value = (int) round($value);
        }
        if (is_string($value) && preg_match('/^\s*-?\d+\s*$/', $value)) {
            $value = (int) trim($value);
        }
        if (!is_int($value)) {
            return null;
        }

        return max($min, min($max, $value));
    }

    private function positiveInt(mixed $value): ?int
    {
        if (is_string($value) && ctype_digit(trim($value))) {
            $value = (int) trim($value);
        }

        return is_int($value) && $value > 0 ? $value : null;
    }

    




    private function decodeObject(mixed $value): ?array
    {
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return [];
            }
            try {
                $value = json_decode($trimmed, true, 16, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return null;
            }
        }
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            return null;
        }

        $result = [];
        foreach ($value as $key => $item) {
            if (is_string($key)) {
                $result[$key] = $item;
            }
        }

        return $result;
    }

    


    private function encodeObject(array $object): string
    {
        return $object === []
            ? '{}'
            : json_encode($object, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function invalidValue(mixed $value): string
    {
        return LangMsg::get('STEP_ASSISTANT_REJECT_INVALID_VALUE', ['#VALUE#' => self::preview($value)]);
    }

    


    public static function preview(mixed $value): string
    {
        if (is_bool($value)) {
            $text = $value ? 'true' : 'false';
        } elseif (is_scalar($value)) {
            $text = (string) $value;
        } elseif ($value === null) {
            $text = 'null';
        } else {
            $text = (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) > self::VALUE_PREVIEW_LENGTH
            ? mb_substr($text, 0, self::VALUE_PREVIEW_LENGTH) . '…'
            : $text;
    }

    


    private function reject(string $key, string $reason): array
    {
        return ['key' => $key, 'label' => self::label($key), 'reason' => $reason];
    }
}

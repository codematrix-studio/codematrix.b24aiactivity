<?php



namespace Despi\Aiconnector\Main\Prompt\StepAssistant;

use Despi\Aiconnector\Main\Dto\ChatMessage;
use Despi\Aiconnector\Main\Dto\ChatOptions;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\ReasoningEffort;
use Despi\Aiconnector\Main\Enum\ReasoningMode;
use Despi\Aiconnector\Main\Enum\TargetTextType;
use Despi\Aiconnector\Main\Enum\ValidationFailAction;
use Despi\Aiconnector\Main\Enum\WriteMode;
use Despi\Aiconnector\Main\Postprocessor\PostprocessorFactory;
use Despi\Aiconnector\Main\Prompt\AssistantProvider;
use Despi\Aiconnector\Main\Prompt\Placeholder\ModernPlaceholderResolver;
use Despi\Aiconnector\Main\Prompt\PromptAssistant;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Provider\ProviderTransportException;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\StepPreset\StepPresetRegistry;
use Despi\Aiconnector\Main\Validator\ValidatorFactory;






final class StepAssistant
{
    
    public const TIMEOUT = 120;
    public const MESSAGE_MAX_LENGTH = 6000;
    public const HISTORY_MAX_MESSAGES = 16;
    public const HISTORY_ITEM_MAX_LENGTH = 20000;
    public const MAX_ADVICE = 10;
    public const MAX_QUESTIONS = 10;
    public const TEXT_MAX_LENGTH = 1000;

    public const ADVICE_SECTIONS = ['request', 'model', 'processing', 'write', 'connection', 'profile'];
    public const ADVICE_LEVELS = ['tip', 'warning'];

    
    private const TIMEOUT_HTTP_CODES = [408, 504];
    private const SESSION_PREFIX = 'despi-step-assistant-';
    private const ANSWER_KEYS = ['reply', 'step_patch', 'advice', 'questions', 'profile_patch'];
    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;

    
    private const JSON_STEP_KEYS = ['web_search_config', 'reasoning_config', 'validators_json', 'postprocessors_json', 'image_params_json'];

    





    public function __construct(
        private readonly PromptAssistant $promptAssistant = new PromptAssistant(),
        private readonly StepPatchSanitizer $sanitizer = new StepPatchSanitizer(),
        private readonly ?\Closure $imageProfileLoader = null,
        private readonly StepAssistantImagePrompt $imagePrompt = new StepAssistantImagePrompt(),
        private readonly StepAssistantWarnings $warnings = new StepAssistantWarnings(),
    ) {}

    







    public function ask(
        AssistantProvider $assistantProvider,
        int $profileId,
        string $message,
        array $history = [],
        array $step = [],
        array $context = [],
    ): StepAssistantResult {
        $message = trim($message);
        if ($message === '') {
            throw $this->badRequest(LangMsg::get('STEP_ASSISTANT_MESSAGE_EMPTY'));
        }
        if (mb_strlen($message) > self::MESSAGE_MAX_LENGTH) {
            throw $this->badRequest(LangMsg::get('STEP_ASSISTANT_MESSAGE_TOO_LONG', ['#MAX#' => (string) self::MESSAGE_MAX_LENGTH]));
        }

        $historyMessages = $this->normalizeHistory($history);
        $imageStep = !StepPatchSanitizer::isTextStep($step);
        $assistantContext = StepAssistantContext::fromArray($context, $this->promptAssistant);
        $imageProfile = $this->imageProfileFor($step, $assistantContext);
        $imageCatalog = $imageStep ? $imageProfile?->imageCatalog() : null;
        try {
            $userMessage = $this->buildUserMessage($message, $step, $assistantContext, $assistantProvider->type->value, $imageCatalog, $imageProfile);
        } catch (\JsonException $e) {
            
            throw new StepAssistantException(
                StepAssistantException::CODE_BAD_REQUEST,
                LangMsg::get('STEP_ASSISTANT_DATA_INVALID_ENCODING'),
                $e,
            );
        }
        if (!mb_check_encoding($userMessage, 'UTF-8')) {
            
            throw $this->badRequest(LangMsg::get('STEP_ASSISTANT_DATA_INVALID_ENCODING'));
        }
        if (mb_strlen($userMessage) > self::HISTORY_ITEM_MAX_LENGTH) {
            throw $this->badRequest(LangMsg::get('STEP_ASSISTANT_CONTEXT_TOO_LONG', ['#MAX#' => (string) self::HISTORY_ITEM_MAX_LENGTH]));
        }

        $messages = $this->buildMessages($historyMessages, $userMessage, $imageStep);
        $firstUser = $historyMessages !== [] ? $historyMessages[0]->content : $userMessage;
        $options = new ChatOptions(jsonMode: true, sessionId: $this->sessionId($profileId, $firstUser));

        $provider = $assistantProvider->provider;
        $started = microtime(true);
        try {
            $response = $provider->chatMessages($messages, $options);
        } catch (\Throwable $e) {
            throw $this->providerError($e, $provider->getConfig()->timeout);
        }
        $durationMs = (int) round((microtime(true) - $started) * 1000);

        $content = $response->content;
        if (trim($content) === '') {
            throw new StepAssistantException(
                StepAssistantException::CODE_EMPTY_RESPONSE,
                LangMsg::get('PROMPT_IMPROVER_ACTIONS_EMPTY_RESPONSE'),
            );
        }

        $answer = $this->parseAnswer($content);
        $reply = $answer === null ? trim($content) : $this->text($answer['reply'] ?? null, self::HISTORY_ITEM_MAX_LENGTH);
        $rawPatch = $answer === null ? [] : $this->object($answer['step_patch'] ?? null);
        $advice = $answer === null ? [] : $this->normalizeAdvice($answer['advice'] ?? null, $assistantContext);
        $questions = $answer === null ? [] : $this->normalizeQuestions($answer['questions'] ?? null);

        if ($reply === '' && $rawPatch === [] && $advice === [] && $questions === []) {
            throw new StepAssistantException(
                StepAssistantException::CODE_EMPTY_RESPONSE,
                LangMsg::get('PROMPT_IMPROVER_ACTIONS_EMPTY_RESPONSE'),
            );
        }

        $sanitized = $this->sanitizer->sanitizeWith(
            $rawPatch,
            $assistantContext,
            $assistantProvider->type->value,
            $assistantProvider->model,
            $step,
            $imageCatalog,
        );

        $warnings = $this->warnings->stepAdvice($step, $sanitized['patch'], $assistantContext, $assistantProvider->type->value, $imageProfile);
        $resultAdvice = StepAssistantWarnings::merge($advice, $warnings, self::MAX_ADVICE);

        return new StepAssistantResult(
            reply: $reply,
            stepPatch: $sanitized['patch'],
            rejected: $sanitized['rejected'],
            removedTokens: $sanitized['removed_tokens'],
            advice: $resultAdvice,
            questions: $questions,
            userMessage: $userMessage,
            assistantMessage: $this->historyAssistantMessage($content, $answer, $reply, $sanitized['patch'], $advice, $questions),
            model: $response->model !== '' ? $response->model : $assistantProvider->model,
            jsonMode: $response->jsonModeApplied,
            usage: $this->usage($response),
            cost: $response->cost,
            costCurrency: $response->costCurrency,
            durationMs: $durationMs,
        );
    }

    



    public function systemPrompt(): string
    {
        $validators = [];
        foreach (ValidatorFactory::getSchemas()['validators'] as $schema) {
            $type = is_string($schema['type'] ?? null) ? $schema['type'] : '';
            $params = [];
            foreach (StepPatchSanitizer::assistantValidatorParams($schema) as $param) {
                $line = is_string($param['code'] ?? null) ? $param['code'] : '';
                $options = is_array($param['options'] ?? null) ? $param['options'] : [];
                $ids = [];
                foreach ($options as $option) {
                    if (is_array($option) && is_string($option['id'] ?? null)) {
                        $ids[] = $option['id'];
                    }
                }
                if ($ids !== []) {
                    $line .= ': ' . implode('|', $ids);
                }
                $params[] = $line;
            }
            $validators[] = '  - ' . $type . ' {' . implode(', ', $params) . '}';
        }

        $schema = LangMsg::get('STEP_ASSISTANT_SYSTEM_SCHEMA', [
            '#NAME_MAX#' => (string) StepPatchSanitizer::NAME_MAX_LENGTH,
            '#WRITE_MODES#' => $this->values(WriteMode::cases()),
            '#TEXT_TYPES#' => $this->values(TargetTextType::cases()),
            '#REASONING_MODES#' => $this->values(ReasoningMode::cases()),
            '#EFFORTS#' => $this->values(ReasoningEffort::cases()),
            '#VALIDATORS#' => implode("\n", $validators),
            '#POSTPROCESSORS#' => implode('|', PostprocessorFactory::knownTypes()),
            '#VALIDATION_ACTIONS#' => $this->values(ValidationFailAction::cases()),
            '#TIMEOUT_MIN#' => (string) StepConfig::CONNECTION_TIMEOUT_MIN,
            '#TIMEOUT_MAX#' => (string) StepConfig::CONNECTION_TIMEOUT_MAX,
            '#RETRY_MIN#' => (string) StepConfig::RETRY_COUNT_MIN,
            '#RETRY_MAX#' => (string) StepConfig::RETRY_COUNT_MAX,
            '#RESPONSE_MAX_TOKENS_MIN#' => (string) StepConfig::RESPONSE_MAX_TOKENS_MIN,
            '#RESPONSE_MAX_TOKENS_MAX#' => (string) StepConfig::RESPONSE_MAX_TOKENS_MAX,
            '#ADVICE_SECTIONS#' => implode('|', self::ADVICE_SECTIONS),
            '#ADVICE_LEVELS#' => implode('|', self::ADVICE_LEVELS),
        ]);

        
        
        $rules = LangMsg::get('STEP_ASSISTANT_SYSTEM_PROMPT', [
            '#NO_DATA#' => LangMsg::get('STEP_PRESET_FILL_PROPERTY_NO_DATA'),
        ]) . "\n" . LangMsg::get('STEP_ASSISTANT_SYSTEM_IMAGE_INPUTS');

        return $rules
            . "\n\n" . $schema
            . "\n\n" . LangMsg::get('STEP_ASSISTANT_SYSTEM_EXAMPLE_HEADER')
            . "\n" . json_encode($this->exampleAnswer(), self::JSON_FLAGS | JSON_THROW_ON_ERROR);
    }

    


    public function systemPromptFor(bool $imageStep): string
    {
        return $imageStep ? $this->imagePrompt->systemPrompt() : $this->systemPrompt();
    }

    









    public function responseLimitAdvice(array $step, array $patch, string $providerType, ?int $inheritBudget): ?array
    {
        return $this->warnings->responseLimitAdvice($step, $patch, $providerType, $inheritBudget);
    }

    









    public function buildUserMessage(
        string $message,
        array $step,
        StepAssistantContext $context,
        string $providerType = '',
        ?StepAssistantImageCatalog $imageCatalog = null,
        ?StepAssistantImageProfileInterface $visionProfile = null,
    ): string {
        $blocks = [];

        $stepView = $this->stepView($step);
        $stepBlock = LangMsg::get('STEP_ASSISTANT_BLOCK_STEP') . "\n"
            . json_encode($stepView === [] ? new \stdClass() : $stepView, self::JSON_FLAGS | JSON_THROW_ON_ERROR);
        if (trim($this->stringValue($step['user_prompt'] ?? null)) === '' && trim($this->stringValue($step['system_prompt'] ?? null)) === '') {
            $stepBlock .= "\n" . LangMsg::get('STEP_ASSISTANT_BLOCK_STEP_EMPTY');
        }
        $blocks[] = $stepBlock;

        $selected = $this->promptAssistant->buildContextBlock($context->placeholders);
        $blocks[] = LangMsg::get('STEP_ASSISTANT_BLOCK_SELECTED') . "\n"
            . ($selected !== '' ? $selected : LangMsg::get('STEP_ASSISTANT_BLOCK_SELECTED_EMPTY'));

        if ($context->catalog !== []) {
            $lines = [];
            foreach ($context->catalog as $item) {
                
                $lines[] = '- ' . substr($this->promptAssistant->token($item['type'], $item['key']), 2, -2)
                    . ($item['name'] !== '' ? ' - ' . $item['name'] : '');
            }
            $blocks[] = LangMsg::get('STEP_ASSISTANT_BLOCK_CATALOG') . "\n" . implode("\n", $lines);
        }

        if ($context->targets !== []) {
            $lines = [];
            foreach ($context->targets as $target) {
                $attributes = array_values(array_filter([
                    $target['place'],
                    $target['type'],
                    $target['html'] ? 'html' : '',
                ], static fn (string $value): bool => $value !== ''));
                $line = '- ' . $target['id'];
                if ($target['name'] !== '') {
                    $line .= ' - ' . $target['name'];
                }
                if ($attributes !== []) {
                    $line .= ' (' . implode(', ', $attributes) . ')';
                }
                if ($target['chosen']) {
                    $line .= ' ' . LangMsg::get('STEP_ASSISTANT_BLOCK_TARGET_CHOSEN');
                }
                $lines[] = $line;
            }
            $blocks[] = LangMsg::get('STEP_ASSISTANT_BLOCK_TARGETS') . "\n" . implode("\n", $lines);
        } else {
            $blocks[] = LangMsg::get('STEP_ASSISTANT_BLOCK_TARGETS') . "\n" . LangMsg::get('STEP_ASSISTANT_BLOCK_TARGETS_EMPTY');
        }

        if ($context->entityType !== '') {
            $blocks[] = LangMsg::get('STEP_ASSISTANT_BLOCK_ENTITY') . ' ' . (
                $context->entityType === EntityType::IblockSection->value
                    ? LangMsg::get('STEP_ASSISTANT_ENTITY_SECTION')
                    : LangMsg::get('STEP_ASSISTANT_ENTITY_ELEMENT')
            );
        }

        if ($providerType !== '') {
            $blocks[] = LangMsg::get('STEP_ASSISTANT_BLOCK_PROVIDER') . ' ' . $providerType;
        }

        $blocks[] = $this->imagePrompt->visionBlock($step, $visionProfile);

        $blocks[] = $this->imagePrompt->modelsBlock($imageCatalog);

        $blocks[] = $this->imagePrompt->providerHintBlock($imageCatalog, $providerType);

        $blocks[] = LangMsg::get('STEP_ASSISTANT_BLOCK_REQUEST') . "\n" . trim($message);

        return implode("\n\n", array_filter($blocks, static fn (string $block): bool => $block !== ''));
    }

    






    public function normalizeHistory(array $history): array
    {
        if (!array_is_list($history) || count($history) % 2 !== 0) {
            throw $this->badRequest(LangMsg::get('STEP_ASSISTANT_HISTORY_INVALID'));
        }

        $messages = [];
        foreach ($history as $index => $item) {
            $expected = $index % 2 === 0 ? ChatMessage::ROLE_USER : ChatMessage::ROLE_ASSISTANT;
            if (!is_array($item) || ($item['role'] ?? null) !== $expected || !is_string($item['content'] ?? null)) {
                throw $this->badRequest(LangMsg::get('STEP_ASSISTANT_HISTORY_INVALID'));
            }
            $content = $item['content'];
            if ($content === '') {
                throw $this->badRequest(LangMsg::get('STEP_ASSISTANT_HISTORY_INVALID'));
            }
            if (!mb_check_encoding($content, 'UTF-8')) {
                throw $this->badRequest(LangMsg::get('STEP_ASSISTANT_HISTORY_INVALID'));
            }
            if (mb_strlen($content) > self::HISTORY_ITEM_MAX_LENGTH) {
                
                
                if ($expected !== ChatMessage::ROLE_ASSISTANT) {
                    throw $this->badRequest(LangMsg::get('STEP_ASSISTANT_HISTORY_ITEM_TOO_LONG', ['#MAX#' => (string) self::HISTORY_ITEM_MAX_LENGTH]));
                }
                $content = mb_substr($content, 0, self::HISTORY_ITEM_MAX_LENGTH);
            }
            $messages[] = new ChatMessage($expected, $content);
        }

        while (count($messages) > self::HISTORY_MAX_MESSAGES) {
            $messages = array_slice($messages, 2);
        }

        return $messages;
    }

    





    public function buildMessages(array $history, string $userMessage, bool $imageStep = false): array
    {
        return [ChatMessage::system($this->systemPromptFor($imageStep)), ...$history, ChatMessage::user($userMessage)];
    }

    



    public function sessionId(int $profileId, string $firstUserMessage): string
    {
        return self::SESSION_PREFIX . substr(hash('sha256', $profileId . "\n" . $firstUserMessage), 0, 32);
    }

    





    public function parseAnswer(string $content): ?array
    {
        foreach ($this->promptAssistant->jsonCandidates($content) as $candidate) {
            $decoded = json_decode($candidate, true);
            if (!is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
                continue;
            }
            foreach (self::ANSWER_KEYS as $key) {
                if (array_key_exists($key, $decoded)) {
                    
                    return $decoded;
                }
            }
        }

        return null;
    }

    





    private function stepView(array $step): array
    {
        $view = [];
        foreach (StepPatchSanitizer::allowedKeys($step) as $key) {
            if (!array_key_exists($key, $step)) {
                continue;
            }
            $value = $step[$key];
            if (in_array($key, self::JSON_STEP_KEYS, true) && is_string($value)) {
                $decoded = json_decode($value, true);
                $value = is_array($decoded) ? ($decoded === [] && str_starts_with(trim($value), '{') ? new \stdClass() : $decoded) : $value;
            } elseif (is_bool($value)) {
                $value = $value ? 1 : 0;
            }
            if ($value === null) {
                continue;
            }
            $view[$key] = $value;
        }

        return $view;
    }

    




    private function object(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw) || ($raw !== [] && array_is_list($raw))) {
            return [];
        }

        return $raw;
    }

    


    private function normalizeAdvice(mixed $raw, StepAssistantContext $context): array
    {
        if (is_string($raw) || (is_array($raw) && !array_is_list($raw))) {
            $raw = [$raw];
        }
        if (!is_array($raw)) {
            return [];
        }

        $advice = [];
        foreach ($raw as $item) {
            if (count($advice) >= self::MAX_ADVICE) {
                break;
            }
            if (is_string($item)) {
                $item = ['text' => $item];
            }
            if (!is_array($item)) {
                continue;
            }
            $text = $this->text($item['text'] ?? null, self::TEXT_MAX_LENGTH);
            if ($text === '') {
                continue;
            }
            $section = strtolower($this->stringValue($item['section'] ?? null));
            $level = strtolower($this->stringValue($item['level'] ?? null));
            $advice[] = [
                'section' => in_array($section, self::ADVICE_SECTIONS, true) ? $section : self::ADVICE_SECTIONS[0],
                'level' => in_array($level, self::ADVICE_LEVELS, true) ? $level : self::ADVICE_LEVELS[0],
                'text' => $text,
                'add_context' => $this->normalizeAddContext($item['add_context'] ?? null, $context),
            ];
        }

        return $advice;
    }

    




    private function normalizeAddContext(mixed $raw, StepAssistantContext $context): array
    {
        if (!is_array($raw) || $context->catalog === []) {
            return [];
        }
        if (!array_is_list($raw)) {
            $raw = [$raw];
        }

        $result = [];
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $found = $context->findCatalogItem($this->stringValue($item['type'] ?? null), $this->stringValue($item['key'] ?? null));
            if ($found === null) {
                continue;
            }
            $hash = $found['type'] . ':' . $found['key'];
            $result[$hash] = ['type' => $found['type'], 'key' => $found['key']];
        }

        return array_values($result);
    }

    


    private function normalizeQuestions(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = [$raw];
        }
        if (!is_array($raw)) {
            return [];
        }

        $questions = [];
        foreach ($raw as $item) {
            if (count($questions) >= self::MAX_QUESTIONS) {
                break;
            }
            $text = $this->text($item, self::TEXT_MAX_LENGTH);
            if ($text !== '') {
                $questions[] = $text;
            }
        }

        return $questions;
    }

    










    private function historyAssistantMessage(string $content, ?array $answer, string $reply, array $patch, array $advice, array $questions): string
    {
        if (mb_strlen($content) <= self::HISTORY_ITEM_MAX_LENGTH) {
            return $content;
        }

        if ($answer !== null) {
            $compact = json_encode([
                'reply' => $reply,
                'step_patch' => $patch === [] ? new \stdClass() : $patch,
                'advice' => $advice,
                'questions' => $questions,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            if (is_string($compact)) {
                $content = $compact;
            }
        }

        return mb_strlen($content) <= self::HISTORY_ITEM_MAX_LENGTH
            ? $content
            : mb_substr($content, 0, self::HISTORY_ITEM_MAX_LENGTH);
    }

    





    private function usage(ProviderResponse $response): array
    {
        $usage = $response->tokenUsage;

        return [
            'prompt_tokens' => $usage->promptTokens,
            'completion_tokens' => $usage->completionTokens,
            'cached_tokens' => $usage->cachedTokens,
            'reasoning_tokens' => $usage->reasoningTokens,
            'total' => $usage->promptTokens + $usage->completionTokens,
        ];
    }

    




    private function providerError(\Throwable $e, int $timeout): StepAssistantException
    {
        $isTimeout = ($e instanceof ProviderTransportException && $e->timeout)
            || ($e instanceof ProviderException && in_array($e->httpStatus, self::TIMEOUT_HTTP_CODES, true));

        if ($isTimeout) {
            return new StepAssistantException(
                StepAssistantException::CODE_TIMEOUT,
                LangMsg::get('STEP_ASSISTANT_TIMEOUT', ['#SECONDS#' => (string) $timeout]),
                $e,
            );
        }

        return new StepAssistantException(
            StepAssistantException::CODE_PROVIDER_ERROR,
            LangMsg::get('PROMPT_IMPROVER_ACTIONS_PROVIDER_ERROR', ['#MESSAGE#' => $e->getMessage()]),
            $e,
        );
    }

    




    private function exampleAnswer(): array
    {
        $preset = StepPresetRegistry::get(StepPresetRegistry::SEO_META);
        $template = $preset !== null ? $preset->template : StepPresetRegistry::defaultTemplate();

        
        
        $exampleContext = ['placeholders' => [
            ['type' => ModernPlaceholderResolver::TYPE_FIELD, 'key' => 'NAME', 'name' => ''],
            ['type' => ModernPlaceholderResolver::TYPE_FIELD, 'key' => 'PREVIEW_TEXT', 'name' => ''],
        ]];
        $userPrompt = $this->sanitizer->sanitize(['user_prompt' => $template['user_prompt']], $exampleContext, '')['patch']['user_prompt']
            ?? $template['user_prompt'];

        return [
            'reply' => LangMsg::get('STEP_ASSISTANT_EXAMPLE_REPLY'),
            'step_patch' => [
                'name' => $preset !== null ? $preset->name : '',
                'user_prompt' => $userPrompt,
                'system_prompt' => $template['system_prompt'],
                'target_field' => 'ELEMENT_META_DESCRIPTION',
                'target_text_type' => $template['target_text_type'],
                'validators_json' => json_decode($template['validators_json'], true),
                'validation_action' => $template['validation_action'],
            ],
            'advice' => [
                [
                    'section' => 'request',
                    'level' => 'tip',
                    'text' => LangMsg::get('STEP_ASSISTANT_EXAMPLE_ADVICE'),
                    'add_context' => [['type' => 'property', 'key' => 'BRAND']],
                ],
            ],
            'questions' => [],
        ];
    }

    





    private function imageProfileFor(array $step, StepAssistantContext $context): ?StepAssistantImageProfileInterface
    {
        if ($this->imageProfileLoader === null || !StepAssistantWarnings::usesImages($step, $context)) {
            return null;
        }

        return ($this->imageProfileLoader)();
    }

    


    private function values(array $cases): string
    {
        return implode('|', array_map(static fn (\BackedEnum $case): string => (string) $case->value, $cases));
    }

    private function text(mixed $value, int $max): string
    {
        if (!is_string($value)) {
            return '';
        }

        return mb_substr(trim($value), 0, $max);
    }

    private function stringValue(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value) ? trim((string) $value) : '';
    }

    private function badRequest(string $message): StepAssistantException
    {
        return new StepAssistantException(StepAssistantException::CODE_BAD_REQUEST, $message);
    }
}

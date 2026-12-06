<?php

namespace Bestrank\BusinessAiHelper\Connector;

use Bestrank\BusinessAiHelper\Model\ModelProfileTable;
use Bestrank\BusinessAiHelper\Model\PromptTable;
use Bestrank\BusinessAiHelper\Helpers\ResponsesInputNormalizer;
use Bitrix\Main\ArgumentException;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\SystemException;
use Bitrix\Main\Web\Json;

abstract class Connector
{
    public function __construct(
        protected int   $profileId = 0,
        protected ?int  $promptId = null,
        protected array $profileSettings = [],
        protected array $promptSettings = [],
        protected array $profile = [],
        protected array $prompt = [],
    )
    {
    }

    abstract public static function getTitle(): string;

    abstract public static function getName(): string;

    public static function isV2Provider(): bool
    {
        return false;
    }

    public static function getSupportedProtocols(): array
    {
        if (static::isV2Provider()) {
            return ['responses'];
        }

        return ['custom'];
    }

    public static function supportsProtocol(string $protocol): bool
    {
        return in_array($protocol, static::getSupportedProtocols(), true);
    }

    public static function resolveApiProtocol(string $requestedProtocol, array $profile = []): string
    {
        return $requestedProtocol;
    }

    public static function getAdditionalSettingsStorageKey(): string
    {
        return static::isV2Provider() ? 'SETTINGS' : 'ADD_SETTINGS';
    }

    public static function getAvailableClassProvider(): array
    {
        return [
            Yandex::class,
            YandexSearch::class,
            YandexCls::class,
            // BotHub::class,
            // Kimi::class,
            // OpenRouter::class,
            YandexQwen3::class,
            Perplexity::class,
            YandexVisionOCR::class,
        ];
    }

    /**
     * @return class-string<self>|null
     */
    private static function resolveProviderClass(string $provider): ?string
    {
        foreach (self::getAvailableClassProvider() as $className) {
            if ($className::getName() === $provider) {
                return $className;
            }
        }

        return null;
    }

    public static function getSelectableClassProvider(): array
    {
        return array_values(array_filter(
            self::getAvailableClassProvider(),
            static fn(string $className): bool => $className !== YandexQwen3::class
        ));
    }

    public static function getAvailableImageClassProvider(): array
    {
        return [
            Perplexity::class,
            YandexVisionOCR::class
        ];
    }

    public static function getProviderWithoutPrompt(): array
    {
        return [
            YandexVisionOCR::class
        ];
    }

    public static function getAvailableProviders(): array
    {
        $modelList = [];
        foreach (self::getSelectableClassProvider() as $class) {
            $modelList[$class::getName()] = $class::getTitle();
        }

        return $modelList;
    }

    public static function getAllProviders(): array
    {
        $modelList = [];
        foreach (self::getAvailableClassProvider() as $class) {
            $modelList[$class::getName()] = $class::getTitle();
        }

        return $modelList;
    }

    public static function getAvailableImageProviders(): array
    {
        $modelList = [];
        foreach (self::getAvailableImageClassProvider() as $class) {
            $modelList[$class::getName()] = $class::getTitle();
        }

        return $modelList;
    }

    public static function getConnector(
        int $profileId,
        int $promptId = null,
    ): self
    {
        $modelProfile = ModelProfileTable::query()
            ->where('ID', $profileId)
            ->setSelect(['ID', 'PROVIDER', 'MODEL'])
            ->fetch();

        if (empty($modelProfile)) {
            throw new SystemException(Loc::getMessage('BR_BAH_CONNECTOR_ERROR_MODEL_NOT_FOUND'));
        }

        $classModel = self::resolveProviderClass((string)$modelProfile['PROVIDER']);
        if ($classModel === null) {
            throw new SystemException(Loc::getMessage('BR_BAH_CONNECTOR_ERROR_INVALID_PROVIDER'));
        }

        if ($classModel::getModelList() !== [] && empty($modelProfile['MODEL'])) {
            throw new SystemException(Loc::getMessage('BR_BAH_CONNECTOR_ERROR_MODEL_NOT_SELECTED'));
        }

        return new $classModel($profileId, $promptId);
    }

    public static function newConnectorByName( //todo удалить нахер
        string $name,
        int    $profileId = null,
        int    $promptId = null,
    ): self
    {
        foreach (self::getAvailableClassProvider() as $classModel) {
            if ($classModel::getName() === $name) {
                break;
            }
        }

        if (!class_exists($classModel)) {
            throw new SystemException(Loc::getMessage('BR_BAH_CONNECTOR_ERROR_MODEL_CLASS_NOT_FOUND', ['#CLASS_MODEL#' => $classModel]));
        }

        return new $classModel($profileId, $promptId);
    }

    public function getProfileId(): int
    {
        return $this->profileId;
    }

    public function getPromptId(): int
    {
        return $this->promptId;
    }

    public function getProfile(): false|array
    {
        if (empty($this->profile)) {
            $profileId = $this->getProfileId();
            $modelProfile = ModelProfileTable::query()
                ->where('ID', $profileId)
                ->setSelect(['*'])
                ->fetch();
            $this->profile = $modelProfile;
        }
        return $this->profile;
    }

    public function getProfileSettings()
    {
        if (empty($this->profileSettings)) {
            $profileId = $this->getProfileId();
            $modelProfile = ModelProfileTable::query()
                ->where('ID', $profileId)
                ->setSelect(['ID', 'SETTINGS'])
                ->fetch();
            $this->profileSettings = $modelProfile['SETTINGS'];
        }
        return $this->profileSettings;
    }

    public function getPromptSettings(): array
    {
        if (empty($this->promptSettings)) {
            $profileId = $this->getPromptId();
            $prompt = PromptTable::query()
                ->where('ID', $profileId)
                ->setSelect(['*'])
                ->fetch();
            $this->promptSettings = $prompt ?: [];
        }
        return $this->promptSettings;
    }

    abstract public function getURL(): string;

    public function getHeaders(): array
    {
        $profile = $this->getProfile();
        return [
            'Content-Type' => 'application/json',
            'Authorization' => "Bearer {$profile['SETTINGS']['API_KEY']}",
        ];
    }

    abstract public function getPostData(array $requestData = []): array;

    //region Answer
    public function parseAnswer(string $originalAnswer = null, int $status = 0): array
    {
        try {
            $answer = Json::decode($originalAnswer);
        } catch (\Exception $exception) {
            $answer = [];
        }

        if ($status !== 200) {
            $error = $answer['error'];
            if (is_array($error) && $error['message']) {
                $error = $error['message'];
            }
            return [
                'fields' => [
                    'RESULT_TEXT' => $originalAnswer,
                ],
                'error' => $error ?? Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_ERR_PARSE_ANSWER'),
                'success' => false,
            ];
        }

        $promptSettings = $this->getPromptSettings();


        $parsedAnswer = [
            "fields" => [
                'RESULT_TEXT' => [],
                'PROMPT_TOKENS' => (int)($answer['usage']['prompt_tokens'] ?? 0),
                'COMPLETION_TOKENS' => (int)($answer['usage']['completion_tokens'] ?? 0),
                'TOTAL_TOKENS' => (int)($answer['usage']['total_tokens'] ?? 0),
            ],
            'success' => true,
        ];

        foreach ($answer['choices'] ?? [] as $item) {
            if (
                $promptSettings['ADD_SETTINGS']['response_format']['type'] == 'json_schema' ||
                $promptSettings['ADD_SETTINGS']['response_format']['type'] == 'json_object'
            ) {
                $parsedAnswer['fields']['RESULT_TEXT'][] = trim($item['message']['content'], '`');
            } else {
                /*До лучших времен модель в яндексе с размышлениями пока недоступна
                                if ($promptSettings['ADD_SETTINGS']['thinking']=='think'){
                                    $parsedAnswer['fields']['REASON_TEXT'][] = trim($item['message']['reasoning_content'], '`');
                                    $parsedAnswer['fields']['REASON_TEXT'] = implode(';', $parsedAnswer['fields']['REASON_TEXT']);
                                }
                */
                $parsedAnswer['fields']['RESULT_TEXT'][] = trim($item['message']['content'], '`');
            }
            if ($item['finish_reason'] == 'length')
                $parsedAnswer['fields']['ERROR'] = Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_ERROR_LIMIT');
        }

        $parsedAnswer['fields']['RESULT_TEXT'] = implode(';', $parsedAnswer['fields']['RESULT_TEXT']);

        return $parsedAnswer;
    }

    //endregion Answer

    public function getModelProfileConfig(): array
    {
        return [
            [
                'id' => 'API_KEY',
                'title' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_API_KEY'),
                'name' => 'API_KEY',
                'hint' => '<a target="_blank" href="https://yandex.cloud/ru/docs/iam/operations/authentication/manage-api-keys#console_1">'
                    . Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_API_KEY') . '</a>',
            ]
        ];
    }

    public function getSettingsMessages(): array
    {
        return [
            [
                "role" => "system",
                "field" => "text",
            ],
            [
                "role" => "user",
                "field" => "text",
            ],
        ];
    }

    public function getParametersRestrictions(): array
    {
        return [
            'ADD_SETTINGS___temperature' => [
                'type' => 'number',
                'min' => 0,
                'max' => 2,
            ],
            'ADD_SETTINGS___response_format___json_schema' => [
                'type' => 'json'
            ],
        ];

    }

    public function getAdditionalSettings(): array
    {
        return [
            [
                "title" => Loc::getMessage('BR_BAH_ADD_SETTINGS_COMPLETION_OPTIONS'),
                "items" => [
                    [
                        "title" => Loc::getMessage('BR_BAH_ADD_SETTINGS_TEMPERATURE'),
                        'name' => 'temperature',
                        'type' => 'number',
                        'hint' => Loc::getMessage('BR_BAH_ADD_SETTINGS_TEMPERATURE_HINT'),
                        'default' => 0.3,
                    ],
                    [
                        "title" => Loc::getMessage('BR_BAH_ADD_SETTINGS_MAX_TOKENS'),
                        'name' => 'max_tokens',
                        'type' => 'number',
                        'hint' => Loc::getMessage('BR_BAH_ADD_SETTINGS_MAX_TOKENS_HINT'),
                        'default' => 2000,
                    ],
                    [
                        "title" => Loc::getMessage('BR_BAH_ADD_SETTINGS_BACKGROUND'),
                        'name' => 'background',
                        'type' => 'boolean',
                        'hint' => Loc::getMessage('BR_BAH_ADD_SETTINGS_BACKGROUND_HINT'),
                        'default' => false,
                    ],
                    /*До лучших времен модель в яндексе с размышлениями пока недоступна*/
//                    [
//                        'name' => 'enable_thinking',
//                        'title' => Loc::getMessage('BR_BAH_SETTINGS_NO_THINK_TITLE'),
//                        'type' => 'boolean',
//                        'default' => false,
//
//                    ],
//                    [
//                        'name' => 'thinking',
//                        'title' => Loc::getMessage('BR_BAH_SETTINGS_NO_THINK_TITLE'),
//                        'type' => 'list',
//                        'default' => 'think',
//                        'data' => [
//                            'items' => [
//                                [
//                                    'VALUE' => 'think',
//                                    'NAME' => Loc::getMessage('BR_BAH_SETTINGS_THINK'),
//                                ],
//                                [
//                                    'VALUE' => 'no_think',
//                                    'NAME' => Loc::getMessage('BR_BAH_SETTINGS_NO_THINK'),
//                                ],
//
//                            ]
//                        ]
//                    ],
                ],
            ],
            [
                'name' => 'response_format',
                "title" => Loc::getMessage('BR_BAH_ADD_SETTINGS_STRUCTURED_OUTPUT'),
                "items" => [
                    [
                        'name' => 'type',
                        'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_STRUCTURED_OUTPUT_TITLE'),
                        'type' => 'list',
                        'data' => [
                            'items' => [
                                [
                                    'VALUE' => 'text',
                                    'NAME' => Loc::getMessage('BR_BAH_ADD_SETTINGS_RESULT_FORMAT_1'),
                                ],
                                [
                                    'VALUE' => 'json_schema',
                                    'NAME' => Loc::getMessage('BR_BAH_ADD_SETTINGS_STRUCTURED_OUTPUT_2'),
                                ],
                            ]
                        ]
                    ],
                    [
                        'name' => 'json_schema',
                        'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_STRUCTURED_OUTPUT_2'),
                        'type' => 'text',
                        'hint' => '<a target="_blank" href="https://www.postman.com/devrel/openai/request/ug5r387/chat-completions-text-generation?action=share&source=copy-link&creator=40440015&ctx=documentation&tab=body">'
                            . Loc::getMessage('BR_BAH_ADD_SETTINGS_STRUCTURED_OUTPUT_HINT') . '</a>',
                    ],
                    [
                        'name' => 'examples',
                        'title' => Loc::getMessage('BR_BAH_UI_PROMPT_EXAMPLES_TITLE'),
                        'type' => 'html',
                        'editable' => false,
                    ],

                ],
            ],
        ];
    }

    protected function buildTemperatureItem(float $default = 0.3): array
    {
        return [
            'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_TEMPERATURE'),
            'name' => 'temperature',
            'type' => 'number',
            'hint' => Loc::getMessage('BR_BAH_ADD_SETTINGS_TEMPERATURE_HINT'),
            'default' => $default,
        ];
    }

    protected function buildReasoningItem(): array
    {
        return [
            'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_REASONING'),
            'name' => 'reasoning',
            'type' => 'list',
            'hint' => Loc::getMessage('BR_BAH_ADD_SETTINGS_REASONING_HINT'),
            'data' => [
                'items' => [
                    ['VALUE' => 'none', 'NAME' => Loc::getMessage('BR_BAH_ADD_SETTINGS_REASONING_NONE')],
                    ['VALUE' => 'low', 'NAME' => Loc::getMessage('BR_BAH_ADD_SETTINGS_REASONING_LOW')],
                    ['VALUE' => 'medium', 'NAME' => Loc::getMessage('BR_BAH_ADD_SETTINGS_REASONING_MEDIUM')],
                    ['VALUE' => 'high', 'NAME' => Loc::getMessage('BR_BAH_ADD_SETTINGS_REASONING_HIGH')],
                ],
            ],
            'default' => 'none',
        ];
    }

    protected function buildMaxOutputTokensItem(int $default = 2000): array
    {
        return [
            'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_MAX_TOKENS'),
            'name' => 'max_output_tokens',
            'type' => 'number',
            'hint' => Loc::getMessage('BR_BAH_ADD_SETTINGS_MAX_TOKENS_HINT'),
            'default' => $default,
        ];
    }

    protected function buildBackgroundItem(): array
    {
        return [
            'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_BACKGROUND'),
            'name' => 'background',
            'type' => 'boolean',
            'hint' => Loc::getMessage('BR_BAH_ADD_SETTINGS_BACKGROUND_HINT'),
            'default' => false,
        ];
    }

    protected function buildStructuredOutputGroup(
        array   $extraFormats = [],
        ?string $typeHint = null,
        ?string $schemaHint = null,
        bool    $withExamples = false,
    ): array
    {
        $formats = [
            ['VALUE' => 'text', 'NAME' => Loc::getMessage('BR_BAH_ADD_SETTINGS_RESULT_FORMAT_1')],
            ['VALUE' => 'json_schema', 'NAME' => Loc::getMessage('BR_BAH_ADD_SETTINGS_STRUCTURED_OUTPUT_2')],
        ];
        $formats = array_merge($formats, $extraFormats);

        $typeItem = [
            'name' => 'text___format___type',
            'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_STRUCTURED_OUTPUT_TITLE'),
            'type' => 'list',
            'data' => ['items' => $formats],
        ];
        if ($typeHint !== null) {
            $typeItem['hint'] = $typeHint;
        }

        $schemaItem = [
            'name' => 'text___format___json_schema',
            'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_STRUCTURED_OUTPUT_2'),
            'type' => 'text',
        ];
        if ($schemaHint !== null) {
            $schemaItem['hint'] = $schemaHint;
        }

        $items = [$typeItem, $schemaItem];

        if ($withExamples) {
            $items[] = [
                'name' => 'text___format___examples',
                'title' => Loc::getMessage('BR_BAH_UI_PROMPT_EXAMPLES_TITLE'),
                'type' => 'html',
                'editable' => false,
            ];
        }

        return [
            'name' => 'v2_output',
            'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_STRUCTURED_OUTPUT'),
            'items' => $items,
        ];
    }

    protected function filterItemsByProtocol(array &$config, string $protocol): void
    {
        if ($protocol === 'responses') {
            return;
        }
        foreach ($config as &$group) {
            if (($group['name'] ?? '') !== 'v2_params') {
                continue;
            }
            $group['items'] = array_values(array_filter(
                $group['items'],
                static fn(array $item): bool => ($item['name'] ?? '') !== 'reasoning'
            ));
        }
        unset($group);
    }

    /**
     * Append reasoning.effort to Responses API body. Skips when effort is none/disabled.
     *
     * @param array<string, mixed> $requestBody
     * @param array<string, mixed> $settings
     */
    protected function applyV2Reasoning(array &$requestBody, array $settings): void
    {
        $reasoningEffort = (string)($settings['reasoning'] ?? 'none');
        $apiEffort = $this->mapReasoningEffortForApi($reasoningEffort);
        if ($apiEffort === null) {
            return;
        }

        $requestBody['reasoning'] = ['effort' => $apiEffort];
    }

    protected function mapReasoningEffortForApi(string $effort): ?string
    {
        if ($effort === '' || $effort === 'none') {
            return null;
        }

        if (in_array($effort, ['low', 'medium', 'high'], true)) {
            return $effort;
        }

        return null;
    }

    public function getAdditionalSettingsNames(): array
    {
        $names = [];

        foreach ($this->getAdditionalSettings() as $item) {
            if (isset($item['name'])) {
                $names[] = $item['name'];
                continue;
            }
            if (isset($item['items']) && is_array($item['items'])) {
                foreach ($item['items'] as $subItem) {
                    if (isset($subItem['name']) && $subItem['editable'] !== false) {
                        $names[] = $subItem['name'];
                    }
                }
            }
        }

        return $names;
    }

    public function getHiddenSettings(): array
    {
        return [];
    }

    protected function resolveEffectiveProtocol(): string
    {
        $profile = $this->getProfile();
        $protocol = (string)($profile['API_PROTOCOL'] ?? '');
        if ($protocol === '' && static::isV2Provider()) {
            return 'responses';
        }
        return $protocol;
    }

    public function getRequestBody(array $params = []): array
    {
        $profile = $this->getProfile();
        $apiProtocol = (string)($profile['API_PROTOCOL'] ?? '');

        if ($apiProtocol === 'chat_completion') {
            return $this->buildChatCompletionRequestBody($params);
        }

        if ($apiProtocol === 'responses') {
            return $this->buildV2RequestBody($params);
        }

        if ($apiProtocol === 'custom') {
            return $this->buildLegacyRequestBody($params);
        }

        if (static::isV2Provider()) {
            return $this->buildV2RequestBody($params);
        }

        return $this->buildLegacyRequestBody($params);
    }

    protected function buildChatCompletionRequestBody(array $params = []): array
    {
        $promptSettings = $this->getPromptSettings();
        $legacySettings = is_array($promptSettings['ADD_SETTINGS'] ?? null)
            ? $promptSettings['ADD_SETTINGS']
            : [];
        $settings = is_array($promptSettings['SETTINGS'] ?? null)
            ? $promptSettings['SETTINGS']
            : [];
        if (static::isV2Provider() && $legacySettings === [] && $settings !== []) {
            $legacySettings = $this->convertV2ToLegacySettings($settings);
        }

        $requestBody = [];

        $messages = [];
        foreach ($legacySettings['messages'] ?? [] as $message) {
            if (!is_array($message) || empty($message['role'])) {
                continue;
            }

            $content = (string)($message['content'] ?? '');
            $content = HTMLToTxt($content);
            if ($message['role'] === 'user') {
                preg_match_all('/#([^#]+)#/', $content, $matches);
                foreach (array_unique($matches[1]) as $placeholder) {
                    $content = str_replace(
                        '#' . $placeholder . '#',
                        $params['PromptParam_' . $placeholder] ?? '',
                        $content,
                    );
                }
            }

            $messages[] = [
                'role' => (string)$message['role'],
                'content' => $content,
            ];
        }

        if ($messages === []) {
            foreach (['system', 'user', 'assistant'] as $role) {
                $content = (string)($settings['messages_' . $role] ?? '');
                if ($content === '') {
                    continue;
                }

                $content = HTMLToTxt($content);
                if ($role === 'user') {
                    preg_match_all('/#([^#]+)#/', $content, $matches);
                    foreach (array_unique($matches[1]) as $placeholder) {
                        $content = str_replace(
                            '#' . $placeholder . '#',
                            $params['PromptParam_' . $placeholder] ?? '',
                            $content,
                        );
                    }
                }

                $messages[] = [
                    'role' => $role,
                    'content' => $content,
                ];
            }
        }

        if ($messages !== []) {
            $requestBody['messages'] = $messages;
        }

        foreach ($legacySettings as $key => $value) {
            if ($key === 'messages' || $key === 'reasoning' || empty($value)) {
                continue;
            }
            $requestBody[$key] = $value;
        }

        return $requestBody;
    }

    public function convertV2ToLegacySettings(array $v2Settings): array
    {
        $legacy = [];
        $messages = [];

        foreach (['system', 'user', 'assistant'] as $role) {
            $messageText = (string)($v2Settings['messages_' . $role] ?? '');
            if ($messageText === '') {
                continue;
            }

            $messages[] = [
                'role' => $role,
                'content' => $messageText,
            ];
        }

        if ($messages !== []) {
            $legacy['messages'] = $messages;
        }

        if (isset($v2Settings['temperature']) && $v2Settings['temperature'] !== '') {
            $legacy['temperature'] = (float)$v2Settings['temperature'];
        }

        if (!empty($v2Settings['max_output_tokens'])) {
            $legacy['max_tokens'] = (int)$v2Settings['max_output_tokens'];
        }

        $formatType = (string)($v2Settings['text']['format']['type'] ?? '');
        if ($formatType !== '' && $formatType !== 'text') {
            $responseFormat = ['type' => $formatType];

            if ($formatType === 'json_schema' && !empty($v2Settings['text']['format']['json_schema'])) {
                $jsonSchema = $v2Settings['text']['format']['json_schema'];
                if (is_string($jsonSchema)) {
                    try {
                        $jsonSchema = Json::decode($jsonSchema);
                    } catch (\Throwable) {
                        $jsonSchema = null;
                    }
                }
                if (is_array($jsonSchema)) {
                    $responseFormat['json_schema'] = $jsonSchema;
                    $legacy['response_format'] = $responseFormat;
                }
            } else {
                $legacy['response_format'] = $responseFormat;
            }
        }

        if (!empty($v2Settings['tools']['web_search'])) {
            $legacy['disable_search'] = false;
        }

        if (!empty($v2Settings['search_domain_filter'])) {
            $filter = $v2Settings['search_domain_filter'];
            if (is_string($filter)) {
                try {
                    $filter = Json::decode($filter);
                } catch (\Throwable) {
                    $filter = null;
                }
            }
            if (is_array($filter) && $filter !== []) {
                $legacy['search_domain_filter'] = $filter;
            }
        }

        return $legacy;
    }

    protected function buildLegacyRequestBody(array $params = []): array
    {
        $promptSettings = $this->getPromptSettings();
        $requestBody = [];

        foreach ($promptSettings['SETTINGS'] as $key => $value) {
            if (empty($value)) {
                continue;
            }
            $value = HTMLToTxt($value);
            $key = explode('_', $key);

            if ($key[1] === 'user') {
                preg_match_all('/#([^#]+)#/', $value, $matches);
                $roleUserParams = array_unique($matches[1]);
                foreach ($roleUserParams as $roleUserParam) {
                    $value = str_replace(
                        '#' . $roleUserParam . '#',
                        $params['PromptParam_' . $roleUserParam] ?? "",
                        $value,
                    );
                }
            }

            $requestBody[$key[0]][] = [
                'role' => $key[1],
                "content" => $value,
            ];
        }

        foreach ($promptSettings['ADD_SETTINGS'] ?? [] as $key => $value) {
            if (empty($value)) {
                continue;
            }
            try {
                if (is_string($value)) {
                    $requestBody[$key] = Json::decode($value);
                } elseif (is_array($value)) {
                    foreach ($value as $valueKey => $subValue) {
                        try {
                            $requestBody[$key][$valueKey] = Json::decode($subValue);
                        } catch (ArgumentException|\Error $e) {
                            $requestBody[$key][$valueKey] = $subValue;
                        }
                    }
                } else {
                    $requestBody[$key] = $value;
                }
            } catch (ArgumentException|\Error $e) {
                $requestBody[$key] = $value;
            }
        }

        return $requestBody;
    }

    protected function buildV2RequestBody(array $params = []): array
    {
        $promptSettings = $this->getPromptSettings();
        $settings = $promptSettings['SETTINGS'] ?? [];
        $apiProtocol = $this->resolveEffectiveProtocol();
        $requestBody = [];

        $input = [];
        foreach (['system', 'user'] as $role) {
            $msg = $settings['messages_' . $role] ?? '';
            if (empty($msg)) {
                continue;
            }
            $msg = HTMLToTxt($msg);

            if ($role === 'user') {
                preg_match_all('/#([^#]+)#/', $msg, $matches);
                foreach (array_unique($matches[1]) as $placeholder) {
                    $msg = str_replace(
                        '#' . $placeholder . '#',
                        $params['PromptParam_' . $placeholder] ?? '',
                        $msg,
                    );
                }
            }

            $input[] = ['role' => $role, 'content' => $msg];
        }
        $requestBody['input'] = $input;

        if (isset($settings['temperature'])) {
            $requestBody['temperature'] = (float)$settings['temperature'];
        }

        if (!empty($settings['max_output_tokens'])) {
            $requestBody['max_output_tokens'] = (int)$settings['max_output_tokens'];
        }

        if ($apiProtocol === 'responses') {
            $this->applyV2Reasoning($requestBody, $settings);
        }

        if (array_key_exists('background', $settings)) {
            $requestBody['background'] = (bool)$settings['background'];
        }

        if (!empty($settings['text']['format']['type']) && $settings['text']['format']['type'] !== 'text') {
            $format = ['type' => $settings['text']['format']['type']];

            if ($format['type'] === 'json_schema' && !empty($settings['text']['format']['json_schema'])) {
                $schemaRaw = $settings['text']['format']['json_schema'];
                if (is_string($schemaRaw)) {
                    try {
                        $schemaRaw = Json::decode($schemaRaw);
                    } catch (\Throwable) {
                        $schemaRaw = null;
                    }
                }
                if (is_array($schemaRaw)) {
                    $schema = $schemaRaw['schema'] ?? $schemaRaw;
                    $name = (string)($schemaRaw['name'] ?? 'response_schema');
                    $format['name'] = $name !== '' ? $name : 'response_schema';
                    $format['schema'] = $schema;
                }
            }

            $requestBody['text'] = ['format' => $format];
        }

        if (!empty($settings['tools']['web_search'])) {
            $requestBody['tools'] = [['type' => 'web_search']];
        }

        if (!empty($settings['search_domain_filter'])) {
            $filter = $settings['search_domain_filter'];
            if (is_string($filter)) {
                try {
                    $filter = Json::decode($filter);
                } catch (\Throwable) {
                }
            }
            if (is_array($filter)) {
                $requestBody['search_domain_filter'] = $filter;
            }
        }

        if ($apiProtocol === 'responses') {
            return ResponsesInputNormalizer::normalizePayload($requestBody);
        }

        return $requestBody;
    }

    public function getResultProcessingSettings(): array
    {
        $items = $this->getResultProcessingSettingsItems();
        if (!empty($items)) {
            return [
                [
                    'name' => 'resultProcessingSettings',
                    "title" => Loc::getMessage('BR_BAH_RESULT_PROCESSING_SETTINGS'),
                    "items" => $items,
                ],
            ];
        }
        return [];
    }

    public function getResultProcessingSettingsItems(): array
    {
        return [];
    }


    public function getModelExamples(): string
    {
        $items = $this->getExamplesTemplates();
        if (!empty($items)) {
            return '<button id="exampleButt" class="ui-btn" onclick="BX.BusinessAiHelper.Component.PromptDetail.getExamples(' . $this->profileId . ')">' . Loc::getMessage('BR_BAH_UI_PROMPT_EXAMPLES_BUTTON_TITLE') . '</button>';
        }
        return '';
    }

    public function getExamplesPath(): string
    {
        if (static::isV2Provider()) {
            return 'SETTINGS___text___format___examples';
        }

        return 'ADD_SETTINGS___response_format___examples';
    }

    public function getExamplesTemplates(): array
    {
        return [
            [
                'title' => Loc::getMessage('BR_BAH_UI_PROMPT_EXAMPLE_LIST'),
                'name' => 'list_schema',
                'prompt' => Loc::getMessage('BR_BAH_UI_PROMPT_EXAMPLE_PROMPT_LIST'),
                'example_schema' => '{"name": "output_format","schema": {"type": "array","items": {"type": "object","properties": {"company": {"title": "Company","type": "string"},"earnings": {"title": "earnings","type": "string"}},"required": ["company","earnings"]}} }',
            ],
            [
                'title' => Loc::getMessage('BR_BAH_UI_PROMPT_EXAMPLE_OBJECT'),
                'name' => 'object_schema',
                'prompt' => Loc::getMessage('BR_BAH_UI_PROMPT_EXAMPLE_PROMPT_OBJECT'),
                'example_schema' => '{"name": "output_format","schema":{"type":"object","properties":{"last_name":{"title":"LastName","type":"string"},"first_name":{"title":"FirstName","type":"string"}},"required":["last_name","first_name"]}}',

            ],
        ];
    }

    abstract public static function getModelList(): array;

    public function getModelListByProtocol(): array
    {
        return static::getModelList();
    }

    public static function getModelName(string $provider, string $modelCode): string
    {
        $className = self::resolveProviderClass($provider);
        if ($className === null) {
            return '';
        }

        foreach ($className::getModelList() as $model) {
            if ($model['VALUE'] === $modelCode) {
                return $model['NAME'];
            }
        }

        return '';
    }

    public function getPromptMessagesMap(): array
    {
        return [
            ['name' => 'messages_system'],
            ['name' => 'messages_user'],
            ['name' => 'messages_assistant'],
        ];
    }

    public function getAdditionalResult(): array
    {
        if ($this->resolveEffectiveProtocol() === 'responses') {
            return [
                'thinking' => [
                    'Name' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_THINKING_TITLE'),
                    'Type' => 'string',
                    'Multiple' => false,
                ],
            ];
        }

        return [];
    }

    public static function validateImageFileNotEmpty(array $fileInfo, &$error = ''): bool
    {
        $size = (int)($fileInfo['size'] ?? 0);
        if ($size <= 0 && !empty($fileInfo['path']) && file_exists($fileInfo['path'])) {
            $actualSize = filesize($fileInfo['path']);
            if ($actualSize !== false) {
                $size = (int)$actualSize;
            }
        }

        if ($size <= 0) {
            $error = Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_EMPTY_FILE_ERROR', [
                '#FILE#' => (string)($fileInfo['name'] ?? $fileInfo['path'] ?? ''),
            ]);

            return false;
        }

        return true;
    }

    public function isSupportedImageFile(array $fileInfo, &$error = ''): bool
    {
        return false;
    }

    public function prepareImagesToSend(array $filesInfo): array
    {
        return [];
    }

    public function getActivitySettings(): array
    {
        return [];
    }

}
<?php

namespace Bestrank\BusinessAiHelper\Connector;

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\SystemException;
use Bitrix\Main\Web\Json;

class Perplexity extends Connector
{
    private const RESPONSES_MODELS = [
        [
            'VALUE' => 'perplexity/sonar',
            'NAME' => 'Perplexity Sonar',
        ],
        [
            'VALUE' => 'openai/gpt-5-mini',
            'NAME' => 'OpenAI GPT-5 mini',
        ],
        [
            'VALUE' => 'google/gemini-3-flash-preview',
            'NAME' => 'Google Gemini 3 Flash Preview',
        ],
    ];

    private const CHAT_COMPLETION_MODELS = [
        [
            'VALUE' => 'sonar',
            'NAME' => 'Sonar',
        ],
        [
            'VALUE' => 'sonar-pro',
            'NAME' => 'Sonar Pro',
        ],
        [
            'VALUE' => 'sonar-reasoning',
            'NAME' => 'Sonar Reasoning',
        ],
        [
            'VALUE' => 'sonar-reasoning-pro',
            'NAME' => 'Sonar Reasoning Pro',
        ],
    ];

    /** @var array<string, list<string>> */
    private const REASONING_EFFORTS_BY_MODEL = [
        'perplexity/sonar' => ['low', 'medium', 'high'],
        'openai/gpt-5-mini' => ['minimal', 'low', 'medium', 'high', 'xhigh'],
        'google/gemini-3-flash-preview' => ['minimal', 'low', 'medium', 'high'],
    ];

    private const REASONING_EFFORTS_DEFAULT = ['low', 'medium', 'high'];

    public static function getTitle(): string
    {
        return Loc::getMessage('BR_BAH_UI_PROVIDER_TITLE_PERPLEXITY');
    }

    public static function getName(): string
    {
        return 'Perplexity';
    }

    public static function isV2Provider(): bool
    {
        return true;
    }

    public static function getSupportedProtocols(): array
    {
        return ['responses', 'chat_completion'];
    }

    private const CHAT_COMPLETION_MODEL_CODES = [
        'sonar',
        'sonar-pro',
        'sonar-reasoning',
        'sonar-reasoning-pro',
    ];

    public static function getModelCodesByProtocol(string $protocol): array
    {
        if ($protocol === 'responses') {
            return array_column(self::RESPONSES_MODELS, 'VALUE');
        }

        return array_column(self::CHAT_COMPLETION_MODELS, 'VALUE');
    }

    public static function isChatCompletionModel(string $model): bool
    {
        return in_array(mb_strtolower(trim($model)), self::CHAT_COMPLETION_MODEL_CODES, true);
    }

    public static function resolveApiProtocol(string $requestedProtocol, array $profile = []): string
    {
        $model = mb_strtolower((string)($profile['MODEL'] ?? ''));

        if ($requestedProtocol === 'responses' && self::isChatCompletionModel($model)) {
            return 'chat_completion';
        }

        return $requestedProtocol;
    }

    public function getModelProfileConfig(): array
    {
        return [
            [
                'id' => 'API_KEY',
                'title' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_API_KEY'),
                'name' => 'API_KEY',
                'hint' => '<a target="_blank" href="https://docs.perplexity.ai/getting-started/overview">'
                    . Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_API_KEY') . '</a>',
            ]
        ];
    }

    public function getModelListByProtocol(): array
    {
        $profile = $this->getProfile();
        $protocol = (string)($profile['API_PROTOCOL'] ?? '');

        if ($protocol === 'responses') {
            return self::RESPONSES_MODELS;
        }

        return self::CHAT_COMPLETION_MODELS;
    }

    public function getExamplesPath(): string
    {
        return 'SETTINGS___text___format___examples';
    }

    public function getExamplesTemplates(): array
    {
        return [
            [
                'title' => Loc::getMessage('BR_BAH_UI_PROMPT_EXAMPLE_LIST'),
                'name' => 'list_schema',
                'prompt' => Loc::getMessage('BR_BAH_UI_PROMPT_EXAMPLE_PROMPT_LIST'),
                'example_schema' => '{"schema":{"type":"object","properties":{"items":{"type":"array","items":{"type":"object","properties":{"company":{"title":"Company","type":"string"},"earnings":{"title":"earnings","type":"string"}},"required":["company","earnings"]}}},"required":["items"]}}',
            ],
            [
                'title' => Loc::getMessage('BR_BAH_UI_PROMPT_EXAMPLE_OBJECT'),
                'name' => 'object_schema',
                'prompt' => Loc::getMessage('BR_BAH_UI_PROMPT_EXAMPLE_PROMPT_OBJECT'),
                'example_schema' => '{"schema":{"type":"object","properties":{"last_name":{"title":"LastName","type":"string"},"first_name":{"title":"FirstName","type":"string"}},"required":["last_name","first_name"]}}',
            ],
        ];
    }


    public function getParametersRestrictions(): array
    {
        return [
            'SETTINGS___temperature' => [
                'type' => 'number',
                'min' => 0,
                'max' => 2,
            ],
            'SETTINGS___search_domain_filter' => [
                'type' => 'regexp',
                // Allowlist or denylist (not mixed), up to 20 entries; supports TLD (.gov) and path (nature.com/articles).
                'expression' => '/\[\s*(?:"-(?:\.[a-zA-Z]{2,}|(?:[a-zA-Z0-9][a-zA-Z0-9\-.]*(?:\.[a-zA-Z0-9][a-zA-Z0-9\-.]*)?)(?:\/[a-zA-Z0-9_\-.]+)*)"(?:\s*,\s*"-(?:\.[a-zA-Z]{2,}|(?:[a-zA-Z0-9][a-zA-Z0-9\-.]*(?:\.[a-zA-Z0-9][a-zA-Z0-9\-.]*)?)(?:\/[a-zA-Z0-9_\-.]+)*)"){0,19}|"(?:\.[a-zA-Z]{2,}|(?:[a-zA-Z0-9][a-zA-Z0-9\-.]*(?:\.[a-zA-Z0-9][a-zA-Z0-9\-.]*)?)(?:\/[a-zA-Z0-9_\-.]+)*)"(?:\s*,\s*"(?:\.[a-zA-Z]{2,}|(?:[a-zA-Z0-9][a-zA-Z0-9\-.]*(?:\.[a-zA-Z0-9][a-zA-Z0-9\-.]*)?)(?:\/[a-zA-Z0-9_\-.]+)*)"){0,19})\s*\]/',
            ],
            'SETTINGS___text___format___json_schema' => [
                'type' => 'json',
            ],
        ];
    }

    public function getAdditionalSettings(): array
    {
        $profile = $this->getProfile();
        $apiProtocol = (string)($profile['API_PROTOCOL'] ?? '');

        $paramsItems = [
            $this->buildTemperatureItem(),
            $this->buildMaxOutputTokensItem(),
        ];

        if ($apiProtocol === 'responses') {
            $paramsItems[] = $this->buildPerplexityReasoningItem();
        }

        if ($apiProtocol === 'chat_completion') {
            $paramsItems[] = [
                'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_DISABLE_SEARCH'),
                'name' => 'disable_search',
                'type' => 'boolean',
                'hint' => Loc::getMessage('BR_BAH_ADD_SETTINGS_DISABLE_SEARCH_HINT'),
                'default' => false,
            ];
            $paramsItems[] = [
                'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_DOMAIN_FILTER'),
                'name' => 'search_domain_filter',
                'type' => 'text',
                'hint' => Loc::getMessage('BR_BAH_ADD_SETTINGS_DOMAIN_FILTER_HINT'),
            ];
        }

        $config = [
            [
                'name' => 'v2_params',
                'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_COMPLETION_OPTIONS'),
                'items' => $paramsItems,
            ],
        ];

        $model = (string)($profile['MODEL'] ?? '');
        if (self::isChatCompletionModel($model) || $apiProtocol === 'responses') {
            $config[] = $this->buildStructuredOutputGroup(
                typeHint: Loc::getMessage('BR_BAH_ADD_SETTINGS_OUTPUT_HINT'),
                schemaHint: '<a target="_blank" href="https://docs.perplexity.ai/guides/structured-outputs">'
                    . Loc::getMessage('BR_BAH_ADD_SETTINGS_STRUCTURED_OUTPUT_HINT') . '</a>',
                withExamples: true,
            );
        } else {
            $config[] = [
                'name' => 'v2_output',
                'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_STRUCTURED_OUTPUT'),
                'items' => [
                    [
                        'name' => 'text___format___type',
                        'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_STRUCTURED_OUTPUT_TITLE'),
                        'type' => 'list',
                        'editable' => false,
                        'data' => [
                            'items' => [
                                ['VALUE' => 'text', 'NAME' => Loc::getMessage('BR_BAH_ADD_SETTINGS_RESULT_FORMAT_1')],
                            ],
                        ],
                    ],
                ],
            ];
        }

        return $config;
    }

    protected function buildPerplexityReasoningItem(): array
    {
        $allowed = $this->getSupportedReasoningEfforts();
        $items = [
            ['VALUE' => 'none', 'NAME' => Loc::getMessage('BR_BAH_ADD_SETTINGS_REASONING_NONE')],
        ];
        $labels = [
            'minimal' => Loc::getMessage('BR_BAH_ADD_SETTINGS_REASONING_MINIMAL'),
            'low' => Loc::getMessage('BR_BAH_ADD_SETTINGS_REASONING_LOW'),
            'medium' => Loc::getMessage('BR_BAH_ADD_SETTINGS_REASONING_MEDIUM'),
            'high' => Loc::getMessage('BR_BAH_ADD_SETTINGS_REASONING_HIGH'),
            'xhigh' => Loc::getMessage('BR_BAH_ADD_SETTINGS_REASONING_XHIGH'),
        ];
        foreach ($allowed as $effort) {
            if (!isset($labels[$effort])) {
                continue;
            }
            $items[] = [
                'VALUE' => $effort,
                'NAME' => $labels[$effort],
            ];
        }

        return [
            'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_REASONING'),
            'name' => 'reasoning',
            'type' => 'list',
            'hint' => Loc::getMessage('BR_BAH_ADD_SETTINGS_REASONING_HINT'),
            'data' => [
                'items' => $items,
            ],
            'default' => 'none',
        ];
    }

    /**
     * @return list<string>
     */
    private function getSupportedReasoningEfforts(): array
    {
        $model = mb_strtolower(trim((string)($this->getProfile()['MODEL'] ?? '')));

        return self::REASONING_EFFORTS_BY_MODEL[$model] ?? self::REASONING_EFFORTS_DEFAULT;
    }

    protected function mapReasoningEffortForApi(string $effort): ?string
    {
        if ($effort === '' || $effort === 'none') {
            return null;
        }

        $allowed = $this->getSupportedReasoningEfforts();
        if (in_array($effort, $allowed, true)) {
            return $effort;
        }

        // Clamp UI values that are valid for other Responses models but rejected by this one.
        if ($effort === 'minimal' && $allowed !== []) {
            return $allowed[0];
        }
        if (in_array($effort, ['xhigh', 'max'], true) && $allowed !== []) {
            return $allowed[array_key_last($allowed)];
        }

        return null;
    }

    public function getURL(): string
    {
        if ($this->resolveEffectiveProtocol() === 'responses') {
            return 'https://api.perplexity.ai/v1/responses';
        }

        return 'https://api.perplexity.ai/chat/completions';
    }

    public function getRequestBody(array $params = []): array
    {
        $requestBody = parent::getRequestBody($params);
        $profile = $this->getProfile();
        $apiProtocol = (string)($profile['API_PROTOCOL'] ?? '');

        if ($apiProtocol === 'chat_completion') {
            if (array_key_exists('disable_search', $requestBody)) {
                $disableSearch = $requestBody['disable_search'];
                if (is_bool($disableSearch)) {
                    $requestBody['disable_search'] = $disableSearch;
                } elseif ($disableSearch === 1 || $disableSearch === '1') {
                    $requestBody['disable_search'] = true;
                } elseif ($disableSearch === 0 || $disableSearch === '0') {
                    $requestBody['disable_search'] = false;
                } else {
                    unset($requestBody['disable_search']);
                }
            }

            if (array_key_exists('search_domain_filter', $requestBody)) {
                $filter = $requestBody['search_domain_filter'];
                if (is_string($filter)) {
                    try {
                        $filter = Json::decode($filter);
                    } catch (\Throwable) {
                        $filter = null;
                    }
                }

                if (is_array($filter) && $filter !== []) {
                    $requestBody['search_domain_filter'] = $filter;
                } else {
                    unset($requestBody['search_domain_filter']);
                }
            }

            if (
                isset($requestBody['response_format'])
                && is_array($requestBody['response_format'])
                && ($requestBody['response_format']['type'] ?? '') === 'json_schema'
                && array_key_exists('json_schema', $requestBody['response_format'])
            ) {
                $jsonSchema = $requestBody['response_format']['json_schema'];
                if (is_string($jsonSchema)) {
                    try {
                        $jsonSchema = Json::decode($jsonSchema);
                    } catch (\Throwable) {
                        $jsonSchema = null;
                    }
                }
                if (is_array($jsonSchema)) {
                    $requestBody['response_format']['json_schema'] = $jsonSchema;
                } else {
                    unset($requestBody['response_format']);
                }
            }
        } else {
            unset($requestBody['disable_search']);
            unset($requestBody['search_domain_filter']);
            $requestBody = $this->normalizeResponsesInputContent($requestBody, $params);
        }

        $sources = $params['Sources'] ?? null;
        if (!is_array($sources) || $sources === []) {
            return $requestBody;
        }

        $messagesKey = isset($requestBody['input']) ? 'input' : 'messages';
        if (empty($requestBody[$messagesKey]) || !is_array($requestBody[$messagesKey])) {
            return $requestBody;
        }
        foreach ($requestBody[$messagesKey] as &$message) {
            if (($message['role'] ?? '') !== 'user') {
                continue;
            }

            $parts = $this->buildUserContentParts(
                $message['content'] ?? '',
                $sources,
                $apiProtocol === 'responses',
            );
            if ($parts === []) {
                continue;
            }

            $message['content'] = $this->formatUserMessageContent($parts, $apiProtocol === 'responses');
        }
        unset($message);

        if ($apiProtocol === 'responses') {
            $requestBody = $this->normalizeResponsesInputContent($requestBody, $params);
        }

        return $requestBody;
    }

    /**
     * @param array<string, mixed> $requestBody
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function normalizeResponsesInputContent(array $requestBody, array $params): array
    {
        return \Bestrank\BusinessAiHelper\Helpers\ResponsesInputNormalizer::normalizePayload($requestBody);
    }

    /**
     * @param array<int, array<string, mixed>> $parts
     * @return string|array<int, array<string, mixed>>
     */
    private function formatUserMessageContent(array $parts, bool $responsesApi): string|array
    {
        if ($responsesApi) {
            return $parts;
        }

        if (
            count($parts) === 1
            && ($parts[0]['type'] ?? '') === 'text'
            && array_key_exists('text', $parts[0])
        ) {
            return (string)$parts[0]['text'];
        }

        return $parts;
    }

    /**
     * @param mixed $content
     * @param array<int, array<string, mixed>> $sources
     * @return array<int, array<string, mixed>>
     */
    private function buildUserContentParts(mixed $content, array $sources, bool $responsesApi): array
    {
        $parts = [];

        if (is_array($content)) {
            $parts = $this->filterNonEmptyContentParts($content);
        } elseif ((string)$content !== '') {
            $textType = $responsesApi ? 'input_text' : 'text';
            $parts[] = [
                'type' => $textType,
                'text' => (string)$content,
            ];
        }

        foreach ($sources as $source) {
            if (!is_array($source) || empty($source['url_type']) || !isset($source['file'])) {
                continue;
            }
            $parts[] = [
                'type' => (string)$source['url_type'],
                (string)$source['url_type'] => [
                    'url' => $source['file'],
                ],
            ];
        }

        return $parts;
    }

    /**
     * @param array<int, mixed> $content
     * @return array<int, array<string, mixed>>
     */
    private function filterNonEmptyContentParts(array $content): array
    {
        $parts = [];
        foreach ($content as $part) {
            if (!is_array($part)) {
                continue;
            }
            $type = (string)($part['type'] ?? '');
            if ($type === 'text' || $type === 'input_text') {
                if ((string)($part['text'] ?? '') === '') {
                    continue;
                }
            }
            $parts[] = $part;
        }

        return $parts;
    }

    public function prepareImagesToSend($filesInfo):array
    {
        $result = [];
        foreach ($filesInfo as $fileInfo) {
            if (($fileContent = file_get_contents($fileInfo['path'])) !== false) {
                if ($fileInfo['ext'] == 'pdf') {
                    $result[] = [
                        'file' => base64_encode($fileContent),
                        'url_type' => 'file_url',
                    ];
                } else {
                    $result[] = [
                        'file' => 'data:' . $fileInfo['file_type'] . ';base64,' . base64_encode($fileContent),
                        'url_type' => 'image_url',
                    ];
                }
            }else
                throw new SystemException(Loc::getMessage('BAH_PI_FILE_NOT_FOUND_ERROR'));
        }
        return $result;
    }

    public static function getModelList(): array
    {
        return self::CHAT_COMPLETION_MODELS;
    }


    //region Sending
    public function getPostData(array $requestData = []): array
    {
        $postData = $requestData;

        $profile = $this->getProfile();
        $postData['model'] = $profile['MODEL'];

        return $postData;
    }
    //endregion Sending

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
// Модель выдает рассуждения обрамляя тегами <think> но может выдавать каракули если задавать подряд один и тот же вопрос
            $regexp='/<think>([\s\S]*?)<\/think>/';
            $regexpLength='/<think>([\s\S]*)/';
            preg_match($regexp, $item['message']['content'], $matches);
            preg_match($regexpLength, $item['message']['content'], $matchesLength);
            if ($matches || $matchesLength) {
                $parsedAnswer['fields']['ADDITIONAL_RESULT_TEXT']['Thinking']=$matches[1] ?? $matchesLength[1];
                $stringToReplace=$matches[0] ?? $matchesLength[0];
                $item['message']['content']=str_replace($stringToReplace, '', $item['message']['content']);
            }
            $parsedAnswer['fields']['RESULT_TEXT'][] = trim($item['message']['content'], '`');
        }

        $parsedAnswer['fields']['RESULT_TEXT'] = implode(';', $parsedAnswer['fields']['RESULT_TEXT']);
        if ($answer['citations'])
            $parsedAnswer['fields']['ADDITIONAL_RESULT_TEXT']['Citations'] = $answer['citations'];
        if ($item['finish_reason'] == 'length')
            $parsedAnswer['fields']['ERROR'] =Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_ERROR_LIMIT');
        return $parsedAnswer;
    }


    public function getAdditionalResult():array
    {
        $config = parent::getAdditionalResult();
        if ($this->resolveEffectiveProtocol() === 'responses') {
            $config['citations'] = [
                'Name' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_CITATION_TITLE'),
                'Type' => 'string',
                'Multiple' => true,
            ];

            return $config;
        }

        $config['Citations'] = [
                'Name' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_CITATION_TITLE'),
                'Type' => 'string',
                'Multiple' => true
        ];
        $profile = $this->getProfile();

        if (in_array($profile['MODEL'], ['sonar-reasoning', 'sonar-reasoning-pro', 'sonar-deep-research'])) {
            $config['Thinking'] =
                [
                    'Name' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_THINKING_TITLE'),
                    'Type' => 'string',
                    'Multiple' => false
                ];
        }
        return $config;
    }

    private function getSupportedFileExtentions(): array
    {
        return ['jpg', 'jpeg', 'gif', 'png', 'webp', 'pdf'];
    }

    public function isSupportedImageFile(array $fileInfo, &$error = ''): bool
    {
        if (!self::validateImageFileNotEmpty($fileInfo, $error)) {
            return false;
        }

        $supportedExt = self::getSupportedFileExtentions();
        if (!in_array($fileInfo['ext'], $supportedExt)) {
            $error = Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_EXTENSION_ERROR', ['#EXT#' => $fileInfo['ext']]);
            return false;
        }
        if ($fileInfo['size'] > 50 * 1024 * 1024) {
            $error = Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_SIZE_ERROR', ['#SIZE#' => ($fileInfo['size'] / 1024) / 1024]);
            return false;
        }
        return true;
    }

    public function isSupportedImageLink(string $link, &$error = ''): bool
    {
        $supportedExt = self::getSupportedFileExtentions();
        if (!in_array(substr($link, -3), $supportedExt)) {
            $error = Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_EXTENSION_ERROR', ['#EXT#' => substr($link, -3)]);
            return false;
        }

        return true;
    }

}
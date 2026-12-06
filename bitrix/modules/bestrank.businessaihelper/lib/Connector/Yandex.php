<?php

namespace Bestrank\BusinessAiHelper\Connector;

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Web\Json;

class Yandex extends Connector
{
    private const TEMPERATURE_0_1_MODELS = [
        'yandexgpt-5.1',
        'yandexgpt-5-pro',
        'yandexgpt-5-lite',
    ];

    public static function getTitle(): string
    {
        return Loc::getMessage('BR_BAH_UI_PROVIDER_TITLE_YANDEX');
    }

    public static function getName(): string
    {
        return 'Yandex';
    }

    public static function isV2Provider(): bool
    {
        return true;
    }

    public function getModelProfileConfig(): array
    {
        return [
            [
                'id' => 'API_KEY',
                'title' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_API_KEY'),
                'name' => 'API_KEY',
                'hint' => '<a target="_blank" href="https://yandex.cloud/ru/docs/iam/operations/authentication/manage-api-keys#console_1">'
                    .Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_API_KEY').'</a>',
            ],
            [
                'id' => 'CATALOG_ID',
                'title' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_CATALOG_ID'),
                'name' => 'CATALOG_ID',
                'hint' => '<a target="_blank" href="https://yandex.cloud/ru/docs/foundation-models/quickstart/yandexgpt">'
                    .Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_CATALOG_ID_HINT').'</a>',
            ],
        ];
    }

    public function getExamplesTemplates(): array
    {
        return [
            [
                'title'=>Loc::getMessage('BR_BAH_UI_PROMPT_EXAMPLE_LIST'),
                'name' => 'list_schema',
                'prompt'=>Loc::getMessage('BR_BAH_UI_PROMPT_EXAMPLE_PROMPT_LIST'),
                'example_schema'=>'{"schema": {"type": "array","items": {"type": "object","properties": {"last_name": {"title": "Last Name","type": "string"},"first_name": {"title": "First Name","type": "string"}},"required": ["last_name","first_name"]}} }',

            ],
            [
                'title'=>Loc::getMessage('BR_BAH_UI_PROMPT_EXAMPLE_OBJECT'),
                'name' => 'object_schema',
                'prompt'=>Loc::getMessage('BR_BAH_UI_PROMPT_EXAMPLE_PROMPT_OBJECT'),
                'example_schema'=>'{"schema":{"type":"object","properties":{"last_name":{"title":"LastName","type":"string"},"first_name":{"title":"FirstName","type":"string"}},"required":["last_name","first_name"]}}',

            ],
        ];
    }

    public function getExamplesPath(): string
    {
        return 'SETTINGS___text___format___examples';
    }

    public function getParametersRestrictions(): array
    {
        return [
            'SETTINGS___temperature' => [
                'type' => 'number',
                'min' => 0,
                'max' => 1,
            ],
            'SETTINGS___text___format___json_schema' => [
                'type' => 'json',
            ],
        ];
    }

    public function getAdditionalSettings(): array
    {
        $protocol = $this->resolveEffectiveProtocol();

        $config = [
            [
                'name' => 'v2_params',
                'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_COMPLETION_OPTIONS'),
                'items' => [
                    $this->buildTemperatureItem(),
                    $this->buildReasoningItem(),
                    $this->buildMaxOutputTokensItem(),
                    $this->buildBackgroundItem(),
                ],
            ],
            $this->buildStructuredOutputGroup(
                extraFormats: [
                    ['VALUE' => 'json_object', 'NAME' => Loc::getMessage('BR_BAH_ADD_SETTINGS_STRUCTURED_OUTPUT_1')],
                ],
                schemaHint: '<a target="_blank" href="https://yandex.cloud/ru/docs/foundation-models/concepts/yandexgpt/#structured-output">'
                    . Loc::getMessage('BR_BAH_ADD_SETTINGS_STRUCTURED_OUTPUT_HINT') . '</a>',
                withExamples: true,
            ),
        ];

        $this->filterItemsByProtocol($config, $protocol);

        return $config;
    }

    public function getResultProcessingSettingsItems(): array
    {
        return [
            [
                "title" => Loc::getMessage('BR_BAH_ADD_SETTINGS_RESULT_FORMAT'),
                'name' => 'resultFormat',
                'type' => 'list',
                'data' => [
                    'items' => [
                        [
                            'VALUE' => 'text',
                            'NAME' => Loc::getMessage('BR_BAH_ADD_SETTINGS_RESULT_FORMAT_1'),
                        ],
                        [
                            'VALUE' => 'json',
                            'NAME' => Loc::getMessage('BR_BAH_ADD_SETTINGS_RESULT_FORMAT_2'),
                        ],
                        [
                            'VALUE' => 'html',
                            'NAME' => Loc::getMessage('BR_BAH_ADD_SETTINGS_RESULT_FORMAT_3'),
                        ],
                    ],
                ],
            ],
        ];
    }

    public static function getModelList(): array
    {
        return [
            [
                'VALUE' => 'aliceai-llm',
                'NAME' => 'Alice AI LLM',
            ],
            [
                'VALUE' => 'yandexgpt-5.1',
                'NAME' => 'YandexGPT Pro 5.1',
            ],
            [
                'VALUE' => 'yandexgpt-5-pro',
                'NAME' => 'YandexGPT Pro 5',
            ],
            [
                'VALUE' => 'yandexgpt-5-lite',
                'NAME' => 'YandexGPT Lite 5',
            ],
            [
                'VALUE' => 'deepseek-v32',
                'NAME' => 'DeepSeek V3.2',
            ],
            [
                'VALUE' => 'qwen3-235b-a22b-fp8',
                'NAME' => 'Qwen3 235B',
            ],
            [
                'VALUE' => 'gpt-oss-120b',
                'NAME' => 'gpt-oss-120b',
            ],
            [
                'VALUE' => 'gpt-oss-20b',
                'NAME' => 'gpt-oss-20b',
            ],
            [
                'VALUE' => 'qwen3.5-35b-a3b-fp8',
                'NAME' => 'Qwen3.5 35B',
            ],
            [
                'VALUE' => 'gemma-3-27b-it',
                'NAME' => 'Gemma 3 27B',
            ],
        ];
    }


    //region Sending
    public function getURL(): string
    {
        return 'https://llm.api.cloud.yandex.net/foundationModels/v1/completion';
    }

    public function getHeaders(): array
    {
        $profile = $this->getProfile();
        return [
            'Content-Type' => 'application/json',
            'Authorization' => "Api-Key {$profile['SETTINGS']['API_KEY']}",
            'x-folder-id' => $profile['SETTINGS']['CATALOG_ID'],
            'x-data-logging-enabled' => false,
        ];
    }

    public function getPostData(array $requestData = []): array
    {
        $postData = $requestData;
        $profile = $this->getProfile();

        if (static::isV2Provider()) {
            $postData['model'] = "gpt://{$profile['SETTINGS']['CATALOG_ID']}/{$profile['MODEL']}";
        } else {
            $branch = $profile['SETTINGS']['BRANCH'] ?? 'latest';
            $postData['modelUri'] = "gpt://{$profile['SETTINGS']['CATALOG_ID']}/{$profile['MODEL']}/{$branch}";
        }

        return $postData;
    }

    public function getRequestBody(array $params = []): array
    {
        $requestBody = parent::getRequestBody($params);
        $profile = $this->getProfile();
        $model = (string)($profile['MODEL'] ?? '');

        if (array_key_exists('temperature', $requestBody)) {
            $requestBody['temperature'] = self::normalizeTemperatureByModel($model, $requestBody['temperature']);
        }

        if (!static::isV2Provider() && !empty($requestBody['messages']) && is_array($requestBody['messages'])) {
            foreach ($requestBody['messages'] as $key => $message) {
                $requestBody['messages'][$key] = [
                    'role' => $message['role'],
                    'text' => $message['content'],
                ];
            }
        }

        return $requestBody;
    }

    public static function normalizeTemperatureByModel(string $model, mixed $temperature): float
    {
        $value = (float)$temperature;
        if (!in_array($model, self::TEMPERATURE_0_1_MODELS, true)) {
            return $value;
        }

        if ($value > 1.0) {
            return 1.0;
        }

        if ($value < 0.0) {
            return 0.0;
        }

        return $value;
    }
    //endregion Sending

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
                'PROMPT_TOKENS' => (int) ($answer['result']['usage']['inputTextTokens'] ?? 0),
                'COMPLETION_TOKENS' => (int) ($answer['result']['usage']['completionTokens'] ?? 0),
                'TOTAL_TOKENS' => (int) ($answer['result']['usage']['totalTokens'] ?? 0),
            ],
            'success' => true,
        ];

        foreach ($answer['result']['alternatives'] ?? [] as $item) {
            if ($promptSettings['RESULT_SETTINGS']['resultProcessingSettings_resultFormat'] === 'json') {
                $item['message']['text'] = trim($item['message']['text'], '`');
            } elseif ($promptSettings['RESULT_SETTINGS']['resultProcessingSettings_resultFormat'] === 'html') {
                $item['message']['text'] = trim($item['message']['text'], '`');
            }
            if ($item['status'] == 'ALTERNATIVE_STATUS_TRUNCATED_FINAL')
                $parsedAnswer['fields']['ERROR'] =Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_ERROR_LIMIT');
            $parsedAnswer['fields']['RESULT_TEXT'][] = $item['message']['text'];
        }
        $parsedAnswer['fields']['RESULT_TEXT'] = implode(';', $parsedAnswer['fields']['RESULT_TEXT']);

        return $parsedAnswer;
    }
    //endregion Answer
}
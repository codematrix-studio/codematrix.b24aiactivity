<?php

namespace Bestrank\BusinessAiHelper\Connector;

use Bitrix\Main\Web\Json;
use Bitrix\Main\Localization\Loc;

class BotHub extends Connector
{
    public static function getTitle(): string
    {
        return Loc::getMessage('BR_BAH_UI_PROVIDER_TITLE_BOTHUB');
    }

    public static function getName(): string
    {
        return 'BotHub';
    }

    public static function isV2Provider(): bool
    {
        return true;
    }

    public static function getSupportedProtocols(): array
    {
        return ['responses', 'chat_completion'];
    }

    public function getURL(): string
    {
        return "https://bothub.chat/api/v2/openai/v1/chat/completions";
    }

    public function getHeaders(): array
    {
        $profileSettings = $this->getProfileSettings();
        return [
            'Content-Type' => 'application/json',
            'Authorization' => "Api-Key {$profileSettings['API_KEY']}",
        ];
    }

    public function getPostData(array $requestData = []): array
    {
        $profile = $this->getProfile();
        $postData = [
            'model' => $profile['MODEL'],
        ];
        return array_merge($postData, $requestData);
    }

    public function parseAnswer(string $originalAnswer = null, int $status = 0): array
    {
        $answer = Json::decode($originalAnswer); //todo обработчик ошибок

        if ($status !== 200) {
            $errors = array_reduce($answer['errors'], function ($carry, $item) {
                $carry[] = $item['msg'];
                return $carry;
            }, []);
            return [
                'fields' => [
                    'RESULT_TEXT' => $originalAnswer,
                ],
                'error' => implode("\r\n", $errors),
                'success' => false,
            ];
        }
        $parsedAnswer = [
            "fields" => [
                'RESULT_TEXT' => [],
                'PROMPT_TOKENS' => (int) ($answer['usage']['prompt_tokens'] ?? 0),
                'COMPLETION_TOKENS' => (int) ($answer['usage']['completion_tokens'] ?? 0),
                'TOTAL_TOKENS' => (int) ($answer['usage']['total_tokens'] ?? 0),
            ],
            'success' => true,
        ];

        $promptSettings = $this->getPromptSettings();
        foreach ($answer['choices'] ?? [] as $item) {
            if ($promptSettings['RESULT_SETTINGS']['resultProcessingSettings_resultFormat'] === 'json') {
                $item['message']['content'] = trim($item['message']['content'], '`');
            } elseif ($promptSettings['RESULT_SETTINGS']['resultProcessingSettings_resultFormat'] === 'html') {
                $item['message']['content'] = trim($item['message']['content'], '`');
            }
            $parsedAnswer['fields']['RESULT_TEXT'][] = $item['message']['content'];
        }
        $parsedAnswer['fields']['RESULT_TEXT'] = implode(';', $parsedAnswer['fields']['RESULT_TEXT']);

        return $parsedAnswer;
    }

    public function getModelProfileConfig(): array
    {
        return [
            [
                'id' => 'API_KEY',
                'title' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_BOTHUB_API_KEY'),
                'name' => 'API_KEY',
            ]
        ];
    }

    public static function getModelList(): array
    {
        return [
            [
                'VALUE' => 'o3-mini-high',
                'NAME' => 'openai o3-mini-high',
            ],
            [
                'VALUE' => 'o1',
                'NAME' => 'openai o1',
            ],
            [
                'VALUE' => 'sonar-reasoning',
                'NAME' => 'perplexity sonar-reasoning',
            ],
            [
                'VALUE' => 'sonar',
                'NAME' => 'perplexity sonar',
            ],
            [
                'VALUE' => 'r1-1776',
                'NAME' => 'perplexity r1-1776',
            ],
            [
                'VALUE' => 'llama-3.1-sonar-small-128k-chat',
                'NAME' => 'perplexity llama-3.1-sonar-small-128k-chat',
            ],
            [
                'VALUE' => 'llama-3.1-sonar-large-128k-online',
                'NAME' => 'perplexity llama-3.1-sonar-large-128k-online',
            ],
            [
                'VALUE' => 'llama-3.1-sonar-huge-128k-online',
                'NAME' => 'perplexity llama-3.1-sonar-huge-128k-online',
            ],
            [
                'VALUE' => 'llama-3.1-sonar-large-128k-chat',
                'NAME' => 'perplexity llama-3.1-sonar-large-128k-chat',
            ],
            [
                'VALUE' => 'llama-3.1-sonar-small-128k-online',
                'NAME' => 'perplexity llama-3.1-sonar-small-128k-online',
            ]
        ];
    }

    public function getAdditionalSettings(): array
    {
        $protocol = $this->resolveEffectiveProtocol();

        $config = [
            [
                'name' => 'v2_params',
                'title' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_BOTHUB_ADD_SETTINGS'),
                'items' => [
                    $this->buildTemperatureItem(),
                    $this->buildReasoningItem(),
                    $this->buildMaxOutputTokensItem(),
                ],
            ],
            $this->buildStructuredOutputGroup(),
        ];

        $this->filterItemsByProtocol($config, $protocol);

        return $config;
    }
}
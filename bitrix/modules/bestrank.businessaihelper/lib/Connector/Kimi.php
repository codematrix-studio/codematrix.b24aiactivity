<?php

namespace Bestrank\BusinessAiHelper\Connector;

use Bitrix\Main\Localization\Loc;

class Kimi extends Connector
{
    public static function getTitle(): string
    {
        return Loc::getMessage('BR_BAH_UI_PROVIDER_TITLE_KIMI');
    }

    public static function getName(): string
    {
        return 'Kimi';
    }

    public static function getSupportedProtocols(): array
    {
        return ['chat_completion'];
    }

    public function getURL(): string
    {
        return 'https://api.moonshot.cn/v1/chat/completions';
    }

    public function getHeaders(): array
    {
        $profile = $this->getProfile();

        return [
            'Content-Type' => 'application/json',
            'Authorization' => "Bearer {$profile['SETTINGS']['API_KEY']}",
        ];
    }

    public function getPostData(array $requestData = []): array
    {
        $profile = $this->getProfile();
        $postData = $requestData;
        $postData['model'] = $profile['MODEL'];

        if (!empty($postData['completionOptions']['temperature'])) {
            $postData['temperature'] = (float)$postData['completionOptions']['temperature'];
        }

        if (!empty($postData['completionOptions']['max_tokens'])) {
            $postData['max_tokens'] = (int)$postData['completionOptions']['max_tokens'];
        }

        unset($postData['completionOptions']);

        return $postData;
    }

    public function getModelProfileConfig(): array
    {
        return [
            [
                'id' => 'API_KEY',
                'title' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_API_KEY'),
                'name' => 'API_KEY',
                'hint' => '<a target="_blank" href="https://platform.moonshot.ai/console/api-keys">'
                    . Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_API_KEY') . '</a>',
            ],
        ];
    }

    public function getAdditionalSettings(): array
    {
        return [
            [
                'name' => 'completionOptions',
                'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_COMPLETION_OPTIONS'),
                'items' => [
                    [
                        'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_TEMPERATURE'),
                        'name' => 'temperature',
                        'type' => 'number',
                        'hint' => Loc::getMessage('BR_BAH_ADD_SETTINGS_TEMPERATURE_HINT'),
                        'default' => 0.3,
                    ],
                    [
                        'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_MAX_TOKENS'),
                        'name' => 'max_tokens',
                        'type' => 'number',
                        'hint' => Loc::getMessage('BR_BAH_ADD_SETTINGS_MAX_TOKENS_HINT'),
                        'default' => 2000,
                    ],
                ],
            ],
            [
                'name' => 'response_format',
                'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_STRUCTURED_OUTPUT'),
                'items' => [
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
                            ],
                        ],
                    ],
                    [
                        'name' => 'json_schema',
                        'title' => Loc::getMessage('BR_BAH_ADD_SETTINGS_STRUCTURED_OUTPUT_2'),
                        'type' => 'text',
                    ],
                ],
            ],
        ];
    }

    public static function getModelList(): array
    {
        return [
            ['VALUE' => 'moonshot-v1-8k', 'NAME' => 'Moonshot v1 8k'],
            ['VALUE' => 'moonshot-v1-32k', 'NAME' => 'Moonshot v1 32k'],
            ['VALUE' => 'moonshot-v1-128k', 'NAME' => 'Moonshot v1 128k'],
            ['VALUE' => 'kimi-k2-0711-preview', 'NAME' => 'Kimi K2 Preview'],
        ];
    }
}

<?php

namespace Bestrank\BusinessAiHelper\Connector;

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Web\Json;

class YandexQwen3 extends Connector
{
    public static function getTitle(): string
    {
        return Loc::getMessage('BR_BAH_UI_PROVIDER_TITLE_YANDEX_QWEN3');
    }

    public static function getName(): string
    {
        return 'YandexQwen3';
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
                    . Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_API_KEY') . '</a>',
            ],
            [
                'id' => 'CATALOG_ID',
                'title' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_CATALOG_ID'),
                'name' => 'CATALOG_ID',
                'hint' => '<a target="_blank" href="https://yandex.cloud/ru/docs/foundation-models/quickstart/yandexgpt">'
                    . Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_CATALOG_ID_HINT') . '</a>',
            ]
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
        ];

        $this->filterItemsByProtocol($config, $protocol);

        return $config;
    }

    public function getParametersRestrictions(): array
    {
        return [
            'SETTINGS___temperature' => [
                'type' => 'number',
                'min' => 0,
                'max' => 1,
            ],
        ];
    }

    public static function getModelList(): array
    {
        return [
            [
                'VALUE' => 'qwen3-235b-a22b-fp8',
                'NAME' => 'Qwen3 235B',
            ],
            /*До лучших времен модель в яндексе с размышлениями пока недоступна*/
//            [
//                'VALUE' => 'qwen3-235b-a22b-thinking-2507',
//                'NAME' => 'Qwen3 235B Thinking',
//            ],

        ];
    }


    //region Sending
    public function getURL(): string
    {
        return 'https://llm.api.cloud.yandex.net/v1/chat/completions';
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
        $postData['model'] = "gpt://{$profile['SETTINGS']['CATALOG_ID']}/{$profile['MODEL']}/latest";

        return $postData;
    }
    //endregion Sending

}
<?php

namespace Bestrank\BusinessAiHelper\Connector;

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Web\Json;

class YandexSearch extends Connector
{
    public static function getTitle(): string
    {
        return Loc::getMessage('BR_BAH_UI_PROVIDER_TITLE_YANDEX_SEARCH');
    }

    public static function getName(): string
    {
        return 'YandexSearch';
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

    public function getSettingsMessages(): array
    {
        return [
            [
                "role" => "user",
                "field" => "content",
            ],
        ];
    }

    public function getAdditionalSettings(): array
    {
        return [
            [
                "title" => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_RELEVANT_DOCUMENTS'),
                "items" => [
                    [
                        "title" => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_RELEVANT_DOCUMENTS_TYPE'),
                        'type' => 'list',
                        'name' => 'type',
                        'data' => [
                            'items' => [
                                [
                                    'VALUE' => '',
                                    'NAME' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_RELEVANT_DOCUMENTS_NO'),
                                ],
                                [
                                    'VALUE' => 'site',
                                    'NAME' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_RELEVANT_DOCUMENTS_SITE'),
                                ],
                                [
                                    'VALUE' => 'host',
                                    'NAME' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_RELEVANT_DOCUMENTS_HOST'),
                    ],
                    [
                                    'VALUE' => 'url',
                                    'NAME' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_RELEVANT_DOCUMENTS_URL'),
                                ],
                            ],
                        ],
                    ],
                    [
                        "title" => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_RELEVANT_DOCUMENTS'),
                        'hint' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_RELEVANT_DOCUMENTS_EXAMPLE').' <a target="_blank" href="https://yandex.cloud/ru/docs/search-api/concepts/generative-response#parametry-zaprosa">'.Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_RELEVANT_DOCUMENTS_LINK') .'</a>',
                        'name' => 'restrict',
                        'type' => 'text',
                    ],
                ],
            ],
        ];
    }

    public static function getModelList(): array
    {
        return [
            [
                'VALUE' => 'yandex-search-api',
                'NAME' => 'Yandex Search API',
            ]
        ];
    }

    public function getPromptMessagesMap(): array
    {
        return [
            ['name' => 'messages_user'],
        ];
    }

    //region Sending
    public function getURL(): string
    {
        $profile = $this->getProfile();
        return "https://searchapi.api.cloud.yandex.net/v2/gen/search";
    }

    public function getHeaders(): array
    {
        $profile = $this->getProfile();
        return [
            'Content-Type' => 'application/json',
            'Authorization' => "Api-Key {$profile['SETTINGS']['API_KEY']}",
        ];
    }

    public function getPostData(array $requestData = []): array
    {
        $promptSettings = $this->getPromptSettings();
        $addSettings = $promptSettings['ADD_SETTINGS'];
        if ($addSettings['type']) {
            if ($addSettings['restrict'])
                $addSettingsResult[$addSettings['type']][$addSettings['type']] = explode(',', $addSettings['restrict']);
            else
                $addSettingsResult[$addSettings['type']][$addSettings['type']] = [];
        }
        $profile = $this->getProfile();
        $addSettingsResult['folder_id'] = $profile['SETTINGS']['CATALOG_ID'];
        unset($requestData['type']);
        unset($requestData['restrict']);
        return array_merge($requestData, $addSettingsResult);
    }

    public function getRequestBody(array $params = []): array
    {
        $requestBody = parent::getRequestBody($params);
        foreach ($requestBody['messages'] as $key => &$message) {
            if ($message['role'] === 'system') {
                unset($requestBody['messages'][$key]);
            } else if ($message['role'] === 'user') {
                $message['role'] = 'ROLE_USER';
            }
        }
        if ($requestBody['messages'])
            $requestBody['messages'] = array_values($requestBody['messages']);

        return $requestBody;
    }
    //endregion Sending

    //region Answer
    public function parseAnswer(string $originalAnswer = null, int $status = 0): array
    {
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($originalAnswer);
        if ($xml !== false) {
            $errorStr = (string)$xml->response->error;
            libxml_clear_errors();
            return [
                'fields' => [
                    'RESULT_TEXT' => $originalAnswer,
                ],
                'error' => $errorStr ?: Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_ERR_PARSE_ANSWER'),
                'success' => false,
            ];
        }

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

        $parsedAnswer= [
            "fields" => [
                'RESULT_TEXT' => $answer[0]['message']['content'] ?? Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_ERR_PARSE_ANSWER'),
            ],
            'success' => true,
        ];
        if ($answer[0]['sources'])
            foreach ($answer[0]['sources'] as $source) {
                $parsedAnswer['fields']['ADDITIONAL_RESULT_TEXT']['Links'][] = $source['url'];
            }

        return $parsedAnswer;
    }
    //endregion Answer

    public function getAdditionalResult(): array
    {
        $config = [
            'Links' => [
                'Name' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_LINKS_TITLE'),
                'Type' => 'string',
                'Multiple' => true
            ]
        ];

        return $config;
    }

    public function getParametersRestrictions(): array
    {
        return [
            'ADD_SETTINGS___restrict' => [
                'type' => 'regexp',
                'expression' => '/^\s*(?:https?:\/\/)?[a-zA-Z0-9](?:[a-zA-Z0-9\-]*[a-zA-Z0-9])?(?:\.[a-zA-Z0-9](?:[a-zA-Z0-9\-]*[a-zA-Z0-9])?)+(?:\/[a-zA-Z0-9_\-\.\~\!\$\&\'\(\)\*\+\,\;\=\:\@\/]*)?(?:\s*,\s*(?:https?:\/\/)?[a-zA-Z0-9](?:[a-zA-Z0-9\-]*[a-zA-Z0-9])?(?:\.[a-zA-Z0-9](?:[a-zA-Z0-9\-]*[a-zA-Z0-9])?)+(?:\/[a-zA-Z0-9_\-\.\~\!\$\&\'\(\)\*\+\,\;\=\:\@\/]*)?){0,30}\s*$/'
            ],
        ];

    }
}
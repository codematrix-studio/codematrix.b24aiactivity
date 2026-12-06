<?php

namespace Bestrank\BusinessAiHelper\Connector;

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Web\Json;

class YandexCls extends Connector
{
    public static function getTitle(): string
    {
        return Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_CLS_TITLE');
    }

    public static function getName(): string
    {
        return 'YandexCls';
    }

    public function getModelProfileConfig(): array
    {
        $config = [
            [
                'id' => 'API_KEY',
                'title' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_API_KEY'),
                'name' => 'API_KEY',
                'hint' => '<a target="_blank" href="https://yandex.cloud/ru/docs/iam/operations/authentication/manage-api-keys#console_1">'
                    .Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_API_KEY_HINT').'</a>',
            ],
            [
                'id' => 'CATALOG_ID',
                'title' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_CATALOG_ID'),
                'name' => 'CATALOG_ID',
                'hint' => '<a target="_blank" href="https://yandex.cloud/ru/docs/foundation-models/quickstart/yandexgpt">'
                    .Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_CATALOG_ID_HINT').'</a>',
            ],
            [
                'id' => 'BRANCH',
                'title' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_BRANCH'),
                'name' => 'BRANCH',
                "type" => "list",
                'hint' => '<a target="_blank" href="https://yandex.cloud/ru/docs/foundation-models/concepts/yandexgpt/models#model-lifecycle">'
                    .Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_BRANCH_HINT').'</a>',
                "data" => [
                    "items" => [
                        [
                            "VALUE" => 'latest',
                            "NAME" => 'Latest',
                        ],
                        [
                            "VALUE" => 'rc',
                            "NAME" => 'Release Candidate',
                        ],
                        [
                            "VALUE" => 'deprecated',
                            "NAME" => 'Deprecated',
                        ],
                    ],
                ],
            ],
        ];
        $profile = $this->getProfile();

        if ($profile['MODEL'] === 'yandexgpt-lite') {
            $config[] = [
                'id' => 'TEXT_CLASSIFICATION_URI',
                'title' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_TEXT_CLASSIFICATION_URI'),
                'name' => 'TEXT_CLASSIFICATION_URI',
                'hint' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_TEXT_CLASSIFICATION_URI_HINT'),
            ];
        }
        return $config;
    }

    public static function getModelList(): array
    {
        return [
            [
                'VALUE' => 'yandexgpt-lite',
                'NAME' => 'YandexGPT Lite',
            ],
            [
                'VALUE' => 'yandexgpt',
                'NAME' => 'YandexGPT Pro',
            ],
        ];
    }


    //region Sending
    public function getURL(): string
    {
        if ($this->isFineTunedModel()) {
            return 'https://llm.api.cloud.yandex.net:443/foundationModels/v1/textClassification';
        }
        return 'https://llm.api.cloud.yandex.net/foundationModels/v1/fewShotTextClassification';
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
        $postData = $requestData;
        $profile = $this->getProfile();
        $branch = $profile['SETTINGS']['BRANCH'] ?? 'latest';

        $postData['modelUri'] = "cls://{$profile['SETTINGS']['CATALOG_ID']}/{$profile['MODEL']}/{$branch}";
        if ($this->isFineTunedModel()) {
            $postData['modelUri'] = $profile['SETTINGS']['TEXT_CLASSIFICATION_URI'];
        }
        return $postData;
    }

    public function getRequestBody(array $params = []): array
    {
        $requestBody = [];
        $promptSettings = $this->getPromptSettings();
        $variableKeys = ['text'];
        if (!$this->isFineTunedModel()) {
            $variableKeys[] = 'taskDescription';
        }
        foreach ($promptSettings['SETTINGS'] as $key => $value) {
            if (empty($value)) {
                continue;
            }
            $value = HTMLToTxt($value);
            $key = explode('_', $key);

            if (in_array($key[1], $variableKeys)) {
                preg_match_all('/#([^#]+)#/', $value, $matches);
                $roleUserParams = array_unique($matches[1]);
                foreach ($roleUserParams as $roleUserParam) {
                    $value = str_replace(
                        '#' . $roleUserParam . '#',
                        $params['PromptParam_' . $roleUserParam] ?? "",
                        $value,
                    );
                }

                $requestBody[$key[1]] = $value;
            }
        }

        return $requestBody;
    }

    public function getPromptMessagesMap(): array
    {
        if ($this->isFineTunedModel()) {
            return [
                [
                    'name' => 'messages_text',
                    'title' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_PROMPT_MSG_MAP_TEXT'),
                ]
            ];
        }
        return [
            [
                'name' => 'messages_taskDescription',
                'title' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_PROMPT_MSG_MAP_TASK_DESCRIPTION'),
            ],
            [
                'name' => 'messages_text',
                'title' => Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_PROMPT_MSG_MAP_TEXT'),
            ],
        ];
    }

    public function getAdditionalSettings(): array
    {
        return [];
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

        usort($answer['predictions'], function($a, $b) {
            return $b['confidence'] <=> $a['confidence'];
        });
        array_walk($answer['predictions'], function(&$item) {
            $item['confidence'] = ((float)$item['confidence']) < 0.001 ? 0 : round($item['confidence'], 6);
        });

        return [
            "fields" => [
                'RESULT_TEXT' => Json::encode($answer['predictions']),
                'PROMPT_TOKENS' => (int) ($answer['inputTokens'] ?? 0),
                'COMPLETION_TOKENS' => (int) ($answer['completionTokens'] ?? 0),
                'TOTAL_TOKENS' => (int) ($answer['totalTokens'] ?? 0),
            ],
            'success' => true,
        ];
    }
    //endregion Answer

    public function isFineTunedModel(): bool
    {
        $profile = $this->getProfile();
        return $profile['MODEL'] === 'yandexgpt-lite' &&
            !empty($profile['SETTINGS']['TEXT_CLASSIFICATION_URI']);
    }
}
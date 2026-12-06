<?php

namespace Bestrank\BusinessAiHelper\Connector;

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\SystemException;
use Bitrix\Main\Web\Json;

class YandexVisionOCR extends Connector
{
    public static function getTitle(): string
    {
        return Loc::getMessage('BR_BAH_UI_PROVIDER_TITLE_YANDEX_VISION_OCR');
    }

    public static function getName(): string
    {
        return 'YandexVisionOCR';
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

    public function getSettingsMessages(): array
    {
        return [];
    }

    public function getAdditionalSettings(): array
    {
        return [];
    }

    public function getHiddenSettings(): array
    {
        return [
            [
                'name' => 'mimeType',
                'type' => 'string',
                'default' => 'image/png'
            ],
            [
                'name' => 'languageCodes',
                'type' => 'array',
                'default' => ["ru", "en"]
            ],
            [
                'name' => 'content',
                'type' => 'string',
                'default' => ''
            ],
        ];
    }

    public function getActivitySettings(): array
    {
        return [
            'model' => [
                'FieldName' => 'model',
                'Name' => Loc::getMessage('BR_BAH_ADD_SETTINGS_OCR_MODEL'),
                'Type' => 'select', //\Bitrix\Bizproc\FieldType::SELECT нужна проверка модуля
                'Options' => [
                    [
                        'VALUE' => 'page',
                        'NAME' => 'page',
                    ],
                    [
                        'VALUE' => 'page-column-sort',
                        'NAME' => 'page-column-sort',
                    ],
                    [
                        'VALUE' => 'handwritten',
                        'NAME' => 'handwritten',
                    ],
                    [
                        'VALUE' => 'table',
                        'NAME' => 'table',
                    ],
                    [
                        'VALUE' => 'markdown',
                        'NAME' => 'Markdown',
                    ],
                    [
                        'VALUE' => 'math-markdown',
                        'NAME' => 'math-markdown',
                    ]
                ],
                'Settings' => [
                    'ShowEmptyValue' => false
                ],
                'Required' => true,
            ]
        ];
    }

    public static function getModelList(): array
    {
        return [

        ];
    }

    public function getPromptMessagesMap(): array
    {
        return [];
    }

    //region Sending
    public function getURL(): string
    {
        return "https://ocr.api.cloud.yandex.net/ocr/v1/recognizeText";
    }

    public function getHeaders(): array
    {
        $profile = $this->getProfile();
        return [
            'Content-Type' => 'application/json',
            'Authorization' => "Api-Key {$profile['SETTINGS']['API_KEY']}",
            'x-folder-id' => $profile['SETTINGS']['CATALOG_ID'],
        ];
    }

    public function getPostData(array $requestData = []): array
    {
        $promptSettings = $this->getPromptSettings();
        $addSettings = $promptSettings['ADD_SETTINGS'] ?? [];
        return array_merge($addSettings, $requestData);
    }

    public function getRequestBody(array $params = []): array
    {
        $hiddenParams = $this->getHiddenSettings();
        foreach ($params as $parmName => $parmValue) {
            if ($parmName=='Sources')
                foreach ($parmValue as $source) {
                    foreach ($hiddenParams as $hiddenParam) {
                        $requestBody[$hiddenParam['name']] = $source[$hiddenParam['name']] ?? $hiddenParam['default'];
                    }
                }
            else
                $requestBody[$parmName] = $parmValue;
        }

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

        $parsedAnswer = [
            "fields" => [
                'RESULT_TEXT' => $answer['result']['textAnnotation']['fullText'] ?? Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_ERR_PARSE_ANSWER'),
            ],
            'success' => true,
        ];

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
        if ($fileInfo['size'] > 10 * 1024 * 1024) {
            $error = Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_SIZE_ERROR', ['#SIZE#' => ($fileInfo['size'] / 1024) / 1024]);
            return false;
        }
        if ($fileInfo['height'] * $fileInfo['width'] > 20000000) {
            $error = Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_DIMENSION_ERROR', ['#HEIGHT#' => $fileInfo['height'], '#WIDTH#' => $fileInfo['width']]);
            return false;
        }
        return true;
    }

    public function prepareImagesToSend(array $filesInfo): array
    {
        $result = [];
        foreach ($filesInfo as $fileInfo) {
            if (($fileContent = file_get_contents($fileInfo['path'])) !== false) {
                $result[] = [
                    'content' => base64_encode($fileContent),
                    'mimeType' => $fileInfo['file_type'],
                ];
            } else
                throw new SystemException(Loc::getMessage('BAH_PI_FILE_NOT_FOUND_ERROR'));
        }
        return $result;
    }

}
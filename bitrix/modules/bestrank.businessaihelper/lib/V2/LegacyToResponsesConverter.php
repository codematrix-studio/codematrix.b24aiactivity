<?php

namespace Bestrank\BusinessAiHelper\V2;

use Bestrank\BusinessAiHelper\Helpers\ResponsesInputNormalizer;
use Bitrix\Main\ArgumentException;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\SystemException;
use Bitrix\Main\Web\Json;

Loc::loadMessages(__DIR__ . '/Request.php');

/**
 * Конвертация legacy-формата (Completions / старый Yandex) в тело Responses API.
 * В будущем можно заменить на конвертер «уже новый формат в БД» или комбинированный.
 */
class LegacyToResponsesConverter implements RequestPayloadConverterInterface
{
    public function convert(string $requestTextJson, array $context = []): array
    {
        try {
            $data = Json::decode($requestTextJson);
        } catch (ArgumentException|\Throwable) {
            throw new SystemException(Loc::getMessage('BR_BAH_V2_ERROR_REQUEST_TEXT_JSON'));
        }

        if (!is_array($data)) {
            throw new SystemException(Loc::getMessage('BR_BAH_V2_ERROR_REQUEST_TEXT_JSON'));
        }

        if ($this->isNewFormatPayload($data)) {
            return ResponsesInputNormalizer::normalizePayload($data);
        }

        return ResponsesInputNormalizer::normalizePayload($this->convertLegacy($data, $context));
    }

    /**
     * Уже сохранённый формат Responses: есть model и input, нет типичных legacy-ключей.
     */
    private function isNewFormatPayload(array $data): bool
    {
        if (!isset($data['model'], $data['input']) || !is_array($data['input'])) {
            return false;
        }
        // Явные признаки старого Yandex-тела в том же JSON
        if (isset($data['modelUri'])) {
            return false;
        }
        if (isset($data['messages']) && is_array($data['messages'])) {
            return false;
        }

        return true;
    }

    private function convertLegacy(array $data, array $context = []): array
    {
        $out = [];


        if ($context['PROVIDER'] === 'YandexQwen3') {
            unset($data['json_schema']);
        } elseif ($context['PROVIDER'] === 'Yandex') {
            unset($data['response_format']);
        }

        if (!empty($data['modelUri'])) {
            $out['model'] = $data['modelUri'];
        } elseif (!empty($data['model'])) {
            $out['model'] = $data['model'];
        }

        $input = [];
        if (!empty($data['messages']) && is_array($data['messages'])) {
            foreach ($data['messages'] as $message) {
                if (!is_array($message)) {
                    continue;
                }
                $role = (string)($message['role'] ?? 'user');
                $content = $message['content'] ?? $message['text'] ?? '';
                if (is_array($content)) {
                    $content = Json::encode($content);
                }
                $input[] = [
                    'role' => $role,
                    'content' => (string)$content,
                ];
            }
        }
        $out['input'] = $input;

        $co = $data['completionOptions'] ?? [];
        if (is_array($co)) {
            if (array_key_exists('temperature', $co)) {
                $out['temperature'] = (float)$co['temperature'];
            }
            if (isset($co['maxTokens'])) {
                $out['max_output_tokens'] = (int)$co['maxTokens'];
            }
        }

        if (isset($data['max_tokens'])) {
            $out['max_output_tokens'] = (int)$data['max_tokens'];
        }
        if (isset($data['max_output_tokens'])) {
            $out['max_output_tokens'] = (int)$data['max_output_tokens'];
        }

        if (!empty($data['json_schema']) && is_array($data['json_schema'])) {
            $out['text'] = $this->mapJsonSchemaToTextFormat($data['json_schema']);
        } elseif (!empty($data['json_object']) && $data['json_object'] === true) {
            $out['text'] = [
                'format' => [
                    'type' => 'json_object',
                ],
            ];
        }

        if (array_key_exists('background', $data)) {
            $out['background'] = (bool)$data['background'];
        }

        // OpenAI-style response_format из add_settings промпта (если попал в REQUEST_TEXT плоским ключом)
        if (!isset($out['text']) && !empty($data['response_format']) && is_array($data['response_format'])) {
            $textFromResponseFormat = $this->mapResponseFormatToTextFormat($data['response_format']);
            if ($textFromResponseFormat !== null) {
                $out['text'] = $textFromResponseFormat;
            }
        }

        return $out;
    }

    private function mapJsonSchemaToTextFormat(array $jsonSchemaBlock): array
    {
        $schema = $jsonSchemaBlock['schema'] ?? $jsonSchemaBlock;
        $name = (string)($jsonSchemaBlock['name'] ?? '');
        if ($name === '') {
            $name = 'response_schema';
        }
        if (is_array($schema)) {
            $title = $schema['title'] ?? null;
            if (is_string($title) && $title !== '') {
                $name = $this->slugifySchemaName($title);
            }
        }

        return [
            'format' => [
                'type' => 'json_schema',
                'name' => $name,
                'schema' => $schema,
            ],
        ];
    }

    private function mapResponseFormatToTextFormat(array $responseFormat): ?array
    {
        // Вариант: {"response_format":{"json_schema": {...}}}
        if (!empty($responseFormat['json_schema']) && is_array($responseFormat['json_schema'])) {
            return $this->mapJsonSchemaToTextFormat($responseFormat['json_schema']);
        }

        // Вариант: {"response_format":{"type":"json_schema","name":"...","schema":{...}}}
        if (($responseFormat['type'] ?? null) === 'json_schema' && !empty($responseFormat['schema']) && is_array($responseFormat['schema'])) {
            return $this->mapJsonSchemaToTextFormat($responseFormat);
        }

        // Вариант: {"response_format":{"type":"json_object"}} или {"response_format":{"json_object":true}}
        if (($responseFormat['type'] ?? null) === 'json_object' || (!empty($responseFormat['json_object']) && $responseFormat['json_object'] === true)) {
            return [
                'format' => [
                    'type' => 'json_object',
                ],
            ];
        }

        // Вариант: {"response_format":{"type":"text"}} (или любой уже валидный формат)
        if (!empty($responseFormat['type']) && is_string($responseFormat['type'])) {
            return [
                'format' => $responseFormat,
            ];
        }

        return null;
    }

    private function slugifySchemaName(string $title): string
    {
        $s = preg_replace('/[^a-zA-Z0-9_]+/', '_', $title);
        $s = trim((string)$s, '_');
        if ($s === '') {
            return 'response_schema';
        }

        return $s;
    }
}
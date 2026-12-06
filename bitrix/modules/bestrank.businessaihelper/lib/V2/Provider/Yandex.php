<?php

namespace Bestrank\BusinessAiHelper\V2\Provider;

class Yandex extends AbstractProvider
{
    public function getResponsesUrl(): string
    {
        return 'https://ai.api.cloud.yandex.net/v1/responses';
    }

    public function getHeaders(): array
    {
        $settings = $this->profileRow['SETTINGS'] ?? [];
        $apiKey = (string)($settings['API_KEY'] ?? '');
        $folderId = (string)($settings['CATALOG_ID'] ?? '');

        return [
            'Content-Type' => 'application/json',
            'Authorization' => 'Api-Key ' . $apiKey,
            'x-folder-id' => $folderId,
        ];
    }
}

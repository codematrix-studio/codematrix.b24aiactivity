<?php

namespace Bestrank\BusinessAiHelper\V2\Provider;

class BotHub extends AbstractProvider
{
    public function getResponsesUrl(): string
    {
        return 'https://bothub.chat/api/v2/openai/v1/responses';
    }

    public function getHeaders(): array
    {
        $settings = $this->profileRow['SETTINGS'] ?? [];
        $apiKey = (string)($settings['API_KEY'] ?? '');

        return [
            'Content-Type' => 'application/json',
            'Authorization' => 'Api-Key ' . $apiKey,
        ];
    }
}

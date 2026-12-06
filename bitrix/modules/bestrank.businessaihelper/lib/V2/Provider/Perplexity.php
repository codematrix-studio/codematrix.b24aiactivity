<?php

namespace Bestrank\BusinessAiHelper\V2\Provider;

class Perplexity extends AbstractProvider
{
    public function getResponsesUrl(): string
    {
        return 'https://api.perplexity.ai/v1/responses';
    }

    public function getHeaders(): array
    {
        $settings = $this->profileRow['SETTINGS'] ?? [];
        $apiKey = (string)($settings['API_KEY'] ?? '');

        return [
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . $apiKey,
        ];
    }
}

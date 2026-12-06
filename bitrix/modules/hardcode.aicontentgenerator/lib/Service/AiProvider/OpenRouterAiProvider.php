<?php

namespace Hardcode\AiContentGenerator\Service\AiProvider;

use Hardcode\AiContentGenerator\Service\OpenRouterService;

class OpenRouterAiProvider extends AbstractAiProvider
{
    public function getId(): string
    {
        return 'openrouter';
    }

    protected function providerLabel(): string
    {
        return 'OpenRouter';
    }

    protected function getDefaultBaseUrl(): string
    {
        return 'https://openrouter.ai/api/v1';
    }

    public function validateKey(?string $apiKey = null): bool
    {
        OpenRouterService::validateKey($apiKey);

        return true;
    }

    public function getModels(): array
    {
        return OpenRouterService::getModels();
    }

    public function getBalance(?string $apiKey = null): ?array
    {
        return OpenRouterService::getAccountBalance($apiKey);
    }

    public function generateText(string $model, string $prompt, array $context, array $options = []): array
    {
        return OpenRouterService::generateText($model, $prompt, $context, $options);
    }

    public function estimateGenerationCost(
        string $model,
        string $prompt,
        array $context,
        string $generationType,
        bool $htmlFormat,
        int $productCount
    ): array {
        $estimate = OpenRouterService::estimateGenerationCost(
            $model,
            $prompt,
            $context,
            $generationType,
            $htmlFormat,
            false,
            $productCount
        );
        $estimate['provider'] = $this->getId();

        return $estimate;
    }
}

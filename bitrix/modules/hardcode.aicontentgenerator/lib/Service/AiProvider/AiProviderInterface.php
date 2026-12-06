<?php

namespace Hardcode\AiContentGenerator\Service\AiProvider;

interface AiProviderInterface
{
    public function getId(): string;

    public function getLabel(): string;

    public function isConfigured(): bool;

    public function validateKey(?string $apiKey = null): bool;

    /**
     * @return array<int, array{id: string, label: string}>
     */
    public function getModels(): array;

    /**
     * @return array<string, mixed>|null
     */
    public function getBalance(?string $apiKey = null): ?array;

    /**
     * @param array<string, mixed> $context
     * @param array<string, mixed> $options temperature, maxTokens, htmlFormat
     * @return array{content: string, tokens: int, raw: mixed}
     */
    public function generateText(string $model, string $prompt, array $context, array $options = []): array;

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function estimateGenerationCost(
        string $model,
        string $prompt,
        array $context,
        string $generationType,
        bool $htmlFormat,
        int $productCount
    ): array;

    public function supportsTemperature(): bool;

    public function supportsMaxTokens(): bool;

    /**
     * @return array<string, mixed>
     */
    public function getSettingsState(): array;
}

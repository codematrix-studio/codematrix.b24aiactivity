<?php

namespace Bestrank\BusinessAiHelper\V2\Provider;

/**
 * Провайдер HTTP для Responses API.
 */
interface ProviderInterface
{
    public function getResponsesUrl(): string;

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array;

    /**
     * POST создание ответа.
     *
     * @return array Декодированное тело JSON
     */
    public function postResponses(array $payload): array;

    /**
     * GET статуса операции / ответа по идентификатору.
     *
     * @return array Декодированное тело JSON
     */
    public function getResponseById(string $operationId): array;
}

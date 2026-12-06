<?php

namespace Bestrank\BusinessAiHelper\V2;

/**
 * Преобразование тела запроса из HistoryTable.REQUEST_TEXT в формат Responses API.
 */
interface RequestPayloadConverterInterface
{
    /**
     * @param string $requestTextJson Сырой JSON из поля REQUEST_TEXT
     * @param array $context Контекст (например PROVIDER, MODEL_ID) — для будущих веток конвертации
     * @return array Ассоциативный массив тела POST для /v1/responses (model, input, опции, background и т.д.)
     */
    public function convert(string $requestTextJson, array $context = []): array;
}

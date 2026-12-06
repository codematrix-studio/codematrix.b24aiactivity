<?php

namespace Bestrank\BusinessAiHelper\V2;

use Bestrank\BusinessAiHelper\Helpers\Options;
use Bestrank\BusinessAiHelper\Helpers\ResponsesInputNormalizer;
use Bestrank\BusinessAiHelper\Model\HistoryTable;
use Bestrank\BusinessAiHelper\Model\ModelProfileTable;
use Bestrank\BusinessAiHelper\Request\Request as CoreRequest;
use Bestrank\BusinessAiHelper\V2\Provider\ProviderInterface;
use Bestrank\BusinessAiHelper\V2\Provider\Registry;
use Bitrix\Main\Event;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\SystemException;
use Bitrix\Main\Web\Json;

Loc::loadMessages(__FILE__);

/**
 * Обработка отправки через Responses API (ускорение через addBackgroundJob на стороне CoreRequest).
 */
class Request
{
    private const POLL_KEY = 'responses_poll';

    /** Служебный счётчик в ADDITIONAL_RESULT_TEXT: сколько раз уже запланирован следующий запуск агента. */
    private const AGENT_RESCHEDULE_KEY = 'responses_agent_reschedule_count';

    /**
     * Максимум перезапусков агента (после первого запуска); при превышении — ошибка и завершение с событием.
     */
    private const MAX_AGENT_RESCHEDULES = 60;

    private const POLL_MAX_ATTEMPTS = 2;

    private const POLL_SLEEP_SEC = 20;

    /**
     * @return string '' — агент Bitrix будет удалён после выполнения; иначе — новое имя агента (та же строка вызова для повторного запуска).
     */
    public static function process(int $historyId): string
    {
        $historyRow = HistoryTable::query()
            ->where('ID', $historyId)
            ->setSelect(['*'])
            ->fetch();

        if (!$historyRow) {
            return '';
        }

        $modelProfile = ModelProfileTable::query()
            ->where('ID', (int)$historyRow['MODEL_ID'])
            ->setSelect(['*'])
            ->fetch();

        if (!$modelProfile) {
            self::finalizeConfigError(
                $historyId,
                (string)Loc::getMessage('BR_BAH_V2_ERROR_MODEL_PROFILE_NOT_FOUND'),
                $historyRow['ADDITIONAL_RESULT_TEXT'] ?? null,
            );

            return '';
        }

        try {
            $provider = Registry::createFromProfile($modelProfile);
        } catch (SystemException $e) {
            self::finalizeConfigError($historyId, $e->getMessage(), $historyRow['ADDITIONAL_RESULT_TEXT'] ?? null);

            return '';
        }

        try {
            $payload = Json::decode((string)$historyRow['REQUEST_TEXT']);
        } catch (\Throwable) {
            self::finalizeConfigError(
                $historyId,
                (string)Loc::getMessage('BR_BAH_V2_ERROR_REQUEST_TEXT_JSON'),
                $historyRow['ADDITIONAL_RESULT_TEXT'] ?? null,
            );

            return '';
        }

        if (!is_array($payload) || !isset($payload['model'], $payload['input'])) {
            $converter = new LegacyToResponsesConverter();
            try {
                $payload = $converter->convert((string)$historyRow['REQUEST_TEXT'], [
                    'PROVIDER' => $modelProfile['PROVIDER'],
                    'MODEL_ID' => (int)$historyRow['MODEL_ID'],
                ]);
            } catch (SystemException $e) {
                self::finalizeConfigError($historyId, $e->getMessage(), $historyRow['ADDITIONAL_RESULT_TEXT'] ?? null);

                return '';
            }
        }

        $payload = ResponsesInputNormalizer::normalizePayload($payload);

        $storedOperationId = self::readPollOperationId($historyRow['ADDITIONAL_RESULT_TEXT'] ?? null);

        $executionTime = 0.0;
        $data = null;

        try {
            if ($storedOperationId !== null) {
                $t0 = microtime(true);
                $data = $provider->getResponseById($storedOperationId);
                $executionTime += microtime(true) - $t0;
            } else {
                $t0 = microtime(true);
                $data = $provider->postResponses($payload);
                $executionTime += microtime(true) - $t0;
            }
        } catch (\Throwable $e) {
            self::finalizeConfigError(
                $historyId,
                $e->getMessage(),
                $historyRow['ADDITIONAL_RESULT_TEXT'] ?? null,
            );

            return '';
        }

        $operationId = ResponsesAnswerParser::extractOperationId($data) ?? $storedOperationId;
        $attempt = 0;

        while (true) {
            $status = ResponsesAnswerParser::getStatus($data);
            if ($status === '' && ResponsesAnswerParser::extractResultText($data) !== '') {
                $status = 'completed';
            }

            if ($status === 'completed') {
                self::finalizeSuccess(
                    $historyId,
                    $data,
                    $executionTime,
                    $provider,
                    $historyRow['ADDITIONAL_RESULT_TEXT'] ?? null,
                );

                return '';
            }

            if ($status === 'incomplete') {
                $incompleteReason = ResponsesAnswerParser::extractIncompleteReason($data);
                if (ResponsesAnswerParser::extractResultText($data) !== '') {
                    self::finalizeSuccess(
                        $historyId,
                        $data,
                        $executionTime,
                        $provider,
                        $historyRow['ADDITIONAL_RESULT_TEXT'] ?? null,
                        $incompleteReason,
                    );

                    return '';
                }

                self::finalizeApiFailure(
                    $historyId,
                    $data,
                    $executionTime,
                    $provider,
                    $historyRow['ADDITIONAL_RESULT_TEXT'] ?? null,
                    (string)Loc::getMessage('BR_BAH_V2_ERROR_RESPONSE_INCOMPLETE', [
                        '#REASON#' => $incompleteReason !== '' ? $incompleteReason : 'unknown',
                    ]),
                    $incompleteReason,
                );

                return '';
            }

            if (ResponsesAnswerParser::isTerminalStatus($status)) {
                self::finalizeApiFailure(
                    $historyId,
                    $data,
                    $executionTime,
                    $provider,
                    $historyRow['ADDITIONAL_RESULT_TEXT'] ?? null,
                );

                return '';
            }

            if ($operationId === null || $operationId === '') {
                self::finalizeConfigError(
                    $historyId,
                    (string)Loc::getMessage('BR_BAH_V2_ERROR_NO_OPERATION_ID'),
                    $historyRow['ADDITIONAL_RESULT_TEXT'] ?? null,
                );

                return '';
            }

            if ($attempt >= self::POLL_MAX_ATTEMPTS) {
                return self::persistPollStateAndRequestAgentRetry(
                    $historyId,
                    $operationId,
                    $historyRow['ADDITIONAL_RESULT_TEXT'] ?? null,
                    $provider,
                );
            }

            sleep(self::POLL_SLEEP_SEC);
            $attempt++;

            try {
                $t0 = microtime(true);
                $data = $provider->getResponseById($operationId);
                $executionTime += microtime(true) - $t0;
            } catch (\Throwable $e) {
                self::finalizeConfigError(
                    $historyId,
                    $e->getMessage(),
                    $historyRow['ADDITIONAL_RESULT_TEXT'] ?? null,
                );

                return '';
            }
        }
    }

    /**
     * Увеличить счётчик перезапусков агента и вернуть выражение для NAME или завершить с ошибкой при лимите.
     */
    private static function requestAgentRetry(int $historyId, ?string $existingAdditional): string
    {
        $decoded = self::decodeAdditionalJson($existingAdditional);
        $n = (int)($decoded[self::AGENT_RESCHEDULE_KEY] ?? 0);
        if ($n >= self::MAX_AGENT_RESCHEDULES) {
            self::finalizeConfigError(
                $historyId,
                (string)Loc::getMessage('BR_BAH_V2_ERROR_AGENT_MAX_RESCHEDULES', [
                    '#MAX#' => (string)self::MAX_AGENT_RESCHEDULES,
                ]),
                $existingAdditional,
            );

            return '';
        }

        $decoded[self::AGENT_RESCHEDULE_KEY] = $n + 1;
        HistoryTable::update($historyId, [
            'ADDITIONAL_RESULT_TEXT' => Json::encode($decoded),
        ]);

        return CoreRequest::getAgentFunctionName($historyId);
    }

    /**
     * Сохранить operation_id для опроса и запланировать следующий запуск агента (с учётом лимита перезапусков).
     */
    private static function persistPollStateAndRequestAgentRetry(
        int $historyId,
        string $operationId,
        ?string $existingAdditional,
        ProviderInterface $provider,
    ): string {
        $decoded = self::decodeAdditionalJson($existingAdditional);
        $n = (int)($decoded[self::AGENT_RESCHEDULE_KEY] ?? 0);
        if ($n >= self::MAX_AGENT_RESCHEDULES) {
            self::finalizeConfigError(
                $historyId,
                (string)Loc::getMessage('BR_BAH_V2_ERROR_AGENT_MAX_RESCHEDULES', [
                    '#MAX#' => (string)self::MAX_AGENT_RESCHEDULES,
                ]),
                $existingAdditional,
            );

            return '';
        }

        $decoded[self::AGENT_RESCHEDULE_KEY] = $n + 1;
        $decoded[self::POLL_KEY] = ['operation_id' => $operationId];

        HistoryTable::update($historyId, [
            'ADDITIONAL_RESULT_TEXT' => Json::encode($decoded),
            'ENDPOINT' => $provider->getResponsesUrl(),
        ]);

        return CoreRequest::getAgentFunctionName($historyId);
    }

    private static function readPollOperationId(?string $additionalResultText): ?string
    {
        $decoded = self::decodeAdditionalJson($additionalResultText);
        $poll = $decoded[self::POLL_KEY] ?? null;
        if (is_array($poll) && !empty($poll['operation_id'])) {
            return (string)$poll['operation_id'];
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function decodeAdditionalJson(?string $json): array
    {
        if ($json === null || $json === '') {
            return [];
        }
        try {
            $decoded = Json::decode($json);
        } catch (\Throwable) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }

    private static function stripServiceKeysFromAdditional(?string $existingAdditional): ?string
    {
        $decoded = self::decodeAdditionalJson($existingAdditional);
        unset($decoded[self::POLL_KEY], $decoded[self::AGENT_RESCHEDULE_KEY]);
        if ($decoded === []) {
            return null;
        }

        return Json::encode($decoded);
    }

    private static function finalizeSuccess(
        int $historyId,
        array $data,
        float $executionTime,
        ProviderInterface $provider,
        ?string $existingAdditional,
        string $incompleteReason = '',
    ): void {
        $resultText = ResponsesAnswerParser::extractResultText($data);
        [$promptTokens, $completionTokens, $totalTokens] = ResponsesAnswerParser::extractUsage($data);

        $additional = self::decodeAdditionalJson(
            self::stripServiceKeysFromAdditional($existingAdditional),
        );

        $citations = ResponsesAnswerParser::extractCitations($data);
        if ($citations !== []) {
            $additional['citations'] = $citations;
        }

        $thinking = ResponsesAnswerParser::extractThinking($data);
        if ($thinking !== '') {
            $additional['thinking'] = $thinking;
        }

        if ($incompleteReason !== '') {
            $additional['incomplete_reason'] = $incompleteReason;
        }

        $fields = [
            'RESULT_TEXT' => $resultText,
            'PROMPT_TOKENS' => $promptTokens,
            'COMPLETION_TOKENS' => $completionTokens,
            'TOTAL_TOKENS' => $totalTokens,
            'EXECUTION_TIME' => (int)round($executionTime),
            'ENDPOINT' => $provider->getResponsesUrl(),
            'ADDITIONAL_RESULT_TEXT' => $additional !== [] ? Json::encode($additional) : null,
        ];

        $additionalResultText = [];
        if ($citations !== []) {
            $additionalResultText['citations'] = $citations;
        }
        if ($thinking !== '') {
            $additionalResultText['thinking'] = $thinking;
        }
        if ($incompleteReason !== '') {
            $additionalResultText['incompleteReason'] = $incompleteReason;
        }

        $parameters = self::buildEventParameters($historyId, true, $resultText, $additionalResultText);

        HistoryTable::update($historyId, $fields);
        CoreRequest::removeToSend($historyId);

        $event = new Event(Options::getModuleId(), 'OnAfterRequest', $parameters);
        $event->send();
    }

    private static function finalizeApiFailure(
        int $historyId,
        array $data,
        float $executionTime,
        ProviderInterface $provider,
        ?string $existingAdditional,
        string $overrideMessage = '',
        string $incompleteReason = '',
    ): void {
        if ($overrideMessage !== '') {
            $errorText = $overrideMessage;
        } else {
            $errorText = ResponsesAnswerParser::extractErrorMessage($data);
            if ($errorText === '') {
                $errorText = (string)Loc::getMessage('BR_BAH_V2_ERROR_RESPONSE_STATUS', [
                    '#STATUS#' => ResponsesAnswerParser::getStatus($data),
                ]);
            }
        }

        $raw = Json::encode($data);

        $additional = self::decodeAdditionalJson(
            self::stripServiceKeysFromAdditional($existingAdditional),
        );
        if ($incompleteReason !== '') {
            $additional['incomplete_reason'] = $incompleteReason;
        }

        $fields = [
            'RESULT_TEXT' => $raw,
            'EXECUTION_TIME' => (int)round($executionTime),
            'ENDPOINT' => $provider->getResponsesUrl(),
            'ADDITIONAL_RESULT_TEXT' => $additional !== [] ? Json::encode($additional) : null,
        ];

        $additionalResultText = [];
        if ($incompleteReason !== '') {
            $additionalResultText['incompleteReason'] = $incompleteReason;
        }

        $parameters = self::buildEventParameters($historyId, false, $errorText, $additionalResultText);

        HistoryTable::update($historyId, $fields);
        CoreRequest::removeToSend($historyId);

        $event = new Event(Options::getModuleId(), 'OnAfterRequest', $parameters);
        $event->send();
    }

    private static function finalizeConfigError(int $historyId, string $message, ?string $existingAdditional): void
    {
        $fields = [
            'RESULT_TEXT' => $message,
            'ADDITIONAL_RESULT_TEXT' => self::stripServiceKeysFromAdditional($existingAdditional),
        ];

        $parameters = self::buildEventParameters($historyId, false, $message, []);

        HistoryTable::update($historyId, $fields);
        CoreRequest::removeToSend($historyId);

        $event = new Event(Options::getModuleId(), 'OnAfterRequest', $parameters);
        $event->send();
    }

    /**
     * @param array<string, string> $additionalResultText
     */
    private static function buildEventParameters(
        int $historyId,
        bool $statusOk,
        string $result,
        array $additionalResultText,
    ): array {
        return [
            Options::getModuleId(),
            'OnAfterRequest',
            0,
            'id' => $historyId,
            'status' => $statusOk,
            'result' => $result,
            'additionalResultText' => $additionalResultText,
        ];
    }
}

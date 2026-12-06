<?php

namespace Bestrank\BusinessAiHelper\Service;

use Bestrank\BusinessAiHelper\Helpers;
use Bitrix\Main\Diag\Debug;
use Bitrix\Main\Web\HttpClient;

/**
 * Единая точка выхода в облачные сервисы BestRank.
 *
 * Подмешивает в каждый запрос заголовки идентификации портала (см. ClientIdentity)
 * и повторяет запрос при временных сбоях облака, чтобы бизнес-процесс не падал
 * из-за секундной недоступности сервиса.
 */
class CloudRequest
{
    /**
     * Статусы, при которых повтор имеет смысл.
     * 0 — сетевая ошибка/таймаут на стороне HttpClient.
     * Прочие 4xx (400, 401, 403, 404, 413, 415, 422) — постоянные ошибки запроса,
     * повторять их бессмысленно: ответ не изменится, а лимиты портала будут израсходованы.
     */
    public const RETRYABLE_STATUSES = [0, 408, 425, 429, 500, 502, 503, 504];

    private const BACKOFF_FACTOR = 3;
    private const MAX_DELAY = 30;
    private const MAX_RETRY_AFTER = 60;

    /**
     * @param string $url
     * @param array $headers заголовки запроса; заданные явно имеют приоритет над заголовками идентификации
     * @param string $method
     * @param mixed $data
     * @param array $options
     *      requestId     string|null ключ идемпотентности задания (одинаков для всех попыток)
     *      attempts      int         число попыток, по умолчанию из CloudConfig
     *      delay         int         базовая пауза между попытками в секундах, по умолчанию из CloudConfig
     *      socketTimeout int|null
     *      streamTimeout int|null
     * @return array{response: mixed, status: int, attempts: int, isRetryable: bool}
     */
    public static function send(
        string $url,
        array $headers = [],
        string $method = HttpClient::HTTP_GET,
        $data = null,
        array $options = [],
    ): array {
        $attemptsLimit = isset($options['attempts'])
            ? max(1, (int)$options['attempts'])
            : CloudConfig::getRetryAttempts();

        $baseDelay = isset($options['delay'])
            ? max(0, (int)$options['delay'])
            : CloudConfig::getRetryDelay();

        $requestHeaders = $headers + ClientIdentity::getHeaders($options['requestId'] ?? null);

        $attempt = 0;
        do {
            $attempt++;
            $result = self::doRequest($url, $requestHeaders, $method, $data, $options, $attempt);
            $result['attempts'] = $attempt;
            $result['isRetryable'] = self::isRetryableStatus($result['status']);

            if (!$result['isRetryable'] || $attempt >= $attemptsLimit) {
                return $result;
            }

            self::wait($baseDelay, $attempt, $result['retryAfter'] ?? null);
        } while (true);
    }

    public static function isRetryableStatus(int $status): bool
    {
        return $status >= 500 || in_array($status, self::RETRYABLE_STATUSES, true);
    }

    /**
     * @return array{response: mixed, status: int, retryAfter: int|null}
     */
    protected static function doRequest(
        string $url,
        array $headers,
        string $method,
        $data,
        array $options,
        int $attempt,
    ): array {
        $clientOptions = ['headers' => $headers];
        if (isset($options['socketTimeout'])) {
            $clientOptions['socketTimeout'] = (int)$options['socketTimeout'];
        }
        if (isset($options['streamTimeout'])) {
            $clientOptions['streamTimeout'] = (int)$options['streamTimeout'];
        }

        $httpClient = new HttpClient($clientOptions);

        $response = $method === HttpClient::HTTP_POST ? $httpClient->post($url, $data) : $httpClient->get($url);
        $status = (int)$httpClient->getStatus();

        if (!is_string($response) || ($response === '' && $status === 0)) {
            $response = self::formatError($httpClient->getError());
        }

        if (Helpers\Options::getOption('CLOUD_REQUEST_DEBUG')) {
            Debug::writeToFile([
                'send' => [
                    'url' => $url,
                    'headers' => $headers,
                    'method' => $method,
                    'data' => $data,
                    'attempt' => $attempt,
                ],
                'response' => [
                    'result' => $response,
                    'status' => $status,
                ],
            ], date('Y-m-d H:i:s'), '_bestrank_businessaihelper_cloud_request.log');
        }

        return [
            'response' => $response,
            'status' => $status,
            'retryAfter' => self::getRetryAfter($httpClient),
        ];
    }

    /**
     * Пауза перед следующей попыткой: экспоненциальная, с небольшим разбросом,
     * чтобы порталы не били в облако синхронно. Заголовок Retry-After имеет приоритет.
     */
    protected static function wait(int $baseDelay, int $attempt, ?int $retryAfter): void
    {
        if ($retryAfter !== null) {
            $delay = $retryAfter;
        } else {
            $delay = (int)min(self::MAX_DELAY, $baseDelay * self::BACKOFF_FACTOR ** ($attempt - 1));
        }

        if ($delay > 0) {
            sleep($delay);
        }

        usleep(random_int(0, 500) * 1000);
    }

    /**
     * HttpClient::getError() отдаёт массив «код ошибки => сообщение»; дальше по коду
     * ответ ожидается строкой, поэтому приводим сетевую ошибку к тексту.
     */
    protected static function formatError(array $errors): string
    {
        $messages = [];
        foreach ($errors as $code => $message) {
            $messages[] = trim($code . ': ' . $message, ': ');
        }

        return implode('; ', $messages);
    }

    protected static function getRetryAfter(HttpClient $httpClient): ?int
    {
        $retryAfter = trim((string)$httpClient->getHeaders()->get('Retry-After'));

        if ($retryAfter === '' || !ctype_digit($retryAfter)) {
            return null;
        }

        return min(self::MAX_RETRY_AFTER, (int)$retryAfter);
    }
}

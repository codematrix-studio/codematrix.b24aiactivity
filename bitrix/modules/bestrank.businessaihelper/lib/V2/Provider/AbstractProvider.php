<?php

namespace Bestrank\BusinessAiHelper\V2\Provider;

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\SystemException;
use Bitrix\Main\Web\HttpClient;
use Bitrix\Main\Web\Json;

Loc::loadMessages(dirname(__DIR__) . '/Request.php');

abstract class AbstractProvider implements ProviderInterface
{

    public function __construct(
        protected array $profileRow,
    ) {
    }

    abstract public function getResponsesUrl(): string;

    abstract public function getHeaders(): array;

    public function postResponses(array $payload): array
    {
        return $this->requestJson(HttpClient::HTTP_POST, $this->getResponsesUrl(), $payload);
    }

    public function getResponseById(string $operationId): array
    {
        $url = $this->getResponsesUrl() . '/' . rawurlencode($operationId);

        return $this->requestJson(HttpClient::HTTP_GET, $url, null);
    }

    /**
     * @param ?array $payload Для POST — тело; для GET — null
     */
    protected function requestJson(string $method, string $url, ?array $payload): array
    {
        $client = new HttpClient([
            'socketTimeout' => 600,
            'streamTimeout' => 600,
        ]);

        foreach ($this->getHeaders() as $name => $value) {
            $client->setHeader($name, $value);
        }
        
        if ($method === HttpClient::HTTP_GET) {
            $client->get($url);
        } else {
            $body = $payload !== null ? Json::encode($payload) : '';
            $client->post($url, $body);
        }

        $status = $client->getStatus();
        $raw = $client->getResult();

        if ($status < 200 || $status >= 300) {
            $message = Loc::getMessage('BR_BAH_V2_ERROR_HTTP', ['#STATUS#' => (string)$status]);
            $decoded = null;
            try {
                $decoded = Json::decode($raw);
            } catch (\Throwable) {
            }
            if (is_array($decoded)) {
                $apiErr = $decoded['error'] ?? null;
                if (is_array($apiErr) && !empty($apiErr['message'])) {
                    $message .= ': ' . (string)$apiErr['message'];
                } elseif (is_string($apiErr)) {
                    $message .= ': ' . $apiErr;
                } elseif ($raw !== '') {
                    $message .= ': ' . mb_substr($raw, 0, 500);
                }
            } elseif ($raw !== '') {
                $message .= ': ' . mb_substr($raw, 0, 500);
            }

            throw new SystemException($message);
        }

        try {
            $data = Json::decode($raw);
        } catch (\Throwable) {
            throw new SystemException(Loc::getMessage('BR_BAH_V2_ERROR_RESPONSE_JSON'));
        }

        if (!is_array($data)) {
            throw new SystemException(Loc::getMessage('BR_BAH_V2_ERROR_RESPONSE_JSON'));
        }

        return $data;
    }
}
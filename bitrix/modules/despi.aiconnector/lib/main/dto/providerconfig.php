<?php


namespace Despi\Aiconnector\Main\Dto;

use Despi\Aiconnector\Main\Enum\ProviderType;

class ProviderConfig
{
    
    public readonly array $extraHeaders;

    



    public function __construct(
        public readonly ProviderType $type,
        public readonly string $apiKey,
        public readonly string $model,
        public readonly string $endpoint = '',
        public readonly string $proxy = '',
        public readonly int $timeout = 60,
        array $extraHeaders = [],
        public readonly bool $sslVerify = true,
    ) {
        $this->extraHeaders = $extraHeaders;
    }

    


    public function withSslVerify(bool $sslVerify): self
    {
        if ($sslVerify === $this->sslVerify) {
            return $this;
        }

        return new self(
            type: $this->type,
            apiKey: $this->apiKey,
            model: $this->model,
            endpoint: $this->endpoint,
            proxy: $this->proxy,
            timeout: $this->timeout,
            extraHeaders: $this->extraHeaders,
            sslVerify: $sslVerify,
        );
    }

    


    public static function fromArray(array $data): self
    {
        return new self(
            type: ProviderType::from($data['type']),
            apiKey: $data['api_key'],
            model: $data['model'],
            endpoint: $data['endpoint'] ?? '',
            proxy: $data['proxy'] ?? '',
            timeout: $data['timeout'] ?? 60,
            extraHeaders: $data['extra_headers'] ?? [],
            sslVerify: $data['ssl_verify'] ?? true,
        );
    }
}

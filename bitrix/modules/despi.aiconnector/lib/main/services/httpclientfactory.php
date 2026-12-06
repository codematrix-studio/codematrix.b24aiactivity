<?php


namespace Despi\Aiconnector\Main\Services;

use Bitrix\Main\Web\HttpClient;
use Despi\Aiconnector\Main\Dto\ProviderConfig;

class HttpClientFactory
{
    
    private const DEFAULT_OPTIONS = [
        'socketTimeout' => 10,
        'streamTimeout' => 60,
        'redirect' => true,
        'redirectMax' => 5,
        'charset' => 'UTF-8',
    ];

    


    public function create(array $options = []): HttpClient
    {
        return new HttpClient(array_merge(self::DEFAULT_OPTIONS, $options));
    }

    









    public function createForProvider(ProviderConfig $config, ?int $timeoutOverride = null): HttpClient
    {
        $timeout = $timeoutOverride !== null && $timeoutOverride > 0 ? $timeoutOverride : $config->timeout;

        $options = [
            'streamTimeout' => $timeout,
            'redirect' => false,
        ];

        if (!$config->sslVerify) {
            
            $options['disableSslVerification'] = true;
        }

        if ($config->proxy !== '') {
            $this->applyProxyOptions($config->proxy, $options);
        }

        $http = $this->create($options);

        $http->setHeader('Content-Type', 'application/json');
        foreach ($config->extraHeaders as $key => $value) {
            $http->setHeader($key, $value);
        }

        return $http;
    }

    


    private function applyProxyOptions(string $proxy, array &$options): void
    {
        $normalized = str_contains($proxy, '://') ? $proxy : 'http://' . $proxy;
        $parsed = parse_url($normalized);

        if ($parsed === false) {
            return;
        }

        $options['proxyHost'] = $parsed['host'] ?? '';
        if (isset($parsed['port'])) {
            $options['proxyPort'] = $parsed['port'];
        }
        
        if (isset($parsed['user'])) {
            $options['proxyUser'] = rawurldecode($parsed['user']);
        }
        if (isset($parsed['pass'])) {
            $options['proxyPassword'] = rawurldecode($parsed['pass']);
        }
    }
}

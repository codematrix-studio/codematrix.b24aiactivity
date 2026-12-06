<?php


namespace Despi\Aiconnector\Main\Image;

use Bitrix\Main\Web\HttpClient;
use Despi\Aiconnector\Main\Services\HttpClientFactory;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class HttpImageFetcher implements ImageFetcherInterface
{
    
    public const MAX_REDIRECTS = 3;

    
    private const FORBIDDEN_V4 = [
        '0.0.0.0/8',
        '10.0.0.0/8',
        '100.64.0.0/10',
        '127.0.0.0/8',
        '169.254.0.0/16',
        '172.16.0.0/12',
        '192.0.0.0/24',
        '192.0.2.0/24',
        '192.88.99.0/24',
        '192.168.0.0/16',
        '198.18.0.0/15',
        '198.51.100.0/24',
        '203.0.113.0/24',
        '224.0.0.0/4',
        '240.0.0.0/4',
    ];

    
    private const FORBIDDEN_V6 = [
        '::/128',
        '::1/128',
        
        '64:ff9b::/32',
        '100::/64',
        
        '2001::/32',
        '2001:2::/48',
        '2001:10::/28',
        '2001:20::/28',
        '2001:db8::/32',
        '3fff::/20',
        '5f00::/16',
        'fc00::/7',
        'fe80::/10',
        'fec0::/10',
        'ff00::/8',
    ];

    private readonly HttpClientFactory $factory;

    
    private readonly \Closure $resolver;

    


    public function __construct(
        ?HttpClientFactory $factory = null,
        ?\Closure $resolver = null,
    ) {
        $this->factory = $factory ?? new HttpClientFactory();
        $this->resolver = $resolver ?? static fn(string $host): array => self::resolveHost($host);
    }

    public function fetch(string $url, int $maxBytes, int $timeoutSeconds): array
    {
        $current = $url;
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $ip = $this->assertSafeUrl($current);
            $host = self::hostOf($current);
            if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
                
                throw ModuleFileException::fatal(LangMsg::get('HTTP_IMAGE_FETCHER_IPV6_LITERAL_UNSUPPORTED', [
                    '#HOST#' => $host,
                ]));
            }

            $http = $this->createClient($maxBytes, $timeoutSeconds, $ip);
            $body = $http->get($current);
            $status = (int)$http->getStatus();

            if ($body === false) {
                $this->throwTransportError($http, $maxBytes, $host, $ip);
            }

            if ($status >= 300 && $status < 400) {
                $location = self::headerValue($http->getHeaders()->get('Location'));
                if ($location === '') {
                    throw ModuleFileException::fatal(LangMsg::get('HTTP_IMAGE_FETCHER_REDIRECT_INVALID'));
                }
                $current = self::resolveLocation($location, $current);
                continue;
            }

            if ($status === 429 || $status >= 500) {
                throw ModuleFileException::retryable(LangMsg::get('HTTP_IMAGE_FETCHER_HTTP_STATUS', [
                    '#STATUS#' => $status,
                ]));
            }
            if ($status < 200 || $status >= 300) {
                throw ModuleFileException::fatal(LangMsg::get('HTTP_IMAGE_FETCHER_HTTP_STATUS', [
                    '#STATUS#' => $status,
                ]));
            }

            $declared = self::headerValue($http->getHeaders()->get('Content-Length'));
            if (is_numeric($declared) && (int)$declared > $maxBytes) {
                throw self::tooLarge($maxBytes);
            }

            $body = (string)$body;
            if (strlen($body) > $maxBytes) {
                throw self::tooLarge($maxBytes);
            }
            if ($body === '') {
                throw ModuleFileException::fatal(LangMsg::get('HTTP_IMAGE_FETCHER_EMPTY_BODY'));
            }

            return [
                'body' => $body,
                'mime' => strtolower(trim((string)$http->getContentType())),
            ];
        }

        throw ModuleFileException::fatal(LangMsg::get('HTTP_IMAGE_FETCHER_TOO_MANY_REDIRECTS'));
    }

    








    public function assertSafeUrl(string $url): string
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw ModuleFileException::fatal(LangMsg::get('HTTP_IMAGE_FETCHER_URL_INVALID'));
        }

        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if ($scheme !== 'http' && $scheme !== 'https') {
            throw ModuleFileException::fatal(LangMsg::get('HTTP_IMAGE_FETCHER_SCHEME_NOT_ALLOWED'));
        }

        $host = strtolower(trim((string)($parts['host'] ?? ''), '[]'));
        if ($host === '') {
            throw ModuleFileException::fatal(LangMsg::get('HTTP_IMAGE_FETCHER_URL_INVALID'));
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : ($this->resolver)($host);
        if ($ips === []) {
            throw ModuleFileException::retryable(LangMsg::get('HTTP_IMAGE_FETCHER_HOST_UNRESOLVED', [
                '#HOST#' => $host,
            ]));
        }

        foreach ($ips as $ip) {
            if (self::isForbiddenIp($ip)) {
                throw ModuleFileException::fatal(LangMsg::get('HTTP_IMAGE_FETCHER_ADDRESS_FORBIDDEN', [
                    '#HOST#' => $host,
                ]));
            }
        }

        foreach ($ips as $ip) {
            if (!str_contains($ip, ':')) {
                return $ip;
            }
        }

        return $ips[0];
    }

    



    public static function isForbiddenIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return true;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return true;
        }

        $packed = inet_pton($ip);
        if ($packed === false) {
            return true;
        }

        if (strlen($packed) === 4) {
            return self::inAnyCidr($packed, self::FORBIDDEN_V4);
        }

        
        $embedded = self::embeddedIpv4($packed);
        if ($embedded !== null) {
            return self::isForbiddenIp($embedded);
        }

        return self::inAnyCidr($packed, self::FORBIDDEN_V6);
    }

    






    private static function embeddedIpv4(string $packed): ?string
    {
        $forms96 = [
            str_repeat("\0", 10) . "\xff\xff",
            str_repeat("\0", 8) . "\xff\xff\0\0",
            str_repeat("\0", 12),
            "\x00\x64\xff\x9b" . str_repeat("\0", 8),
            "\x00\x64\xff\x9b\x00\x01" . str_repeat("\0", 6),
        ];

        if (in_array(substr($packed, 0, 12), $forms96, true)) {
            $v4 = substr($packed, 12, 4);
        } elseif (substr($packed, 0, 2) === "\x20\x02") {
            $v4 = substr($packed, 2, 4);
        } else {
            return null;
        }

        $text = inet_ntop($v4);

        return $text === false ? '' : $text;
    }

    






    private function createClient(int $maxBytes, int $timeoutSeconds, string $ip): HttpClient
    {
        if (PinnedHttpClient::isSupported()) {
            $http = $this->createPinnedClient(['redirect' => false, 'streamTimeout' => $timeoutSeconds], $ip);
        } else {
            $http = $this->factory->create(['redirect' => false, 'streamTimeout' => $timeoutSeconds]);
        }

        $http->setRedirect(false);
        $http->setTimeout($timeoutSeconds);
        $http->setStreamTimeout($timeoutSeconds);
        $http->setPrivateIp(false);
        $http->setBodyLengthMax($maxBytes + 1);

        return $http;
    }

    





    protected function createPinnedClient(array $options, string $ip): HttpClient
    {
        return (new PinnedHttpClient(array_merge([
            'socketTimeout' => 10,
            'streamTimeout' => 60,
            'redirect' => false,
            'charset' => 'UTF-8',
        ], $options)))->pinAddress($ip);
    }

    






    private function throwTransportError(HttpClient $http, int $maxBytes, string $host, string $ip): never
    {
        $errors = $http->getError();
        $messages = [];
        foreach ($errors as $message) {
            $messages[] = is_scalar($message) ? (string)$message : '';
        }
        $text = implode('; ', $messages);
        $ipv6Only = str_contains($ip, ':');

        if (isset($errors['PRIVATE_IP'])) {
            throw ModuleFileException::fatal(LangMsg::get(
                $ipv6Only ? 'HTTP_IMAGE_FETCHER_IPV6_ONLY_UNSUPPORTED' : 'HTTP_IMAGE_FETCHER_ADDRESS_FORBIDDEN',
                ['#HOST#' => $host],
            ));
        }
        if (stripos($text, 'Maximum content length') !== false) {
            throw self::tooLarge($maxBytes);
        }
        if ($ipv6Only) {
            throw ModuleFileException::retryable(LangMsg::get('HTTP_IMAGE_FETCHER_IPV6_NO_ROUTE', [
                '#HOST#' => $host,
                '#ERROR#' => $text,
            ]));
        }

        throw ModuleFileException::retryable(LangMsg::get('HTTP_IMAGE_FETCHER_NETWORK_ERROR', [
            '#ERROR#' => $text,
        ]));
    }

    
    private static function hostOf(string $url): string
    {
        return strtolower(trim((string)parse_url($url, PHP_URL_HOST), '[]'));
    }

    




    private static function headerValue(array|string|null $value): string
    {
        if (is_array($value)) {
            $value = $value === [] ? '' : (string)reset($value);
        }

        return trim((string)$value);
    }

    private static function tooLarge(int $maxBytes): ModuleFileException
    {
        return ModuleFileException::fatal(LangMsg::get('HTTP_IMAGE_FETCHER_TOO_LARGE', [
            '#MAX#' => $maxBytes,
        ]));
    }

    


    public static function resolveLocation(string $location, string $base): string
    {
        if (preg_match('~^[a-z][a-z0-9+.\-]*:~i', $location) === 1) {
            return $location;
        }

        $parts = parse_url($base);
        $parts = is_array($parts) ? $parts : [];
        $scheme = (string)($parts['scheme'] ?? 'http');
        if (str_starts_with($location, '//')) {
            return $scheme . ':' . $location;
        }

        $host = (string)($parts['host'] ?? '');
        $authority = $scheme . '://' . (str_contains($host, ':') ? '[' . trim($host, '[]') . ']' : $host);
        if (isset($parts['port'])) {
            $authority .= ':' . $parts['port'];
        }

        if (str_starts_with($location, '/')) {
            return $authority . $location;
        }

        $path = (string)($parts['path'] ?? '/');
        $dir = substr($path, 0, (int)strrpos($path, '/') + 1);

        return $authority . ($dir === '' ? '/' : $dir) . $location;
    }

    




    private static function resolveHost(string $host): array
    {
        $ips = [];
        $v4 = @gethostbynamel($host);
        if (is_array($v4)) {
            foreach ($v4 as $ip) {
                $ips[] = (string)$ip;
            }
        }

        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $record) {
                    if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                        $ips[] = $record['ipv6'];
                    }
                }
            }
        }

        return array_values(array_unique($ips));
    }

    


    private static function inAnyCidr(string $packed, array $cidrs): bool
    {
        foreach ($cidrs as $cidr) {
            [$subnet, $bits] = explode('/', $cidr);
            $subnetPacked = inet_pton($subnet);
            if ($subnetPacked === false || strlen($subnetPacked) !== strlen($packed)) {
                continue;
            }
            if (self::prefixMatches($packed, $subnetPacked, (int)$bits)) {
                return true;
            }
        }

        return false;
    }

    private static function prefixMatches(string $a, string $b, int $bits): bool
    {
        $bytes = intdiv($bits, 8);
        if ($bytes > 0 && substr($a, 0, $bytes) !== substr($b, 0, $bytes)) {
            return false;
        }

        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($a[$bytes]) & $mask) === (ord($b[$bytes]) & $mask);
    }
}

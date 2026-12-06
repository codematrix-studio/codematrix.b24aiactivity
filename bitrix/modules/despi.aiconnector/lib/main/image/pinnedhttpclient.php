<?php


namespace Despi\Aiconnector\Main\Image;

use Bitrix\Main\Web\HttpClient;
use Bitrix\Main\Web\IpAddress;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Psr\Http\Message\RequestInterface;

class PinnedHttpClient extends HttpClient
{
    private string $pinnedIp = '';

    private static ?bool $supported = null;

    



    public static function isSupported(): bool
    {
        if (self::$supported === null) {
            $class = new \ReflectionClass(HttpClient::class);
            self::$supported = $class->hasMethod('checkRequest') && $class->hasProperty('effectiveIp');
        }

        return self::$supported;
    }

    



    public function pinAddress(string $ip): static
    {
        $ip = trim($ip, '[] ');
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            throw new \InvalidArgumentException(LangMsg::get('PINNED_HTTP_CLIENT_INVALID_IP', ['#IP#' => $ip]));
        }
        $this->pinnedIp = $ip;

        return $this;
    }

    public function getPinnedAddress(): string
    {
        return $this->pinnedIp;
    }

    



    protected function checkRequest(RequestInterface $request): bool
    {
        if ($this->pinnedIp === '') {
            return parent::checkRequest($request);
        }

        $privateIp = $this->privateIp;
        
        $this->privateIp = true;
        try {
            $ok = parent::checkRequest($request);
        } finally {
            $this->privateIp = $privateIp;
        }

        if ($ok) {
            $this->effectiveIp = new IpAddress(
                str_contains($this->pinnedIp, ':') ? '[' . $this->pinnedIp . ']' : $this->pinnedIp
            );
        }

        return $ok;
    }
}

<?php


namespace Despi\Aiconnector\Main\Provider\OpenAICompatible;

use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class OpenaiCompatibleEndpoint
{
    
    public const CHAT_COMPLETIONS_SUFFIX = '/chat/completions';

    




    public static function url(string $endpoint, string $suffix): string
    {
        [$base, $query] = self::split($endpoint);

        return $base . $suffix . ($query !== '' ? '?' . $query : '');
    }

    





    private static function split(string $endpoint): array
    {
        $endpoint = trim($endpoint);

        $hashPos = strpos($endpoint, '#');
        if ($hashPos !== false) {
            $endpoint = substr($endpoint, 0, $hashPos);
        }

        $query = '';
        $queryPos = strpos($endpoint, '?');
        if ($queryPos !== false) {
            $query = substr($endpoint, $queryPos + 1);
            $endpoint = substr($endpoint, 0, $queryPos);
        }

        $base = rtrim($endpoint, '/');
        $suffixLength = strlen(self::CHAT_COMPLETIONS_SUFFIX);
        if (strlen($base) >= $suffixLength
            && strcasecmp(substr($base, -$suffixLength), self::CHAT_COMPLETIONS_SUFFIX) === 0
        ) {
            $base = rtrim(substr($base, 0, -$suffixLength), '/');
        }

        if ($base === '') {
            throw new \RuntimeException(LangMsg::get('OPENAI_COMPATIBLE_PROVIDER_ENDPOINT_REQUIRED'));
        }

        return [$base, $query];
    }
}

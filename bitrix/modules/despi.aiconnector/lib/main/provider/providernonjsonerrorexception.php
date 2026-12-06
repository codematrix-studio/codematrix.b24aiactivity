<?php


namespace Despi\Aiconnector\Main\Provider;

use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class ProviderNonJsonErrorException extends ProviderException
{
    
    public const BODY_FRAGMENT_MAX_LENGTH = 300;

    


    public function __construct(
        int $httpStatus,
        public readonly string $bodyFragment,
        ProviderErrorScope $scope = ProviderErrorScope::StepFatal,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            $httpStatus,
            $bodyFragment === ''
                ? LangMsg::get('PROVIDER_NON_JSON_ERROR_EXCEPTION_EMPTY')
                : LangMsg::get('PROVIDER_NON_JSON_ERROR_EXCEPTION_BODY', ['#BODY#' => $bodyFragment]),
            $scope,
            $previous,
        );
    }

    


    public static function fromBody(int $httpStatus, string $body, ProviderErrorScope $scope): self
    {
        return new self($httpStatus, self::bodyFragment($body), $scope);
    }

    




    public static function bodyFragment(string $body): string
    {
        $text = preg_replace(['#<(script|style)\b[^>]*>.*?</\1\s*>#is', '#<!--.*?-->#s', '#<[^>]*>#'], ' ', $body) ?? $body;
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5);
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? $text);

        if (mb_strlen($text) <= self::BODY_FRAGMENT_MAX_LENGTH) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, self::BODY_FRAGMENT_MAX_LENGTH)) . '...';
    }
}

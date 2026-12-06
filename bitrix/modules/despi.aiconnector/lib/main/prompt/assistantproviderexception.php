<?php



namespace Despi\Aiconnector\Main\Prompt;

class AssistantProviderException extends \RuntimeException
{
    public const CODE_UNKNOWN_PROVIDER = 'unknown_provider';
    public const CODE_NO_API_KEY = 'no_api_key';
    public const CODE_NO_MODEL = 'no_model';
    public const CODE_PROVIDER_ERROR = 'provider_error';

    



    public function __construct(
        public readonly string $errorCode,
        string $message,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}

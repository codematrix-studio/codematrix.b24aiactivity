<?php



namespace Despi\Aiconnector\Main\Prompt\StepAssistant;

class StepAssistantException extends \RuntimeException
{
    public const CODE_BAD_REQUEST = 'bad_request';
    public const CODE_TIMEOUT = 'timeout';
    public const CODE_PROVIDER_ERROR = 'provider_error';
    public const CODE_EMPTY_RESPONSE = 'empty_response';

    



    public function __construct(
        public readonly string $errorCode,
        string $message,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}

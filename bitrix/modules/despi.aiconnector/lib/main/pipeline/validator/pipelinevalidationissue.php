<?php


namespace Despi\Aiconnector\Main\Pipeline\Validator;

use Despi\Aiconnector\Main\Enum\PipelineValidationCode;
use Despi\Aiconnector\Main\Enum\PipelineValidationSeverity;

class PipelineValidationIssue
{
    public function __construct(
        public readonly PipelineValidationCode $code,
        public readonly int $stepOrder,
        public readonly string $stepName,
        public readonly string $message,
        public readonly ?int $dependsOnOrder = null,
        public readonly ?string $reason = null,
        public readonly PipelineValidationSeverity $severity = PipelineValidationSeverity::Error,
    ) {}

    public function isError(): bool
    {
        return $this->severity === PipelineValidationSeverity::Error;
    }

    


    public function toArray(): array
    {
        return [
            'code' => $this->code->value,
            'step_order' => $this->stepOrder,
            'step_name' => $this->stepName,
            'message' => $this->message,
            'depends_on_order' => $this->dependsOnOrder,
            'reason' => $this->reason,
            'severity' => $this->severity->value,
        ];
    }
}

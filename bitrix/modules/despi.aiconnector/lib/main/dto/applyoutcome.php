<?php


namespace Despi\Aiconnector\Main\Dto;

class ApplyOutcome
{
    public function __construct(
        public readonly bool $success,
        public readonly int $pipelineWriteId,
        public readonly string $appliedValue = '',
        public readonly string $error = '',
    ) {
    }

    public static function ok(int $pipelineWriteId, string $appliedValue): self
    {
        return new self(true, $pipelineWriteId, $appliedValue, '');
    }

    public static function fail(int $pipelineWriteId, string $error): self
    {
        return new self(false, $pipelineWriteId, '', $error);
    }
}

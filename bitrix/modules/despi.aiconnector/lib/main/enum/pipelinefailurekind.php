<?php


namespace Despi\Aiconnector\Main\Enum;

enum PipelineFailureKind: string
{
    case Retryable = 'retryable';
    case StepFatal = 'step_fatal';
    case QueueFatal = 'queue_fatal';
    case DemoLimit = 'demo_limit';
    case EntityMissing = 'entity_missing';
    case ValidationFailed = 'validation_failed';

    
    public static function fromErrorScope(?ProviderErrorScope $scope): self
    {
        return match ($scope) {
            ProviderErrorScope::StepFatal => self::StepFatal,
            ProviderErrorScope::QueueFatal => self::QueueFatal,
            ProviderErrorScope::Retryable, null => self::Retryable,
        };
    }
}

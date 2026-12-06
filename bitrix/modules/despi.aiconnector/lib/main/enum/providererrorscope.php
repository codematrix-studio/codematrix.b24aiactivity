<?php


namespace Despi\Aiconnector\Main\Enum;

enum ProviderErrorScope: string
{
    case Retryable = 'retryable';
    case StepFatal = 'step_fatal';
    case QueueFatal = 'queue_fatal';
}

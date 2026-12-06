<?php


namespace Despi\Aiconnector\Main\Enum;

enum PipelineValidationSeverity: string
{
    case Error = 'error';
    case Warning = 'warning';
}

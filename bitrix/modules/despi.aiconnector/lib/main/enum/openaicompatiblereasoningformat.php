<?php


namespace Despi\Aiconnector\Main\Enum;

enum OpenaiCompatibleReasoningFormat: string
{
    case None = 'none';
    case ReasoningEffort = 'reasoning_effort';
    case ReasoningObject = 'reasoning_object';
    case EnableThinking = 'enable_thinking';
}

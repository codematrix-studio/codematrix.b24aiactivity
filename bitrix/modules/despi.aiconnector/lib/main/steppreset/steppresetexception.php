<?php



namespace Despi\Aiconnector\Main\StepPreset;

final class StepPresetException extends \RuntimeException
{
    public const TYPE_UNSUPPORTED = 'type_unsupported';
    public const NAME_EMPTY = 'name_empty';
    public const LIMIT = 'limit';
    public const NOT_FOUND = 'not_found';

    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}

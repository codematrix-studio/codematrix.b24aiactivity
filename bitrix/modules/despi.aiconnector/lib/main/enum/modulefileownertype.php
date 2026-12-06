<?php


namespace Despi\Aiconnector\Main\Enum;

enum ModuleFileOwnerType: string
{
    case Result = 'result';
    case Snapshot = 'snapshot';
    case Static = 'static';
    case Test = 'test';
    case Pending = 'pending';
}

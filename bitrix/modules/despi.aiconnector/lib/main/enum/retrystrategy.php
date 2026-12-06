<?php


namespace Despi\Aiconnector\Main\Enum;

enum RetryStrategy: string
{
    case Fixed = 'fixed';
    case Exponential = 'exponential';
}

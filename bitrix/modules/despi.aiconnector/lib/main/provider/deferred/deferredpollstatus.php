<?php


namespace Despi\Aiconnector\Main\Provider\Deferred;

enum DeferredPollStatus: string
{
    case Pending = 'pending';
    case Ready = 'ready';
    case TransientError = 'transient_error';
    case Failed = 'failed';
}

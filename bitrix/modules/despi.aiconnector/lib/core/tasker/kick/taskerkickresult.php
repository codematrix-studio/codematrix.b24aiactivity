<?php


namespace Despi\Aiconnector\Core\Tasker\Kick;








enum TaskerKickResult: string
{
    
    case Registered = 'registered';

    
    case Deduped = 'deduped';

    
    case Throttled = 'throttled';
}

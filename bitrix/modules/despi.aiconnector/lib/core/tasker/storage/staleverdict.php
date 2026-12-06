<?php


namespace Despi\Aiconnector\Core\Tasker\Storage;

enum StaleVerdict
{
    
    case Release;

    
    case Reclaim;

    
    case Keep;
}

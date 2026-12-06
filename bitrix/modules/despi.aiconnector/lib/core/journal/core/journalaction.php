<?php


namespace Despi\Aiconnector\Core\Journal\Core;

enum JournalAction: string
{
    case CREATE = 'create';
    case UPDATE = 'update';
    case DELETE = 'delete';
    case OTHER  = 'other';

    





    public static function values(): array
    {
        return array_map(static fn(self $c): string => $c->value, self::cases());
    }
}

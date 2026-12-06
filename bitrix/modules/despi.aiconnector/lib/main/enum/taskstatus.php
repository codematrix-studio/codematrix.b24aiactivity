<?php


namespace Despi\Aiconnector\Main\Enum;

enum TaskStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
    case AwaitingReview = 'awaiting_review';
    case Skipped = 'skipped';
}

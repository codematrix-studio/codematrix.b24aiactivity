<?php


namespace Despi\Aiconnector\Main\Enum;

enum PipelineWriteStatus: string
{
    case PendingReview = 'pending_review';
    case Applied = 'applied';
    case Rejected = 'rejected';
    case RolledBack = 'rolled_back';
}

<?php

namespace App\Enums;

enum IssueReason: string
{
    case Demand = 'demand';
    case InternalUse = 'internal_use';
    case Other = 'other';
}

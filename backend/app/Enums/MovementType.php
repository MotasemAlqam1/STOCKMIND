<?php

namespace App\Enums;

enum MovementType: string
{
    case OpeningBalance = 'opening_balance';
    case Receipt = 'receipt';
    case Issue = 'issue';
    case Transfer = 'transfer';
    case AdjustmentIn = 'adjustment_in';
    case AdjustmentOut = 'adjustment_out';
}

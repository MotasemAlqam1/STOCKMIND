<?php

namespace App\Services\Platform;

use App\Enums\PaymentStatus;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;

class PaymentSummary
{
    public const COLLECTED = [PaymentStatus::Paid->value, PaymentStatus::PartiallyRefunded->value, PaymentStatus::Refunded->value];

    public function byCurrency(Builder $query, bool $monthly = false): array
    {
        $sqlite = $query->getConnection()->getDriverName() === 'sqlite';
        $amount = $sqlite ? $this->sqliteCents('amount') : 'amount';
        $refund = $sqlite ? $this->sqliteCents('refunded_amount') : 'refunded_amount';
        $query->whereIn('status', self::COLLECTED)->whereNotNull('paid_at')
            ->select('currency')->selectRaw("SUM({$amount}) AS gross, SUM({$refund}) AS refunded")
            ->groupBy('currency')->orderBy('currency');
        if ($monthly) {
            $query->selectRaw('SUBSTR(paid_at, 1, 7) AS month')->groupByRaw('SUBSTR(paid_at, 1, 7)')->orderBy('month');
        }

        return $query->toBase()->get()->map(function ($row) use ($monthly, $sqlite) {
            $gross = BigDecimal::of((string) $row->gross)->withPointMovedLeft($sqlite ? 2 : 0)->toScale(2);
            $refunded = BigDecimal::of((string) $row->refunded)->withPointMovedLeft($sqlite ? 2 : 0)->toScale(2);

            return [
                ...($monthly ? ['month' => $row->month] : []),
                'currency' => $row->currency, 'gross' => (string) $gross,
                'refunded' => (string) $refunded, 'net' => (string) $gross->minus($refunded),
            ];
        })->all();
    }

    private function sqliteCents(string $column): string
    {
        // SQLite lacks an exact decimal SUM. Split non-negative, two-place values before summing integer cents.
        $decimal = "CAST({$column} AS TEXT)";
        $dot = "INSTR({$decimal}, '.')";

        return "CAST({$column} AS INTEGER) * 100 + CASE WHEN {$dot} = 0 THEN 0
            ELSE CAST(SUBSTR(SUBSTR({$decimal}, {$dot} + 1) || '00', 1, 2) AS INTEGER) END";
    }
}

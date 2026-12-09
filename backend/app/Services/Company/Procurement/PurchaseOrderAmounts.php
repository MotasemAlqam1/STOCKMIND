<?php

namespace App\Services\Company\Procurement;

use App\Models\PurchaseOrderItem;
use App\Support\Platform\Conflict;
use Brick\Math\BigDecimal;

final class PurchaseOrderAmounts
{
    public static function unitCost(mixed $stored, bool $positive = false): string
    {
        $decimal = (string) $stored;
        if (!preg_match('/\A[0-9]{1,9}(?:\.[0-9]{1,3})?\z/', $decimal)
            || ($positive && !preg_match('/[1-9]/', $decimal))) {
            throw new Conflict('procurement_integrity_conflict', 'A stored unit cost is outside its supported range.');
        }

        return (string) BigDecimal::of($decimal)->toScale(3);
    }

    public static function line(PurchaseOrderItem $item): BigDecimal
    {
        return BigDecimal::of(self::unitCost($item->getRawOriginal('unit_cost')))->multipliedBy($item->ordered_quantity);
    }

    /** @param iterable<PurchaseOrderItem> $items */
    public static function total(iterable $items): string
    {
        $total = BigDecimal::of('0.000');
        foreach ($items as $item) {
            $total = $total->plus(self::line($item));
        }

        return (string) $total;
    }
}

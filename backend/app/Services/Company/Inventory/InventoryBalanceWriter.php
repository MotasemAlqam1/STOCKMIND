<?php

namespace App\Services\Company\Inventory;

use App\Models\{Company, Inventory, StockMovement, User};
use App\Support\Platform\Conflict;
use DateTimeInterface;

class InventoryBalanceWriter
{
    /** The caller owns the company transaction and has already authorized the resources. */
    public function lock(InventoryCommand $command): array
    {
        $balances = [];
        foreach ($command->shelfIds() as $id) {
            $balances[$id] = Inventory::query()->forTenant()->where('part_id', $command->partId)
                ->where('shelf_id', $id)->lockForUpdate()->first();
        }

        return $balances;
    }

    public function snapshots(InventoryCommand $command, array $balances): array
    {
        $source = $command->fromShelfId;
        $destination = $command->toShelfId;
        $sourceBefore = $source === null ? null : ($balances[$source]?->quantity ?? 0);
        $destinationBefore = $destination === null ? null : ($balances[$destination]?->quantity ?? 0);
        $sourceAfter = $sourceBefore === null ? null : $sourceBefore - $command->quantity;
        $destinationAfter = $destinationBefore === null ? null : $destinationBefore + $command->quantity;

        if ($sourceAfter !== null && $sourceAfter < 0) {
            throw new Conflict('inventory_insufficient_stock', 'The source location has insufficient stock.');
        }
        if ($destinationAfter !== null && $destinationAfter > InventoryCommand::MAX_QUANTITY) {
            throw new Conflict('inventory_quantity_limit_exceeded', 'The destination balance would exceed the stock quantity limit.');
        }

        return [
            'source_quantity_before' => $sourceBefore, 'source_quantity_after' => $sourceAfter,
            'destination_quantity_before' => $destinationBefore, 'destination_quantity_after' => $destinationAfter,
        ];
    }

    public function post(Company $company, User $actor, InventoryCommand $command, array $balances, array $snapshots,
        DateTimeInterface $occurredAt, ?int $allocationId = null): StockMovement
    {
        $source = $command->fromShelfId;
        foreach ($balances as $id => $balance) {
            $balance ??= (new Inventory)->forceFill([
                'company_id' => $company->id, 'part_id' => $command->partId, 'shelf_id' => $id,
            ]);
            $balance->forceFill(['quantity' => $id === $source ? $snapshots['source_quantity_after'] : $snapshots['destination_quantity_after']])->save();
        }

        $movement = (new StockMovement)->forceFill([
            ...$snapshots, ...$command->attributes($actor->id), 'company_id' => $company->id,
            'occurred_at' => $occurredAt, 'shipment_allocation_id' => $allocationId,
        ]);
        $movement->save();

        return $movement;
    }
}

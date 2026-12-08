<?php

namespace App\Services\Company\Inventory;

use App\Enums\{IssueReason, MovementType};
use InvalidArgumentException;

final readonly class InventoryCommand
{
    public const MAX_QUANTITY = 4294967295;

    public function __construct(
        public string $key,
        public MovementType $type,
        public int $partId,
        public ?int $fromShelfId,
        public ?int $toShelfId,
        public int $quantity,
        public ?IssueReason $issueReason = null,
        public ?string $notes = null,
    ) {
        if ($quantity < 1 || $quantity > self::MAX_QUANTITY || $fromShelfId === $toShelfId) {
            throw new InvalidArgumentException('A valid quantity and distinct stock endpoints are required.');
        }
    }

    public function attributes(int $actorId): array
    {
        return [
            'idempotency_key' => $this->key,
            'movement_type' => $this->type,
            'part_id' => $this->partId,
            'from_shelf_id' => $this->fromShelfId,
            'to_shelf_id' => $this->toShelfId,
            'quantity' => $this->quantity,
            'issue_reason' => $this->issueReason,
            'notes' => $this->notes,
            'performed_by' => $actorId,
        ];
    }

    /** @return list<int> */
    public function shelfIds(): array
    {
        $ids = array_values(array_unique(array_filter([$this->fromShelfId, $this->toShelfId])));
        sort($ids, SORT_REGULAR);

        return $ids;
    }
}

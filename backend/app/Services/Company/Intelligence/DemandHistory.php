<?php

namespace App\Services\Company\Intelligence;

use App\Enums\{IssueReason, MovementType, UserRole};
use App\Models\{User, Warehouse};
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DemandHistory
{
    public function __construct(private readonly IntelligenceScope $scope) {}

    public function anchors(User $actor, Warehouse $warehouse, array $parts, CarbonImmutable $until): array
    {
        $ledger = $this->ledger($actor, $parts, $until->subDays(360), $until)
            ->join('parts as p', fn ($join) => $join->on('p.id', 'm.part_id')->on('p.company_id', 'm.company_id'))
            ->whereColumn('m.occurred_at', '>=', 'p.created_at')
            ->where('m.occurred_at', '>=', $warehouse->getRawOriginal('created_at'));
        $shelves = $this->scope->shelves($actor, $warehouse, $actor->role !== UserRole::CompanyAdmin);
        $source = (clone $ledger)->whereIn('m.from_shelf_id', clone $shelves);
        $destination = $ledger->whereIn('m.to_shelf_id', $shelves);

        $first = fn (Builder $side) => $side->groupBy('m.part_id')->selectRaw('m.part_id, MIN(m.occurred_at) AS first_touch');

        return DB::query()->fromSub($first($source)->unionAll($first($destination)), 'touches')
            ->groupBy('part_id')->selectRaw('part_id, MIN(first_touch) AS anchor')
            ->pluck('anchor', 'part_id')->all();
    }

    public function daily(User $actor, Warehouse $warehouse, array $parts, CarbonImmutable $from, CarbonImmutable $until, bool $timeline = false): Collection
    {
        $employee = $actor->role !== UserRole::CompanyAdmin;
        $shelves = $this->scope->shelves($actor, $warehouse, $employee);
        $reverse = DB::table('stock_movements as r');
        $mysql = in_array($reverse->getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
        if ($mysql) {
            // MariaDB can otherwise choose a tenant-only lookup for each original issue.
            $reverse->forceIndex('movements_company_reversal_foreign');
        }
        $reverse = $this->visible($reverse, $actor, 'r')
            ->where('r.company_id', $actor->company_id)->whereColumn('r.reversed_movement_id', 'm.id')
            ->where('r.occurred_at', '<', $until)
            ->where(fn (Builder $row) => $row->whereIn('r.from_shelf_id', clone $shelves)->orWhereIn('r.to_shelf_id', clone $shelves))
            ->selectRaw('1');

        $query = $this->ledger($actor, $parts, $from, $until)
            ->where('m.movement_type', MovementType::Issue->value)->where('m.issue_reason', IssueReason::Demand->value)
            ->when($mysql, fn (Builder $query) => $query->whereRaw(
                'BINARY m.movement_type = ? AND BINARY m.issue_reason = ?', [MovementType::Issue->value, IssueReason::Demand->value],
            ))
            ->where(fn (Builder $row) => $row->whereIn('m.from_shelf_id', clone $shelves)
                ->orWhere(fn (Builder $invalid) => $invalid->whereNull('m.from_shelf_id')->whereIn('m.to_shelf_id', $shelves)))
            ->selectRaw('m.part_id, DATE(m.occurred_at) AS day, SUM(m.quantity) AS quantity')
            ->selectRaw('MAX(CASE WHEN m.source_quantity_after = 0 THEN 1 ELSE 0 END) AS depleted');
        $invalid = 'm.from_shelf_id IS NULL OR m.quantity <= 0 OR m.reversed_movement_id IS NOT NULL';
        if ($timeline) {
            $reverse->select([])->selectRaw('DATE(MIN(r.occurred_at))');
            $query->selectRaw("MAX(CASE WHEN $invalid THEN 1 ELSE 0 END) AS incomplete")
                ->selectRaw('MIN(('.$reverse->toSql().')) AS reversed_on', $reverse->getBindings());
        } else {
            $query->selectRaw("MAX(CASE WHEN $invalid OR EXISTS (".$reverse->toSql().') THEN 1 ELSE 0 END) AS incomplete',
                $reverse->getBindings());
        }

        return $query->groupBy('m.part_id')->groupByRaw('DATE(m.occurred_at)')->get()->groupBy('part_id');
    }

    private function ledger(User $actor, array $parts, CarbonImmutable $from, CarbonImmutable $until): Builder
    {
        $range = DB::table('stock_movements as m');
        if (in_array($range->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            // Keep the part and date range indexable even when MariaDB statistics are stale.
            $range->forceIndex('stock_movements_company_id_part_id_occurred_at_index');
        }

        return $this->visible($range, $actor, 'm')
            ->where('m.company_id', $actor->company_id)->whereIn('m.part_id', $parts)
            ->where('m.occurred_at', '>=', $from)->where('m.occurred_at', '<', $until);
    }

    private function visible(Builder $query, User $actor, string $table): Builder
    {
        if ($actor->role !== UserRole::CompanyAdmin) {
            $shelves = $this->scope->shelves($actor, null, true);
            foreach (['from_shelf_id', 'to_shelf_id'] as $side) {
                $column = "$table.$side";
                $query->where(fn (Builder $row) => $row->whereNull($column)->orWhereIn($column, clone $shelves));
            }
        }

        return $query;
    }
}

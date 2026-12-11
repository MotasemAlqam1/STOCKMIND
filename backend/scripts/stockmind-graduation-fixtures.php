<?php

use App\Enums\{IssueReason, MovementType, PurchaseOrderStatus, UserRole};
use App\Models\{Company, User};
use App\Services\Company\Inventory\{InventoryBalanceWriter, InventoryCommand};
use App\Services\Company\Procurement\{ProcurementRevision, PurchaseOrderService, ShipmentConfirmationService, ShipmentService};
use App\Services\TenantSessionCredentials;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Session\{ArraySessionHandler, Store};
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Support\Str;

function graduationDemoFixtures(): void
{
    $vertex = Company::where('email', 'vertex@stockmind-demo.test')->sole();
    $atlas = Company::where('email', 'atlas@stockmind-demo.test')->sole();
    $actor = User::where('email', 'admin.vertex@stockmind-demo.test')->sole();
    $today = CarbonImmutable::now('UTC')->startOfDay();
    $anchor = $today->subDays(101)->setHour(9);
    $insert = static fn (Company $company, string $table, array $fields): int =>
        DB::table($table)->insertGetId(['company_id' => $company->id, ...$fields]);

    $main = $insert($vertex, 'warehouses', ['name' => 'Amman Central', 'code' => 'AMM-MAIN', 'address' => 'Amman demo logistics park', 'created_at' => $anchor]);
    $east = $insert($vertex, 'warehouses', ['name' => 'East Distribution', 'code' => 'AMM-EAST', 'address' => 'East Amman demo depot', 'created_at' => $anchor]);
    $atlasWarehouse = $insert($atlas, 'warehouses', ['name' => 'Atlas Service Depot', 'code' => 'ATL-SVC', 'address' => 'Atlas demo service park', 'created_at' => $anchor]);
    $floor = $insert($vertex, 'warehouse_floors', ['warehouse_id' => $main, 'name' => 'Ground', 'floor_number' => 0]);
    $upper = $insert($vertex, 'warehouse_floors', ['warehouse_id' => $main, 'name' => 'Mezzanine', 'floor_number' => 1]);
    $eastFloor = $insert($vertex, 'warehouse_floors', ['warehouse_id' => $east, 'name' => 'Ground', 'floor_number' => 0]);
    $atlasFloor = $insert($atlas, 'warehouse_floors', ['warehouse_id' => $atlasWarehouse, 'name' => 'Ground', 'floor_number' => 0]);
    $pick = $insert($vertex, 'shelves', ['warehouse_floor_id' => $floor, 'code' => 'PICK-A01']);
    $bulk = $insert($vertex, 'shelves', ['warehouse_floor_id' => $upper, 'code' => 'BULK-B02']);
    $insert($vertex, 'shelves', ['warehouse_floor_id' => $eastFloor, 'code' => 'EAST-A01']);
    $insert($atlas, 'shelves', ['warehouse_floor_id' => $atlasFloor, 'code' => 'SERVICE-A01']);

    foreach ([
        ['manager', 'Lina Haddad', UserRole::WarehouseManager],
        ['operator', 'Omar Nasser', UserRole::WarehouseEmployee],
        ['buyer', 'Maya Khalil', UserRole::PurchasingOfficer],
    ] as [$login, $name, $role]) {
        $employee = User::factory()->forCompany($vertex, $role)->create([
            'name' => $name, 'email' => $login.'.vertex@stockmind-demo.test', 'password' => config('stockmind_seed.demo_password'),
        ]);
        $insert($vertex, 'warehouse_users', ['warehouse_id' => $main, 'user_id' => $employee->id, 'assigned_by' => $actor->id]);
    }

    $brakes = $insert($vertex, 'categories', ['name' => 'Braking']);
    $service = $insert($vertex, 'categories', ['name' => 'Filters and service']);
    $parts = [];
    foreach ([
        ['BRK-204', 'Ceramic front brake pad set', $brakes, $anchor],
        ['OIL-108', 'Spin-on oil filter', $service, $anchor],
        ['DRM-030', 'Rear brake drum', $brakes, $anchor],
        ['CAB-022', 'Activated-carbon cabin filter', $service, $anchor],
        ['SPK-710', 'Iridium spark plug', $service, $today->subDays(3)],
    ] as [$sku, $name, $category, $created]) {
        $parts[$sku] = $insert($vertex, 'parts', ['category_id' => $category, 'sku' => $sku, 'name' => $name, 'created_at' => $created]);
    }
    $atlasCategory = $insert($atlas, 'categories', ['name' => 'Electrical']);
    $insert($atlas, 'parts', ['category_id' => $atlasCategory, 'sku' => 'ALT-115', 'name' => '115 A replacement alternator']);

    $local = $insert($vertex, 'suppliers', ['name' => 'Levant Brake and Filter Supply', 'code' => 'LBF', 'phone' => '0000000000']);
    $regional = $insert($vertex, 'suppliers', ['name' => 'Desert Route Components', 'code' => 'DRC', 'phone' => '0000000000']);
    foreach ([
        [$local, 'BRK-204', '19.450', 4, 10],
        [$local, 'CAB-022', '8.250', 3, 24],
        [$regional, 'CAB-022', '7.950', 7, 20],
        [$regional, 'OIL-108', '3.850', 5, 10],
    ] as [$supplier, $sku, $price, $days, $minimum]) {
        $insert($vertex, 'supplier_parts', ['supplier_id' => $supplier, 'part_id' => $parts[$sku], 'unit_cost' => $price,
            'lead_time_days' => $days, 'minimum_order_quantity' => $minimum]);
    }
    foreach ($parts as $sku => $part) {
        $insert($vertex, 'replenishment_settings', ['warehouse_id' => $main, 'part_id' => $part,
            'minimum_stock' => $sku === 'CAB-022' ? 4 : 0, 'safety_stock' => 2, 'target_coverage_days' => 14,
            'preferred_supplier_id' => $sku === 'CAB-022' ? $local : null]);
    }

    app(TenantContext::class)->runFor($actor, function () use ($actor, $vertex, $parts, $pick, $bulk, $main, $local, $anchor, $today): void {
        Company::whereKey($vertex->id)->lockForUpdate()->sole();
        $writer = app(InventoryBalanceWriter::class);
        $post = static function (InventoryCommand $command, CarbonImmutable $date) use ($writer, $vertex, $actor): void {
            $balances = $writer->lock($command);
            $writer->post($vertex, $actor, $command, $balances, $writer->snapshots($command, $balances), $date);
        };
        foreach (['BRK-204' => 200, 'OIL-108' => 45, 'DRM-030' => 18, 'CAB-022' => 100] as $sku => $units) {
            $post(new InventoryCommand((string) Str::uuid(), MovementType::OpeningBalance, $parts[$sku], null, $pick, $units), $anchor);
        }
        for ($day = 100; $day >= 1; $day--) {
            $daily = ['BRK-204' => 2, 'CAB-022' => 1];
            if ($day % 5 === 0) {
                $daily['OIL-108'] = 1;
            }
            foreach ($daily as $sku => $units) {
                $post(new InventoryCommand((string) Str::uuid(), MovementType::Issue, $parts[$sku], $pick, null, $units, IssueReason::Demand),
                    $today->subDays($day)->setHour(11));
            }
        }
        graduationDemoProcurement($actor, $main, $local, $parts['BRK-204'], [$pick, $bulk], $today->addDays(2)->toDateString());
    });
}

function graduationDemoProcurement(User $actor, int $warehouse, int $supplier, int $part, array $shelves, string $delivery): void
{
    $request = Request::create('/');
    $request->setUserResolver(fn () => $actor);
    $request->setLaravelSession(new Store('graduation-demo', new ArraySessionHandler(120)));
    $guard = Auth::guard('web');
    $guard->setUser($actor);
    $request->session()->put($guard->getName(), $actor->id);
    app(TenantSessionCredentials::class)->pin($request, $actor);

    $orders = app(PurchaseOrderService::class);
    $order = $orders->create($request, ['warehouse_id' => $warehouse, 'supplier_id' => $supplier, 'order_number' => 'PO-DEMO-204',
        'expected_delivery_date' => $delivery, 'items' => [['part_id' => $part, 'ordered_quantity' => 20]]]);
    foreach ([PurchaseOrderStatus::PendingApproval, PurchaseOrderStatus::Approved, PurchaseOrderStatus::Ordered] as $state) {
        $order = $orders->transition($request, $order->id, $state, ['revision' => ProcurementRevision::order($order, $order->purchaseOrderItems)]);
    }
    $line = $order->purchaseOrderItems->sole();
    $shipments = app(ShipmentService::class);
    foreach ([['GR-DEMO-204-A', 10, 2, [5, 3]], ['GR-DEMO-204-B', 4, 1, [2, 1]]] as [$number, $gross, $rejected, $allocated]) {
        $shipment = $shipments->create($request, ['purchase_order_id' => $order->id, 'shipment_number' => $number]);
        $shipment = $shipments->inspect($request, $shipment->id, [
            'revision' => ProcurementRevision::shipment($shipment),
            'items' => [['purchase_order_item_id' => $line->id, 'received_quantity' => $gross, 'rejected_quantity' => $rejected,
                'rejection_reason' => 'Damaged packaging and chipped friction material']],
        ]);
        $item = $shipment->shipmentItems->sole();
        $shipment = $shipments->allocate($request, $shipment->id, [
            'revision' => ProcurementRevision::shipment($shipment),
            'allocations' => array_map(fn ($shelf, $quantity) => ['shipment_item_id' => $item->id, 'shelf_id' => $shelf,
                'quantity' => $quantity], $shelves, $allocated),
        ]);
        if ($number === 'GR-DEMO-204-A') {
            app(ShipmentConfirmationService::class)->confirm($request, $shipment->id, ProcurementRevision::shipment($shipment));
        }
    }
}

function graduationDemoLedger(): array
{
    $balances = [];
    $receipts = [];
    foreach (DB::table('stock_movements')->orderBy('occurred_at')->orderBy('id')->get() as $movement) {
        if ($movement->shipment_allocation_id !== null) {
            $receipts[$movement->shipment_allocation_id] = [
                (int) $movement->company_id, (int) $movement->part_id, (int) $movement->to_shelf_id, (int) $movement->quantity,
            ];
        }
        foreach (['source' => 'from_shelf_id', 'destination' => 'to_shelf_id'] as $side => $column) {
            if ($movement->{$column} === null) {
                continue;
            }
            $key = implode(':', [$movement->company_id, $movement->part_id, $movement->{$column}]);
            $before = $balances[$key] ?? 0;
            $after = $before + ($side === 'source' ? -1 : 1) * $movement->quantity;
            if ($after < 0 || $before !== (int) $movement->{$side.'_quantity_before'} || $after !== (int) $movement->{$side.'_quantity_after'}) {
                throw new LogicException('Demo movement history is inconsistent.');
            }
            $balances[$key] = $after;
        }
    }
    $stored = DB::table('inventory')->get()->mapWithKeys(fn ($row) => [
        implode(':', [$row->company_id, $row->part_id, $row->shelf_id]) => (int) $row->quantity,
    ])->all();
    ksort($balances);
    ksort($stored);
    if ($balances !== $stored) {
        throw new LogicException('Demo balances differ from the ledger.');
    }

    $confirmed = DB::table('shipment_allocations as a')
        ->join('shipment_items as i', 'i.id', '=', 'a.shipment_item_id')
        ->join('shipments as s', 's.id', '=', 'i.shipment_id')
        ->join('purchase_order_items as p', 'p.id', '=', 'i.purchase_order_item_id')
        ->where('s.status', 'confirmed')->select('a.*', 'p.part_id')->get()->mapWithKeys(fn ($row) => [
            $row->id => [(int) $row->company_id, (int) $row->part_id, (int) $row->shelf_id, (int) $row->quantity],
        ])->all();
    ksort($confirmed);
    ksort($receipts);
    if ($confirmed !== $receipts) {
        throw new LogicException('Confirmed allocations differ from their receipt movements.');
    }
    $accepted = DB::table('shipment_items as i')->join('shipments as s', 's.id', '=', 'i.shipment_id')
        ->where('s.status', 'confirmed')->groupBy('i.purchase_order_item_id')
        ->selectRaw('i.purchase_order_item_id, SUM(i.received_quantity - i.rejected_quantity) AS accepted')
        ->pluck('accepted', 'purchase_order_item_id');
    foreach (DB::table('purchase_order_items')->get(['id', 'received_quantity']) as $line) {
        if ((int) $line->received_quantity !== (int) $accepted->get($line->id, 0)) {
            throw new LogicException('Purchase order counters differ from confirmed accepted quantities.');
        }
    }

    return ['balanced_locations' => count($stored), 'total_units' => array_sum($stored),
        'confirmed_allocations' => count($receipts)];
}

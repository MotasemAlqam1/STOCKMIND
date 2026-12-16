<?php

use App\Enums\{ActivationMethod, BillingCycle, CompanyStatus, IssueReason, MovementType, PaymentProvider, PaymentStatus,
    PurchaseOrderStatus, SubscriptionStatus, UserRole};
use App\Models\{Company, Payment, Plan, Subscription, User};
use App\Services\{CompanyAccess, TenantSessionCredentials, WarehouseAccessService};
use App\Services\Company\{EmployeeService, WarehouseAssignmentService};
use App\Services\Company\Intelligence\{DemandAnalyticsService, DemandForecastService, PurchaseRecommendationService,
    ReplenishmentSettingsService};
use App\Services\Company\Inventory\{InventoryBalanceWriter, InventoryCommand, InventoryReadService};
use App\Services\Company\Operations\{CategoryService, PartService, ShelfService, SupplierPartService, SupplierService,
    WarehouseFloorService, WarehouseService};
use App\Services\Company\Procurement\{ProcurementRevision, PurchaseOrderService, ShipmentConfirmationService, ShipmentService};
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\Request;
use Illuminate\Session\{ArraySessionHandler, Store};
use Illuminate\Support\Facades\{Artisan, Auth, Date, DB, Schema};
use Ramsey\Uuid\Uuid;

const SHOWCASE_EMAIL = 'main@stockmind-showcase.test';
const SHOWCASE_PLATFORM = 'platform@stockmind-showcase.test';

function showcaseGuard(string $database): void
{
    $root = dirname(realpath(getenv('STOCKMIND_DEMO_DATADIR')));
    $imageRoot = config('filesystems.disks.part-images.root');
    showcaseCheck(getenv('STOCKMIND_SHOWCASE_SCHEMA') === $database
        && preg_match('/\Astockmind-graduation-showcase-[a-z0-9-]+\z/', basename($root)) === 1
        && $imageRoot === $root.DIRECTORY_SEPARATOR.'images'.DIRECTORY_SEPARATOR.$database
        && realpath($imageRoot) === $imageRoot && !is_link($imageRoot),
        'Select the explicitly named showcase schema, dedicated data directory and private per-schema image root.');
}

function showcaseSetup(array $data, string $database): array
{
    if (Schema::hasTable('companies') && Company::where('email', SHOWCASE_EMAIL)->exists()) {
        return ['action' => 'verified_existing', ...showcaseVerify($data)];
    }
    if (Schema::hasTable('companies')) {
        foreach (['companies', 'users', 'plans', 'parts', 'inventory', 'stock_movements', 'purchase_orders', 'shipments'] as $table) {
            showcaseCheck(!DB::table($table)->exists(), 'Setup on a populated schema is refused. Select a new showcase schema.');
        }
    } else {
        showcaseCheck((int) DB::selectOne('SELECT COUNT(*) AS total FROM information_schema.tables WHERE table_schema = ?', [$database])->total === 0,
            'Showcase migrations require an empty schema.');
    }
    $password = config('stockmind_seed.demo_password');
    $adminPassword = config('stockmind_seed.admin_password');
    showcaseCheck(config('stockmind_seed.admin_email') === SHOWCASE_PLATFORM && is_string($password) && is_string($adminPassword)
        && strlen($password) >= 12 && strlen($password) <= 72 && strlen($adminPassword) >= 12 && strlen($adminPassword) <= 72
        && $password !== $adminPassword, 'Provide two different private showcase passwords and the showcase platform email.');
    showcaseCheck(extension_loaded('gd'), 'Enable the existing PHP GD extension.');
    showcaseCheck(Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) === 0, 'Showcase migrations failed.');

    try {
        $report = DB::transaction(function () use ($data, $password) {
            $asOf = CarbonImmutable::parse($data['asOf'], 'UTC');
            $origin = CarbonImmutable::parse(reset($data['events'])['date_utc'], 'UTC');
            $realToday = CarbonImmutable::now('UTC');
            Date::setTestNow($origin);
            app(DatabaseSeeder::class)->setContainer(app())->run();
            $platform = User::where('email', SHOWCASE_PLATFORM)->sole();
            $plan = Plan::where('name', 'Enterprise')->sole();
            foreach (['warehouse_limit', 'employee_limit', 'part_limit'] as $limit) {
                showcaseCheck($plan->$limit === null, 'Enterprise no longer has the expected unlimited capacity.');
            }
            showcaseCheck($plan->has_forecasting && $plan->has_ai_chatbot, 'Enterprise entitlements are unavailable.');
            [$company, $actor] = showcaseCompany($data['company']['name'], 'main', CompanyStatus::Active, $platform, $password);
            for ($start = $origin; $start->lte($asOf->max($realToday)); $start = $end) {
                $end = $start->addMonthNoOverflow();
                showcaseSubscription($company, $platform, $plan, $start, $end, SubscriptionStatus::Active);
            }
            app(TenantContext::class)->runFor($actor, fn () => showcaseCatalogAndHistory($data, $company, $actor, $password));
            Date::setTestNow($realToday);
            Subscription::where('company_id', $company->id)->where('expires_at', '<=', $realToday)
                ->update(['status' => SubscriptionStatus::Expired->value]);
            foreach ([
                ['starter', 'Showcase Starter', CompanyStatus::Active, 'Starter', SubscriptionStatus::Active],
                ['business', 'Showcase Business', CompanyStatus::Active, 'Business', SubscriptionStatus::Active],
                ['pending', 'Showcase Pending', CompanyStatus::Pending, 'Starter', SubscriptionStatus::Pending],
                ['rejected', 'Showcase Rejected', CompanyStatus::Rejected, null, null],
                ['suspended', 'Showcase Suspended', CompanyStatus::Suspended, null, null],
                ['expired', 'Showcase Expired', CompanyStatus::Active, 'Starter', SubscriptionStatus::Expired],
            ] as [$slug, $label, $status, $planName, $term]) {
                [$secondary] = showcaseCompany($label, $slug, $status, $platform, $password);
                if ($planName) {
                    $start = $term === SubscriptionStatus::Expired ? $realToday->subMonthsNoOverflow(2) : $realToday->subDays(5);
                    showcaseSubscription($secondary, $platform, Plan::where('name', $planName)->sole(),
                        $term === SubscriptionStatus::Pending ? null : $start,
                        $term === SubscriptionStatus::Pending ? null : $start->addMonthNoOverflow(), $term);
                }
            }
            return showcaseVerify($data);
        });
        return ['action' => 'seeded', ...$report];
    } finally {
        Date::setTestNow();
        Auth::forgetGuards();
    }
}

function showcaseCompany(string $name, string $slug, CompanyStatus $status, User $platform, #[SensitiveParameter] string $password): array
{
    $company = (new Company(['name' => $name, 'email' => $slug.'@stockmind-showcase.test', 'phone' => '0790000000', 'currency' => 'JOD']))
        ->forceFill(['status' => $status]);
    if (in_array($status, [CompanyStatus::Active, CompanyStatus::Suspended], true)) {
        $company->forceFill(['approved_at' => now(), 'approved_by' => $platform->id]);
    }
    if ($status === CompanyStatus::Rejected) {
        $company->rejection_reason = 'Synthetic registration scenario.';
    }
    $company->save();
    $user = (new User(['name' => $name.' Admin', 'email' => 'admin.'.$slug.'@stockmind-showcase.test', 'password' => $password]))
        ->forceFill(['company_id' => $company->id, 'role' => UserRole::CompanyAdmin, 'email_verified_at' => now()]);
    $user->save();
    return [$company, $user];
}

function showcaseSubscription(Company $company, User $platform, Plan $plan, ?CarbonImmutable $start, ?CarbonImmutable $end,
    SubscriptionStatus $status): void
{
    $term = (new Subscription)->forceFill([
        'company_id' => $company->id, 'plan_id' => $plan->id, 'price' => $plan->monthly_price, 'currency' => $plan->currency,
        'status' => $status, 'billing_cycle' => BillingCycle::Monthly, 'activation_method' => ActivationMethod::Manual,
        'activated_by' => $start ? $platform->id : null, 'starts_at' => $start, 'expires_at' => $end,
        'plan_snapshot' => $plan->only(['name','monthly_price','annual_price','currency','warehouse_limit','employee_limit','part_limit',
            'has_forecasting','has_ai_chatbot']),
    ]);
    $term->save();
    (new Payment)->forceFill(['company_id' => $company->id, 'subscription_id' => $term->id, 'amount' => $term->price,
        'currency' => $term->currency, 'provider' => PaymentProvider::Manual,
        'status' => $start ? PaymentStatus::Paid : PaymentStatus::Pending, 'paid_at' => $start,
        'recorded_by' => $start ? $platform->id : null])->save();
}

function showcaseRequest(User $actor): Request
{
    $request = Request::create('/');
    $request->setUserResolver(fn () => $actor);
    $request->setLaravelSession(new Store('stockmind-showcase', new ArraySessionHandler(120)));
    $guard = Auth::guard('web');
    $guard->setUser($actor);
    $request->session()->put($guard->getName(), $actor->id);
    app(TenantSessionCredentials::class)->pin($request, $actor);
    return $request;
}

function showcaseCatalogAndHistory(array $data, Company $company, User $actor, #[SensitiveParameter] string $password): void
{
    $request = showcaseRequest($actor);
    $warehouseIds = $shelfIds = $supplierRows = $categoryIds = $partIds = $orders = [];
    foreach ($data['warehouses'] as $key => $row) {
        $warehouse = app(WarehouseService::class)->create($request, ['code' => $key, 'name' => $row['name'], 'address' => $row['city']]);
        $warehouseIds[$key] = $warehouse->id;
        foreach ($row['floors'] as $floorRow) {
            $floor = app(WarehouseFloorService::class)->create($request, $warehouse, array_intersect_key($floorRow, ['name' => true, 'floor_number' => true]));
            foreach ($floorRow['shelves'] as $code) {
                $shelfIds[$code] = app(ShelfService::class)->create($request, $warehouse, $floor, ['code' => $code])->id;
            }
        }
    }
    foreach ($data['categories'] as $key => $row) {
        $categoryIds[$key] = app(CategoryService::class)->create($request, ['name' => $row['name'], 'description' => $row['description']])->id;
    }
    foreach ($data['suppliers'] as $key => $row) {
        $supplierRows[$key] = app(SupplierService::class)->create($request, ['code' => $key, 'name' => $row['name'], 'email' => $row['email'], 'phone' => $row['phone']]);
    }
    $roles = [UserRole::WarehouseManager, UserRole::WarehouseEmployee, UserRole::PurchasingOfficer];
    $warehouseList = array_values($warehouseIds);
    for ($i = 1; $i <= $data['scenario']['employee_target']; $i++) {
        $role = $roles[($i - 1) % count($roles)];
        $person = app(EmployeeService::class)->create($request, ['name' => "Showcase Employee $i",
            'email' => "employee$i@stockmind-showcase.test", 'role' => $role->value, 'password' => $password]);
        app(WarehouseAssignmentService::class)->replace($request, (string) $person->id, [$warehouseList[($i - 1) % 3]]);
        if ($i === 12) {
            app(EmployeeService::class)->setActive($request, (string) $person->id, false);
        }
    }
    $first = $data['first'];
    foreach ($data['orders'] as $order) {
        $first[$order['part_key']] = min($first[$order['part_key']], $order['ordered_on']);
    }
    foreach ($data['parts'] as $key => $row) {
        Date::setTestNow(CarbonImmutable::parse($first[$key], 'UTC'));
        $partIds[$key] = app(PartService::class)->create($request, ['category_id' => $categoryIds[$row['category_key']],
            'name' => $row['name'], 'name_ar' => $row['name_ar'], 'oem_number' => $row['oem_number']])->id;
    }
    Date::setTestNow(CarbonImmutable::parse(min($first), 'UTC'));
    foreach ($data['terms'] as $term) {
        app(SupplierPartService::class)->create($request, $supplierRows[$term['supplier_key']], ['part_id' => $partIds[$term['part_key']],
            'unit_cost' => $term['unit_cost'], 'lead_time_days' => $term['lead_time_days'], 'minimum_order_quantity' => $term['minimum_order_quantity']]);
    }
    $receiptDays = array_column($data['shipments'], 'received_on', 'order_key');
    foreach ($data['orders'] as $key => $row) {
        Date::setTestNow(CarbonImmutable::parse($row['ordered_on'].' 06:00:00', 'UTC'));
        $orders[$key] = app(PurchaseOrderService::class)->create($request, ['order_number' => $key, 'warehouse_id' => $warehouseIds[$row['warehouse_key']],
            'supplier_id' => $supplierRows[$row['supplier_key']]->id, 'expected_delivery_date' => $receiptDays[$key] ?? null,
            'items' => [['part_id' => $partIds[$row['part_key']], 'ordered_quantity' => $row['quantity']]]]);
        if ($row['desired_outcome'] === 'fully_received') {
            foreach ([PurchaseOrderStatus::PendingApproval, PurchaseOrderStatus::Approved, PurchaseOrderStatus::Ordered] as $state) {
                $order = $orders[$key];
                $orders[$key] = app(PurchaseOrderService::class)->transition($request, $order->id, $state,
                    ['revision' => ProcurementRevision::order($order, $order->purchaseOrderItems)]);
            }
        }
    }
    Company::query()->forTenant()->whereKey($company->id)->lockForUpdate()->sole();
    $writer = app(InventoryBalanceWriter::class);
    $ordinal = 0;
    foreach ($data['events'] as $key => $event) {
        $at = CarbonImmutable::parse($event['date_utc'].' 08:00:00', 'UTC')->addSeconds($ordinal++);
        Date::setTestNow($at);
        $shelf = $shelfIds[$event['shelf_code']];
        if (isset($data['linked'][$key])) {
            $shipment = $data['linked'][$key];
            showcaseConfirm($request, $orders[$shipment['order_key']], $shipment, $shelf);
            continue;
        }
        $type = match ($event['operation']) {
            'opening' => MovementType::OpeningBalance, 'issue' => MovementType::Issue, 'receipt' => MovementType::Receipt,
        };
        $issue = $type === MovementType::Issue;
        $command = new InventoryCommand(showcaseEventUuid($key), $type, $partIds[$event['part_key']],
            $issue ? $shelf : null, $issue ? null : $shelf, (int) $event['quantity'], $issue ? IssueReason::Demand : null,
            $type === MovementType::Receipt ? 'Synthetic manual receipt.' : null);
        $balances = $writer->lock($command);
        $snapshots = $writer->snapshots($command, $balances);
        showcaseCheck(($snapshots['source_quantity_after'] ?? $snapshots['destination_quantity_after']) === (int) $event['expected_balance']
            && ($type !== MovementType::OpeningBalance || $balances[$shelf] === null), "Stock replay diverged at $key.");
        $writer->post($company, $actor, $command, $balances, $snapshots, $at);
    }
    Date::setTestNow(CarbonImmutable::parse($data['asOf'].' 12:00:00', 'UTC'));
    $profiles = [];
    foreach ($data['expected'] as $key => $expected) {
        $profile = $expected['demand_profile'];
        if (isset($profiles[$profile])) {
            continue;
        }
        $profiles[$profile] = true;
        app(ReplenishmentSettingsService::class)->replace($request, $warehouseIds[$expected['warehouse_key']], $partIds[$key], [
            'minimum_stock' => 8, 'safety_stock' => 3, 'demand_window_days' => 90, 'dead_stock_days' => 90,
            'target_coverage_days' => 30, 'preferred_supplier_id' => null,
        ]);
    }
}

function showcaseEventUuid(string $key): string
{
    return Uuid::uuid5(Uuid::NAMESPACE_URL, 'urn:stockmind:graduation-showcase:event:v1:'.$key)->toString();
}

function showcaseConfirm(Request $request, $order, array $row, int $shelf): void
{
    $service = app(ShipmentService::class);
    $shipment = $service->create($request, ['purchase_order_id' => $order->id, 'shipment_number' => $row['key']]);
    $shipment = $service->inspect($request, $shipment->id, ['revision' => ProcurementRevision::shipment($shipment),
        'items' => [['purchase_order_item_id' => $order->purchaseOrderItems->sole()->id,
            'received_quantity' => $row['received_quantity'], 'rejected_quantity' => 0]]]);
    $shipment = $service->allocate($request, $shipment->id, ['revision' => ProcurementRevision::shipment($shipment),
        'allocations' => [['shipment_item_id' => $shipment->shipmentItems->sole()->id, 'shelf_id' => $shelf, 'quantity' => $row['accepted_quantity']]]]);
    [, $replayed] = app(ShipmentConfirmationService::class)->confirm($request, $shipment->id, ProcurementRevision::shipment($shipment));
    showcaseCheck(!$replayed, 'Unexpected repeat confirmation during initial showcase seeding.');
}

function showcaseVerify(array $data): array
{
    $company = Company::where('email', SHOWCASE_EMAIL)->sole();
    $actor = User::where('email', 'admin.main@stockmind-showcase.test')->sole();
    $id = $company->id;
    $query = static fn (string $table) => DB::table($table)->where($table.'.company_id', $id);
    $mapping = [];
    $parts = $query('parts')->join('categories as c', function ($join) {
        $join->on('c.id', 'parts.category_id')->on('c.company_id', 'parts.company_id');
    })->select('parts.*', 'c.name as category')->get()->keyBy('oem_number');
    foreach ($data['parts'] as $key => $expected) {
        $part = $parts->get($expected['oem_number']);
        showcaseCheck($part && $part->name === $expected['name'] && $part->name_ar === $expected['name_ar']
            && $part->category === $data['categories'][$expected['category_key']]['name']
            && preg_match('/\APART-[0-7][0-9A-HJKMNP-TV-Z]{25}\z/', $part->sku) === 1
            && $part->manufacturer === null && $part->vehicle_make === null && $part->vehicle_model === null
            && $part->year_from === null && $part->year_to === null && $part->barcode === null && $part->image === null
            && (bool) $part->is_active, 'Catalog identity or optional fields changed.');
        $mapping[$part->id] = (string) $key;
    }
    $shelves = $query('shelves')->join('warehouse_floors as f', function ($join) {
        $join->on('f.id', 'shelves.warehouse_floor_id')->on('f.company_id', 'shelves.company_id');
    })->join('warehouses as w', function ($join) {
        $join->on('w.id', 'f.warehouse_id')->on('w.company_id', 'f.company_id');
    })->where(['shelves.is_active' => true, 'f.is_active' => true, 'w.is_active' => true])
        ->get(['shelves.id', 'shelves.code', 'w.code as warehouse', 'w.id as warehouse_id'])->keyBy('id');
    $counts = [];
    foreach (['categories' => 17, 'parts' => 500, 'warehouses' => 3, 'warehouse_floors' => 6, 'shelves' => 60, 'suppliers' => 15,
        'supplier_parts' => 500, 'inventory' => 500, 'stock_movements' => 17572, 'purchase_orders' => 80, 'purchase_order_items' => 80,
        'shipments' => 60, 'shipment_items' => 60, 'shipment_allocations' => 60, 'warehouse_users' => 12, 'replenishment_settings' => 7] as $table => $count) {
        $counts[$table] = $query($table)->count();
        showcaseCheck($counts[$table] === $count, "Unexpected count in $table.");
    }
    showcaseCheck($parts->count() === 500 && $shelves->count() === 60 && Company::count() === 7, 'Incomplete catalog, places or scenario companies.');
    $total = 0;
    $zero = 0;
    foreach ($query('inventory')->get() as $balance) {
        $expected = $data['expected'][$mapping[$balance->part_id]] ?? null;
        $location = $shelves->get($balance->shelf_id);
        showcaseCheck($expected && $location && $location->code === $expected['shelf_code']
            && $location->warehouse === $expected['warehouse_key']
            && (int) $balance->quantity === (int) $expected['expected_balance'], 'Balance comparison failed.');
        $total += (int) $balance->quantity;
        $zero += (int) $balance->quantity === 0 ? 1 : 0;
    }
    // The seed attaches policies to the first manifest part in each profile.
    $profileSamples = [];
    $shelvesByCode = $shelves->keyBy('code');
    foreach ($data['expected'] as $key => $expected) {
        $profileSamples[$expected['demand_profile']] ??= [
            $shelvesByCode->get($expected['shelf_code'])->warehouse_id, $parts->get($data['parts'][$key]['oem_number'])->id,
        ];
    }
    $movements = $query('stock_movements')->leftJoin('shipment_allocations as a', 'a.id', 'stock_movements.shipment_allocation_id')
        ->leftJoin('shipment_items as si', 'si.id', 'a.shipment_item_id')->leftJoin('shipments as s', 's.id', 'si.shipment_id')
        ->select('stock_movements.*', 's.shipment_number')->orderBy('stock_movements.occurred_at')->orderBy('stock_movements.id')->cursor();
    reset($data['events']);
    $linked = 0;
    $movementCounts = ['opening_balance' => 0, 'receipt' => 0, 'issue' => 0];
    foreach ($movements as $movement) {
        $event = current($data['events']);
        $isIssue = $event && $event['operation'] === 'issue';
        $shelf = $shelves->get($isIssue ? $movement->from_shelf_id : $movement->to_shelf_id);
        $units = (int) ($event['quantity'] ?? 0);
        $after = (int) ($event['expected_balance'] ?? -1);
        $expectedType = ($event['operation'] ?? null) === 'opening' ? 'opening_balance' : ($event['operation'] ?? null);
        $receipt = $data['linked'][$event['event_key'] ?? ''] ?? null;
        showcaseCheck($event && $shelf && $expectedType === $movement->movement_type
            && $mapping[$movement->part_id] === $event['part_key'] && $shelf->code === $event['shelf_code']
            && $shelf->warehouse === $event['warehouse_key'] && (int) $movement->quantity === $units
            && substr($movement->occurred_at, 0, 10) === $event['date_utc'] && $movement->performed_by === $actor->id
            && ($isIssue
                ? ((int) $movement->source_quantity_before === $after + $units && (int) $movement->source_quantity_after === $after
                    && $movement->to_shelf_id === null && $movement->issue_reason === 'demand')
                : ((int) $movement->destination_quantity_before === $after - $units && (int) $movement->destination_quantity_after === $after
                    && $movement->from_shelf_id === null))
            && ($receipt
                ? ($movement->shipment_number === $receipt['key'] && $movement->shipment_allocation_id !== null)
                : ($movement->shipment_allocation_id === null && $movement->idempotency_key === showcaseEventUuid($event['event_key']))),
            'Chronological movement or receipt linkage differs at '.($event['event_key'] ?? 'end of manifest').'.');
        $linked += $receipt ? 1 : 0;
        $movementCounts[$movement->movement_type]++;
        next($data['events']);
    }
    showcaseCheck(current($data['events']) === false && $linked === 60 && $total === $data['summary']['units']
        && $movementCounts === ['opening_balance' => 500, 'receipt' => 1001, 'issue' => 16071], 'Ledger totals differ from the input.');

    $costTotals = ['draft' => \Brick\Math\BigDecimal::of('0.000'), 'received' => \Brick\Math\BigDecimal::of('0.000')];
    $dbOrders = $query('purchase_orders')->join('purchase_order_items as i', 'i.purchase_order_id', 'purchase_orders.id')
        ->join('suppliers as supplier', 'supplier.id', 'purchase_orders.supplier_id')
        ->join('warehouses as w', 'w.id', 'purchase_orders.warehouse_id')
        ->get(['purchase_orders.*', 'i.part_id', 'i.ordered_quantity', 'i.received_quantity', 'i.unit_cost',
            'supplier.code as supplier_code', 'w.code as warehouse_code', 'supplier.company_id as supplier_company',
            'w.company_id as warehouse_company','i.company_id as line_company']);
    foreach ($dbOrders as $row) {
        $order = $data['orders'][$row->order_number] ?? null;
        $status = ($order['desired_outcome'] ?? null) === 'draft' ? 'draft' : 'received';
        showcaseCheck($order && $row->status === $status && $row->currency === $order['currency']
            && $row->supplier_company === $id && $row->warehouse_company === $id && $row->line_company === $id
            && $row->supplier_code === $order['supplier_key'] && $row->warehouse_code === $order['warehouse_key']
            && $mapping[$row->part_id] === $order['part_key'] && $row->unit_cost === $order['unit_cost']
            && (int) $row->ordered_quantity === $order['quantity'] && (int) $row->received_quantity === ($status === 'draft' ? 0 : $order['quantity'])
            && substr($row->created_at, 0, 10) === $order['ordered_on'], 'Purchase order amounts or lifecycle differ from the input.');
        $costTotals[$status] = $costTotals[$status]->plus(\Brick\Math\BigDecimal::of($row->unit_cost)->multipliedBy($row->ordered_quantity));
    }
    $shipmentRows = $query('shipments')->join('purchase_orders as po', 'po.id', 'shipments.purchase_order_id')
        ->join('shipment_items as i', 'i.shipment_id', 'shipments.id')
        ->join('shipment_allocations as a', 'a.shipment_item_id', 'i.id')
        ->join('purchase_order_items as line', 'line.id', 'i.purchase_order_item_id')
        ->get(['shipments.*', 'po.order_number', 'i.received_quantity', 'i.rejected_quantity', 'a.shelf_id', 'a.quantity',
            'line.purchase_order_id as line_order', 'i.company_id as item_company', 'a.company_id as allocation_company']);
    foreach ($shipmentRows as $row) {
        $shipment = $data['shipments'][$row->shipment_number] ?? null;
        showcaseCheck($shipment && $row->status === 'confirmed' && $row->order_number === $shipment['order_key']
            && $row->line_order === $row->purchase_order_id && $row->item_company === $id && $row->allocation_company === $id
            && (int) $row->received_quantity === $shipment['received_quantity'] && (int) $row->rejected_quantity === 0
            && (int) $row->quantity === $shipment['accepted_quantity'] && $shelves->get($row->shelf_id)?->code === $shipment['shelf_code']
            && substr($row->confirmed_at, 0, 10) === $shipment['received_on']
            && substr($row->arrived_at, 0, 10) === $shipment['received_on'], 'Shipment confirmations differ from the input.');
    }
    $supplierTerms = $query('supplier_parts')->join('suppliers as s', 's.id', 'supplier_parts.supplier_id')
        ->get(['supplier_parts.*', 's.code as supplier_code', 's.company_id as supplier_company']);
    foreach ($supplierTerms as $row) {
        $term = $data['terms'][$row->supplier_code.'/'.$mapping[$row->part_id]] ?? null;
        showcaseCheck($term && $row->supplier_company === $id && (bool) $row->is_active && $row->unit_cost === $term['unit_cost']
            && (int) $row->lead_time_days === $term['lead_time_days']
            && (int) $row->minimum_order_quantity === $term['minimum_order_quantity'], 'A supplier offer differs from the input.');
    }
    $access = app(CompanyAccess::class);
    $snapshot = $access->activeSubscription($id)?->plan_snapshot;
    showcaseCheck($snapshot !== null && $snapshot['name'] === 'Enterprise'
        && $snapshot['warehouse_limit'] === null && $snapshot['part_limit'] === null && $snapshot['employee_limit'] === null
        && $snapshot['has_forecasting'] === true && $snapshot['has_ai_chatbot'] === true
        && $query('users')->where('role', '<>', UserRole::CompanyAdmin->value)->count() === 12
        && $query('users')->where('role', '<>', UserRole::CompanyAdmin->value)->where('is_active', true)->count() === 11
        && DB::table('payments')->where('provider', '<>', PaymentProvider::Manual->value)->doesntExist(), 'Subscription or role expectations failed.');
    $manager = User::where('email', 'employee1@stockmind-showcase.test')->sole();
    $foreign = User::where('email', 'admin.business@stockmind-showcase.test')->sole();
    $inventory = app(InventoryReadService::class);
    $tenants = app(TenantContext::class);
    $available = app(WarehouseAccessService::class)->accessibleWarehousesQuery($manager)->pluck('code')->all();
    $scoped = $tenants->runFor($manager, fn () => $inventory->summary($manager, []));
    $isolated = $tenants->runFor($foreign, fn () => $inventory->summary($foreign, []));
    showcaseCheck($available === ['WH-01'] && (int) $scoped['units_on_hand'] > 0 && (int) $scoped['units_on_hand'] < $total
        && $isolated['units_on_hand'] === '0', 'Tenant and warehouse scoped reads did not reconcile.');

    $previous = CarbonImmutable::getTestNow();
    Date::setTestNow(CarbonImmutable::parse($data['asOf'].' 12:00:00', 'UTC'));
    try {
        $samples = $tenants->runFor($actor, function () use ($actor, $profileSamples) {
            $result = [];
            foreach ($profileSamples as $profile => [$warehouse, $part]) {
                $demand = app(DemandAnalyticsService::class)->demand($actor, $warehouse, $part, []);
                $forecast = app(DemandForecastService::class)->forecast($actor, $warehouse, $part, ['horizon_days' => 7]);
                $recommendation = app(PurchaseRecommendationService::class)->recommend($actor, $warehouse, $part, []);
                $proposal = $recommendation['proposals'][0] ?? [];
                $result[$profile] = ['warehouse_id' => $warehouse, 'part_id' => $part,
                    'eligible_days' => $demand['eligible_days'], 'fulfilled_units' => $demand['units'],
                    'sufficiency' => $demand['sufficiency'], 'classification' => $demand['classification'],
                    'on_hand' => $demand['units_on_hand'], 'forecast_7_days' => $forecast['forecast_total'],
                    'backtest_days' => $forecast['evaluation']['evaluated_days'], 'recommendation' => $recommendation['status'],
                    'recommended_quantity' => $proposal['recommended_quantity'] ?? null, 'estimated_cost' => $proposal['estimated_cost'] ?? null];
            }
            return $result;
        });
    } finally {
        Date::setTestNow($previous);
    }
    return ['counts' => ['companies' => Company::count(), 'subscriptions' => Subscription::count(), 'employees' => 12, ...$counts],
        'ledger' => ['total_units' => $total, 'zero_balances' => $zero, 'confirmed_allocations' => $linked, 'movement_types' => $movementCounts],
        'order_totals_jod' => array_map(strval(...), $costTotals), 'scoped_manager_units' => $scoped['units_on_hand'],
        'as_of_utc' => $data['asOf'], 'forecast_samples' => $samples];
}

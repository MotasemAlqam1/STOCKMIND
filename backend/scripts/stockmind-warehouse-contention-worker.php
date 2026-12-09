<?php

use App\Models\{Category, Part, Shelf, Supplier, User, Warehouse, WarehouseFloor};
use App\Enums\PurchaseOrderStatus;
use App\Services\Company\EmployeePermissionService;
use App\Services\Company\Inventory\InventoryWriteService;
use App\Services\Company\Operations\{
    CategoryService, PartService, ShelfService, SupplierPartService, SupplierService, WarehouseFloorService, WarehouseService
};
use App\Services\Company\Procurement\{PurchaseOrderService, ShipmentConfirmationService, ShipmentService};
use App\Services\Platform\SubscriptionService;
use App\Services\TenantSessionCredentials;
use App\Support\Platform\Conflict;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require __DIR__.'/stockmind-company-test-support.php';

try {
    [, $proof] = companyTestBoot();
    if (($argv[1] ?? '') === 'verify') {
        echo json_encode($proof, JSON_THROW_ON_ERROR).PHP_EOL;
        exit(0);
    }
    if (($argv[1] ?? '') !== '--worker' || !isset($argv[2])) {
        throw new InvalidArgumentException('Expected verify or --worker with a fixture command.');
    }

    // Phase 04's coordinator supplies only data from its already verified disposable fixtures.
    [$operation, $actorId, $input] = json_decode($argv[2], true, flags: JSON_THROW_ON_ERROR);
    DB::statement('SET SESSION innodb_lock_wait_timeout = 14');
    $actor = User::query()->findOrFail($actorId);
    $connectionId = DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $request = Request::create('/api/company/warehouses', 'PATCH');
    $request->setUserResolver(fn () => $actor);
    $request->setLaravelSession(app('session.store'));
    $guard = Auth::guard('web');
    $guard->setUser($actor);
    $request->session()->put($guard->getName(), $actor->id);
    app(TenantSessionCredentials::class)->pin($request, $actor);

    echo 'READY '.$connectionId.PHP_EOL;
    fflush(STDOUT);

    try {
        if ($operation === 'subscription.cancel') {
            $result = app(SubscriptionService::class)->cancel($actor, (string) $input['subscription_id']);
        } else {
            // Load route identities before the service opens its top-level write transaction.
            $result = app(TenantContext::class)->runFor($actor, function () use ($operation, $input, $request) {
                $warehouse = isset($input['warehouse_id']) ? Warehouse::query()->forTenant()->findOrFail($input['warehouse_id']) : null;
                $floor = isset($input['floor_id']) ? WarehouseFloor::query()->forTenant()->findOrFail($input['floor_id']) : null;
                $shelf = isset($input['shelf_id']) ? Shelf::query()->forTenant()->findOrFail($input['shelf_id']) : null;
                $category = isset($input['category_id']) ? Category::query()->forTenant()->findOrFail($input['category_id']) : null;
                $part = isset($input['part_id']) ? Part::query()->forTenant()->findOrFail($input['part_id']) : null;
                $supplier = isset($input['supplier_id']) ? Supplier::query()->forTenant()->findOrFail($input['supplier_id']) : null;

                return match ($operation) {
                    'warehouse.create' => app(WarehouseService::class)->create($request, [
                        'code' => $input['code'], 'name' => 'Disposable race warehouse', 'address' => 'Fixture address',
                    ]),
                    'warehouse.activate', 'warehouse.deactivate' => app(WarehouseService::class)->setActive($request, $warehouse, $operation === 'warehouse.activate'),
                    'floor.create' => app(WarehouseFloorService::class)->create($request, $warehouse, [
                        'floor_number' => $input['floor_number'], 'name' => 'Disposable race floor',
                    ]),
                    'floor.activate', 'floor.deactivate' => app(WarehouseFloorService::class)->setActive($request, $warehouse, $floor, $operation === 'floor.activate'),
                    'shelf.create' => app(ShelfService::class)->create($request, $warehouse, $floor, ['code' => $input['code']]),
                    'shelf.activate', 'shelf.deactivate' => app(ShelfService::class)->setActive($request, $warehouse, $floor, $shelf, $operation === 'shelf.activate'),
                    'inventory.opening-stock' => app(InventoryWriteService::class)->openingStock($request, $input),
                    'inventory.receipt' => app(InventoryWriteService::class)->receipt($request, $input),
                    'inventory.issue' => app(InventoryWriteService::class)->issue($request, $input),
                    'inventory.transfer' => app(InventoryWriteService::class)->transfer($request, $input),
                    'inventory.adjust' => app(InventoryWriteService::class)->adjust($request, $input),
                    'purchase-order.create' => app(PurchaseOrderService::class)->create($request, $input),
                    'purchase-order.update' => app(PurchaseOrderService::class)->update($request, $input['id'], $input['data']),
                    'purchase-order.approve', 'purchase-order.cancel' => app(PurchaseOrderService::class)->transition(
                        $request, $input['id'], $operation === 'purchase-order.approve' ? PurchaseOrderStatus::Approved : PurchaseOrderStatus::Cancelled, $input['data'],
                    ),
                    'shipment.inspect' => app(ShipmentService::class)->inspect($request, $input['id'], $input['data']),
                    'shipment.allocate' => app(ShipmentService::class)->allocate($request, $input['id'], $input['data']),
                    'shipment.cancel' => app(ShipmentService::class)->cancel($request, $input['id'], $input['data']),
                    'shipment.confirm' => app(ShipmentConfirmationService::class)->confirm($request, $input['id'], $input['data']['revision']),
                    'shipment.revoke-confirm' => app(EmployeePermissionService::class)->upsert($request, (string) $input['employee_id'], [
                        ['permission' => 'company.shipments.confirm', 'effect' => 'revoke'],
                    ]),
                    'category.deactivate' => app(CategoryService::class)->setActive($request, $category, false),
                    'part.create' => app(PartService::class)->create($request, ['category_id' => $category->id, 'name' => 'Disposable race part']),
                    'part.activate', 'part.deactivate' => app(PartService::class)->setActive($request, $part, $operation === 'part.activate'),
                    'supplier.deactivate' => app(SupplierService::class)->setActive($request, $supplier, false),
                    'supplier-part.create' => app(SupplierPartService::class)->create($request, $supplier, ['part_id' => $part->id, 'unit_cost' => '1.000']),
                    'supplier-part.activate' => app(SupplierPartService::class)->setActive($request, $supplier, $part, true),
                    default => throw new InvalidArgumentException('Unsupported fixture operation.'),
                };
            });
        }
        if ($operation === 'shipment.revoke-confirm') {
            $answer = ['status' => 200, 'value' => $result['employee_id']];
        } elseif ($operation === 'shipment.confirm') {
            [$shipment, $replayed] = $result;
            $answer = ['status' => 200, 'value' => $shipment->id, 'replayed' => $replayed];
        } elseif (str_starts_with($operation, 'inventory.')) {
            [$movement, $replayed] = $result;
            $answer = ['status' => $replayed ? 200 : 201, 'value' => $movement->id];
        } else {
            $answer = ['status' => str_ends_with($operation, '.create') ? 201 : 200, 'value' => $result->id];
        }
    } catch (Conflict $error) {
        $answer = ['status' => 409, 'value' => $error->render()->getData(true)['code']];
    } catch (HttpResponseException $error) {
        $response = $error->getResponse();
        $answer = ['status' => $response->getStatusCode(), 'value' => $response->getData(true)['code'] ?? null];
    } catch (AuthorizationException|HttpExceptionInterface $error) {
        $answer = ['status' => $error instanceof AuthorizationException ? 403 : $error->getStatusCode(), 'value' => null];
    }

    echo 'RESULT '.json_encode($answer, JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'Contention check failed: '.get_class($error).PHP_EOL);
    exit(1);
}

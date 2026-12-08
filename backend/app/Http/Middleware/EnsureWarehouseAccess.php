<?php

namespace App\Http\Middleware;

use App\Models\Shelf;
use App\Models\Warehouse;
use App\Models\WarehouseFloor;
use App\Services\WarehouseAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWarehouseAccess
{
    public function __construct(private readonly WarehouseAccessService $warehouses) {}

    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        $user = $request->user();
        abort_unless($user, 401, 'Unauthenticated.');

        $route = $request->route();
        if ($parameters === ['metadata']) {
            $warehouse = $route->parameter('warehouse');
            $floor = $route->parameter('floor');
            $shelf = $route->parameter('shelf');
            abort_unless($warehouse instanceof Warehouse && ($floor === null || $floor instanceof WarehouseFloor)
                && ($shelf === null || $shelf instanceof Shelf), 404);
            $this->warehouses->authorizeMetadata($user, $warehouse, $floor, $shelf);

            return $next($request);
        }

        foreach ($route->parameters() as $name => $resource) {
            if ($resource instanceof Warehouse || $resource instanceof WarehouseFloor || $resource instanceof Shelf) {
                $parameters[] = $name;
            }
        }

        abort_if($parameters === [], 404);

        $resources = [];
        foreach (array_unique($parameters) as $parameter) {
            $resource = $route->parameter($parameter);
            abort_unless($resource instanceof Warehouse || $resource instanceof WarehouseFloor || $resource instanceof Shelf, 404);
            $resources[] = $resource;
        }

        // Conventional hierarchy names describe parent constraints. Other names can describe independent endpoints.
        $warehouse = $route->parameter('warehouse');
        $floor = $route->parameter('warehouseFloor') ?? $route->parameter('floor');
        foreach ($resources as $resource) {
            $this->warehouses->authorizeResource(
                $user,
                $resource,
                $warehouse instanceof Warehouse && !($resource instanceof Warehouse) ? $warehouse : null,
                $floor instanceof WarehouseFloor && $resource instanceof Shelf ? $floor : null,
            );
        }

        return $next($request);
    }
}

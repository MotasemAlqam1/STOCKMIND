<?php

use App\Http\Middleware\EnsureCompanyIsActive;
use App\Http\Middleware\EnsureSubscriptionIsActive;
use App\Http\Middleware\EnsureUserHasPermission;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\EnsureWarehouseAccess;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(
    basePath: dirname(__DIR__)
)
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();

        $middleware->alias([
            'user.active' => EnsureUserIsActive::class,
            'role' => EnsureUserHasRole::class,
            'permission' => EnsureUserHasPermission::class,
            'tenant' => ResolveTenant::class,
            'company.active' => EnsureCompanyIsActive::class,
            'subscription.active' => EnsureSubscriptionIsActive::class,
            'warehouse.access' => EnsureWarehouseAccess::class,
        ]);

        foreach ([
            EnsureUserIsActive::class,
            EnsureUserHasRole::class,
            ResolveTenant::class,
            EnsureCompanyIsActive::class,
            EnsureSubscriptionIsActive::class,
            EnsureUserHasPermission::class,
        ] as $authorizationMiddleware) {
            $middleware->prependToPriorityList(SubstituteBindings::class, $authorizationMiddleware);
        }

        $middleware->prependToPriorityList(Authorize::class, EnsureWarehouseAccess::class);

        $middleware->trimStrings(except: [
            'current_password',
            'password',
            'password_confirmation',
            'admin.password',
            'admin.password_confirmation',
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request, Throwable $exception) =>
            $request->is('api/platform', 'api/platform/*') || $request->expectsJson());
        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if ($request->is('api/platform', 'api/platform/*')) {
                return response()->json(['message' => 'Resource not found.', 'code' => 'resource_not_found'], 404);
            }
        });
    })->create();

<?php

use App\Http\Middleware\EnsureCompanyIsActive;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\EnsureSubscriptionIsActive;
use App\Http\Middleware\EnsureTenantSession;
use App\Http\Middleware\EnsureUserHasPermission;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\EnsureWarehouseAccess;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpFoundation\Response;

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
            'tenant.session' => EnsureTenantSession::class,
            'password.changed' => EnsurePasswordIsChanged::class,
            'company.active' => EnsureCompanyIsActive::class,
            'subscription.active' => EnsureSubscriptionIsActive::class,
            'warehouse.access' => EnsureWarehouseAccess::class,
        ]);

        foreach ([
            EnsureUserIsActive::class,
            EnsureUserHasRole::class,
            EnsureTenantSession::class,
            ResolveTenant::class,
            EnsurePasswordIsChanged::class,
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
        $exceptions->report(function (QueryException $exception) {
            $request = request();
            if ($request->is('api/company', 'api/company/*', 'api/auth/password')) {
                Log::error('Company API database operation failed.', [
                    'route' => $request->route()?->getName(),
                    'sql_state' => $exception->errorInfo[0] ?? null,
                ]);

                return false;
            }
        });

        $exceptions->shouldRenderJsonWhen(fn (Request $request, Throwable $exception) =>
            $request->is('api/platform', 'api/platform/*', 'api/company', 'api/company/*', 'api/auth/password') || $request->expectsJson());
        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if ($request->is('api/platform', 'api/platform/*', 'api/company', 'api/company/*')) {
                return response()->json(['message' => 'Resource not found.', 'code' => 'resource_not_found'], 404);
            }
        });
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            if (!$request->is('api/company', 'api/company/*', 'api/auth/password')) {
                return $response;
            }
            if ($response->getStatusCode() >= 500) {
                return response()->json(['message' => 'Server error.'], $response->getStatusCode());
            }
            if ($response instanceof JsonResponse) {
                $data = $response->getData(true);
                unset($data['exception'], $data['file'], $data['line'], $data['trace']);
                $response->setData($data);
            }

            return $response;
        });
    })->create();

<?php

namespace App\Providers;

use App\Contracts\AiProviderInterface;
use App\Models\Company;
use App\Models\User;
use App\Models\Warehouse;
use App\Policies\CompanyPolicy;
use App\Policies\UserPolicy;
use App\Policies\WarehousePolicy;
use App\Services\AI\OllamaProvider;
use App\Services\PermissionService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);

        $this->app->bind(
            AiProviderInterface::class,
            function ($app) {

                return match (config('ai.provider')) {

                    'ollama' => $app->make(
                        OllamaProvider::class
                    ),

                    default => throw new RuntimeException(
                        'Unsupported AI provider.'
                    ),

                };
            }
        );
    }

    public function boot(): void
    {
        Gate::policy(Company::class, CompanyPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Warehouse::class, WarehousePolicy::class);

        RateLimiter::for('platform-password', fn (Request $request) => Limit::perMinute(5)
            ->by((string) ($request->user()?->id ?? $request->ip())));

        foreach (['tenant-password', 'tenant-employee-password'] as $limiter) {
            RateLimiter::for($limiter, fn (Request $request) => Limit::perMinute(5)
                ->by((string) ($request->user()?->id ?? $request->ip())));
        }

        foreach (['intelligence-read' => 30, 'intelligence-write' => 10] as $limiter => $limit) {
            RateLimiter::for($limiter, fn (Request $request) => Limit::perMinute($limit)
                ->by($request->user()->company_id.':'.$request->user()->id));
        }

        RateLimiter::for('checkout-status', fn (Request $request) => Limit::perMinute(30)
            ->by((string) $request->user()->id));
        RateLimiter::for('checkout-start', fn (Request $request) => [
            Limit::perMinute(6)->by('actor:'.$request->user()->id),
            Limit::perMinute(6)->by('company:'.$request->user()->company_id),
        ]);
        RateLimiter::for('ai-history', fn (Request $request) => Limit::perMinute(30)->by((string) $request->user()->id));
        RateLimiter::for('ai-messages', fn (Request $request) => [
            Limit::perMinute(6)->by('actor:'.$request->user()->id),
            Limit::perMinute(30)->by('company:'.$request->user()->company_id),
        ]);

        foreach ([...config('permissions.platform'), ...config('permissions.company')] as $permission) {
            Gate::define($permission, fn (User $user) => app(PermissionService::class)->allowsOperation($user, $permission));
        }
    }
}

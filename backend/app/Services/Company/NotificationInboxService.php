<?php

namespace App\Services\Company;

use App\Enums\UserRole;
use App\Models\AppNotification;
use App\Models\User;
use App\Services\AccountAccess;
use App\Services\Company\Intelligence\InventoryIntelligenceAlertService;
use App\Services\CompanyAccess;
use App\Services\PermissionService;
use App\Support\Platform\PlatformList;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class NotificationInboxService
{
    public function __construct(
        private readonly AccountWrite $writes,
        private readonly PermissionService $permissions,
        private readonly AccountAccess $accounts,
        private readonly CompanyAccess $companies,
        private readonly OperationalWrite $operations,
    ) {}

    private function forRecipient(User $actor): Builder
    {
        $actor = $this->accounts->current($actor);
        abort_unless($actor && $actor->company_id === app(TenantContext::class)->requireCompanyId()
            && $this->permissions->hasPermission($actor, 'company.notifications.view'), 403);
        abort_if($actor->must_change_password, response()->json([
            'message' => 'Change your temporary password to continue.', 'code' => 'password_change_required',
        ], 403));
        $administrator = $actor->role === UserRole::CompanyAdmin;
        if (! $administrator) {
            abort_unless($this->companies->isActive($actor->company_id), response()->json([
                'message' => 'An active company is required.', 'code' => 'company_inactive',
            ], 403));
            abort_unless($this->companies->activeSubscription($actor->company_id), response()->json([
                'message' => 'A valid active subscription is required.', 'code' => 'subscription_inactive',
            ], 403));
        }

        return AppNotification::query()->forTenant()->where('user_id', $actor->id)
            ->when(! $administrator || ! $this->permissions->allowsOperation($actor, 'company.forecasting.view'),
                fn (Builder $query) => $query->where('type', '<>', InventoryIntelligenceAlertService::TYPE));
    }

    public function paginate(User $actor, array $filters): LengthAwarePaginator
    {
        $query = PlatformList::filters($this->forRecipient($actor), $filters, ['type']);
        if (isset($filters['read'])) {
            (bool) $filters['read'] ? $query->whereNotNull('read_at') : $this->onlyUnread($query);
        }

        return PlatformList::paginate($query, $filters);
    }

    public function recent(User $actor): Collection
    {
        return $this->forRecipient($actor)->latest()->orderByDesc('id')->limit(5)->get();
    }

    public function unreadCount(User $actor): int
    {
        return $this->unread($actor)->count();
    }

    public function markRead(Request $request, string $id): void
    {
        $this->write($request, function (User $actor) use ($id) {
            $query = $this->forRecipient($actor)->whereKey($id);
            abort_unless((clone $query)->exists(), 404);
            $query->whereNull('read_at')->update(['read_at' => now()]);
        });
    }

    public function markAllRead(Request $request): void
    {
        $this->write($request, fn (User $actor) => $this->unread($actor)->update(['read_at' => now()]));
    }

    private function write(Request $request, Closure $operation): void
    {
        if ($request->user()->role === UserRole::CompanyAdmin) {
            $this->writes->run($request, $operation);

            return;
        }

        $this->operations->runForOperations($request,
            [UserRole::WarehouseManager, UserRole::WarehouseEmployee, UserRole::PurchasingOfficer],
            'company.notifications.view', fn ($company, User $actor) => $operation($actor));
    }

    private function unread(User $actor): Builder
    {
        return $this->onlyUnread($this->forRecipient($actor));
    }

    private function onlyUnread(Builder $notifications): Builder
    {
        return $notifications->whereNull('read_at')->where(fn (Builder $query) => $query
            ->where('type', '<>', InventoryIntelligenceAlertService::TYPE)->orWhereNull('resolved_at'));
    }
}

<?php

namespace App\Services\Company;

use App\Models\{AppNotification, User};
use App\Services\Company\Intelligence\InventoryIntelligenceAlertService;
use App\Services\PermissionService;
use App\Support\Platform\PlatformList;
use Illuminate\Database\Eloquent\{Builder, Collection};
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class NotificationInboxService
{
    public function __construct(
        private readonly AccountWrite $writes,
        private readonly PermissionService $permissions,
    ) {}

    private function forRecipient(User $actor): Builder
    {
        return AppNotification::query()->forTenant()->where('user_id', $actor->id)
            ->when(!$this->permissions->allowsOperation($actor, 'company.forecasting.view'),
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
        $this->writes->run($request, function (User $actor) use ($id) {
            $query = $this->forRecipient($actor)->whereKey($id);
            abort_unless((clone $query)->exists(), 404);
            $query->whereNull('read_at')->update(['read_at' => now()]);
        });
    }

    public function markAllRead(Request $request): void
    {
        $this->writes->run($request, fn (User $actor) => $this->unread($actor)->update(['read_at' => now()]));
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

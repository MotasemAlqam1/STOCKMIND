<?php

namespace App\Services\Company;

use App\Models\{AppNotification, User};
use App\Support\Platform\PlatformList;
use Illuminate\Database\Eloquent\{Builder, Collection};
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class NotificationInboxService
{
    public function __construct(private readonly AccountWrite $writes) {}

    private function forRecipient(User $actor): Builder
    {
        return AppNotification::query()->forTenant()->where('user_id', $actor->id);
    }

    public function paginate(User $actor, array $filters): LengthAwarePaginator
    {
        $query = PlatformList::filters($this->forRecipient($actor), $filters, ['type']);
        if (isset($filters['read'])) {
            (bool) $filters['read'] ? $query->whereNotNull('read_at') : $query->whereNull('read_at');
        }

        return PlatformList::paginate($query, $filters);
    }

    public function recent(User $actor): Collection
    {
        return $this->forRecipient($actor)->latest()->orderByDesc('id')->limit(5)->get();
    }

    public function unreadCount(User $actor): int
    {
        return $this->forRecipient($actor)->whereNull('read_at')->count();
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
        $this->writes->run($request, fn (User $actor) => $this->forRecipient($actor)->whereNull('read_at')->update(['read_at' => now()]));
    }
}

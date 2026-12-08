<?php

namespace App\Services\Company;

use App\Models\{Company, Payment, Subscription, User};
use App\Services\CompanyAccess;
use App\Support\Platform\PlatformList;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

class BillingService
{
    public function __construct(private readonly CompanyAccess $access) {}

    public function ownCompany(User $actor): Company
    {
        $company = Company::query()->forTenant()->firstOrFail();
        Gate::forUser($actor)->authorize('view', $company);

        return $company;
    }

    public function currentSubscription(Company $company, ?CarbonInterface $at = null): ?Subscription
    {
        return $this->access->activeSubscription($company->id, $at)?->setAttribute('effective_status', 'active');
    }

    public function subscriptions(User $actor, array $filters): LengthAwarePaginator
    {
        $company = $this->ownCompany($actor);
        $at = now();
        $currentId = $this->currentSubscription($company, $at)?->id;
        $query = PlatformList::filters(Subscription::query()->forTenant(), $filters, ['status', 'billing_cycle']);
        PlatformList::dates($query, $filters, 'expires_at');

        return PlatformList::paginate($query, $filters)->through(fn (Subscription $row) => $row
            ->setAttribute('effective_status', $this->effectiveStatus($row, $at, $currentId)));
    }

    public function subscription(User $actor, Subscription $row): Subscription
    {
        $company = $this->ownCompany($actor);
        abort_unless($row->company_id === $company->id, 404);
        $at = now();

        return $row->setAttribute('effective_status', $this->effectiveStatus($row, $at, $this->currentSubscription($company, $at)?->id));
    }

    public function payments(User $actor, array $filters): LengthAwarePaginator
    {
        $this->ownCompany($actor);
        if (isset($filters['subscription_id'])) {
            Subscription::query()->forTenant()->findOrFail($filters['subscription_id'], ['id']);
        }
        $query = PlatformList::filters(Payment::query()->forTenant(), $filters, ['subscription_id', 'provider', 'status', 'currency']);
        PlatformList::dates($query, $filters, 'created_at');

        return PlatformList::paginate($query, $filters);
    }

    public function payment(User $actor, Payment $row): Payment
    {
        abort_unless($row->company_id === $this->ownCompany($actor)->id, 404);

        return $row;
    }

    public function effectiveStatus(Subscription $row, CarbonInterface $at, ?int $currentId = null): string
    {
        $status = $row->getRawOriginal('status');
        if ($row->getRawOriginal('cancelled_at') !== null || $status === 'cancelled') {
            return 'cancelled';
        }
        if ($status === 'pending' || $status === 'expired') {
            return $status;
        }
        if ($status !== 'active') {
            return 'invalid';
        }

        $start = CompanyAccess::date($row->getRawOriginal('starts_at'));
        $end = CompanyAccess::date($row->getRawOriginal('expires_at'));

        return match (true) {
            !$start || !$end || !$start->lt($end) => 'invalid',
            $end->lte($at) => 'expired',
            !is_array($row->plan_snapshot) || array_is_list($row->plan_snapshot) => 'invalid',
            $start->gt($at) => 'scheduled',
            $row->id === $currentId => 'active',
            default => 'invalid',
        };
    }

    public function statusSubscription(Company $company, CarbonInterface $at): array
    {
        $windows = $this->access->activeWindows($at)->forTenant()->orderBy('id')->limit(2)->get();
        if ($windows->count() > 1) {
            return ['overlapping', null];
        }
        if ($windows->isNotEmpty()) {
            $current = $this->currentSubscription($company, $at);

            return $current ? ['active', $current] : ['invalid', $windows->first()];
        }

        $history = Subscription::query()->forTenant();
        $scheduled = (clone $history)->where('status', 'active')->whereNull('cancelled_at')
            ->where('starts_at', '>', $at)->orderBy('starts_at')->orderBy('id')->cursor()
            ->first(fn (Subscription $row) => $this->effectiveStatus($row, $at) === 'scheduled');
        if ($scheduled) {
            return ['scheduled', $scheduled];
        }

        $row = (clone $history)->where('status', 'pending')->whereNull('cancelled_at')->latest()->orderByDesc('id')->first()
            ?? $history->latest()->orderByDesc('id')->first();

        return $row ? [$this->effectiveStatus($row, $at), $row] : ['none', null];
    }
}

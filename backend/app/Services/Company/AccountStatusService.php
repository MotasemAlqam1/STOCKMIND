<?php

namespace App\Services\Company;

use App\Enums\CompanyStatus;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AccountAccess;
use App\Services\CompanyAccess;

class AccountStatusService
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly AccountAccess $accounts,
    ) {}

    public function data(User $actor): array
    {
        [, $status] = $this->snapshot($actor);

        return $status;
    }

    /** @return array{User, array, ?Subscription} */
    public function snapshot(User $actor): array
    {
        $company = $this->billing->ownCompany($actor);
        $actor = User::query()->forTenant()->findOrFail($actor->id);
        abort_unless($this->accounts->isEligible($actor), 403);
        [$state, $row] = $this->billing->statusSubscription($company, now());
        $status = $company->getRawOriginal('status');
        $reason = match (true) {
            $actor->must_change_password => 'password_change_required',
            $status !== CompanyStatus::Active->value => 'company_inactive',
            $state !== 'active' => 'subscription_inactive',
            default => null,
        };

        return [$actor, [
            'company_status' => $status, 'subscription_state' => $state, 'operations_allowed' => $reason === null,
            'reason_code' => $reason, 'must_change_password' => $actor->must_change_password,
            'subscription' => $row ? [
                'starts_at' => CompanyAccess::date($row->getRawOriginal('starts_at'))?->toISOString(),
                'expires_at' => CompanyAccess::date($row->getRawOriginal('expires_at'))?->toISOString(),
            ] : null,
        ], $row];
    }
}

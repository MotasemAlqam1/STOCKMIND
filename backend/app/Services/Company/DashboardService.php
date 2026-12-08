<?php

namespace App\Services\Company;

use App\Http\Resources\Company\CompanySubscriptionResource;
use App\Http\Resources\Platform\NotificationResource;
use App\Models\User;

class DashboardService
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly PlanUsageService $usage,
        private readonly NotificationInboxService $inbox,
    ) {}

    public function data(User $actor): array
    {
        $company = $this->billing->ownCompany($actor);
        $subscription = $this->billing->currentSubscription($company);
        $employees = $this->usage->employeeCounts();
        $usage = $this->usage->data($subscription, $employees['active']);

        return [
            'employees' => $employees, 'warehouse_count' => $usage['warehouses']['used'], 'part_count' => $usage['parts']['used'],
            'current_subscription' => $subscription ? new CompanySubscriptionResource($subscription) : null,
            'usage' => $usage, 'recent_notifications' => NotificationResource::collection($this->inbox->recent($actor)),
        ];
    }
}

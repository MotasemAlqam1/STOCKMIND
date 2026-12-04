<?php

namespace Tests\Unit;

use App\Enums\BillingCycle;
use App\Services\Platform\SubscriptionService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class SubscriptionCalendarTest extends TestCase
{
    public function test_calendar_billing_clamps_at_month_end_and_leap_day(): void
    {
        $service = app(SubscriptionService::class);

        $this->assertSame('2024-02-29', $service->expiration(CarbonImmutable::parse('2024-01-31'), BillingCycle::Monthly)->toDateString());
        $this->assertSame('2023-02-28', $service->expiration(CarbonImmutable::parse('2023-01-31'), BillingCycle::Monthly)->toDateString());
        $this->assertSame('2025-02-28', $service->expiration(CarbonImmutable::parse('2024-02-29'), BillingCycle::Annual)->toDateString());
    }
}

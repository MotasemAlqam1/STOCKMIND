<?php

namespace App\Services\Platform;

use App\Enums\UserRole;
use App\Models\AppNotification;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class NotificationService
{
    public function forPlatformUser(User $user): Builder
    {
        return AppNotification::query()->whereNull('company_id')->where('user_id', $user->id);
    }

    public function registered(Company $company): void
    {
        User::query()->whereNull('company_id')->where('role', UserRole::SuperAdmin->value)
            ->where('is_active', true)->select('id')->eachById(
                fn (User $user) => $this->send($user, null, 'company.registered', 'Company awaiting approval',
                    'A company has registered and is awaiting review.', "company:{$company->id}:registered", ['company_id' => $company->id]),
            );
    }

    public function companyAdmins(Company $company, string $type, string $title, string $message, string $event, array $data = []): void
    {
        $company->users()->where('role', UserRole::CompanyAdmin->value)->where('is_active', true)
            ->select('id')->eachById(fn (User $user) => $this->send(
                $user, $company->id, $type, $title, $message, $event, ['company_id' => $company->id, ...$data],
            ));
    }

    public function stripePaymentReview(int $eventId, ?int $paymentId): void
    {
        User::query()->whereNull('company_id')->where('role', UserRole::SuperAdmin->value)
            ->where('is_active', true)->select('id')->eachById(fn (User $user) => $this->send(
                $user, null, 'payment.stripe_review', 'Stripe payment requires review',
                'Review the payment event before changing billing or subscription state.',
                $paymentId === null ? "stripe:event:{$eventId}:review" : "stripe:payment:{$paymentId}:review",
                ['payment_event_id' => $eventId, 'payment_id' => $paymentId],
            ));
    }

    public function send(User $user, ?int $companyId, string $type, string $title, string $message, string $event, array $data): void
    {
        $notification = new AppNotification;
        $notification->forceFill([
            'user_id' => $user->id, 'company_id' => $companyId, 'type' => $type,
            'title' => $title, 'message' => $message, 'data' => $data, 'deduplication_key' => $event,
        ]);

        DB::table($notification->getTable())->upsert([[
            ...$notification->getAttributes(), 'created_at' => now(), 'updated_at' => now(),
        ]], ['user_id', 'deduplication_key'], ['deduplication_key']);
    }
}

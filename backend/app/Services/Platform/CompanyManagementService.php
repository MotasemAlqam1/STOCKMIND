<?php

namespace App\Services\Platform;

use App\Enums\CompanyStatus;
use App\Models\Company;
use App\Models\User;
use App\Support\Platform\Conflict;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CompanyManagementService
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function transition(User $actor, string $id, string $action, ?string $reason = null): Company
    {
        if ($action === 'reject' && trim((string) $reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A rejection reason is required.']);
        }

        [$from, $to, $eventType] = match ($action) {
            'approve' => [CompanyStatus::Pending, CompanyStatus::Active, 'approved'],
            'reject' => [CompanyStatus::Pending, CompanyStatus::Rejected, 'rejected'],
            'suspend' => [CompanyStatus::Active, CompanyStatus::Suspended, 'suspended'],
            'reactivate' => [CompanyStatus::Suspended, CompanyStatus::Active, 'reactivated'],
        };
        $event = (string) Str::ulid();

        return DB::transaction(function () use ($actor, $id, $action, $reason, $from, $to, $eventType, $event) {
            $company = Company::query()->lockForUpdate()->findOrFail($id);
            Gate::forUser($actor)->authorize($action, $company);

            if ($company->status !== $from) {
                throw new Conflict('company_transition_invalid', 'The company cannot make this status transition.');
            }

            $company->status = $to;
            if ($action === 'approve') {
                $company->approved_by = $actor->id;
                $company->approved_at = now();
                $company->rejection_reason = null;
            } elseif ($action === 'reject') {
                $company->rejection_reason = $reason;
            }
            $company->save();

            $title = "Company {$eventType}";
            $this->notifications->companyAdmins($company, "company.{$eventType}", $title,
                $reason ?? $title.'.', "company:{$company->id}:{$event}", ['status' => $to->value]);

            return $company->load('approvedBy:id,name');
        }, 3);
    }
}

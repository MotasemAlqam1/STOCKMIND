<?php

namespace App\Services\Platform;

use App\Models\Company;
use App\Models\User;
use App\Services\{EmployeeCapacity, TenantSessionCredentials};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class PlatformUserService
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly SessionRevocation $sessions,
        private readonly EmployeeCapacity $capacity,
        private readonly TenantSessionCredentials $credentials,
    ) {}

    public function setActive(User $actor, string $id, bool $active): User
    {
        $event = (string) Str::ulid();

        return DB::transaction(function () use ($actor, $id, $active, $event) {
            $identity = User::query()->findOrFail($id, ['company_id']);
            $company = $identity->company_id === null ? null : Company::query()->lockForUpdate()->find($identity->company_id);
            $user = User::query()->with('company:id,name,status')->lockForUpdate()->findOrFail($id);
            Gate::forUser($actor)->authorize('managePlatformAvailability', $user);
            abort_unless($company && $company->id === $user->company_id, 404);

            if ($user->is_active !== $active) {
                if ($active && in_array($user->role->value, EmployeeCapacity::roles(), true)) {
                    $this->capacity->requireSeat($company, platform: true);
                }
                $user->is_active = $active;
                $this->credentials->rotate($user);
                $this->sessions->revoke($user);
                $user->save();
                $action = $active ? 'activated' : 'deactivated';
                $this->notifications->send($user, $user->company_id, "user.{$action}", "Account {$action}",
                    "Your account was {$action} by a platform administrator.", "user:{$user->id}:{$event}", []);
            }

            return $user;
        }, 3);
    }
}

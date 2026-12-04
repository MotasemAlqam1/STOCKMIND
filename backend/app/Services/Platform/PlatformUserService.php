<?php

namespace App\Services\Platform;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class PlatformUserService
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly SessionRevocation $sessions,
    ) {}

    public function setActive(User $actor, string $id, bool $active): User
    {
        $event = (string) Str::ulid();

        return DB::transaction(function () use ($actor, $id, $active, $event) {
            $user = User::query()->with('company:id,name,status')->lockForUpdate()->findOrFail($id);
            Gate::forUser($actor)->authorize('managePlatformAvailability', $user);

            if ($user->is_active !== $active) {
                $user->is_active = $active;
                $user->setRememberToken(null);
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

<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;

class AccountAccess
{
    public function current(User $identity): ?User
    {
        if (!$identity->exists || $identity->getRawOriginal('id') === null) {
            return null;
        }

        $user = User::query()->find($identity->getRawOriginal('id'));

        return $user && $this->isEligible($user) ? $user : null;
    }

    public function isEligible(User $user): bool
    {
        $role = UserRole::tryFrom((string) $user->getRawOriginal('role'));

        if (!$user->is_active || $role === null) {
            return false;
        }

        return $role === UserRole::SuperAdmin
            ? $user->company_id === null
            : $user->company_id !== null && Company::query()->whereKey($user->company_id)->exists();
    }
}

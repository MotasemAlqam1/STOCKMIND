<?php

namespace App\Services\Company;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\TenantSessionCredentials;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountWrite
{
    public function __construct(private readonly TenantSessionCredentials $credentials) {}

    public function run(Request $request, Closure $operation): mixed
    {
        return DB::transaction(function () use ($request, $operation) {
            $actor = User::query()->forTenant()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->is_active && $actor->getRawOriginal('role') === UserRole::CompanyAdmin->value, 403);
            abort_unless($this->credentials->matches($request, $actor), 401);
            if ($actor->must_change_password) {
                abort(response()->json(['message' => 'Change your temporary password to continue.', 'code' => 'password_change_required'], 403));
            }

            return $operation($actor);
        }, 3);
    }
}

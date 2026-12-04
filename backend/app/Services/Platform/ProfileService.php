<?php

namespace App\Services\Platform;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ProfileService
{
    public function __construct(private readonly SessionRevocation $sessions) {}

    public function changePassword(Request $request, array $data): void
    {
        abort_unless($request->hasSession(), 419, 'An authenticated session is required.');
        $guard = Auth::guard('web');

        $user = DB::transaction(function () use ($request, $data) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->is_active && $user->company_id === null && $user->isSuperAdmin(), 403);
            if (!Hash::check($data['current_password'], $user->getAuthPassword())) {
                throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
            }

            $user->password = $data['password'];
            $user->must_change_password = false;
            $user->setRememberToken(null);
            $user->save();
            $this->sessions->revoke($user);

            return $user;
        }, 3);

        // The current request writes its session back under a fresh ID at the end of the middleware stack.
        $guard->setUser($user);
        $request->session()->regenerate(true);
    }
}

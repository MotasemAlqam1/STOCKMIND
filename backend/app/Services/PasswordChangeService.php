<?php

namespace App\Services;

use App\Models\User;
use App\Services\Platform\SessionRevocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB, Hash};
use Illuminate\Validation\ValidationException;

class PasswordChangeService
{
    public function __construct(
        private readonly AccountAccess $accounts,
        private readonly SessionRevocation $sessions,
        private readonly TenantSessionCredentials $credentials,
    ) {}

    public function change(Request $request, #[\SensitiveParameter] array $data, bool $platform = false): void
    {
        abort_unless($request->hasSession(), 419, 'An authenticated session is required.');
        $guard = Auth::guard('web');
        $user = DB::transaction(function () use ($request, $data, $platform) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($this->accounts->isEligible($user) && $user->isSuperAdmin() === $platform, 403);
            abort_unless($platform || $this->credentials->matches($request, $user), 401);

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

        $guard->setUser($user);
        $request->session()->regenerate(true);
        if (!$platform) {
            $this->credentials->pin($request, $user);
        }
    }
}

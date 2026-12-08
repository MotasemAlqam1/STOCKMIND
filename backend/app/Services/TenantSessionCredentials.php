<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class TenantSessionCredentials
{
    public const SESSION_KEY = 'stockmind.tenant_credentials';

    public function fingerprint(User $user): string
    {
        $credentials = json_encode([$user->id, $user->getAuthPassword(), $user->getRememberToken()], JSON_THROW_ON_ERROR);

        return hash_hmac('sha256', $credentials, config('app.key'));
    }

    public function pin(Request $request, User $user): void
    {
        $request->session()->put(self::SESSION_KEY, $this->fingerprint($user));
    }

    public function matches(Request $request, User $user): bool
    {
        if (!$request->hasSession() || Auth::guard('web')->id() !== $user->id
            || $request->session()->get(Auth::guard('web')->getName()) !== $user->id) {
            return false;
        }

        $fingerprint = $request->session()->get(self::SESSION_KEY);

        return is_string($fingerprint) && hash_equals($this->fingerprint($user), $fingerprint);
    }

    public function rotate(User $user): void
    {
        $user->setRememberToken(Str::random(60));
    }
}

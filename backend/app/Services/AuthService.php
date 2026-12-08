<?php
namespace App\Services;
use App\Enums\UserRole;
use App\Enums\CompanyStatus;
use App\Models\Company;
use App\Models\User;
use App\Services\Platform\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\QueryException;
use Symfony\Component\HttpKernel\Exception\HttpException;
class AuthService
{
    public function __construct(
        private readonly AccountAccess $accounts,
        private readonly NotificationService $notifications,
        private readonly TenantSessionCredentials $tenantCredentials,
    ) {}

    public function register(array $data): User
    {
        try {
            return DB::transaction(function () use ($data) {
                $company = Company::create($data['company']);
                $company->status = CompanyStatus::Pending;
                $company->save();
                $admin = $data['admin'];
                $user = new User(['name'=>$admin['name'],'email'=>$admin['email'],'phone'=>$admin['phone'] ?? null,'password'=>$admin['password']]);
                $user->company_id = $company->id;
                $user->role = UserRole::CompanyAdmin;
                $user->is_active = true;
                $user->save();
                $this->notifications->registered($company);
                return $user->load('company');
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062 && str_contains($e->getMessage(), 'users_email_unique')) {
                throw ValidationException::withMessages(['admin.email'=>'This email is already registered.']);
            }
            throw $e;
        }
    }
    public function login(Request $request, array $credentials): User
    {
        $key = 'stockmind:login:'.hash('sha256', $credentials['email'].'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw new HttpException(429, 'Too many login attempts.', null, ['Retry-After'=>(string) RateLimiter::availableIn($key)]);
        }
        // The guard may rehash the password during login. Serialize that write with password reset.
        $user = DB::transaction(function () use ($credentials) {
            $guard = Auth::guard('web');
            $credentials[] = static fn ($query) => $query->lockForUpdate();

            return $guard->attempt($credentials) ? $guard->user() : null;
        });
        if (!$user) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email'=>'Invalid credentials.']);
        }
        if (!$this->accounts->isEligible($user)) {
            $this->logout($request, currentDeviceOnly: true);
            RateLimiter::hit($key, 60);
            throw new HttpException(403, 'Account disabled.');
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        if (!$user->isSuperAdmin()) {
            $this->tenantCredentials->pin($request, $user);
        }

        return $user->load('company');
    }
    public function logout(Request $request, bool $currentDeviceOnly = false): void
    {
        $guard = Auth::guard('web');
        if ($currentDeviceOnly || $guard->user()?->company_id !== null) {
            $guard->logoutCurrentDevice();
        } else {
            $guard->logout();
        }
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}

<?php

namespace Tests\Feature;

use App\Enums\CompanyStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\AuthorizationTestCase;

class AuthenticationRegressionTest extends AuthorizationTestCase
{
    public function test_registration_and_pending_company_session_keep_existing_contract(): void
    {
        $password = Str::random(24);
        $email = Str::uuid().'@example.test';
        $registration = [
            'company' => ['name' => 'Registration Test', 'email' => 'company@example.test', 'phone' => '0000000000'],
            'admin' => ['name' => 'Company Admin', 'email' => $email, 'password' => $password, 'password_confirmation' => $password],
        ];

        $this->getJson('/sanctum/csrf-cookie')->assertNoContent();
        $this->postJson('/api/auth/register-company', $registration)
            ->assertCreated()
            ->assertJsonPath('data.role', 'company_admin')
            ->assertJsonPath('data.company.status', 'pending')
            ->assertJsonMissingPath('data.password');
        $this->assertGuest('web');
        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->postJson('/api/auth/register-company', $registration)->assertUnprocessable()->assertJsonValidationErrors('admin.email');

        $sessionId = session()->getId();
        $login = $this->postJson('/login', ['email' => $email, 'password' => $password])->assertOk();
        $this->assertAuthenticated('web');
        $this->assertNotSame($sessionId, session()->getId());
        $cookie = config('session.cookie');
        $this->withCredentials()->withCookie($cookie, $login->getCookie($cookie)->getValue())
            ->withHeader('Origin', 'http://localhost:5173');
        Auth::forgetGuards();
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.company.status', 'pending');
        $this->postJson('/logout')->assertOk();
        $this->assertGuest('web');
        // The test process reuses guard objects across simulated requests.
        Auth::forgetGuards();
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_failed_logins_are_rate_limited_and_invalid_account_role_is_denied(): void
    {
        $company = $this->company(CompanyStatus::Pending);
        $password = Str::random(24);
        $invalid = User::factory()->forCompany($company, UserRole::CompanyAdmin)->create(['password' => $password]);
        $invalid->forceFill(['company_id' => null])->save();
        $this->postJson('/login', ['email' => $invalid->email, 'password' => $password])->assertForbidden();
        $this->assertGuest('web');

        $user = User::factory()->superAdmin()->create(['password' => $password]);
        $wrong = ['email' => $user->email, 'password' => Str::random(24)];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/login', $wrong)->assertUnprocessable()->assertJsonValidationErrors('email');
        }
        $this->postJson('/login', ['email' => $user->email, 'password' => $password])->assertTooManyRequests();
    }
}

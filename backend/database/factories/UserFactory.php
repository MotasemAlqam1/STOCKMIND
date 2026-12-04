<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserFactory extends Factory
{
    protected static ?string $password = null;

    public function definition(): array
    {
        return [
            'company_id' => fn () => Company::create([
                'name' => fake()->company(),
                'email' => fake()->companyEmail(),
                'phone' => fake()->phoneNumber(),
            ])->id,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => UserRole::WarehouseEmployee,
            'is_active' => true,
            'must_change_password' => false,
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(['email_verified_at' => null]);
    }

    public function superAdmin(): static
    {
        return $this->state(['company_id' => null, 'role' => UserRole::SuperAdmin]);
    }

    public function forCompany(Company $company, UserRole $role = UserRole::WarehouseEmployee): static
    {
        if ($role === UserRole::SuperAdmin) {
            throw new \InvalidArgumentException('Super admin cannot belong to a company.');
        }
        return $this->state(['company_id' => $company->id, 'role' => $role]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}

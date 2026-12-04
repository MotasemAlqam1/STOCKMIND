<?php
namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = strtolower(trim((string) config('stockmind_seed.admin_email')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Set a valid STOCKMIND_ADMIN_EMAIL.');
        }
        $user = User::where('email', $email)->first();
        if ($user) {
            if ($user->role !== UserRole::SuperAdmin || $user->company_id !== null) {
                throw new RuntimeException('Email belongs to another account; refusing to change its role.');
            }
            return; // Never reset existing credentials or account status.
        }
        $password = config('stockmind_seed.admin_password');
        if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72 || $password === config('stockmind_seed.demo_password')) {
            throw new RuntimeException('Set a distinct admin password of 12–72 bytes.');
        }
        $user = new User;
        $user->name = config('stockmind_seed.admin_name');
        $user->email = $email;
        $user->password = $password;
        $user->role = UserRole::SuperAdmin;
        $user->company_id = null;
        $user->is_active = true;
        $user->email_verified_at = now();
        $user->save();
    }
}

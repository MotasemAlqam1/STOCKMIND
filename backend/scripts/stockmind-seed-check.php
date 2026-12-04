<?php
use App\Enums\{UserRole, PaymentStatus};
use App\Models\{Company, User, Plan, Subscription, Payment};
use Illuminate\Support\Facades\Hash;

$check = function ($ok, $label) {
    if (!$ok) { throw new RuntimeException('FAIL: '.$label); }
    echo 'PASS: '.$label.PHP_EOL;
};
$admin = User::where('email', strtolower(trim((string) config('stockmind_seed.admin_email'))))->firstOrFail();
$check($admin->role === UserRole::SuperAdmin && $admin->company_id === null && $admin->is_active, 'Super Admin');
$check(Hash::check((string) config('stockmind_seed.admin_password'), $admin->password), 'Admin password matches');
$check(Plan::whereIn('name', ['Starter','Business','Enterprise'])->count() === 3, 'Three plans');
$ids = Company::where('email', 'like', '%@stockmind-demo.test')->pluck('id');
$check($ids->count() === 6, 'Six demo companies');
$check(User::whereIn('company_id', $ids)->where('role', 'company_admin')->count() === 6, 'Six demo admins');
$check(Subscription::whereIn('company_id', $ids)->count() === 4, 'Four demo subscriptions');
$check(Payment::whereIn('company_id', $ids)->count() === 4, 'Four demo payments');
$check(Payment::whereIn('company_id', $ids)->where('status', PaymentStatus::Paid->value)->count() === 3, 'Three paid demo records');
$check(Subscription::whereIn('company_id', $ids)->get()->every(fn ($s) => is_array($s->plan_snapshot)), 'Plan snapshots');
echo 'SEED CHECK COMPLETE'.PHP_EOL;

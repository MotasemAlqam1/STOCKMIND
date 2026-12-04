<?php
namespace Database\Seeders;

use App\Enums\{ActivationMethod, BillingCycle, CompanyStatus, PaymentProvider, PaymentStatus, SubscriptionStatus, UserRole};
use App\Models\{Company, Payment, Plan, Subscription, User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class StockmindDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local', 'testing')) {
            throw new RuntimeException('Demo data is allowed only in local/testing.');
        }
        $password = config('stockmind_seed.demo_password');
        if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72 || $password === config('stockmind_seed.admin_password')) {
            throw new RuntimeException('Set a distinct demo password of 12–72 bytes.');
        }
        $admin = User::where('email', strtolower(trim((string) config('stockmind_seed.admin_email'))))->firstOrFail();
        if ($admin->role !== UserRole::SuperAdmin || $admin->company_id !== null || !$admin->is_active) {
            throw new RuntimeException('Run the base seeder with an active Super Admin first.');
        }
        DB::transaction(function () use ($admin, $password) {
            foreach ([
                ['atlas', 'Atlas Auto Parts', CompanyStatus::Active, 'Business', 'active'],
                ['vertex', 'Vertex Motors', CompanyStatus::Active, 'Enterprise', 'active'],
                ['nova', 'Nova Parts', CompanyStatus::Active, 'Starter', 'expired'],
                ['orbit', 'Orbit Supplies', CompanyStatus::Pending, 'Starter', 'pending'],
                ['summit', 'Summit Parts', CompanyStatus::Suspended, null, null],
                ['horizon', 'Horizon Motors', CompanyStatus::Rejected, null, null],
            ] as [$slug, $name, $status, $planName, $subStatus]) {
                $email = "admin.{$slug}@stockmind-demo.test";
                $contact = "{$slug}@stockmind-demo.test";
                $existing = User::where('email', $email)->first();
                if ($existing) {
                    if ($existing->role !== UserRole::CompanyAdmin || $existing->company?->email !== $contact) {
                        throw new RuntimeException('Demo email collision: '.$email);
                    }
                    continue; // Preserve edited demo records; no duplicate subscriptions.
                }
                if (Company::where('email', $contact)->exists()) {
                    throw new RuntimeException('Demo company email collision: '.$contact);
                }
                $company = new Company(['name' => $name.' (Demo)', 'email' => $contact, 'phone' => '0790000000']);
                $company->status = $status;
                if (in_array($status, [CompanyStatus::Active, CompanyStatus::Suspended], true)) {
                    $company->approved_by = $admin->id;
                    $company->approved_at = now()->subDays(70);
                }
                if ($status === CompanyStatus::Rejected) {
                    $company->rejection_reason = 'Demo: registration details incomplete';
                }
                $company->save();
                $user = new User(['name' => $name.' Admin', 'email' => $email, 'password' => $password]);
                $user->company_id = $company->id;
                $user->role = UserRole::CompanyAdmin;
                $user->email_verified_at = now();
                $user->save();
                if ($planName === null) { continue; }
                $plan = Plan::where('name', $planName)->firstOrFail();
                $sub = new Subscription;
                $sub->company_id = $company->id;
                $sub->plan_id = $plan->id;
                $sub->price = $plan->monthly_price;
                $sub->currency = $plan->currency;
                $sub->plan_snapshot = $plan->only(['name','monthly_price','annual_price','currency','warehouse_limit','employee_limit','part_limit','has_forecasting','has_ai_chatbot']);
                $sub->billing_cycle = BillingCycle::Monthly;
                $sub->status = SubscriptionStatus::from($subStatus);
                $sub->activation_method = ActivationMethod::Manual;
                if ($subStatus !== 'pending') {
                    $sub->activated_by = $admin->id;
                    $sub->starts_at = $subStatus === 'expired' ? now()->subMonthsNoOverflow(2) : now()->subDays(5);
                    $sub->expires_at = $sub->starts_at->copy()->addMonthNoOverflow();
                }
                $sub->save();
                $payment = new Payment;
                $payment->company_id = $company->id;
                $payment->subscription_id = $sub->id;
                $payment->amount = $sub->price;
                $payment->currency = $sub->currency;
                $payment->provider = PaymentProvider::Manual;
                $payment->status = $subStatus === 'pending' ? PaymentStatus::Pending : PaymentStatus::Paid;
                if ($subStatus !== 'pending') {
                    $payment->paid_at = $sub->starts_at;
                    $payment->recorded_by = $admin->id;
                }
                $payment->save();
            }
        });
    }
}

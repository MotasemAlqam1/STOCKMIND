<?php

use App\Enums\{BillingCycle, CompanyStatus, UserRole};
use App\Models\{Company, Payment, PaymentEvent, Plan, Subscription, User};
use App\Services\CompanyAccess;
use App\Services\Company\Operations\PartSku;
use App\Services\Platform\SubscriptionService;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/stockmind-company-test-support.php';

function milestone07Boot(): array
{
    [$app, $proof] = companyTestBoot();
    $nonce = getenv('STOCKMIND_M07_PROOF') ?: '';
    $syntheticKey = 'sk_test_'.'fixtureOnly';
    $signing = getenv('STRIPE_WEBHOOK_SECRET') ?: '';
    if (!preg_match('/\A[a-f0-9]{64}\z/', $nonce) || !$app->environment('local') || config('app.debug')
        || $app->configurationIsCached() || config('app.url') !== 'http://127.0.0.1:18081'
        || config('cache.default') !== 'database' || config('cache.prefix') !== getenv('CACHE_PREFIX')
        || config('cache.stores.database.connection') !== null || config('cache.stores.database.lock_connection') !== null
        || config('services.stripe.secret') !== $syntheticKey || config('services.stripe.account_id') !== 'acct_fixture'
        || !preg_match('/\Awhsec_[a-f0-9]{48}\z/', $signing) || config('services.stripe.webhook_secret') !== $signing) {
        throw new RuntimeException('The Milestone 07 disposable runtime is not configured.');
    }

    return [$app, [...$proof, 'nonce' => $nonce, 'cache' => 'database']];
}

function milestone07Seed(string $password): array
{
    companyTestEmpty();
    foreach (milestone07Tables() as $table) {
        if (DB::table($table)->exists()) {
            throw new RuntimeException('A Milestone 07 fixture table already contains data.');
        }
    }
    $actor = static fn (Company $company) => User::factory()->forCompany($company, UserRole::CompanyAdmin)
        ->create(['password' => $password, 'is_active' => true, 'must_change_password' => false]);
    $operator = User::factory()->superAdmin()->create(['password' => $password, 'is_active' => true]);
    $payer = $actor(companyTestCompany('M07 checkout'));
    $paid = $actor(companyTestCompany('M07 fulfillment'));
    $review = $actor(companyTestCompany('M07 review'));
    $chat = $actor(companyTestCompany('M07 AI'));
    $peer = $actor($chat->company);
    $denied = $actor(companyTestCompany('M07 AI without entitlement'));
    $plan = Plan::create(['name' => 'M07 synthetic purchased plan', 'monthly_price' => '1.25', 'currency' => 'USD',
        'has_ai_chatbot' => true, 'has_forecasting' => false]);
    $basic = Plan::create(['name' => 'M07 synthetic basic plan', 'monthly_price' => '1.25', 'currency' => 'USD']);
    $terms = app(SubscriptionService::class);
    $create = static fn (User $user, Plan $purchase) => $terms->create($operator, $user->company_id, $purchase->id, BillingCycle::Monthly);
    $checkout = $create($payer, $plan);
    $successful = $create($paid, $plan);
    $mismatch = $create($review, $basic);
    $terms->activate($operator, (string) $create($chat, $plan)->id, true);
    $terms->activate($operator, (string) $create($denied, $basic)->id, true);
    $capture = milestone07Reserve($successful);
    $reconcile = milestone07Reserve($mismatch);
    $review->company->forceFill(['status' => CompanyStatus::Suspended])->save();

    $warehouse = DB::table('warehouses')->insertGetId(['company_id' => $chat->company_id, 'name' => 'Verification warehouse',
        'code' => 'CHAT', 'address' => 'Synthetic address', 'is_active' => true, 'created_at' => now()->subDays(60)]);
    $outside = DB::table('warehouses')->insertGetId(['company_id' => $denied->company_id, 'name' => 'Other verification warehouse',
        'code' => 'OTHER', 'address' => 'Synthetic address', 'is_active' => true]);
    $category = DB::table('categories')->insertGetId(['company_id' => $chat->company_id, 'name' => 'Synthetic category', 'is_active' => true]);
    $part = DB::table('parts')->insertGetId(['company_id' => $chat->company_id, 'category_id' => $category, 'name' => 'Verification part',
        'sku' => (new PartSku)->generate(), 'is_active' => true, 'created_at' => now()->subDays(60)]);
    $floor = DB::table('warehouse_floors')->insertGetId(['company_id' => $chat->company_id, 'warehouse_id' => $warehouse,
        'name' => 'Synthetic floor', 'floor_number' => 1, 'is_active' => true]);
    $shelf = DB::table('shelves')->insertGetId(['company_id' => $chat->company_id, 'warehouse_floor_id' => $floor, 'code' => 'TEST', 'is_active' => true]);
    DB::table('inventory')->insert(['company_id' => $chat->company_id, 'part_id' => $part, 'shelf_id' => $shelf, 'quantity' => 17]);

    return [
        'payer_email' => $payer->email, 'paid_email' => $paid->email, 'chat_email' => $chat->email, 'peer_email' => $peer->email,
        'denied_email' => $denied->email, 'platform_email' => $operator->email, 'pending_term' => $checkout->id, 'paid_term' => $successful->id,
        'review_term' => $mismatch->id, 'warehouse' => $warehouse, 'foreign_warehouse' => $outside, 'part' => $part,
        'captured_payment' => $capture->id, 'review_payment' => $reconcile->id,
        ...milestone07Signed($capture, 'evt_fixturePaid', 'paid'),
        ...milestone07Signed($reconcile, 'evt_fixtureMismatch', 'mismatch', 124),
        ...milestone07Signed($reconcile, 'evt_fixtureReview', 'review'),
    ];
}

function milestone07Tables(): array
{
    return ['ai_chats', 'payment_events', 'inventory', 'shelves', 'warehouse_floors', 'parts', 'categories'];
}

function milestone07Cleanup(): array
{
    DB::transaction(function () {
        foreach (milestone07Tables() as $table) {
            DB::table($table)->delete();
        }
        companyTestCleanup();
    });

    return ['clean' => collect(milestone07Tables())->every(fn (string $table) => !DB::table($table)->exists())];
}

function milestone07Reserve(Subscription $term): Payment
{
    $row = new Payment;
    $row->forceFill(['company_id' => $term->company_id, 'subscription_id' => $term->id, 'provider' => 'stripe',
        'status' => 'pending', 'amount' => $term->price, 'currency' => $term->currency])->save();
    $row->forceFill(['stripe_session_id' => 'cs_test_PaidFixture'.$row->id])->save();

    return $row;
}

function milestone07Session(Payment $payment, bool $paid): array
{
    return [
        'object' => 'checkout.session', 'id' => ($paid ? 'cs_test_PaidFixture' : 'cs_test_OpenFixture').$payment->id,
        'mode' => 'payment', 'status' => $paid ? 'complete' : 'open', 'livemode' => false, 'currency' => 'usd',
        'payment_status' => $paid ? 'paid' : 'unpaid', 'amount_total' => 125,
        'client_reference_id' => (string) $payment->id, 'expires_at' => $payment->created_at->timestamp + 7200,
        'metadata' => ['payment_id' => (string) $payment->id, 'subscription_id' => (string) $payment->subscription_id,
            'company_id' => (string) $payment->company_id],
        'payment_intent' => $paid ? ['object' => 'payment_intent', 'id' => 'pi_fixture'.$payment->id, 'livemode' => false,
            'status' => 'succeeded', 'currency' => 'usd', 'amount' => 125, 'amount_received' => 125] : null,
        'url' => $paid ? null : 'https://checkout.stripe.com/c/pay/cs_test_OpenFixture'.$payment->id,
    ];
}

function milestone07Signed(Payment $payment, string $id, string $label, int $minor = 125): array
{
    $snapshot = milestone07Session($payment, true);
    $snapshot['payment_intent'] = $snapshot['payment_intent']['id'];
    $snapshot['amount_total'] = $minor;
    $timestamp = time();
    $body = json_encode(['object' => 'event', 'id' => $id, 'livemode' => false, 'type' => 'checkout.session.completed',
        'created' => $timestamp, 'data' => ['object' => $snapshot]], JSON_THROW_ON_ERROR);
    $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, config('services.stripe.webhook_secret'));

    return [$label.'_body' => $body, $label.'_signature' => $signature];
}

function milestone07State(array $input): array
{
    $term = Subscription::findOrFail($input['paid_term']);
    $review = Subscription::findOrFail($input['review_term']);
    $payment = Payment::findOrFail($input['captured_payment']);
    $access = app(CompanyAccess::class);

    return [
        'paid' => $payment->status->value, 'paid_amount' => $payment->amount, 'currency' => $payment->currency,
        'paid_term' => $term->status->value, 'activation_method' => $term->activation_method->value,
        'paid_count' => $term->payments()->count(), 'checkout_count' => Subscription::findOrFail($input['pending_term'])->payments()->count(),
        'operational' => $access->allowsOperations($term->company_id),
        'ai_purchased' => $access->hasEntitlement($term->company_id, 'has_ai_chatbot'),
        'forecasting_purchased' => $access->hasEntitlement($term->company_id, 'has_forecasting'),
        'review_term' => $review->status->value, 'review_payment' => Payment::findOrFail($input['review_payment'])->status->value,
        'notifications' => DB::table('notifications')->where('company_id', $term->company_id)->where('type', 'subscription.activated')->count(),
        'manual_paid' => Payment::where('provider', 'manual')->where('status', 'paid')->count(),
        'events' => PaymentEvent::query()->orderBy('event_id')->get(['event_id', 'status', 'error_message'])->toArray(),
        'stock' => (string) DB::table('inventory')->value('quantity'), 'movements' => DB::table('stock_movements')->count(),
        'orders' => DB::table('purchase_orders')->count(), 'chats' => DB::table('ai_chats')->count(),
    ];
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        [, $proof] = milestone07Boot();
        $input = json_decode(stream_get_contents(STDIN) ?: '{}', true, flags: JSON_THROW_ON_ERROR);
        echo json_encode(match ($argv[1] ?? 'verify') {
            'verify' => $proof,
            'seed' => DB::transaction(fn () => milestone07Seed($input['password'])),
            'state' => milestone07State($input),
            'cleanup' => milestone07Cleanup(),
        }, JSON_THROW_ON_ERROR).PHP_EOL;
    } catch (Throwable $error) {
        fwrite(STDERR, 'Milestone 07 disposable fixture failed: '.$error::class.PHP_EOL);
        exit(1);
    }
}

<?php

use App\Enums\UserRole;
use App\Models\{Company, Payment, PaymentEvent, Plan, User};
use App\Services\StripePaymentService;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Stripe\Checkout\Session;
use Symfony\Component\Process\Process;

require __DIR__.'/stockmind-company-test-support.php';

function webhookInvariant(bool $holds, string $message): void
{
    if (!$holds) {
        throw new RuntimeException($message);
    }
}

function runWebhookFixture(int $paymentId, string $eventId): void
{
    $secret = 'whsec_'.'contentionFixture';
    config([
        'services.stripe.secret' => 'sk_test_'.'contentionFixture',
        'services.stripe.account_id' => 'acct_contentionFixture',
        'services.stripe.webhook_secret' => $secret,
    ]);
    $payment = Payment::findOrFail($paymentId);
    $snapshot = [
        'object' => 'checkout.session', 'id' => 'cs_test_race', 'status' => 'complete',
        'livemode' => false, 'mode' => 'payment', 'payment_status' => 'paid', 'currency' => 'usd', 'amount_total' => 2915,
        'expires_at' => $payment->created_at->timestamp + 7200, 'client_reference_id' => (string) $payment->id,
        'metadata' => [
            'payment_id' => (string) $payment->id, 'subscription_id' => (string) $payment->subscription_id,
            'company_id' => (string) $payment->company_id,
        ],
        'payment_intent' => 'pi_race',
    ];
    app()->instance(StripePaymentService::class, new class($snapshot) extends StripePaymentService {
        public function __construct(private readonly array $snapshot) {}

        public function retrieveCheckout(string $sessionId): Session
        {
            webhookInvariant($sessionId === 'cs_test_race' && DB::transactionLevel() === 0,
                'Verified Stripe retrieval must run outside the database transaction.');

            return Session::constructFrom(array_replace($this->snapshot, ['payment_intent' => [
                'object' => 'payment_intent', 'id' => 'pi_race', 'livemode' => false, 'status' => 'succeeded',
                'currency' => 'usd', 'amount' => 2915, 'amount_received' => 2915,
            ]]));
        }
    });
    $when = time();
    $body = json_encode([
        'id' => $eventId, 'object' => 'event', 'type' => 'checkout.session.completed',
        'livemode' => false, 'created' => $when, 'data' => ['object' => $snapshot],
    ], JSON_THROW_ON_ERROR);
    $signature = 't='.$when.',v1='.hash_hmac('sha256', $when.'.'.$body, $secret);
    $request = Request::create('/api/webhooks/stripe', 'POST', server: [
        'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signature,
    ], content: $body);
    DB::statement('SET SESSION innodb_lock_wait_timeout = 12');
    echo 'READY '.DB::selectOne('select connection_id() as id')->id.PHP_EOL;
    fflush(STDOUT);
    echo 'RESULT '.app(Kernel::class)->handle($request)->getStatusCode().PHP_EOL;
}

try {
    [, $proof] = companyTestBoot();
    if (($argv[1] ?? null) === 'worker') {
        runWebhookFixture((int) $argv[2], $argv[3]);
        exit(0);
    }
    companyTestEmpty();
    webhookInvariant(!PaymentEvent::query()->exists(), 'Payment event fixtures already exist.');
    $children = [];
    try {
        $company = companyTestCompany('webhook');
        User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
        $plan = Plan::create(['name' => 'Stripe Webhook Race', 'monthly_price' => '29.15', 'currency' => 'USD']);
        $term = companyTestSubscription($company, $plan, state: 'pending');
        $payment = new Payment;
        $payment->forceFill([
            'company_id' => $company->id, 'subscription_id' => $term->id,
            'provider' => 'stripe', 'status' => 'pending', 'amount' => '29.15', 'currency' => 'USD',
        ])->save();

        DB::beginTransaction();
        Company::query()->lockForUpdate()->findOrFail($company->id);
        $holder = (int) DB::selectOne('select connection_id() as id')->id;
        foreach (['evt_raceOne', 'evt_raceOne', 'evt_raceTwo'] as $event) {
            $child = new Process([PHP_BINARY, __FILE__, 'worker', $payment->id, $event], dirname(__DIR__), timeout: 25);
            $children[] = $child;
            $child->start();
        }
        $begin = microtime(true);
        do {
            $threads = [];
            foreach ($children as $child) {
                if (preg_match('/READY (\d+)/', $child->getOutput(), $matches)) {
                    $threads[] = (int) $matches[1];
                }
            }
            $waiters = array_map(fn ($row) => (int) $row->waiter, DB::select(
                'SELECT requester.trx_mysql_thread_id AS waiter FROM information_schema.innodb_lock_waits AS waits
                JOIN information_schema.innodb_trx AS requester ON requester.trx_id = waits.requesting_trx_id
                JOIN information_schema.innodb_trx AS holder ON holder.trx_id = waits.blocking_trx_id
                JOIN information_schema.innodb_locks AS locks ON locks.lock_id = waits.requested_lock_id
                WHERE holder.trx_mysql_thread_id = ? AND locks.lock_table = ?',
                [$holder, '`'.$proof['database'].'`.`companies`'],
            ));
            $contended = count($threads) === count($children) && array_diff($threads, $waiters) === [];
            if (!$contended) {
                usleep(100000);
            }
        } while (!$contended && microtime(true) - $begin < 8);
        webhookInvariant($contended, 'Expected independent InnoDB company-row waiters were not observed.');
        $observed = (int) round((microtime(true) - $begin) * 1000);
        DB::commit();
        foreach ($children as $child) {
            $child->wait();
            webhookInvariant($child->isSuccessful() && str_contains($child->getOutput(), 'RESULT 204'), 'Webhook worker failed.');
        }
        webhookInvariant(PaymentEvent::query()->count() === 2
            && PaymentEvent::query()->where('status', 'processed')->count() === 1
            && PaymentEvent::query()->where('status', 'ignored')->count() === 1
            && Payment::query()->count() === 1 && $payment->fresh()->status->value === 'paid'
            && $term->fresh()->status->value === 'active'
            && DB::table('notifications')->where('type', 'subscription.activated')->count() === 1, 'Committed fulfillment invariants failed.');
        echo json_encode(['table' => 'companies', 'observed_after_ms' => $observed, 'holder' => $holder, 'waiters' => $threads,
            'responses' => [204, 204, 204], 'paid_payments' => 1, 'activations' => 1, 'events' => 2, 'notifications' => 1],
            JSON_THROW_ON_ERROR).PHP_EOL;
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        foreach ($children as $child) {
            $child->stop();
        }
        PaymentEvent::query()->delete();
        companyTestCleanup();
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Disposable Stripe webhook contention failed ('.get_class($error).').'.PHP_EOL);
    exit(1);
}

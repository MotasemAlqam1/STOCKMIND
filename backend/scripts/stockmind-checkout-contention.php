<?php

use App\Enums\UserRole;
use App\Models\{Company, Payment, Plan, Subscription, User};
use App\Services\Company\SubscriptionCheckoutService;
use App\Services\{StripePaymentService, TenantSessionCredentials};
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB};
use Stripe\Checkout\Session;
use Symfony\Component\Process\Process;

require __DIR__.'/stockmind-company-test-support.php';

function requireCheckoutInvariant(bool $holds, string $message): void
{
    if (!$holds) {
        throw new RuntimeException($message);
    }
}

function checkoutWorker(int $adminId, int $termId, string $barrier): void
{
    app()->instance(StripePaymentService::class, new class($barrier) extends StripePaymentService {
        public function __construct(private readonly string $barrier) {}

        public function createCheckout(array $params, string $key): Session
        {
            requireCheckoutInvariant(DB::transactionLevel() === 0, 'Gateway called under a database transaction.');
            $marker = $this->barrier.'.'.getmypid();
            file_put_contents($marker, hash('sha256', json_encode([$params, $key], JSON_THROW_ON_ERROR)), LOCK_EX);
            $until = microtime(true) + 8;
            do {
                $peers = glob($this->barrier.'.*');
                if (count($peers) === 2 && min(array_map('filesize', $peers)) === 64) {
                    requireCheckoutInvariant(count(array_unique(array_map('file_get_contents', $peers))) === 1,
                        'Competing Checkout attempts differ in provider parameters or key.');

                    return Session::constructFrom([
                        'id' => 'cs_test_contention', 'object' => 'checkout.session', 'livemode' => false,
                        'mode' => 'payment', 'status' => 'open', 'payment_status' => 'unpaid', 'currency' => 'usd',
                        'amount_total' => $params['line_items'][0]['price_data']['unit_amount'],
                        'client_reference_id' => $params['client_reference_id'], 'metadata' => $params['metadata'],
                        'expires_at' => $params['expires_at'], 'url' => 'https://checkout.stripe.com/c/pay/contention',
                    ]);
                }
                clearstatcache();
                usleep(50000);
            } while (microtime(true) < $until);
            throw new RuntimeException('Both gateway calls did not reach the barrier.');
        }
    });

    $admin = User::query()->findOrFail($adminId);
    $term = Subscription::query()->findOrFail($termId);
    $request = Request::create('/api/company/subscriptions/'.$term->id.'/checkout', 'POST');
    $request->setUserResolver(fn () => $admin);
    $request->setLaravelSession(app('session.store'));
    $guard = Auth::guard('web');
    $guard->setUser($admin);
    $request->session()->put($guard->getName(), $admin->id);
    app(TenantSessionCredentials::class)->pin($request, $admin);

    DB::statement('SET SESSION innodb_lock_wait_timeout = 12');
    echo 'READY '.DB::selectOne('select connection_id() as id')->id.PHP_EOL;
    fflush(STDOUT);
    $result = app(TenantContext::class)->runFor($admin, fn () => app(SubscriptionCheckoutService::class)
        ->start($request, $term, 'http://localhost:5173'));
    echo 'RESULT '.$result['status'].' '.$result['data']['payment_id'].PHP_EOL;
}

try {
    [, $proof] = companyTestBoot();
    $directory = realpath(getenv('STOCKMIND_TEST_DATADIR')).DIRECTORY_SEPARATOR;
    if (($argv[1] ?? null) === 'worker') {
        requireCheckoutInvariant(preg_match('/\Acheckout-barrier-[a-f0-9]{16}\z/', $argv[4] ?? '') === 1, 'Invalid test barrier.');
        checkoutWorker((int) $argv[2], (int) $argv[3], $directory.$argv[4]);
        exit(0);
    }

    companyTestEmpty();
    $children = [];
    $token = 'checkout-barrier-'.bin2hex(random_bytes(8));
    $barrier = $directory.$token;
    try {
        $company = companyTestCompany('checkout');
        $actor = User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
        $plan = Plan::create(['name' => 'Checkout Race', 'monthly_price' => '29.15', 'currency' => 'USD']);
        $term = companyTestSubscription($company, $plan, state: 'pending');
        DB::beginTransaction();
        Company::query()->lockForUpdate()->findOrFail($company->id);
        $holder = (int) DB::selectOne('select connection_id() as id')->id;
        foreach ([1, 2] as $slot) {
            $process = new Process([PHP_BINARY, __FILE__, 'worker', $actor->id, $term->id, $token], dirname(__DIR__), timeout: 25);
            $children[] = $process;
            $process->start();
        }

        $start = microtime(true);
        $waiters = [];
        do {
            $threadIds = [];
            foreach ($children as $child) {
                if (preg_match('/READY (\d+)/', $child->getOutput(), $match)) {
                    $threadIds[] = (int) $match[1];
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
            if (count($threadIds) === 2 && array_diff($threadIds, $waiters) === []) {
                break;
            }
            usleep(100000);
        } while (microtime(true) - $start < 7);
        requireCheckoutInvariant(count($threadIds) === 2 && array_diff($threadIds, $waiters) === [],
            'Two independent InnoDB company lock waiters were not observed.');
        $observed = (int) round((microtime(true) - $start) * 1000);
        DB::commit();

        $statuses = [];
        $payment = null;
        foreach ($children as $child) {
            $child->wait();
            requireCheckoutInvariant($child->isSuccessful() && preg_match('/RESULT (\d+) (\d+)/', $child->getOutput(), $match),
                'Checkout worker did not complete.');
            $statuses[] = (int) $match[1];
            requireCheckoutInvariant($payment === null || $payment === (int) $match[2], 'Workers matched different local payments.');
            $payment = (int) $match[2];
        }
        sort($statuses);
        requireCheckoutInvariant($statuses === [200, 201] && Payment::query()->count() === 1
            && Payment::findOrFail($payment)->stripe_session_id === 'cs_test_contention'
            && $term->fresh()->status->value === 'pending' && $term->fresh()->starts_at === null,
            'Committed Checkout race invariants failed.');
        echo json_encode(['table' => 'companies', 'holder' => $holder, 'waiters' => $threadIds, 'observed_after_ms' => $observed,
            'statuses' => $statuses, 'payments' => 1, 'gateway_key_count' => 1, 'activated' => false], JSON_THROW_ON_ERROR).PHP_EOL;
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        foreach ($children as $child) {
            $child->stop();
        }
        foreach (glob($barrier.'.*') as $marker) {
            unlink($marker);
        }
        companyTestCleanup();
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Disposable Checkout contention failed ('.get_class($error).').'.PHP_EOL);
    exit(1);
}

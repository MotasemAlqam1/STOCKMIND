<?php

use App\Services\TenantSessionCredentials;
use Illuminate\Http\Request;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';

$work = realpath(getenv('STOCKMIND_SESSION_SYNC_DIR') ?: '');
$data = realpath(getenv('STOCKMIND_TEST_DATADIR') ?: '');
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
    || !$work || !$data || dirname($work) !== dirname($data) || !str_starts_with(basename($work), 'phase03-session-')) {
    http_response_code(503);
    return;
}
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->extend(StartSession::class, function (StartSession $middleware, $app) use ($work) {
    return new class($app->make(SessionManager::class), $work) extends StartSession {
        public function __construct(SessionManager $manager, private readonly string $work)
        {
            parent::__construct($manager, fn () => app('cache'));
        }

        protected function saveSession($request)
        {
            $mode = $request->header('X-Stockmind-Test-Barrier');
            if (!$request->is('api/auth/me') || !in_array($mode, ['normal', 'insert'], true)
                || !$request->session()->has(TenantSessionCredentials::SESSION_KEY)) {
                parent::saveSession($request);
                return;
            }

            $session = $request->session();
            $id = $session->getId();
            if (!DB::table('sessions')->where('id', $id)->exists()) {
                throw new RuntimeException('Expected an authenticated database session before revocation.');
            }
            file_put_contents($this->work.'/started', (string) getmypid(), LOCK_EX);
            $deadline = microtime(true) + 12;
            while (!is_file($this->work.'/release')) {
                if (microtime(true) > $deadline) {
                    throw new RuntimeException('Timed out waiting for the session barrier.');
                }
                usleep(25000);
                clearstatcache();
            }
            if (DB::table('sessions')->where('id', $id)->exists()) {
                throw new RuntimeException('The controlled mutation did not revoke the old session row.');
            }
            if ($mode === 'insert') {
                $handler = $session->getHandler();
                if (!$handler instanceof DatabaseSessionHandler) {
                    throw new RuntimeException('Expected a database session handler.');
                }
                // Cover a late insert as well as Laravel's normal update of a deleted row.
                $handler->setExists(false);
            }
            parent::saveSession($request);
            file_put_contents($this->work.'/finished', json_encode([
                'pid' => getmypid(), 'row_after_save' => DB::table('sessions')->where('id', $id)->exists(),
            ], JSON_THROW_ON_ERROR), LOCK_EX);
        }
    };
});
$app->handleRequest(Request::capture());

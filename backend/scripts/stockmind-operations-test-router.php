<?php

$nonce = getenv('STOCKMIND_OPERATIONS_PROOF') ?: '';
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
    || !preg_match('/\A[a-f0-9]{64}\z/', $nonce)) {
    http_response_code(404);

    return;
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if ($path !== '/__stockmind_operations_fixture_verify') {
    require dirname(__DIR__).'/public/index.php';

    return;
}

require __DIR__.'/stockmind-company-test-support.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');
try {
    [, $proof] = companyTestBoot();
    if ($_SERVER['REQUEST_METHOD'] !== 'GET'
        || config('app.url') !== 'http://127.0.0.1:18081' || !app()->environment('local')
        || config('app.debug')
        || config('cache.default') !== 'database' || config('cache.prefix') !== getenv('CACHE_PREFIX')
        || config('cache.stores.database.connection') !== null || config('cache.stores.database.lock_connection') !== null
        || config('cache.stores.database.table') !== 'cache' || config('cache.stores.database.lock_table') !== 'cache_locks') {
        throw new RuntimeException('The disposable HTTP runtime does not match.');
    }

    echo json_encode([...$proof, 'nonce' => $nonce, 'cache' => 'database'], JSON_THROW_ON_ERROR);
} catch (Throwable) {
    http_response_code(503);
    echo '{"message":"Disposable HTTP proof failed."}';
}

<?php

namespace App\Services\Company\Intelligence;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class AnalyticsSnapshot
{
    public function run(Closure $work, bool $readOnly = true): mixed
    {
        $connection = DB::connection();
        $mysql = in_array($connection->getDriverName(), ['mysql', 'mariadb'], true);
        $attempts = $readOnly ? 1 : 3;
        if (!$mysql || $connection->transactionLevel() > 0) {
            return $connection->transaction($work, $attempts);
        }

        $maria = $connection->isMaria();
        $previous = $maria ? $connection->scalar('SELECT @@session.max_statement_time', [], false) : null;
        try {
            // Ledger writes send UTC wall-clock values through this same database session convention.
            // Changing the reader's zone alone would shift stored TIMESTAMP values across UTC day boundaries.
            if ($maria) {
                $connection->statement('SET SESSION max_statement_time = 2');
            }
            $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ'.($readOnly ? ', READ ONLY' : ', READ WRITE'));

            return $connection->transaction($work, $attempts);
        } catch (QueryException $error) {
            if ($maria && (int) ($error->errorInfo[1] ?? 0) === 1969) {
                abort(response()->json([
                    'code' => 'intelligence_query_budget_exceeded',
                    'message' => 'The analytics query timed out. Try a smaller window or a single part.',
                ], 503));
            }
            throw $error;
        } finally {
            if ($maria) {
                $connection->statement(sprintf('SET SESSION max_statement_time = %.6F', (float) $previous));
            }
        }
    }
}

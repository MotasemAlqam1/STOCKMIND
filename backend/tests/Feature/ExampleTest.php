<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDOException;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_database_health_reports_failure_without_logging_connection_details(): void
    {
        config(['app.debug' => true, 'session.driver' => 'array']);
        DB::shouldReceive('select')->once()->with('SELECT 1')
            ->andThrow(new PDOException('Synthetic database connection details'));
        Log::spy();

        $this->getJson('/api/health')->assertStatus(503)->assertExactJson([
            'application' => config('app.name'),
            'status' => 'degraded',
            'database' => 'disconnected',
        ]);

        Log::shouldHaveReceived('error')->once()->with('Database health check failed', [
            'exception_type' => PDOException::class,
        ]);
    }
}

<?php

namespace Tests\Feature\Company;

use App\Enums\UserRole;
use App\Models\{Company, User, Warehouse};
use App\Services\Company\Operations\PartSku;
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\AuthorizationTestCase;

abstract class InventoryApiTestCase extends AuthorizationTestCase
{
    protected const PASSWORD = 'Disposable inventory test password';
    private ?string $cookie = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.stateful' => ['localhost:5173'], 'session.driver' => 'database']);
    }

    protected function operationalCompany(): Company
    {
        $company = $this->company();
        $this->subscribe($company, ['plan_snapshot' => ['warehouse_limit' => 10, 'part_limit' => 100]]);

        return $company;
    }

    protected function account(Company $company, UserRole $role = UserRole::CompanyAdmin): User
    {
        return User::factory()->forCompany($company, $role)->create(['password' => self::PASSWORD]);
    }

    protected function part(Company $company, bool $active = true, bool $categoryActive = true): int
    {
        $category = DB::table('categories')->insertGetId(['company_id' => $company->id, 'name' => (string) Str::uuid(), 'is_active' => $categoryActive]);

        return DB::table('parts')->insertGetId([
            'company_id' => $company->id, 'category_id' => $category, 'name' => 'Fixture part',
            'sku' => (new PartSku)->generate(), 'is_active' => $active,
        ]);
    }

    /** @return array{int, int} Floor and shelf identifiers. */
    protected function location(Warehouse $warehouse, bool $floorActive = true, bool $shelfActive = true): array
    {
        $floor = DB::table('warehouse_floors')->insertGetId([
            'company_id' => $warehouse->company_id, 'warehouse_id' => $warehouse->id, 'name' => 'Fixture floor',
            'floor_number' => DB::table('warehouse_floors')->where('warehouse_id', $warehouse->id)->count(),
            'is_active' => $floorActive,
        ]);
        $shelf = DB::table('shelves')->insertGetId([
            'company_id' => $warehouse->company_id, 'warehouse_floor_id' => $floor, 'code' => 'FIXTURE', 'is_active' => $shelfActive,
        ]);

        return [$floor, $shelf];
    }

    protected function balance(Company $company, int $part, int $shelf, int $quantity): int
    {
        return DB::table('inventory')->insertGetId([
            'company_id' => $company->id, 'part_id' => $part, 'shelf_id' => $shelf, 'quantity' => $quantity,
        ]);
    }

    protected function movement(User $actor, int $part, array $attributes = []): int
    {
        return DB::table('stock_movements')->insertGetId($attributes + [
            'company_id' => $actor->company_id, 'part_id' => $part, 'performed_by' => $actor->id,
            'movement_type' => 'opening_balance', 'quantity' => 1,
            'idempotency_key' => (string) Str::uuid(), 'occurred_at' => '2026-12-01 10:30:00',
        ]);
    }

    protected function login(User $user): void
    {
        $this->cookie = null;
        $this->send('POST', '/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $this->assertNotNull($this->cookie);
    }

    protected function send(string $method, string $path = '', ?array $body = null, ?string $key = null, array $files = []): TestResponse
    {
        Auth::forgetGuards();
        app()->forgetInstance('auth.driver');
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        $cookie = config('session.cookie');
        $url = $path === '/login' || str_starts_with($path, '/api/') ? $path : '/api/company/inventory'.$path;
        $headers = ['HTTP_ACCEPT' => 'application/json', 'HTTP_ORIGIN' => 'http://localhost:5173',
            'CONTENT_TYPE' => $files ? 'multipart/form-data' : 'application/json'];
        if ($key !== null) {
            $headers['HTTP_IDEMPOTENCY_KEY'] = $key;
        }
        $response = $this->call($method, $url, [], $this->cookie === null ? [] : [$cookie => $this->cookie], $files,
            $headers, $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR));
        $this->cookie = $response->getCookie($cookie, false)?->getValue() ?? $this->cookie;

        return $response;
    }
}

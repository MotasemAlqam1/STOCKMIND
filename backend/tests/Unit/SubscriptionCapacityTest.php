<?php

namespace Tests\Unit;

use App\Services\SubscriptionCapacity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SubscriptionCapacityTest extends TestCase
{
    #[DataProvider('warehouseLimits')]
    public function test_purchased_warehouse_limits(array $snapshot, array $expected): void
    {
        self::assertSame($expected, SubscriptionCapacity::limit($snapshot, 'warehouse_limit'));
    }

    public static function warehouseLimits(): array
    {
        return [
            'finite' => [['warehouse_limit' => 1], ['finite', 1]],
            'unsigned maximum' => [['warehouse_limit' => 4294967295], ['finite', 4294967295]],
            'explicit unlimited' => [['warehouse_limit' => null], ['unlimited', null]],
            'missing' => [[], ['unknown', null]],
            'zero' => [['warehouse_limit' => 0], ['unknown', null]],
            'numeric string' => [['warehouse_limit' => '1'], ['unknown', null]],
            'too large' => [['warehouse_limit' => 4294967296], ['unknown', null]],
        ];
    }
}

<?php

namespace Tests\Unit;

use App\Services\EmployeeCapacity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EmployeeCapacityTest extends TestCase
{
    public static function limits(): array
    {
        return [
            'explicit unlimited' => [['employee_limit' => null], ['unlimited', null]],
            'finite' => [['employee_limit' => 1], ['finite', 1]],
            'maximum stored integer' => [['employee_limit' => 4294967295], ['finite', 4294967295]],
            'missing' => [[], ['unknown', null]],
            'numeric string' => [['employee_limit' => '1'], ['unknown', null]],
            'float' => [['employee_limit' => 1.5], ['unknown', null]],
            'zero' => [['employee_limit' => 0], ['unknown', null]],
            'negative' => [['employee_limit' => -1], ['unknown', null]],
            'overflow' => [['employee_limit' => 4294967296], ['unknown', null]],
            'boolean' => [['employee_limit' => true], ['unknown', null]],
        ];
    }

    #[DataProvider('limits')]
    public function test_only_purchased_integer_or_explicit_null_is_a_usable_limit(array $snapshot, array $expected): void
    {
        self::assertSame($expected, EmployeeCapacity::limit($snapshot, 'employee_limit'));
    }
}

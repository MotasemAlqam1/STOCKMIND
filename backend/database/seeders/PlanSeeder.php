<?php
namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['Starter', '29.00', 1, 5, 500, false, false],
            ['Business', '59.00', 5, 20, 5000, true, false],
            ['Enterprise', '99.00', null, null, null, true, true],
        ] as [$name, $price, $warehouses, $employees, $parts, $forecast, $ai]) {
            Plan::firstOrCreate(['name' => $name], [
                'description' => $name.' subscription plan',
                'monthly_price' => $price,
                'annual_price' => null,
                'currency' => 'USD',
                'warehouse_limit' => $warehouses,
                'employee_limit' => $employees,
                'part_limit' => $parts,
                'has_forecasting' => $forecast,
                'has_ai_chatbot' => $ai,
            ]);
        }
    }
}

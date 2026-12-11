<?php

namespace App\Enums;

enum AiIntent: string
{
    case Stock = 'stock_on_hand';
    case PurchaseOrder = 'purchase_order_status';
    case Demand = 'demand_history';
    case Forecast = 'forecast';
    case Recommendation = 'purchase_recommendation';

    public function subject(): string
    {
        return $this === self::PurchaseOrder ? 'purchase_order_id' : 'part_id';
    }

    public function permissions(): array
    {
        return match ($this) {
            self::Stock => ['company.inventory.view'],
            self::PurchaseOrder => ['company.purchase_orders.view'],
            self::Demand => ['company.inventory.view', 'company.reports.view'],
            self::Forecast => ['company.inventory.view', 'company.forecasting.view'],
            self::Recommendation => ['company.inventory.view', 'company.forecasting.view', 'company.purchase_orders.view', 'company.suppliers.view'],
        };
    }

    public function needsForecasting(): bool
    {
        return in_array($this, [self::Demand, self::Forecast, self::Recommendation], true);
    }
}

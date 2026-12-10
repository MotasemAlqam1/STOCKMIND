<?php

namespace App\Console\Commands;

use App\Services\Company\Intelligence\InventoryIntelligenceAlertService;
use Illuminate\Console\Command;

class EvaluateInventoryIntelligenceAlerts extends Command
{
    protected $signature = 'inventory-intelligence:alerts {--dry-run : Evaluate without changing alerts or cursor}';

    protected $description = 'Evaluate replenishment alerts for a bounded batch of warehouse-part settings';

    public function handle(InventoryIntelligenceAlertService $alerts): int
    {
        $stats = $alerts->run((bool) $this->option('dry-run'));
        $this->info($stats === null ? 'An alert scan is already running.' : sprintf(
            'Pairs: %d. Recipients: %d. Changes: %d.', $stats['pairs'], $stats['recipients'], $stats['changes'],
        ));

        return self::SUCCESS;
    }
}

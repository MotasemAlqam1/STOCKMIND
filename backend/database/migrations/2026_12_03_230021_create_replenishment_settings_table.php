<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('replenishment_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->unique(['company_id', 'id']);
            $table->foreignId('warehouse_id');
            $table->foreign(['company_id', 'warehouse_id'])->references(['company_id', 'id'])->on('warehouses')->restrictOnDelete();
            $table->foreignId('part_id');
            $table->foreign(['company_id', 'part_id'])->references(['company_id', 'id'])->on('parts')->restrictOnDelete();
            $table->unsignedInteger('minimum_stock')->default(0);
            $table->unsignedInteger('safety_stock')->default(0);
            $table->unsignedSmallInteger('demand_window_days')->default(30);
            $table->unsignedSmallInteger('target_coverage_days');
            $table->unsignedSmallInteger('dead_stock_days')->default(90);
            $table->foreignId('preferred_supplier_id')->nullable();
            $table->foreign(['company_id', 'preferred_supplier_id'])->references(['company_id', 'id'])->on('suppliers')->restrictOnDelete();
            $table->unique(['company_id', 'warehouse_id', 'part_id'], 'replenishment_company_warehouse_part_unique');
            $table->timestamps();
        });

        // MariaDB / MySQL database-level checks. SQLite test DB uses service validation.
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE replenishment_settings ADD CONSTRAINT replenishment_days_chk CHECK (demand_window_days > 0 AND target_coverage_days > 0 AND dead_stock_days > 0)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('replenishment_settings');
    }
};

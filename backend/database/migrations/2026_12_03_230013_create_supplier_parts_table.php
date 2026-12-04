<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->unique(['company_id', 'id']);
            $table->foreignId('supplier_id');
            $table->foreign(['company_id', 'supplier_id'])->references(['company_id', 'id'])->on('suppliers')->restrictOnDelete();
            $table->foreignId('part_id');
            $table->foreign(['company_id', 'part_id'])->references(['company_id', 'id'])->on('parts')->restrictOnDelete();
            $table->decimal('unit_cost', 12, 3);
            $table->unsignedInteger('lead_time_days')->default(0);
            $table->unsignedInteger('minimum_order_quantity')->default(1);
            $table->boolean('is_active')->default(true);
            $table->unique(['company_id', 'supplier_id', 'part_id']);
            $table->index(['company_id', 'part_id', 'is_active']);
            $table->timestamps();
        });

        // MariaDB / MySQL database-level checks. SQLite test DB uses service validation.
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE supplier_parts ADD CONSTRAINT supplier_parts_cost_chk CHECK (unit_cost >= 0 AND minimum_order_quantity > 0)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_parts');
    }
};

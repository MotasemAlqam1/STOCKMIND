<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->unique(['company_id', 'id']);
            $table->foreignId('part_id');
            $table->foreign(['company_id', 'part_id'])->references(['company_id', 'id'])->on('parts')->restrictOnDelete();
            $table->string('movement_type', 30);
            $table->unsignedInteger('quantity');
            $table->foreignId('from_shelf_id')->nullable();
            $table->foreign(['company_id', 'from_shelf_id'])->references(['company_id', 'id'])->on('shelves')->restrictOnDelete();
            $table->foreignId('to_shelf_id')->nullable();
            $table->foreign(['company_id', 'to_shelf_id'])->references(['company_id', 'id'])->on('shelves')->restrictOnDelete();
            $table->unsignedInteger('source_quantity_before')->nullable();
            $table->unsignedInteger('source_quantity_after')->nullable();
            $table->unsignedInteger('destination_quantity_before')->nullable();
            $table->unsignedInteger('destination_quantity_after')->nullable();
            $table->string('issue_reason', 30)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('performed_by');
            $table->foreign(['company_id', 'performed_by'])->references(['company_id', 'id'])->on('users')->restrictOnDelete();
            $table->foreignId('shipment_allocation_id')->nullable();
            $table->foreign(['company_id', 'shipment_allocation_id'])->references(['company_id', 'id'])->on('shipment_allocations')->restrictOnDelete();
            $table->unique('shipment_allocation_id');
            $table->foreignId('reversed_movement_id')->nullable();
            $table->foreign(['company_id', 'reversed_movement_id'], 'movements_company_reversal_foreign')->references(['company_id', 'id'])->on('stock_movements')->restrictOnDelete();
            $table->char('idempotency_key', 36);
            $table->timestamp('occurred_at');
            $table->unique(['company_id', 'idempotency_key']);
            $table->index(['company_id', 'part_id', 'occurred_at']);
            $table->index(['company_id', 'movement_type', 'occurred_at']);
            $table->index(['company_id', 'from_shelf_id', 'occurred_at']);
            $table->index(['company_id', 'to_shelf_id', 'occurred_at']);
            $table->timestamp('created_at')->nullable();
        });

        // MariaDB / MySQL database-level checks. SQLite test DB uses service validation.
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT movements_qty_chk CHECK (quantity > 0)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};

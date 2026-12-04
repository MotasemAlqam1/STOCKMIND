<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->unique(['company_id', 'id']);
            $table->foreignId('purchase_order_id');
            $table->foreign(['company_id', 'purchase_order_id'])->references(['company_id', 'id'])->on('purchase_orders')->restrictOnDelete();
            $table->foreignId('part_id');
            $table->foreign(['company_id', 'part_id'])->references(['company_id', 'id'])->on('parts')->restrictOnDelete();
            $table->unsignedInteger('ordered_quantity');
            $table->unsignedInteger('received_quantity')->default(0);
            $table->decimal('unit_cost', 12, 3);
            $table->unique(['company_id', 'purchase_order_id', 'part_id'], 'po_items_company_order_part_unique');
            $table->index(['company_id', 'part_id']);
            $table->timestamps();
        });

        // MariaDB / MySQL database-level checks. SQLite test DB uses service validation.
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE purchase_order_items ADD CONSTRAINT po_items_qty_chk CHECK (ordered_quantity > 0 AND received_quantity <= ordered_quantity AND unit_cost >= 0)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
    }
};

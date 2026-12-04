<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->unique(['company_id', 'id']);
            $table->foreignId('shipment_item_id');
            $table->foreign(['company_id', 'shipment_item_id'])->references(['company_id', 'id'])->on('shipment_items')->restrictOnDelete();
            $table->foreignId('shelf_id');
            $table->foreign(['company_id', 'shelf_id'])->references(['company_id', 'id'])->on('shelves')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unique(['company_id', 'shipment_item_id', 'shelf_id'], 'allocations_company_item_shelf_unique');
            $table->timestamps();
        });

        // MariaDB / MySQL database-level checks. SQLite test DB uses service validation.
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE shipment_allocations ADD CONSTRAINT allocations_qty_chk CHECK (quantity > 0)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_allocations');
    }
};

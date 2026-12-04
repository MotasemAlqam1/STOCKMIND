<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->unique(['company_id', 'id']);
            $table->foreignId('shipment_id');
            $table->foreign(['company_id', 'shipment_id'])->references(['company_id', 'id'])->on('shipments')->restrictOnDelete();
            $table->foreignId('purchase_order_item_id');
            $table->foreign(['company_id', 'purchase_order_item_id'])->references(['company_id', 'id'])->on('purchase_order_items')->restrictOnDelete();
            $table->unsignedInteger('received_quantity');
            $table->unsignedInteger('rejected_quantity')->default(0);
            $table->text('rejection_reason')->nullable();
            $table->unique(['company_id', 'shipment_id', 'purchase_order_item_id'], 'shipment_items_company_shipment_po_item_unique');
            $table->timestamps();
        });

        // MariaDB / MySQL database-level checks. SQLite test DB uses service validation.
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE shipment_items ADD CONSTRAINT shipment_items_qty_chk CHECK (received_quantity > 0 AND rejected_quantity <= received_quantity)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_items');
    }
};

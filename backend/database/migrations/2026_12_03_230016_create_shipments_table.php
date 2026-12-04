<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->unique(['company_id', 'id']);
            $table->foreignId('purchase_order_id');
            $table->foreign(['company_id', 'purchase_order_id'])->references(['company_id', 'id'])->on('purchase_orders')->restrictOnDelete();
            $table->string('shipment_number', 64);
            $table->string('status', 20)->default('draft');
            $table->timestamp('arrived_at');
            $table->foreignId('received_by');
            $table->foreign(['company_id', 'received_by'])->references(['company_id', 'id'])->on('users')->restrictOnDelete();
            $table->foreignId('confirmed_by')->nullable();
            $table->foreign(['company_id', 'confirmed_by'])->references(['company_id', 'id'])->on('users')->restrictOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->text('notes')->nullable();
            $table->unique(['company_id', 'shipment_number']);
            $table->index(['company_id', 'purchase_order_id', 'status']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};

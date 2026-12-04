<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->unique(['company_id', 'id']);
            $table->foreignId('supplier_id');
            $table->foreign(['company_id', 'supplier_id'])->references(['company_id', 'id'])->on('suppliers')->restrictOnDelete();
            $table->foreignId('warehouse_id');
            $table->foreign(['company_id', 'warehouse_id'])->references(['company_id', 'id'])->on('warehouses')->restrictOnDelete();
            $table->string('order_number', 64);
            $table->string('status', 30)->default('draft');
            $table->char('currency', 3);
            $table->foreignId('created_by');
            $table->foreign(['company_id', 'created_by'])->references(['company_id', 'id'])->on('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable();
            $table->foreign(['company_id', 'approved_by'])->references(['company_id', 'id'])->on('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('ordered_at')->nullable();
            $table->date('expected_delivery_date')->nullable();
            $table->text('notes')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->unique(['company_id', 'order_number']);
            $table->index(['company_id', 'status', 'created_at']);
            $table->index(['company_id', 'warehouse_id', 'status']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_orders');
    }
};

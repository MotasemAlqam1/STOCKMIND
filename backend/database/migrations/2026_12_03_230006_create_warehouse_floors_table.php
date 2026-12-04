<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_floors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->unique(['company_id', 'id']);
            $table->foreignId('warehouse_id');
            $table->foreign(['company_id', 'warehouse_id'])->references(['company_id', 'id'])->on('warehouses')->restrictOnDelete();
            $table->smallInteger('floor_number');
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->unique(['company_id', 'warehouse_id', 'floor_number'], 'floors_company_warehouse_number_unique');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_floors');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shelves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->unique(['company_id', 'id']);
            $table->foreignId('warehouse_floor_id');
            $table->foreign(['company_id', 'warehouse_floor_id'])->references(['company_id', 'id'])->on('warehouse_floors')->restrictOnDelete();
            $table->string('code', 64);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unique(['company_id', 'warehouse_floor_id', 'code'], 'shelves_company_floor_code_unique');
            $table->index(['company_id', 'warehouse_floor_id', 'is_active'], 'shelves_company_floor_active_index');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shelves');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->unique(['company_id', 'id']);
            $table->foreignId('part_id');
            $table->foreign(['company_id', 'part_id'])->references(['company_id', 'id'])->on('parts')->restrictOnDelete();
            $table->foreignId('shelf_id');
            $table->foreign(['company_id', 'shelf_id'])->references(['company_id', 'id'])->on('shelves')->restrictOnDelete();
            $table->unsignedInteger('quantity')->default(0);
            $table->unique(['company_id', 'part_id', 'shelf_id']);
            $table->index(['company_id', 'shelf_id', 'part_id']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory');
    }
};

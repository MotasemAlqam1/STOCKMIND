<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->unique(['company_id', 'id']);
            $table->foreignId('category_id');
            $table->foreign(['company_id', 'category_id'])->references(['company_id', 'id'])->on('categories')->restrictOnDelete();
            $table->string('name');
            $table->string('sku', 100);
            $table->string('oem_number', 100)->nullable();
            $table->string('barcode', 100)->nullable();
            $table->string('manufacturer')->nullable();
            $table->string('vehicle_make')->nullable();
            $table->string('vehicle_model')->nullable();
            $table->unsignedSmallInteger('year_from')->nullable();
            $table->unsignedSmallInteger('year_to')->nullable();
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unique(['company_id', 'sku']);
            $table->unique(['company_id', 'barcode']);
            $table->index(['company_id', 'category_id']);
            $table->index(['company_id', 'name']);
            $table->index(['company_id', 'oem_number']);
            $table->timestamps();
        });

        // MariaDB / MySQL database-level checks. SQLite test DB uses service validation.
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE parts ADD CONSTRAINT parts_year_chk CHECK (year_from IS NULL OR year_to IS NULL OR year_from <= year_to)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('parts');
    }
};

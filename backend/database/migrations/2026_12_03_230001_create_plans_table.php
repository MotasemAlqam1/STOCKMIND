<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->decimal('monthly_price', 12, 2);
            $table->decimal('annual_price', 12, 2)->nullable();
            $table->char('currency', 3)->default('USD');
            $table->unsignedInteger('warehouse_limit')->nullable();
            $table->unsignedInteger('employee_limit')->nullable();
            $table->unsignedInteger('part_limit')->nullable();
            $table->boolean('has_forecasting')->default(false);
            $table->boolean('has_ai_chatbot')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // MariaDB / MySQL database-level checks. SQLite test DB uses service validation.
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE plans ADD CONSTRAINT plans_price_chk CHECK (monthly_price >= 0 AND (annual_price IS NULL OR annual_price >= 0))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};

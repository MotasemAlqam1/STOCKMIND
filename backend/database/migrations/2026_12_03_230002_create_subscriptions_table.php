<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->unique(['company_id', 'id']);
            $table->foreignId('plan_id');
            $table->foreign('plan_id')->references('id')->on('plans')->restrictOnDelete();
            $table->decimal('price', 12, 2);
            $table->char('currency', 3)->default('USD');
            $table->json('plan_snapshot');
            $table->string('billing_cycle', 20);
            $table->string('status', 20)->default('pending');
            $table->string('activation_method', 20)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('activated_by')->nullable();
            $table->foreign('activated_by')->references('id')->on('users')->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->index(['company_id', 'status', 'expires_at']);
            $table->timestamps();
        });

        // MariaDB / MySQL database-level checks. SQLite test DB uses service validation.
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_price_chk CHECK (price >= 0)");
            DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_dates_chk CHECK (expires_at IS NULL OR starts_at IS NULL OR expires_at > starts_at)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};

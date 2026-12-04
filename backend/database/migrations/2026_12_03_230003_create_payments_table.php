<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->unique(['company_id', 'id']);
            $table->foreignId('subscription_id');
            $table->foreign(['company_id', 'subscription_id'])->references(['company_id', 'id'])->on('subscriptions')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3)->default('USD');
            $table->string('provider', 20);
            $table->string('status', 20)->default('pending');
            $table->string('stripe_session_id')->nullable()->unique();
            $table->string('stripe_payment_intent_id')->nullable()->unique();
            $table->decimal('refunded_amount', 12, 2)->default(0);
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('recorded_by')->nullable();
            $table->foreign('recorded_by')->references('id')->on('users')->restrictOnDelete();
            $table->text('failure_reason')->nullable();
            $table->index(['subscription_id', 'status']);
            $table->index(['company_id', 'status']);
            $table->timestamps();
        });

        // MariaDB / MySQL database-level checks. SQLite test DB uses service validation.
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_amount_chk CHECK (amount >= 0 AND refunded_amount >= 0 AND refunded_amount <= amount)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->unique(['company_id', 'id']);
            $table->foreignId('user_id');
            $table->foreign(['company_id', 'user_id'])->references(['company_id', 'id'])->on('users')->restrictOnDelete();
            $table->string('permission', 100);
            $table->enum('effect', ['grant', 'revoke']);
            $table->foreignId('assigned_by');
            $table->foreign(['company_id', 'assigned_by'])->references(['company_id', 'id'])->on('users')->restrictOnDelete();
            $table->unique(['company_id', 'user_id', 'permission']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_permissions');
    }
};

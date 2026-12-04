<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->unique(['company_id', 'id']);
            $table->foreignId('user_id');
            $table->foreign(['company_id', 'user_id'])->references(['company_id', 'id'])->on('users')->restrictOnDelete();
            $table->char('conversation_key', 36);
            $table->text('question');
            $table->longText('answer')->nullable();
            $table->foreignId('warehouse_id')->nullable();
            $table->foreign(['company_id', 'warehouse_id'])->references(['company_id', 'id'])->on('warehouses')->restrictOnDelete();
            $table->json('access_scope');
            $table->string('status', 20)->default('pending');
            $table->string('model')->nullable();
            $table->index(['company_id', 'user_id', 'conversation_key', 'id'], 'ai_chats_conversation_index');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_chats');
    }
};

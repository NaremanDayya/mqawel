<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('whatsapp_actions_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whatsapp_message_id')->nullable()->constrained('whatsapp_messages')->nullOnDelete();
            $table->string('action_key');
            $table->string('action_name');
            $table->json('payload')->nullable();
            $table->json('result')->nullable();
            $table->enum('status', ['success', 'failed', 'pending_approval'])->default('pending_approval');
            $table->boolean('requires_approval')->default(false);
            $table->foreignId('executed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_actions_log');
    }
};

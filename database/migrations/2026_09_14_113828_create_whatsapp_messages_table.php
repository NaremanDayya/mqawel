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
        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->string('wa_message_id')->unique();
            $table->foreignId('whatsapp_contact_id')->constrained('whatsapp_contacts')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->enum('type', ['text', 'voice', 'image']);
            $table->longText('original_text')->nullable();
            $table->longText('transcript_text')->nullable();
            $table->longText('translated_text')->nullable();
            $table->string('language_detected', 10)->nullable();
            $table->enum('classification', [
                'update', 'warning', 'action_required', 'inquiry', 'complaint', 'note', 'report',
            ])->nullable();
            $table->json('extracted_fields')->nullable();
            $table->unsignedTinyInteger('confidence_score')->nullable();
            $table->enum('status', [
                'received', 'processing', 'needs_review', 'approved', 'edited', 'rejected', 'completed', 'failed',
            ])->default('received');
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'project_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
    }
};

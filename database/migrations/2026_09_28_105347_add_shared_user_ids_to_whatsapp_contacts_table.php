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
        Schema::table('whatsapp_contacts', function (Blueprint $table) {
            // Set (2+ user ids) when this one WhatsApp number is shared by several people at
            // the same company (SOW section 5, "الأرقام المشتركة") — a Master links these via
            // the unlinked-numbers page. When set, `user_id` stays null and the FastAPI service
            // asks a simple "who is this?" question per conversation instead of guessing.
            $table->json('shared_user_ids')->nullable()->after('user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('whatsapp_contacts', function (Blueprint $table) {
            $table->dropColumn('shared_user_ids');
        });
    }
};

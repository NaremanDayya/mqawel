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
        Schema::table('companies', function (Blueprint $table) {
            // WhatsApp messages get translated into this language when set and different
            // from the sender's detected language (SOW section 6, "ترجمة المحتوى إلى اللغة
            // المحددة للشركة"). Null means no forced translation — reply in the sender's own language.
            $table->string('whatsapp_language', 5)->nullable()->after('activity');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('whatsapp_language');
        });
    }
};

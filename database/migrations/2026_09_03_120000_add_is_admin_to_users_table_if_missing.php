<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * is_admin is defined in the original create_users_table migration, but
 * that migration already ran (and is recorded as such) on some
 * environments from before this column was added to the file — Laravel
 * tracks migrations by filename, not content, so re-running migrate never
 * picks up edits to an already-run migration. This adds the column
 * wherever it's actually missing, and no-ops harmlessly where it isn't.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'is_admin')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_admin')->default(false)->after('password');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'is_admin')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('is_admin');
            });
        }
    }
};

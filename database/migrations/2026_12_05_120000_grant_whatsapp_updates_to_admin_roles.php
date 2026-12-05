<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The WhatsApp permission columns were added switched off for every role, and the Roles screen is
     * hidden from the menu, so nobody saw the "WhatsApp updates" page. Switch them on for the roles
     * that already manage roles (the admin roles, including the shared "Admin" role every new company
     * is registered with). Limited roles stay as they are and can be changed from the role form.
     */
    public function up(): void
    {
        $columns = ['can_read_whatsapp_updates', 'can_write_whatsapp_updates', 'can_edit_whatsapp_updates', 'can_edit_roles'];

        foreach ($columns as $column) {
            if (! Schema::hasColumn('company_roles', $column)) {
                return;
            }
        }

        DB::table('company_roles')->where('can_edit_roles', true)->update([
            'can_read_whatsapp_updates' => true,
            'can_write_whatsapp_updates' => true,
            'can_edit_whatsapp_updates' => true,
        ]);
    }

    public function down(): void
    {
        // Nothing to undo: it is not known which roles had the permission switched on before.
    }
};

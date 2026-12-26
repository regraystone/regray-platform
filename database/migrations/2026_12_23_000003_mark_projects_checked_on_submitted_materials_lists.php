<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A list could only be submitted with every project checked, from before
     * the check was saved per project. Now it shows, so those get the installer
     * the inquiry has.
     */
    public function up(): void
    {
        DB::statement(<<<'SQL'
            update inquiry_projects p
            set checked_assignment_id = a.id
            from installer_assignments a, services s
            where a.inquiry_id = p.inquiry_id
                and a.removed_at is null
                and s.id = p.service_id
                and s.fulfillment = 'installed'
                and p.checked_assignment_id is null
                and exists (
                    select 1 from inquiry_status_history h
                    where h.inquiry_id = p.inquiry_id and h.status = 'preparing_materials'
                )
            SQL);
    }

    public function down(): void
    {
        // The checks stay. Which ones this filled in is not known anymore.
    }
};

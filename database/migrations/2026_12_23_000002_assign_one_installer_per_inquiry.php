<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** One installer does the whole inquiry, instead of a lead and others on each project. */
    public function up(): void
    {
        Schema::table('installer_assignments', function (Blueprint $table) {
            $table->foreignId('inquiry_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });

        DB::statement('update installer_assignments a set inquiry_id = p.inquiry_id from inquiry_projects p where p.id = a.inquiry_project_id');
        $this->keepOne();

        Schema::table('installer_assignments', function (Blueprint $table) {
            $table->dropIndex(['inquiry_project_id', 'removed_at']);
            $table->dropConstrainedForeignId('inquiry_project_id');
            $table->dropColumn('is_lead');
            $table->foreignId('inquiry_id')->nullable(false)->change();
            $table->index('inquiry_id');
        });
        DB::statement('create unique index installer_assignments_one_current on installer_assignments (inquiry_id) where removed_at is null');

        // The installer who checked the stone and furniture of a project. Another one checks it again.
        Schema::table('inquiry_projects', function (Blueprint $table) {
            $table->foreignId('checked_assignment_id')->nullable()->constrained('installer_assignments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inquiry_projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('checked_assignment_id');
        });
        DB::statement('drop index installer_assignments_one_current');

        Schema::table('installer_assignments', function (Blueprint $table) {
            $table->foreignId('inquiry_project_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->boolean('is_lead')->default(false);
        });

        DB::statement('update installer_assignments a set is_lead = a.removed_at is null, inquiry_project_id = (select p.id from inquiry_projects p where p.inquiry_id = a.inquiry_id order by p.position limit 1)');

        Schema::table('installer_assignments', function (Blueprint $table) {
            $table->foreignId('inquiry_project_id')->nullable(false)->change();
            $table->index(['inquiry_project_id', 'removed_at']);
            $table->dropIndex(['inquiry_id']);
            $table->dropConstrainedForeignId('inquiry_id');
        });
    }

    /** The lead of the first project stays. The others become past assignments, once each. */
    private function keepOne(): void
    {
        $current = DB::table('installer_assignments as a')
            ->join('inquiry_projects as p', 'p.id', '=', 'a.inquiry_project_id')
            ->whereNull('a.removed_at')
            ->orderBy('p.position')->orderByDesc('a.is_lead')->orderBy('a.id')
            ->get(['a.id', 'a.inquiry_id', 'a.installer_id', 'a.starts_on', 'a.ends_on'])
            ->groupBy('inquiry_id');

        foreach ($current as $rows) {
            $people = $rows->unique('installer_id');

            // The one who stays does every project, so on all of their days.
            DB::table('installer_assignments')->where('id', $people->firstOrFail()->id)->update([
                'starts_on' => $rows->min('starts_on'),
                'ends_on' => $rows->max('ends_on'),
            ]);
            // The same person on another project of the inquiry is one assignment now.
            DB::table('installer_assignments')->whereIn('id', $rows->pluck('id')->diff($people->pluck('id')))->delete();
            DB::table('installer_assignments')->whereIn('id', $people->skip(1)->pluck('id'))->update([
                'removed_at' => now(),
                'removal_reason' => 'An inquiry has only one installer now.',
            ]);
        }
    }
};

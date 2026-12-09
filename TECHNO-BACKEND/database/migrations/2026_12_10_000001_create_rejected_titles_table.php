<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// A permanent record of every rejected research title (panel recommendation,
// pre-deployment defense): titles disapproved by an adviser/instructor when
// reviewing proposals, and titles the panel turned down at the title defense.
// Rows are copies, so they survive if the proposal itself is later deleted.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rejected_titles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('group_name')->nullable();
            $table->string('title', 500);
            $table->text('description')->nullable();
            $table->text('objectives')->nullable();
            $table->string('batch', 20)->nullable();
            // Who turned it down: adviser | instructor | admin | panel
            $table->string('rejected_by_role', 20);
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('rejected_by_name')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'created_at']);
        });

        // Backfill what is already in the projects table.
        $groups = DB::table('groups')->pluck('group_name', 'id');
        $copy = function ($p, string $role, ?string $reason) use ($groups) {
            DB::table('rejected_titles')->insert([
                'school_id' => $p->school_id, 'project_id' => $p->id, 'group_id' => $p->group_id,
                'group_name' => $p->group_id ? ($groups[$p->group_id] ?? null) : null,
                'title' => mb_substr((string) $p->title, 0, 500), 'description' => $p->abstract,
                'objectives' => $p->objectives, 'batch' => $p->batch,
                'rejected_by_role' => $role, 'rejected_by' => null, 'rejected_by_name' => null,
                'reason' => $reason, 'created_at' => $p->updated_at, 'updated_at' => $p->updated_at,
            ]);
        };
        $cols = ['id', 'school_id', 'group_id', 'title', 'abstract', 'objectives', 'batch', 'title_feedback', 'updated_at'];
        foreach (DB::table('projects')->where('title_status', 'rejected')->get($cols) as $p) {
            $copy($p, 'instructor', $p->title_feedback);
        }
        // Titles set aside when the panel chose another title at the title defense.
        foreach (DB::table('projects')->whereNotNull('group_id')->where('status', 'archived')
            ->where('title_status', 'approved')->where('is_final_title', false)->get($cols) as $p) {
            $copy($p, 'panel', 'Not chosen by the panel at the title defense.');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rejected_titles');
    }
};

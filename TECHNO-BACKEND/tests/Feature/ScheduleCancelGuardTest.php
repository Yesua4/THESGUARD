<?php

namespace Tests\Feature;

use App\Models\DefenseSchedule;
use App\Models\Evaluation;
use App\Models\Group;
use App\Models\Project;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// A defense that already has panel results is a record and can't be cancelled
// (cancelling deletes the schedule). An upcoming one still can be.
class ScheduleCancelGuardTest extends TestCase
{
    use RefreshDatabase;

    private function setUpDefense(): array
    {
        $school = School::create(['name' => 'S', 'slug' => 's', 'email' => 's@s.com']);
        $instructor = User::factory()->role('instructor')->school($school->id)->create();
        $adviser = User::factory()->role('adviser')->school($school->id)->create();
        $panelist = User::factory()->role('panelist')->school($school->id)->create();
        $g = Group::create(['group_name' => 'G', 'school_id' => $school->id, 'adviser_id' => $adviser->id, 'instructor_id' => $instructor->id]);
        $p = Project::create(['title' => 'T', 'school_id' => $school->id, 'group_id' => $g->id, 'adviser_id' => $adviser->id, 'title_status' => 'approved']);
        $make = fn (array $extra = []) => DefenseSchedule::create($extra + ['group_id' => $g->id, 'adviser_id' => $adviser->id, 'project_id' => $p->id, 'school_id' => $school->id,
            'defense_type' => 'outline', 'defense_date' => '2026-12-20', 'defense_time' => '09:00', 'start_time' => '09:00', 'end_time' => '11:00', 'status' => 'scheduled']);
        return compact('instructor', 'panelist', 'p', 'make');
    }

    public function test_upcoming_defense_can_be_cancelled(): void
    {
        $d = $this->setUpDefense();
        $s = ($d['make'])();
        Sanctum::actingAs($d['instructor']);
        $this->deleteJson("/api/schedules/{$s->id}")->assertOk();
        $this->assertDatabaseMissing('defense_schedules', ['id' => $s->id]);
    }

    public function test_defense_with_a_verdict_or_evaluations_cannot_be_cancelled(): void
    {
        $d = $this->setUpDefense();
        $withVerdict = ($d['make'])(['status' => 'completed', 'verdict' => 'passed']);
        $withEval = ($d['make'])();
        Evaluation::create(['project_id' => $d['p']->id, 'panelist_id' => $d['panelist']->id, 'defense_schedule_id' => $withEval->id, 'verdict' => 'passed']);

        Sanctum::actingAs($d['instructor']);
        $this->deleteJson("/api/schedules/{$withVerdict->id}")->assertStatus(422);
        $this->deleteJson("/api/schedules/{$withEval->id}")->assertStatus(422);
        $this->assertDatabaseHas('defense_schedules', ['id' => $withVerdict->id]);
        $this->assertDatabaseHas('defense_schedules', ['id' => $withEval->id]);
    }
}

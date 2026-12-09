<?php

namespace Tests\Feature;

use App\Models\DefenseSchedule;
use App\Models\DefenseSchedulePanelist;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Panel recommendation (pre-deployment defense): instructors manage the
// evaluation criteria; scores must stay within each criterion's scale.
class EvaluationCriteriaTest extends TestCase
{
    use RefreshDatabase;

    private School $school;
    private User $instructor;
    private User $chair;
    private User $student;
    private Project $project;
    private DefenseSchedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = School::create(['name' => 'S', 'slug' => 's', 'email' => 's@s.com']);
        $this->instructor = User::factory()->role('instructor')->school($this->school->id)->create();
        $this->chair = User::factory()->role('panelist')->school($this->school->id)->create(['name' => 'Chair']);
        $this->student = User::factory()->role('student')->school($this->school->id)->create();
        $adviser = User::factory()->role('adviser')->school($this->school->id)->create();
        $group = Group::create(['group_name' => 'G1', 'school_id' => $this->school->id, 'adviser_id' => $adviser->id]);
        GroupMember::create(['group_id' => $group->id, 'user_id' => $this->student->id]);
        $this->project = Project::create(['title' => 'P', 'school_id' => $this->school->id, 'group_id' => $group->id, 'status' => 'for_defense']);
        ProjectMember::create(['project_id' => $this->project->id, 'user_id' => $this->student->id]);
        $this->schedule = DefenseSchedule::create(['group_id' => $group->id, 'adviser_id' => $adviser->id, 'defense_type' => 'title', 'defense_date' => '2026-12-01', 'defense_time' => '09:00', 'start_time' => '09:00', 'end_time' => '10:00']);
        DefenseSchedulePanelist::create(['defense_schedule_id' => $this->schedule->id, 'user_id' => $this->chair->id, 'role' => 'chair']);
    }

    private function titleCriteria(): array
    {
        return [
            'defense_type' => 'title',
            'individual' => [['label' => 'Oral Presentation', 'max' => 100, 'points' => ['Clear', '']]],
            'group' => [['label' => 'Novelty', 'max' => 60], ['label' => 'Feasibility', 'max' => 40]],
        ];
    }

    public function test_instructor_sets_criteria_for_a_defense_type(): void
    {
        Sanctum::actingAs($this->instructor);
        $this->putJson('/api/evaluation-criteria', $this->titleCriteria())->assertOk();

        $res = $this->getJson('/api/evaluation-criteria')->assertOk();
        $this->assertTrue($res->json('can_edit'));
        $this->assertSame('title', $res->json('sets.0.defense_type'));
        $this->assertSame('oral_presentation', $res->json('sets.0.individual.0.key'));
        $this->assertSame(['Clear'], $res->json('sets.0.individual.0.points'));
    }

    public function test_each_section_must_add_up_to_100(): void
    {
        Sanctum::actingAs($this->instructor);
        $bad = $this->titleCriteria();
        $bad['group'][1]['max'] = 30;
        $this->putJson('/api/evaluation-criteria', $bad)->assertStatus(422)->assertJsonValidationErrors('group');
    }

    public function test_panelists_and_students_cannot_change_criteria(): void
    {
        foreach ([$this->chair, $this->student, User::factory()->role('adviser')->school($this->school->id)->create()] as $who) {
            Sanctum::actingAs($who);
            $this->putJson('/api/evaluation-criteria', $this->titleCriteria())->assertStatus(403);
            $this->deleteJson('/api/evaluation-criteria', ['defense_type' => 'title'])->assertStatus(403);
            $this->assertFalse($this->getJson('/api/evaluation-criteria')->assertOk()->json('can_edit'));
        }
        $this->assertDatabaseCount('evaluation_criteria_sets', 0);
    }

    public function test_evaluations_use_the_custom_criteria_and_their_scale(): void
    {
        Sanctum::actingAs($this->instructor);
        $this->putJson('/api/evaluation-criteria', $this->titleCriteria())->assertOk();

        Sanctum::actingAs($this->chair);
        $payload = fn ($oral, $novelty) => [
            'project_id' => $this->project->id, 'defense_schedule_id' => $this->schedule->id,
            'individual' => [['user_id' => $this->student->id, 'scores' => ['oral_presentation' => $oral]]],
            'group_scores' => ['novelty' => $novelty, 'feasibility' => 30], 'verdict' => 'passed_no_revisions',
        ];
        // Outside the scale: rejected.
        $this->postJson('/api/evaluations', $payload(101, 50))->assertStatus(422)->assertJsonValidationErrors('individual.0.scores.oral_presentation');
        $this->postJson('/api/evaluations', $payload(90, 61))->assertStatus(422)->assertJsonValidationErrors('group_scores.novelty');
        $this->postJson('/api/evaluations', $payload(-1, 50))->assertStatus(422);

        $res = $this->postJson('/api/evaluations', $payload(90, 55))->assertStatus(201);
        $this->assertSame(85.0, (float) $res->json('group_total'));
        $this->assertSame(90.0, (float) $res->json('individual_scores.0.total'));
        $this->assertSame('Oral Presentation', $res->json('criteria.individual.0.label'));
    }

    public function test_an_evaluation_keeps_the_criteria_it_was_scored_with(): void
    {
        Sanctum::actingAs($this->chair);
        // Built-in sheet (no custom criteria yet).
        $this->postJson('/api/evaluations', [
            'project_id' => $this->project->id, 'defense_schedule_id' => $this->schedule->id,
            'individual' => [['user_id' => $this->student->id, 'scores' => ['disposition' => 20, 'delivery' => 60]]],
            'group_scores' => ['documentation' => 40, 'software' => 40], 'verdict' => 'passed_no_revisions',
        ])->assertStatus(201);

        Sanctum::actingAs($this->instructor);
        $this->putJson('/api/evaluation-criteria', $this->titleCriteria())->assertOk();

        // Editing it later still uses the sheet it started with.
        Sanctum::actingAs($this->chair);
        $res = $this->postJson('/api/evaluations', [
            'project_id' => $this->project->id, 'defense_schedule_id' => $this->schedule->id,
            'individual' => [['user_id' => $this->student->id, 'scores' => ['disposition' => 25, 'delivery' => 60]]],
            'group_scores' => ['documentation' => 45, 'software' => 40], 'verdict' => 'passed_no_revisions',
        ])->assertOk();
        $this->assertSame('Disposition', $res->json('criteria.individual.0.label'));
        $this->assertSame(85.0, (float) $res->json('group_total'));
    }

    public function test_reset_returns_to_the_built_in_sheet_and_schools_are_separate(): void
    {
        Sanctum::actingAs($this->instructor);
        $this->putJson('/api/evaluation-criteria', $this->titleCriteria())->assertOk();

        $other = School::create(['name' => 'O', 'slug' => 'o', 'email' => 'o@o.com']);
        Sanctum::actingAs(User::factory()->role('instructor')->school($other->id)->create());
        $this->getJson('/api/evaluation-criteria')->assertOk()->assertJsonCount(0, 'sets');

        Sanctum::actingAs($this->instructor);
        $this->deleteJson('/api/evaluation-criteria', ['defense_type' => 'title'])->assertOk();
        $this->getJson('/api/evaluation-criteria')->assertOk()->assertJsonCount(0, 'sets');
    }
}

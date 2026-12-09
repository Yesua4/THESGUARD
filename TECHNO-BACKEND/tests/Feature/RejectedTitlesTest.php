<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Panel recommendation (pre-deployment defense): titles rejected by advisers
// and by the panel are kept in a rejected-titles record.
class RejectedTitlesTest extends TestCase
{
    use RefreshDatabase;

    private function setUpGroup(): array
    {
        $adviser = User::factory()->role('adviser')->create();
        $instructor = User::factory()->role('instructor')->create();
        $student = User::factory()->role('student')->create();
        $group = Group::create(['group_name' => 'Group 7', 'adviser_id' => $adviser->id, 'instructor_id' => $instructor->id]);
        $make = function (string $title, string $status) use ($group, $adviser, $instructor, $student) {
            $p = Project::create([
                'title' => $title, 'abstract' => "About $title", 'group_id' => $group->id,
                'adviser_id' => $adviser->id, 'instructor_id' => $instructor->id, 'title_status' => $status,
            ]);
            ProjectMember::create(['project_id' => $p->id, 'user_id' => $student->id, 'is_leader' => true]);
            return $p;
        };
        return compact('adviser', 'instructor', 'student', 'group', 'make');
    }

    public function test_adviser_disapproval_is_recorded_with_who_and_why(): void
    {
        $d = $this->setUpGroup();
        $p = ($d['make'])('Smart Farm Monitor', 'pending');

        Sanctum::actingAs($d['adviser']);
        $this->putJson("/api/projects/{$p->id}", ['title_status' => 'rejected', 'title_feedback' => 'Too broad'])->assertOk();

        $this->assertDatabaseHas('rejected_titles', [
            'project_id' => $p->id, 'title' => 'Smart Farm Monitor', 'group_name' => 'Group 7',
            'rejected_by_role' => 'adviser', 'rejected_by' => $d['adviser']->id, 'reason' => 'Too broad',
        ]);
    }

    public function test_titles_not_chosen_at_the_title_defense_are_recorded_as_panel_rejections(): void
    {
        $d = $this->setUpGroup();
        $chosen = ($d['make'])('Title A', 'approved');
        $other = ($d['make'])('Title B', 'approved');

        Sanctum::actingAs($d['instructor']);
        $this->postJson("/api/projects/{$chosen->id}/choose-final")->assertOk();

        $this->assertDatabaseHas('rejected_titles', ['project_id' => $other->id, 'rejected_by_role' => 'panel']);
        $this->assertDatabaseMissing('rejected_titles', ['project_id' => $chosen->id]);
    }

    public function test_faculty_record_a_panel_rejection(): void
    {
        $d = $this->setUpGroup();
        $p = ($d['make'])('Title C', 'approved');

        Sanctum::actingAs($d['instructor']);
        $this->postJson("/api/projects/{$p->id}/panel-reject", ['reason' => 'Already done by a past group'])->assertOk();

        $this->assertSame('rejected', $p->fresh()->title_status);
        $this->assertDatabaseHas('rejected_titles', ['project_id' => $p->id, 'rejected_by_role' => 'panel', 'reason' => 'Already done by a past group']);
        $this->assertDatabaseHas('notifications', ['user_id' => $d['student']->id, 'type' => 'title_rejected']);
    }

    public function test_students_and_outside_faculty_cannot_record_a_panel_rejection(): void
    {
        $d = $this->setUpGroup();
        $p = ($d['make'])('Title D', 'approved');

        Sanctum::actingAs($d['student']);
        $this->postJson("/api/projects/{$p->id}/panel-reject", ['reason' => 'x'])->assertStatus(403);
        Sanctum::actingAs(User::factory()->role('adviser')->create());
        $this->postJson("/api/projects/{$p->id}/panel-reject", ['reason' => 'x'])->assertStatus(403);

        $this->assertSame('approved', $p->fresh()->title_status);
        $this->assertDatabaseCount('rejected_titles', 0);
    }

    public function test_the_record_survives_deleting_the_proposal_and_is_listed_only_to_those_who_handle_the_group(): void
    {
        $d = $this->setUpGroup();
        $p = ($d['make'])('Title E', 'pending');
        Sanctum::actingAs($d['adviser']);
        $this->putJson("/api/projects/{$p->id}", ['title_status' => 'rejected', 'title_feedback' => 'No'])->assertOk();
        // Keep one live proposal so the group is still visible to its adviser.
        ($d['make'])('Title F', 'pending');
        $p->delete();

        $this->getJson('/api/rejected-titles')->assertOk()
            ->assertJsonCount(1)->assertJsonPath('0.title', 'Title E')->assertJsonPath('0.rejected_by_label', 'Adviser');

        Sanctum::actingAs(User::factory()->role('adviser')->create());
        $this->getJson('/api/rejected-titles')->assertOk()->assertJsonCount(0);
    }

    public function test_other_schools_never_see_the_record(): void
    {
        $schoolA = \App\Models\School::create(['name' => 'A', 'slug' => 'a', 'email' => 'a@a.com']);
        $schoolB = \App\Models\School::create(['name' => 'B', 'slug' => 'b', 'email' => 'b@b.com']);
        $adminA = User::factory()->role('admin')->school($schoolA->id)->create();
        $adminB = User::factory()->role('admin')->school($schoolB->id)->create();
        $p = Project::create(['title' => 'Secret', 'school_id' => $schoolA->id, 'title_status' => 'pending']);

        Sanctum::actingAs($adminA);
        $this->putJson("/api/projects/{$p->id}", ['title_status' => 'rejected', 'title_feedback' => 'no'])->assertOk();
        $this->getJson('/api/rejected-titles')->assertJsonCount(1)->assertJsonPath('0.rejected_by_label', 'Admin');

        Sanctum::actingAs($adminB);
        $this->getJson('/api/rejected-titles')->assertOk()->assertJsonCount(0);
    }
}

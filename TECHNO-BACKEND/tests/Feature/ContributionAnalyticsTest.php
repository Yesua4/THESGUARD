<?php

namespace Tests\Feature;

use App\Models\Contribution;
use App\Models\Group;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Panel recommendations 26/27 (pre-deployment defense): contribution
// analytics counts students only, and each share is the student's activities
// over all students' activities in the same project.
class ContributionAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private function setUpProject(): array
    {
        $adviser = User::factory()->role('adviser')->create();
        $instructor = User::factory()->role('instructor')->create();
        $a = User::factory()->role('student')->create(['name' => 'Ana']);
        $b = User::factory()->role('student')->create(['name' => 'Ben']);
        $idle = User::factory()->role('student')->create(['name' => 'Cris']);
        $group = Group::create(['group_name' => 'Group 1', 'adviser_id' => $adviser->id, 'instructor_id' => $instructor->id]);
        $project = Project::create([
            'title' => 'Smart Farm', 'group_id' => $group->id, 'adviser_id' => $adviser->id,
            'instructor_id' => $instructor->id, 'title_status' => 'approved',
        ]);
        foreach ([$a, $b, $idle] as $s) {
            ProjectMember::create(['project_id' => $project->id, 'user_id' => $s->id]);
        }
        $log = fn (User $u, string $action, int $times) => collect(range(1, $times))->each(
            fn () => Contribution::create(['project_id' => $project->id, 'user_id' => $u->id, 'action' => $action, 'description' => 'x'])
        );
        $log($a, 'document_uploaded', 2);
        $log($a, 'task_completed', 1);
        $log($b, 'document_edited', 1);
        $log($adviser, 'title_approved', 5);       // staff: must not count
        $log($instructor, 'defense_scheduled', 3); // staff: must not count

        return compact('adviser', 'instructor', 'a', 'b', 'idle', 'project');
    }

    public function test_only_students_are_counted_and_shares_add_up_per_project(): void
    {
        $d = $this->setUpProject();
        Sanctum::actingAs($d['adviser']);

        $res = $this->getJson("/api/contributions/{$d['project']->id}")->assertOk();

        $this->assertSame(4, $res->json('total'));
        $rows = collect($res->json('analytics'))->keyBy('name');
        $this->assertEqualsCanonicalizing(['Ana', 'Ben', 'Cris'], $rows->keys()->all());
        $this->assertEquals(75, $rows['Ana']['percentage']);
        $this->assertEquals(25, $rows['Ben']['percentage']);
        $this->assertEquals(0, $rows['Cris']['percentage']);
        $this->assertEquals(['document_uploaded' => 2, 'task_completed' => 1], $rows['Ana']['by_action']);
        $this->assertSame(4, $rows['Ana']['project_total']);
        $this->assertNotContains($d['adviser']->name, collect($res->json('activities'))->pluck('name'));
    }

    public function test_student_sees_their_own_groups_analytics(): void
    {
        $d = $this->setUpProject();
        Sanctum::actingAs($d['b']);

        $res = $this->getJson('/api/contributions')->assertOk();
        $this->assertSame(4, $res->json('total'));
        $this->assertCount(3, $res->json('analytics'));
    }

    public function test_outsider_cannot_view_a_projects_analytics(): void
    {
        $d = $this->setUpProject();
        $other = User::factory()->role('student')->create();
        Sanctum::actingAs($other);

        $this->getJson("/api/contributions/{$d['project']->id}")->assertStatus(403);
    }
}

<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Notification;
use App\Models\Project;
use App\Models\School;
use App\Models\SimilarityResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// The Laravel <-> similarity-service integration point: a proposal is sent
// to POST /check with the school's archive, the ranked matches are stored,
// and the adviser is notified. When the Python service errors or is
// unreachable, the built-in PHP cosine checker takes over so the student's
// submission never fails.
class SimilarityIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private School $school;
    private User $student;
    private User $adviser;
    private Group $group;
    private Project $past;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = School::create(['name' => 'Test School', 'slug' => 'test-school', 'email' => 'a@b.com']);
        $instructor = User::factory()->role('instructor')->school($this->school->id)->create();
        $this->adviser = User::factory()->role('adviser')->school($this->school->id)->create();
        $this->student = User::factory()->role('student')->school($this->school->id)->create(['section' => 'BSIT 4-B']);
        $term = AcademicTerm::create(['school_id' => $this->school->id, 'academic_year' => '2026-2027', 'name' => '1st Semester', 'start_date' => '2026-08-01', 'end_date' => '2026-12-31']);
        $this->group = Group::create(['group_name' => 'G1', 'school_id' => $this->school->id, 'section' => 'BSIT 4-B', 'batch' => '2026-2027', 'academic_term_id' => $term->id, 'instructor_id' => $instructor->id, 'adviser_id' => $this->adviser->id]);
        GroupMember::create(['group_id' => $this->group->id, 'user_id' => $this->student->id, 'is_leader' => 1]);
        $this->past = Project::create([
            'title' => 'Online Supply Inventory Tracking System', 'school_id' => $this->school->id, 'status' => 'archived',
            'abstract' => 'A web application that monitors campus supplies and logs stock.',
        ]);
    }

    private function propose()
    {
        Sanctum::actingAs($this->student);
        return $this->postJson('/api/projects', [
            'title' => 'Web-based Inventory Monitoring System', 'group_id' => $this->group->id,
            'description' => 'A system that tracks school supplies and records stock.',
        ]);
    }

    public function test_proposal_is_checked_by_the_similarity_service_and_results_are_stored(): void
    {
        Http::fake(['*/check' => Http::response([
            'overall_score' => 48.03, 'method' => 'SBERT + TF-IDF',
            'matches' => [[
                'compared_to_id' => $this->past->id, 'compared_title' => $this->past->title,
                'title_score' => 58.38, 'abstract_score' => 35.15, 'objectives_score' => 49.5, 'overall_score' => 48.03,
            ]],
        ]), '*' => Http::response([], 200)]);

        $id = $this->propose()->assertStatus(201)->json('id');

        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/check')
            && $req['new_project']['title'] === 'Web-based Inventory Monitoring System'
            && collect($req['archived'])->pluck('id')->contains($this->past->id));
        $this->assertEquals(48.03, Project::find($id)->similarity_score);
        $this->assertDatabaseHas('similarity_results', ['project_id' => $id, 'compared_to_project_id' => $this->past->id]);
        $this->assertTrue(Notification::where('user_id', $this->adviser->id)->where('project_id', $id)->exists());
    }

    public function test_service_error_falls_back_to_the_php_checker(): void
    {
        Http::fake(['*' => Http::response(['detail' => 'boom'], 500)]);

        $id = $this->propose()->assertStatus(201)->json('id');

        $this->assertGreaterThan(0, Project::find($id)->similarity_score);
        $this->assertTrue(SimilarityResult::where('project_id', $id)->where('compared_to_project_id', $this->past->id)->exists());
    }

    public function test_unreachable_service_still_accepts_the_proposal(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection refused'));

        $id = $this->propose()->assertStatus(201)->json('id');

        $this->assertNotNull(Project::find($id));
        $this->assertTrue(Notification::where('user_id', $this->adviser->id)->where('project_id', $id)->exists());
    }
}

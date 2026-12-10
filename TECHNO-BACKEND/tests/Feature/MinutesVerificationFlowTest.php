<?php

namespace Tests\Feature;

use App\Models\DefenseMinute;
use App\Models\DefenseSchedule;
use App\Models\DefenseSchedulePanelist;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\MinuteItem;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Panel recommendation (pre-deployment defense): the adviser verifies the
// group's action taken before it goes to the panel member for verification.
//   pending -> addressed (group) -> adviser_verified (adviser) -> verified (panel member)
class MinutesVerificationFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $adviser;
    private User $student;
    private User $chair;
    private User $member1;
    private User $instructor;
    private Project $project;
    private DefenseMinute $minute;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adviser = User::factory()->role('adviser')->create();
        $this->student = User::factory()->role('student')->create();
        $this->chair = User::factory()->role('panelist')->create(['name' => 'Chair Person']);
        $this->member1 = User::factory()->role('panelist')->create(['name' => 'Member One']);
        $this->instructor = User::factory()->role('instructor')->create();
        $group = Group::create(['group_name' => 'G1', 'adviser_id' => $this->adviser->id, 'instructor_id' => $this->instructor->id]);
        GroupMember::create(['group_id' => $group->id, 'user_id' => $this->student->id]);
        $this->project = Project::create(['title' => 'TG', 'title_status' => 'approved', 'is_final_title' => true, 'group_id' => $group->id, 'adviser_id' => $this->adviser->id]);
        ProjectMember::create(['project_id' => $this->project->id, 'user_id' => $this->student->id, 'is_leader' => true]);
        $schedule = DefenseSchedule::create(['group_id' => $group->id, 'adviser_id' => $this->adviser->id, 'defense_type' => 'pre_deployment', 'defense_date' => '2026-11-13', 'defense_time' => '09:00', 'start_time' => '09:00', 'end_time' => '11:00']);
        DefenseSchedulePanelist::create(['defense_schedule_id' => $schedule->id, 'user_id' => $this->chair->id, 'role' => 'chair']);
        DefenseSchedulePanelist::create(['defense_schedule_id' => $schedule->id, 'user_id' => $this->member1->id, 'role' => 'member1']);
        $this->minute = DefenseMinute::create(['project_id' => $this->project->id, 'defense_schedule_id' => $schedule->id, 'defense_type' => 'pre_deployment', 'recorded_by' => $this->adviser->id]);
    }

    private function item(string $role = 'chair', string $status = 'pending'): MinuteItem
    {
        return MinuteItem::create(['defense_minute_id' => $this->minute->id, 'panel_role' => $role, 'panelist_name' => 'X', 'comment' => 'Fix the login page.', 'status' => $status]);
    }

    private function move(User $who, MinuteItem $item, array $data)
    {
        Sanctum::actingAs($who);
        return $this->putJson("/api/minute-items/{$item->id}", $data);
    }

    public function test_full_flow_group_then_adviser_then_the_panel_member(): void
    {
        $item = $this->item('chair');

        $this->move($this->student, $item, ['action_taken' => 'Added validation.', 'status' => 'addressed'])->assertOk();
        $this->assertDatabaseHas('notifications', ['user_id' => $this->adviser->id, 'type' => 'minutes_addressed']);

        // The panel member can't verify before the adviser has checked it.
        $this->move($this->chair, $item, ['status' => 'verified'])->assertStatus(403);

        $this->move($this->adviser, $item, ['status' => 'adviser_verified'])->assertOk();
        $this->assertDatabaseHas('notifications', ['user_id' => $this->chair->id, 'type' => 'minutes_for_verification']);
        $this->assertDatabaseMissing('notifications', ['user_id' => $this->member1->id, 'type' => 'minutes_for_verification']);

        // Now the group can't change its answer.
        $this->move($this->student, $item, ['action_taken' => 'Changed'])->assertStatus(403);

        // Only the panel member who gave the comment verifies it.
        $this->move($this->member1, $item, ['status' => 'verified'])->assertStatus(403);
        $this->move($this->instructor, $item, ['status' => 'verified'])->assertStatus(403);
        $this->move($this->chair, $item, ['status' => 'verified'])->assertOk()
            ->assertJson(['status' => 'verified', 'verified_by' => $this->chair->id, 'adviser_checked_by' => $this->adviser->id]);
        $this->assertDatabaseHas('notifications', ['user_id' => $this->student->id, 'type' => 'minutes_verified']);
    }

    public function test_only_the_adviser_checks_first(): void
    {
        $item = $this->item('chair', 'addressed');
        $this->move($this->student, $item, ['status' => 'adviser_verified'])->assertStatus(403);
        $this->move($this->chair, $item, ['status' => 'adviser_verified'])->assertStatus(403);
        $this->move($this->instructor, $item, ['status' => 'adviser_verified'])->assertStatus(403);
        $this->move(User::factory()->role('adviser')->create(), $item, ['status' => 'adviser_verified'])->assertStatus(403);
        $this->assertSame('addressed', $item->fresh()->status);
    }

    public function test_adviser_or_panel_member_can_return_it_with_a_note(): void
    {
        $item = $this->item('member1', 'addressed');
        $this->move($this->adviser, $item, ['status' => 'pending', 'return_note' => 'Attach screenshots.'])->assertOk()
            ->assertJson(['status' => 'pending', 'return_note' => 'Attach screenshots.']);
        $this->assertDatabaseHas('notifications', ['user_id' => $this->student->id, 'type' => 'minutes_returned']);

        $item->update(['status' => 'adviser_verified', 'adviser_checked_by' => $this->adviser->id]);
        $this->move($this->member1, $item, ['status' => 'pending', 'return_note' => 'Still wrong.'])->assertOk();
        $this->assertNull($item->fresh()->adviser_checked_by, 'a returned item needs a fresh adviser check');
    }

    public function test_an_advisers_own_comment_is_closed_by_the_adviser(): void
    {
        $item = $this->item('adviser', 'addressed');
        $this->move($this->adviser, $item, ['status' => 'adviser_verified'])->assertStatus(403);
        $this->move($this->adviser, $item, ['status' => 'verified'])->assertOk()->assertJson(['status' => 'verified']);
    }
}

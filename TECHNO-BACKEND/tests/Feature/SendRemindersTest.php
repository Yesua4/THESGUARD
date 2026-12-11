<?php

namespace Tests\Feature;

use App\Models\DefenseSchedule;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Notification;
use App\Models\Project;
use App\Models\School;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// The hourly scheduled job: defense reminders 24 hours ahead and task
// deadline reminders the day before, each sent once.
class SendRemindersTest extends TestCase
{
    use RefreshDatabase;

    public function test_defense_and_task_reminders_are_sent_once(): void
    {
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00', 'Asia/Manila'));

        $school = School::create(['name' => 'S', 'slug' => 's', 'email' => 's@s.com']);
        $adviser = User::factory()->role('adviser')->school($school->id)->create();
        $student = User::factory()->role('student')->school($school->id)->create();
        $group = Group::create(['group_name' => 'G1', 'school_id' => $school->id, 'adviser_id' => $adviser->id]);
        GroupMember::create(['group_id' => $group->id, 'user_id' => $student->id]);
        $project = Project::create(['title' => 'Smart Farm', 'group_id' => $group->id, 'school_id' => $school->id]);

        $soon = DefenseSchedule::create([
            'project_id' => $project->id, 'group_id' => $group->id, 'adviser_id' => $adviser->id,
            'defense_date' => '2026-12-15', 'defense_time' => '09:00', 'start_time' => '09:00', 'status' => 'scheduled',
        ]);
        $later = DefenseSchedule::create([
            'project_id' => $project->id, 'group_id' => $group->id, 'adviser_id' => $adviser->id,
            'defense_date' => '2026-12-20', 'defense_time' => '09:00', 'start_time' => '09:00', 'status' => 'scheduled',
        ]);
        $task = Task::create(['project_id' => $project->id, 'assigned_to' => $student->id, 'created_by' => $adviser->id,
            'title' => 'Write Chapter 3', 'due_date' => '2026-12-15']);

        $this->artisan('notifications:send-reminders')->assertSuccessful();

        $this->assertSame(1, Notification::where('user_id', $adviser->id)->where('type', 'schedule')->count());
        $this->assertSame(1, Notification::where('user_id', $student->id)->where('type', 'schedule')->count());
        $this->assertSame(1, Notification::where('user_id', $student->id)->where('type', 'task')->count());
        $this->assertNotNull($soon->fresh()->reminder_sent_at);
        $this->assertNull($later->fresh()->reminder_sent_at);
        $this->assertNotNull($task->fresh()->due_reminder_sent_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'reminder_sent', 'module' => 'Defense Schedules', 'user_name' => 'System']);

        // Running again sends nothing new.
        $this->artisan('notifications:send-reminders')->assertSuccessful();
        $this->assertSame(3, Notification::count());

        Carbon::setTestNow();
    }
}

<?php

namespace Tests\Feature;

use App\Events\ActivityLogged;
use App\Events\NotificationsChanged;
use App\Models\ActivityLog;
use App\Models\Notification;
use App\Models\Room;
use App\Models\School;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Audit trail: recorded automatically, readable only by admins of the same
// school, searchable, append-only, tamper-evident, linked to notifications.
class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private School $school;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = School::create(['name' => 'S', 'slug' => 's', 'email' => 's@s.com']);
        $this->admin = User::factory()->role('admin')->school($this->school->id)->create();
    }

    public function test_login_logout_and_failed_login_are_recorded(): void
    {
        $user = User::factory()->role('student')->school($this->school->id)->create([
            'password' => Hash::make('RightPassword1' . env('PASSWORD_PEPPER', '')),
        ]);
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'nope'])->assertStatus(422);
        $token = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'RightPassword1'])->json('token');
        $this->withToken($token)->postJson('/api/logout')->assertOk();

        $this->assertDatabaseHas('activity_logs', ['action' => 'login_failed', 'user_id' => $user->id, 'status' => 'failed', 'module' => 'Authentication']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'login', 'user_id' => $user->id, 'user_role' => 'student', 'status' => 'success']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'logout', 'user_id' => $user->id]);
    }

    public function test_record_changes_are_recorded_with_module_and_description(): void
    {
        Sanctum::actingAs($this->admin);
        $id = $this->postJson('/api/rooms', ['room_name' => 'ICT Room 1', 'building' => 'Main'])->assertCreated()->json('id');
        $this->putJson("/api/rooms/{$id}", ['room_name' => 'ICT Room 2', 'building' => 'Main'])->assertOk();
        $this->deleteJson("/api/rooms/{$id}")->assertOk();

        $logs = ActivityLog::where('module', 'Rooms')->orderBy('id')->get();
        $this->assertSame(['created', 'updated', 'deleted'], $logs->pluck('action')->all());
        $this->assertStringContainsString('ICT Room 1', $logs[0]->description);
        $this->assertSame(['ICT Room 1', 'ICT Room 2'], $logs[1]->properties['changes']['room_name']);
        $this->assertSame($this->admin->id, $logs[0]->user_id);
        $this->assertSame($this->school->id, $logs[0]->school_id);
    }

    public function test_only_admins_of_the_same_school_can_read_the_logs(): void
    {
        app(AuditLogger::class)->log('login', 'Authentication', 'Mine', ['user' => $this->admin]);
        $other = School::create(['name' => 'O', 'slug' => 'o', 'email' => 'o@o.com']);
        $otherAdmin = User::factory()->role('admin')->school($other->id)->create();
        app(AuditLogger::class)->log('login', 'Authentication', 'Theirs', ['user' => $otherAdmin]);

        Sanctum::actingAs($this->admin);
        $res = $this->getJson('/api/activity-logs')->assertOk();
        $this->assertSame(['Mine'], collect($res->json('data'))->pluck('description')->all());

        foreach (['instructor', 'adviser', 'panelist', 'student'] as $role) {
            Sanctum::actingAs(User::factory()->role($role)->school($this->school->id)->create());
            $this->getJson('/api/activity-logs')->assertStatus(403);
            $this->getJson('/api/activity-logs/export')->assertStatus(403);
            $this->getJson('/api/activity-logs/verify')->assertStatus(403);
        }
    }

    public function test_search_and_filters(): void
    {
        $logger = app(AuditLogger::class);
        $logger->log('login', 'Authentication', 'Ana signed in', ['user' => $this->admin]);
        $logger->log('created', 'Projects', 'Created Project "Smart Farm"', ['user' => $this->admin]);
        $logger->log('login_failed', 'Authentication', 'Failed sign-in', ['user' => $this->admin, 'status' => 'failed']);

        Sanctum::actingAs($this->admin);
        $this->assertSame(1, $this->getJson('/api/activity-logs?q=smart')->json('total'));
        $this->assertSame(2, $this->getJson('/api/activity-logs?module=Authentication')->json('total'));
        $this->assertSame(1, $this->getJson('/api/activity-logs?status=failed')->json('total'));
        $this->assertSame(3, $this->getJson('/api/activity-logs?role=admin&date_from=' . now()->toDateString())->json('total'));
        $this->assertSame(0, $this->getJson('/api/activity-logs?date_to=2000-01-01')->json('total'));
        $this->getJson('/api/activity-logs/options')->assertOk()->assertJsonFragment(['Projects']);
        $csv = $this->get('/api/activity-logs/export?module=Projects')->assertOk()->streamedContent();
        $this->assertStringContainsString('Smart Farm', $csv);
    }

    public function test_entries_cannot_be_changed_or_deleted_and_tampering_is_detected(): void
    {
        $log = app(AuditLogger::class)->log('login', 'Authentication', 'Original', ['user' => $this->admin]);

        $this->assertThrows(fn () => $log->update(['description' => 'Edited']), \LogicException::class);
        $this->assertThrows(fn () => $log->delete(), \LogicException::class);

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/activity-logs/verify')->assertOk()->assertJsonPath('ok', true);

        // Someone edits the row directly in the database.
        DB::table('activity_logs')->where('id', $log->id)->update(['description' => 'Rewritten']);
        $this->getJson('/api/activity-logs/verify')->assertOk()
            ->assertJsonPath('ok', false)->assertJsonPath('tampered', [$log->id]);

        // And there are no routes to change or remove entries.
        $this->assertContains($this->putJson("/api/activity-logs/{$log->id}", [])->status(), [404, 405]);
        $this->assertContains($this->deleteJson("/api/activity-logs/{$log->id}")->status(), [404, 405]);
    }

    public function test_new_entries_broadcast_to_the_admin_audit_channel(): void
    {
        Event::fake([ActivityLogged::class]);
        app(AuditLogger::class)->log('login', 'Authentication', 'x', ['user' => $this->admin]);
        Event::assertDispatched(ActivityLogged::class, fn ($e) => $e->schoolId === $this->school->id);
    }

    public function test_audit_channel_is_for_admins_of_that_school_only(): void
    {
        // Real Reverb driver (no network needed), as in LiveAccountUpdatesTest.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => '1',
        ]);
        app('Illuminate\Broadcasting\BroadcastManager')->purge();
        require base_path('routes/channels.php');

        $channel = 'private-School.' . $this->school->id . '.audit';
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/broadcasting/auth', ['channel_name' => $channel, 'socket_id' => '1.1'])->assertOk();

        Sanctum::actingAs(User::factory()->role('instructor')->school($this->school->id)->create());
        $this->postJson('/api/broadcasting/auth', ['channel_name' => $channel, 'socket_id' => '1.1'])->assertStatus(403);

        $other = School::create(['name' => 'O', 'slug' => 'o', 'email' => 'o@o.com']);
        Sanctum::actingAs(User::factory()->role('admin')->school($other->id)->create());
        $this->postJson('/api/broadcasting/auth', ['channel_name' => $channel, 'socket_id' => '1.1'])->assertStatus(403);
    }

    public function test_notifications_link_to_the_activity_that_triggered_them(): void
    {
        $student = User::factory()->role('student')->school($this->school->id)->create();
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/users/{$student->id}/reset-password")->assertOk();

        $log = ActivityLog::where('action', 'password_reset')->latest('id')->first();
        $this->assertNotNull($log);
        $note = Notification::where('user_id', $student->id)->latest('id')->first();
        $this->assertSame($log->id, $note->activity_log_id);

        $row = collect($this->getJson('/api/activity-logs')->json('data'))->firstWhere('id', $log->id);
        $this->assertSame([$student->name], $row['notified']);
    }

    public function test_notifications_can_be_marked_unread_and_other_tabs_are_told(): void
    {
        Event::fake([NotificationsChanged::class]);
        $user = User::factory()->role('student')->school($this->school->id)->create();
        $n = Notification::create(['user_id' => $user->id, 'type' => 'x', 'title' => 't', 'message' => 'm', 'is_read' => true]);

        Sanctum::actingAs($user);
        $this->putJson("/api/notifications/{$n->id}/unread")->assertOk()->assertJsonPath('unread_count', 1);
        $this->assertFalse($n->fresh()->is_read);
        Event::assertDispatched(NotificationsChanged::class, fn ($e) => $e->userId === $user->id && $e->unreadCount === 1);

        // Not someone else's.
        Sanctum::actingAs(User::factory()->role('student')->school($this->school->id)->create());
        $this->putJson("/api/notifications/{$n->id}/unread")->assertNotFound();
        $this->putJson("/api/notifications/{$n->id}/read")->assertNotFound();
    }
}

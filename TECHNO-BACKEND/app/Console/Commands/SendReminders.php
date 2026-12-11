<?php
namespace App\Console\Commands;

use App\Models\DefenseSchedule;
use App\Models\Task;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;

// Time-based notifications, run hourly by the scheduler (routes/console.php):
//  - a defense starts within the next 24 hours -> the group's students, the
//    adviser and the panel are reminded once;
//  - a task is due tomorrow and not done -> the assignee is reminded once.
// Each reminder is sent once: reminder_sent_at / due_reminder_sent_at.
class SendReminders extends Command {
    protected $signature = 'notifications:send-reminders';
    protected $description = 'Send defense and task-deadline reminder notifications';

    private const TZ = 'Asia/Manila';

    public function handle(NotificationService $notifications, AuditLogger $audit): int {
        $now = Carbon::now(self::TZ);
        $defenses = $this->defenseReminders($now, $notifications, $audit);
        $tasks = $this->taskReminders($now, $notifications, $audit);
        $this->info("Defense reminders: {$defenses}; task reminders: {$tasks}");
        return self::SUCCESS;
    }

    private function defenseReminders(Carbon $now, NotificationService $notifications, AuditLogger $audit): int {
        $sent = 0;
        $schedules = DefenseSchedule::whereNull('reminder_sent_at')
            ->whereBetween('defense_date', [$now->toDateString(), $now->copy()->addDay()->toDateString()])
            ->with(['group.members', 'panel', 'project:id,title,school_id'])
            ->get();

        foreach ($schedules as $schedule) {
            if (in_array(strtolower((string) $schedule->status), ['cancelled', 'canceled', 'completed', 'done'], true)) continue;
            $startsAt = $this->startsAt($schedule);
            if (!$startsAt || $startsAt->lessThanOrEqualTo($now) || $startsAt->greaterThan($now->copy()->addDay())) continue;

            $recipients = collect($schedule->group?->members ?? [])->pluck('user_id')
                ->push($schedule->adviser_id)
                ->merge(collect($schedule->panel)->pluck('user_id'))
                ->filter()->unique()->values();

            $type = $schedule->defense_type ? ucwords(str_replace('_', ' ', $schedule->defense_type)) . ' defense' : 'Defense';
            $title = "Reminder: {$type} " . ($startsAt->isSameDay($now) ? 'today' : 'tomorrow') . ' at ' . $startsAt->format('g:i A');
            $what = $schedule->project?->title ? "\"{$schedule->project->title}\"" : ($schedule->group?->group_name ?? 'your group');
            $message = "{$type} for {$what} on " . $startsAt->format('l, F j \a\t g:i A')
                . ($schedule->venue ? " in {$schedule->venue}" : '') . '.';

            $audit->log('reminder_sent', 'Defense Schedules', "Sent defense reminder to {$recipients->count()} people: {$message}", [
                'user' => null, 'subject' => $schedule, 'school_id' => $schedule->project?->school_id ?? $schedule->group?->school_id,
            ]);
            foreach ($recipients as $userId) {
                $notifications->send((int) $userId, 'schedule', $title, $message, $schedule->project_id);
            }
            $schedule->forceFill(['reminder_sent_at' => now()])->saveQuietly();
            $sent++;
        }
        return $sent;
    }

    private function taskReminders(Carbon $now, NotificationService $notifications, AuditLogger $audit): int {
        $sent = 0;
        $tasks = Task::whereNull('due_reminder_sent_at')
            ->where('is_completed', false)
            ->whereNotNull('assigned_to')
            ->whereDate('due_date', $now->copy()->addDay()->toDateString())
            ->with('project:id,title,school_id')
            ->get();

        foreach ($tasks as $task) {
            $message = "\"{$task->title}\"" . ($task->project ? " for \"{$task->project->title}\"" : '') . ' is due tomorrow (' . $task->due_date->format('F j') . ').';
            $audit->log('reminder_sent', 'Tasks', "Sent task deadline reminder: {$message}", [
                'user' => null, 'subject' => $task, 'school_id' => $task->project?->school_id,
            ]);
            $notifications->send((int) $task->assigned_to, 'task', 'Task due tomorrow', $message, $task->project_id);
            $task->forceFill(['due_reminder_sent_at' => now()])->saveQuietly();
            $sent++;
        }
        return $sent;
    }

    private function startsAt(DefenseSchedule $schedule): ?Carbon {
        $time = $schedule->start_time ?: $schedule->defense_time;
        if (!preg_match('/(\d{1,2}):(\d{2})\s*([AaPp][Mm])?/', (string) $time, $m)) $m = [null, 8, 0, null];
        $hour = (int) $m[1];
        if (!empty($m[3])) {
            $pm = strtolower($m[3]) === 'pm';
            if ($pm && $hour < 12) $hour += 12;
            if (!$pm && $hour === 12) $hour = 0;
        }
        try {
            $date = $schedule->defense_date instanceof \DateTimeInterface ? $schedule->defense_date->format('Y-m-d') : (string) $schedule->defense_date;
            return Carbon::parse(substr($date, 0, 10), self::TZ)->setTime($hour, (int) $m[2]);
        } catch (\Throwable) {
            return null;
        }
    }
}

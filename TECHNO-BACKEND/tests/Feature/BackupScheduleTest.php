<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/**
 * The weekly database backup must stay safe for the hosted system: weekly
 * (data-transfer quota), database only, in its own "backups/" folder so the
 * clean-up can never reach uploaded documents, and with no e-mails.
 */
class BackupScheduleTest extends TestCase
{
    private function backupEvents(): array
    {
        return collect(app(Schedule::class)->events())
            ->filter(fn ($e) => str_contains($e->command ?? '', 'backup:'))
            ->mapWithKeys(fn ($e) => [trim(preg_replace('/^.*artisan.?\s+/', '', $e->command), "'\" ") => $e])
            ->all();
    }

    public function test_backup_runs_weekly_and_database_only(): void
    {
        $events = $this->backupEvents();

        $this->assertArrayHasKey('backup:run --only-db', $events);
        $this->assertSame('0 2 * * 0', $events['backup:run --only-db']->expression);
        $this->assertSame('Asia/Manila', $events['backup:run --only-db']->timezone);
        $this->assertTrue($events['backup:run --only-db']->withoutOverlapping);

        // Nothing backup-related runs more often than weekly.
        foreach ($events as $event) {
            $this->assertStringEndsWith(' * * 0', $event->expression);
        }
    }

    public function test_backups_use_their_own_disk_and_send_no_mail(): void
    {
        $this->assertSame(['backups'], config('backup.backup.destination.disks'));
        $this->assertSame(['backups'], config('backup.monitor_backups.0.disks'));

        foreach (config('backup.notifications.notifications') as $channels) {
            $this->assertSame([], $channels);
        }
    }

    public function test_in_production_backups_are_kept_under_a_separate_prefix_from_documents(): void
    {
        putenv('DOCUMENTS_S3_BUCKET=test-bucket');
        try {
            $disks = (require config_path('filesystems.php'))['disks'];
        } finally {
            putenv('DOCUMENTS_S3_BUCKET');
        }

        $this->assertSame('s3', $disks['backups']['driver']);
        $this->assertSame('backups', $disks['backups']['root']);
        // The documents disk keeps no prefix, so the two never overlap.
        $this->assertSame('s3', $disks['local']['driver']);
        $this->assertArrayNotHasKey('root', $disks['local']);
    }

    public function test_postgres_dump_is_limited_to_the_app_schema(): void
    {
        $this->assertSame('--schema=public', config('database.connections.pgsql.dump.add_extra_option'));
    }
}

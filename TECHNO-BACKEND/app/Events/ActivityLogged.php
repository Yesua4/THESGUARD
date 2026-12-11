<?php
namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

// A new audit-trail entry: the Activity Logs page refetches through its own
// permission-checked endpoint. Carries only the id, never the entry itself.
class ActivityLogged implements ShouldBroadcastNow {
    use Dispatchable;

    public function __construct(public int $schoolId, public int $logId) {}

    public function broadcastOn(): array {
        return [new PrivateChannel("School.{$this->schoolId}.audit")];
    }

    public function broadcastAs(): string {
        return 'activity.logged';
    }

    public function broadcastWith(): array {
        return ['id' => $this->logId];
    }
}

<?php
namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

// A user's notifications were marked read or unread: every open tab of that
// user refreshes its unread badge and list.
class NotificationsChanged implements ShouldBroadcastNow {
    use Dispatchable;

    public function __construct(public int $userId, public int $unreadCount) {}

    public function broadcastOn(): array {
        return [new PrivateChannel('App.Models.User.' . $this->userId)];
    }

    public function broadcastAs(): string {
        return 'notifications.changed';
    }

    public function broadcastWith(): array {
        return ['unread_count' => $this->unreadCount];
    }
}

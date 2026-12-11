<?php
namespace App\Http\Controllers;
use App\Events\NotificationsChanged;
use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class NotificationController extends Controller {

    public function index(Request $request) {
        $user          = $request->user();
        $notifications = Notification::where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->get();

        $unreadCount = $notifications->where('is_read', false)->count();

        return response()->json([
            'notifications' => $notifications,
            'unread_count'  => $unreadCount,
        ]);
    }

    public function markRead(Request $request, $id) {
        return $this->setRead($request, $id, true);
    }

    public function markUnread(Request $request, $id) {
        return $this->setRead($request, $id, false);
    }

    public function markAllRead(Request $request) {
        Notification::where('user_id', $request->user()->id)
            ->where('is_read', false)
            ->update(['is_read' => true]);

        $this->broadcastCount($request->user()->id);
        return response()->json(['message' => 'All notifications marked as read', 'unread_count' => 0]);
    }

    private function setRead(Request $request, $id, bool $read) {
        $notification = Notification::where('id', $id)
            ->where('user_id', $request->user()->id) // scope to owner
            ->firstOrFail();

        $notification->update(['is_read' => $read]);
        $count = $this->broadcastCount($request->user()->id);
        return response()->json([
            'message'      => $read ? 'Marked as read' : 'Marked as unread',
            'unread_count' => $count,
        ]);
    }

    // Other open tabs of the same user update their badge live.
    private function broadcastCount(int $userId): int {
        $count = Notification::where('user_id', $userId)->where('is_read', false)->count();
        try {
            broadcast(new NotificationsChanged($userId, $count));
        } catch (Throwable $e) {
            Log::warning("Failed to broadcast notification read state for user {$userId}: {$e->getMessage()}");
        }
        return $count;
    }
}

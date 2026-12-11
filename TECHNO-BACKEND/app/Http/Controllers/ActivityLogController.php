<?php
namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Notification;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Activity Logs (audit trail): read-only. Administrators only, scoped to
// their school; an institute's administrator sees their institute's
// entries. There is deliberately no route that edits or deletes entries.
class ActivityLogController extends Controller {

    public function index(Request $request) {
        $query = $this->filtered($request);
        $perPage = min(100, max(10, (int) $request->input('per_page', 25)));
        $page = $query->orderByDesc('id')->paginate($perPage);

        // Which notifications each entry triggered (the link between the
        // audit trail and application notifications).
        $ids = collect($page->items())->pluck('id');
        $notified = Notification::whereIn('activity_log_id', $ids)
            ->join('users', 'users.id', '=', 'notifications.user_id')
            ->get(['notifications.activity_log_id', 'users.name'])
            ->groupBy('activity_log_id')
            ->map(fn ($rows) => $rows->pluck('name')->unique()->values());

        $items = collect($page->items())->map(fn (ActivityLog $log) => $log->toArray() + [
            'notified' => $notified[$log->id] ?? [],
        ]);

        return response()->json([
            'data'         => $items,
            'current_page' => $page->currentPage(),
            'last_page'    => $page->lastPage(),
            'per_page'     => $page->perPage(),
            'total'        => $page->total(),
        ]);
    }

    // Values for the filter drop-downs, from what this admin can see.
    public function options(Request $request) {
        $base = fn () => $this->scoped($request);
        return response()->json([
            'modules'  => $base()->distinct()->orderBy('module')->pluck('module'),
            'actions'  => $base()->distinct()->orderBy('action')->pluck('action'),
            'roles'    => $base()->whereNotNull('user_role')->distinct()->orderBy('user_role')->pluck('user_role'),
            'statuses' => $base()->distinct()->orderBy('status')->pluck('status'),
        ]);
    }

    public function export(Request $request): StreamedResponse {
        $query = $this->filtered($request)->orderByDesc('id')->limit(5000);
        $filename = 'thesisguard-activity-logs-' . now()->format('Y-m-d-His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads UTF-8
            fputcsv($out, ['ID', 'Date and time', 'User ID', 'Name', 'Role', 'Action', 'Module', 'Description', 'Status', 'IP address']);
            foreach ($query->cursor() as $log) {
                fputcsv($out, [
                    $log->id, $log->created_at?->format('Y-m-d H:i:s'), $log->user_id, $log->user_name, $log->user_role,
                    $log->action, $log->module, $log->description, $log->status, $log->ip_address,
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // Recomputes every visible entry's signature: any row changed directly
    // in the database no longer matches.
    public function verify(Request $request) {
        $checked = 0;
        $tampered = [];
        $this->scoped($request)->orderBy('id')->chunk(500, function ($logs) use (&$checked, &$tampered) {
            foreach ($logs as $log) {
                $checked++;
                if (!$log->hasValidSignature()) $tampered[] = $log->id;
            }
        });
        return response()->json([
            'checked'  => $checked,
            'tampered' => $tampered,
            'ok'       => empty($tampered),
        ]);
    }

    private function scoped(Request $request) {
        $user = $request->user();
        abort_unless($user->role === 'admin', 403, 'Only administrators can view the activity logs.');

        return ActivityLog::query()
            ->when($user->school_id, fn ($q) => $q->where('school_id', $user->school_id))
            ->when($user->institute_id, fn ($q) => $q->where('institute_id', $user->institute_id));
    }

    private function filtered(Request $request) {
        $data = $request->validate([
            'q'         => 'nullable|string|max:200',
            'module'    => 'nullable|string|max:60',
            'action'    => 'nullable|string|max:40',
            'role'      => 'nullable|string|max:30',
            'status'    => 'nullable|string|max:20',
            'user_id'   => 'nullable|integer',
            'date_from' => 'nullable|date',
            'date_to'   => 'nullable|date',
        ]);

        return $this->scoped($request)
            ->when($data['q'] ?? null, function ($q, $term) {
                $like = '%' . mb_strtolower($term) . '%';
                $q->where(fn ($w) => $w->whereRaw('LOWER(description) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(user_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(module) LIKE ?', [$like]));
            })
            ->when($data['module'] ?? null, fn ($q, $v) => $q->where('module', $v))
            ->when($data['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($data['role'] ?? null, fn ($q, $v) => $q->where('user_role', $v))
            ->when($data['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($data['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($data['date_from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v . ' 00:00:00'))
            ->when($data['date_to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v . ' 23:59:59'));
    }
}

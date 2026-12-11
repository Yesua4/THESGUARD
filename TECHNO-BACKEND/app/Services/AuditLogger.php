<?php
namespace App\Services;

use App\Events\ActivityLogged;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

// Writes the audit trail (Activity Logs). Two sources:
//  - explicit calls for things that aren't a plain record change: sign-in,
//    sign-out, failed sign-in, password and email events, imports;
//  - model hooks (see AuditTrail) for create / update / delete of the
//    school's records, including status changes such as approvals.
// Like the broadcasts, logging is best-effort: a logging failure is
// written to the app log and never fails the request.
// Bound as a scoped singleton, so lastId() means "in this request".
class AuditLogger {
    private ?int $lastId = null;
    private int $quiet = 0;

    /**
     * @param array{user?: ?User, status?: string, subject?: ?Model, properties?: array, school_id?: ?int} $opts
     */
    public function log(string $action, string $module, string $description, array $opts = []): ?ActivityLog {
        try {
            $user = array_key_exists('user', $opts) ? $opts['user'] : $this->currentUser();
            $subject = $opts['subject'] ?? null;
            $request = app()->bound('request') ? request() : null;

            $attrs = [
                'school_id'    => $opts['school_id'] ?? $user?->school_id ?? ($subject?->getAttributes()['school_id'] ?? null),
                'institute_id' => $user?->institute_id,
                'user_id'      => $user?->id,
                'user_name'    => $user?->name ?? ($opts['actor_name'] ?? 'System'),
                'user_role'    => $user ? $this->roleLabel($user) : ($opts['actor_role'] ?? 'system'),
                'action'       => $action,
                'module'       => $module,
                'description'  => mb_substr($description, 0, 2000),
                'subject_type' => $subject ? class_basename($subject) : null,
                'subject_id'   => $subject?->getKey(),
                'status'       => $opts['status'] ?? 'success',
                'ip_address'   => $request && !app()->runningInConsole() ? $request->ip() : null,
                'user_agent'   => $request && !app()->runningInConsole() ? mb_substr((string) $request->userAgent(), 0, 255) : null,
            ];
            $properties = !empty($opts['properties']) ? json_encode($opts['properties'], JSON_UNESCAPED_UNICODE) : null;
            $createdAt = now()->format('Y-m-d H:i:s');

            $log = new ActivityLog();
            $log->setRawAttributes($attrs + [
                'properties' => $properties,
                'created_at' => $createdAt,
                'signature'  => ActivityLog::sign($attrs, $createdAt, $properties),
            ]);
            $log->save();
            $this->lastId = $log->id;

            if ($attrs['school_id']) {
                try {
                    broadcast(new ActivityLogged((int) $attrs['school_id'], $log->id));
                } catch (Throwable $e) {
                    Log::warning("Failed to broadcast activity log {$log->id}: {$e->getMessage()}");
                }
            }
            return $log;
        } catch (Throwable $e) {
            Log::warning("Failed to write activity log ({$module}/{$action}): {$e->getMessage()}");
            return null;
        }
    }

    // The entry the current request logged last. NotificationService links
    // the notifications it sends to it.
    public function lastId(): ?int {
        return $this->lastId;
    }

    // Run bulk work (imports, backfills) without one entry per row; the
    // caller logs one summary entry instead.
    public function quietly(callable $fn) {
        $this->quiet++;
        try {
            return $fn();
        } finally {
            $this->quiet--;
        }
    }

    // Model hooks skip work done outside a request (seeders, artisan
    // commands) and inside quietly().
    public function recordsModelChanges(): bool {
        if ($this->quiet > 0) return false;
        return !app()->runningInConsole() || app()->runningUnitTests();
    }

    // An admin working in another role's screens is still the admin.
    private function roleLabel(User $user): string {
        if ($user->role === 'admin' && $user->acting_role && $user->acting_role !== 'admin') {
            return "admin (as {$user->acting_role})";
        }
        return (string) $user->role;
    }

    private function currentUser(): ?User {
        try {
            $user = auth()->user();
            return $user instanceof User ? $user : null;
        } catch (Throwable) {
            return null;
        }
    }
}

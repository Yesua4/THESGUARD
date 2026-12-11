<?php
namespace App\Services;

use App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

// Model hooks that write record create / update / delete to the audit
// trail. Registered once in AppServiceProvider. Bulk tables that change
// many rows per click (memberships, similarity matches, roster rows) are
// left out; their parent record, or an explicit summary entry, covers them.
class AuditTrail {
    // model => [module, label column(s)]
    public const MODELS = [
        Models\Project::class               => ['Projects', ['title']],
        Models\Document::class              => ['Documents', ['type']],
        Models\DocumentComment::class       => ['Document Review', ['comment']],
        Models\DefenseSchedule::class       => ['Defense Schedules', ['defense_type', 'defense_date']],
        Models\Evaluation::class            => ['Evaluations', []],
        Models\Group::class                 => ['Groups', ['group_name']],
        Models\Room::class                  => ['Rooms', ['room_name']],
        Models\Institute::class             => ['Institutes', ['name']],
        Models\AcademicTerm::class          => ['Academic Calendar', ['academic_year', 'name']],
        Models\CapstoneStage::class         => ['Academic Calendar', ['name']],
        Models\Task::class                  => ['Tasks', ['title']],
        Models\PanelComment::class          => ['Panel Comments', ['comment']],
        Models\DefenseMinute::class         => ['Defense Minutes', ['defense_type', 'defense_date']],
        Models\MinuteItem::class            => ['Defense Minutes', ['comment']],
        Models\ProjectChecklistItem::class  => ['Checklists', ['label']],
        Models\EvaluationCriteriaSet::class => ['Evaluation Criteria', ['defense_type']],
        Models\RejectedTitle::class         => ['Title Approval', ['title']],
        Models\School::class                => ['School Settings', ['name']],
        // Accounts: creation is logged explicitly (register / create /
        // import say more than a bare "created"); edits and deletes here.
        Models\User::class                  => ['User Accounts', ['name']],
    ];

    // Never shown or compared: secrets, machine data, bookkeeping.
    private const IGNORED = [
        'updated_at', 'created_at', 'password', 'remember_token', 'signature',
        'email_verification_token', 'email_verification_expires_at', 'temp_password_expires_at',
        'must_change_password', 'email_verified_at', 'acting_role', 'lock_version',
        'title_embedding', 'abstract_embedding', 'objectives_embedding',
        'content', 'file_path', 'preview_path', 'preview_status', 'similarity_score',
        'reminder_sent_at', 'due_reminder_sent_at',
    ];

    // Status values that read better as their own action.
    private const STATUS_ACTIONS = [
        'approved' => 'approved', 'rejected' => 'rejected', 'cancelled' => 'cancelled',
        'completed' => 'completed', 'archived' => 'archived', 'resolved' => 'resolved', 'verified' => 'verified',
    ];

    public static function register(): void {
        foreach (self::MODELS as $class => [$module]) {
            if ($class !== Models\User::class) {
                $class::created(fn (Model $m) => self::record($m, 'created'));
            }
            $class::updated(fn (Model $m) => self::record($m, 'updated'));
            $class::deleted(fn (Model $m) => self::record($m, 'deleted'));
        }
    }

    public static function record(Model $model, string $event): void {
        $logger = app(AuditLogger::class);
        if (!$logger->recordsModelChanges()) return;

        [$module, $labelKeys] = self::MODELS[get_class($model)];
        $noun = Str::headline(class_basename($model));
        $label = self::label($model, $labelKeys);
        $named = $label !== '' ? "{$noun} \"{$label}\"" : "{$noun} #{$model->getKey()}";

        if ($event === 'updated') {
            $changes = [];
            foreach ($model->getChanges() as $key => $new) {
                if (in_array($key, self::IGNORED, true)) continue;
                $changes[$key] = [self::short($model->getOriginal($key)), self::short($new)];
            }
            if (!$changes) return;

            $action = 'updated';
            $statusKey = collect(['status', 'title_status', 'verdict', 'defense_verdict', 'review_status'])
                ->first(fn ($k) => array_key_exists($k, $changes));
            if ($statusKey) {
                [$old, $new] = $changes[$statusKey];
                $action = self::STATUS_ACTIONS[strtolower((string) $new)] ?? 'status_changed';
                $description = "{$named}: " . Str::headline($statusKey) . ' changed from ' . ($old ?: 'none') . " to {$new}";
            } else {
                $fields = implode(', ', array_map(fn ($k) => Str::lower(Str::headline($k)), array_keys($changes)));
                $description = "Updated {$named} ({$fields})";
            }
            $logger->log($action, $module, $description, ['subject' => $model, 'properties' => ['changes' => $changes]]);
            return;
        }

        $verb = $event === 'created' ? 'Created' : 'Deleted';
        $logger->log($event, $module, "{$verb} {$named}", ['subject' => $model]);
    }

    private static function label(Model $model, array $keys): string {
        $parts = [];
        foreach ($keys as $key) {
            $value = $model->getAttribute($key);
            if ($value instanceof \DateTimeInterface) $value = $value->format('Y-m-d');
            if (is_scalar($value) && trim((string) $value) !== '') $parts[] = trim((string) $value);
        }
        return Str::limit(implode(' ', $parts), 80);
    }

    private static function short($value) {
        if ($value instanceof \DateTimeInterface) return $value->format('Y-m-d H:i');
        if (is_array($value) || is_object($value)) return '[changed]';
        if (is_bool($value)) return $value ? 'yes' : 'no';
        return is_string($value) ? Str::limit($value, 120) : $value;
    }
}

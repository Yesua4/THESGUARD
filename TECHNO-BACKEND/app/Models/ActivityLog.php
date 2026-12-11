<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

// One row of the audit trail. Append-only: written through
// App\Services\AuditLogger, never edited or deleted by the app.
class ActivityLog extends Model {
    public $timestamps = false;

    protected $fillable = [
        'school_id', 'institute_id', 'user_id', 'user_name', 'user_role',
        'action', 'module', 'description', 'subject_type', 'subject_id',
        'status', 'properties', 'ip_address', 'user_agent', 'signature', 'created_at',
    ];

    protected $casts = [
        'properties' => 'array',
        'created_at' => 'datetime',
    ];

    protected $hidden = ['signature', 'user_agent'];

    // Fields covered by the signature, in a fixed order.
    private const SIGNED = [
        'school_id', 'user_id', 'user_name', 'user_role', 'action', 'module',
        'description', 'subject_type', 'subject_id', 'status', 'ip_address',
    ];

    protected static function booted(): void {
        static::updating(function () {
            throw new LogicException('Activity log entries cannot be changed.');
        });
        static::deleting(function () {
            throw new LogicException('Activity log entries cannot be deleted.');
        });
    }

    // HMAC over the row's content with the app key: anyone who edits a row
    // directly in the database can't make a matching signature.
    public static function sign(array $attributes, string $createdAt, ?string $properties): string {
        $parts = [];
        foreach (self::SIGNED as $key) {
            $parts[] = (string) ($attributes[$key] ?? '');
        }
        $parts[] = $createdAt;
        $parts[] = (string) $properties;
        return hash_hmac('sha256', implode("\x1F", $parts), (string) config('app.key'));
    }

    public function hasValidSignature(): bool {
        $raw = $this->getRawOriginal();
        $createdAt = $this->created_at ? $this->created_at->format('Y-m-d H:i:s') : '';
        return hash_equals((string) ($raw['signature'] ?? ''), self::sign($raw, $createdAt, $raw['properties'] ?? null));
    }
}

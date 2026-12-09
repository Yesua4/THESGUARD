<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Permanent record of a rejected research title (see the create migration).
class RejectedTitle extends Model
{
    protected $fillable = [
        'school_id', 'project_id', 'group_id', 'group_name', 'title', 'description', 'objectives',
        'batch', 'rejected_by_role', 'rejected_by', 'rejected_by_name', 'reason',
    ];

    public const ROLE_LABELS = [
        'adviser' => 'Adviser', 'instructor' => 'Instructor', 'admin' => 'Admin', 'panel' => 'Panel (title defense)',
    ];

    /** Copy a project's title into the record. $role: adviser|instructor|admin|panel. */
    public static function record(Project $project, ?User $by, string $role, ?string $reason): self
    {
        $group = $project->group_id ? Group::find($project->group_id) : null;

        return self::create([
            'school_id' => $project->school_id ?? $group?->school_id ?? $by?->school_id,
            'project_id' => $project->id,
            'group_id' => $project->group_id,
            'group_name' => $group?->group_name,
            'title' => mb_substr((string) $project->title, 0, 500),
            'description' => $project->abstract,
            'objectives' => $project->objectives,
            'batch' => $project->batch,
            'rejected_by_role' => $role,
            'rejected_by' => $by?->id,
            'rejected_by_name' => $by?->name,
            'reason' => $reason,
        ]);
    }

    /** The role a staff member acted in: an admin acting as adviser counts as adviser. */
    public static function roleOf(User $user): string
    {
        return $user->role === 'admin' ? ($user->acting_role ?: 'admin') : $user->role;
    }
}

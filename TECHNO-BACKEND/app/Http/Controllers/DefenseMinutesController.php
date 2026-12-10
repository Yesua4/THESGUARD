<?php
namespace App\Http\Controllers;
use App\Http\Controllers\Concerns\AuthorizesDocumentAccess;
use App\Models\Contribution;
use App\Models\DefenseMinute;
use App\Models\DefenseSchedule;
use App\Models\MinuteItem;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Services\ActivityBroadcastService;
use App\Services\NotificationService;
use Illuminate\Http\Request;

// Defense minutes monitoring: panel comments per defense session and the
// group's action taken on each one, tracked from
//   pending -> addressed (the group) -> adviser_verified (the adviser checks
//   it first) -> verified (the panel member who gave the comment).
// The adviser or the panel member can return it to the group with a note.
// A comment the adviser gave is closed by the adviser in one step. The
// admin may do any step.
class DefenseMinutesController extends Controller {
    use AuthorizesDocumentAccess;

    private const STAFF = ['admin', 'instructor', 'adviser', 'panelist'];

    public function index(Request $request, $projectId) {
        $this->authorizeProject($request->user(), $projectId);

        $minutes = DefenseMinute::with('items.addresser:id,name', 'items.verifier:id,name', 'items.adviserChecker:id,name', 'recorder:id,name', 'schedule.panel')
            ->where('project_id', $projectId)
            ->orderByDesc('defense_date')
            ->orderByDesc('id')
            ->get();

        return response()->json($minutes);
    }

    public function store(Request $request, $projectId, ActivityBroadcastService $activity) {
        $user = $request->user();
        $project = $this->authorizeProject($user, $projectId);
        abort_unless($this->isKeeper($user, $project), 403, "The group's adviser records the defense minutes.");

        $data = $request->validate([
            'defense_schedule_id' => 'nullable|integer|exists:defense_schedules,id',
            'defense_type'        => 'required_without:defense_schedule_id|nullable|in:title,outline,pre_deployment,final',
            'defense_date'        => 'nullable|date',
            'notes'               => 'nullable|string|max:2000',
        ]);
        // From a scheduled defense: its type and date (and, later, its panel).
        if (!empty($data['defense_schedule_id'])) {
            $schedule = DefenseSchedule::findOrFail($data['defense_schedule_id']);
            abort_unless($this->scheduleBelongs($schedule, $project), 422, "That defense is not this project's.");
            $data['defense_type'] = $schedule->defense_type ?: ($data['defense_type'] ?? 'outline');
            $data['defense_date'] = $data['defense_date'] ?? $schedule->defense_date;
        }

        $minute = DefenseMinute::create($data + [
            'project_id'  => $project->id,
            'school_id'   => $user->school_id,
            'recorded_by' => $user->id,
        ]);

        $activity->broadcast($project->id, 'minutes_updated', ['minute_id' => $minute->id]);

        return response()->json($minute->load('items', 'recorder:id,name'), 201);
    }

    public function destroy(Request $request, $id) {
        $user   = $request->user();
        $minute = DefenseMinute::findOrFail($id);
        $this->authorizeProject($user, $minute->project_id);
        abort_unless(
            in_array($user->role, ['admin', 'instructor']) || $minute->recorded_by === $user->id,
            403, 'Only the person who recorded these minutes, an instructor, or an admin can delete them.'
        );

        $minute->delete();
        return response()->json(['message' => 'Minutes deleted']);
    }

    public function storeItem(Request $request, $minuteId, NotificationService $notifications, ActivityBroadcastService $activity) {
        $user = $request->user();
        $minute  = DefenseMinute::findOrFail($minuteId);
        $project = $this->authorizeProject($user, $minute->project_id);
        abort_unless($this->isKeeper($user, $project), 403, "The group's adviser writes the minutes.");

        $data = $request->validate([
            'panel_role'    => 'nullable|in:chair,member1,member2,adviser',
            'panelist_name' => 'nullable|string|max:255',
            'panelist_role' => 'nullable|string|max:50',
            'page_no'       => 'nullable|string|max:20',
            'comment'       => 'required|string|max:5000',
        ]);
        // Choosing the role fills in that defense's person automatically.
        [$roleName, $roleLabel] = $this->personFor($minute, $project, $data['panel_role'] ?? null);

        $item = MinuteItem::create([
            'defense_minute_id' => $minute->id,
            'panel_role'        => $data['panel_role'] ?? null,
            'panelist_name'     => $data['panelist_name'] ?? $roleName ?? $user->name,
            'panelist_role'     => $data['panelist_role'] ?? $roleLabel,
            'page_no'           => $data['page_no'] ?? null,
            'comment'           => $data['comment'],
            'status'            => 'pending',
            'created_by'        => $user->id,
        ]);

        foreach (ProjectMember::where('project_id', $project->id)->pluck('user_id') as $memberId) {
            $notifications->send(
                $memberId, 'minutes_comment', 'New Panel Recommendation',
                'A recommendation was added to your defense minutes for "' . $project->title . '". Record the action you took once it is addressed.',
                $project->id
            );
        }
        $activity->broadcast($project->id, 'minutes_updated', ['minute_id' => $minute->id]);

        return response()->json($item, 201);
    }

    public function updateItem(Request $request, $id, NotificationService $notifications, ActivityBroadcastService $activity) {
        $user    = $request->user();
        $item    = MinuteItem::with('minute')->findOrFail($id);
        $project = $this->authorizeProject($user, $item->minute->project_id);
        $isStaff = in_array($user->role, self::STAFF);
        $isKeeper = $this->isKeeper($user, $project);

        $data = $request->validate([
            'panel_role'    => 'nullable|in:chair,member1,member2,adviser',
            'panelist_name' => 'sometimes|string|max:255',
            'panelist_role' => 'nullable|string|max:50',
            'page_no'       => 'nullable|string|max:20',
            'comment'       => 'sometimes|string|max:5000',
            'action_taken'  => 'nullable|string|max:5000',
            'status'        => 'sometimes|in:' . implode(',', MinuteItem::STATUSES),
            'return_note'   => 'nullable|string|max:1000',
        ]);
        if ($isStaff && !$isKeeper) {
            abort_unless(empty(array_intersect(['panel_role', 'panelist_name', 'panelist_role', 'page_no', 'comment'], array_keys($data))), 403, "Only the group's adviser edits the minutes; reviewers can verify actions taken.");
        }
        if ($isKeeper && array_key_exists('panel_role', $data)) {
            [$roleName, $roleLabel] = $this->personFor($item->minute, $project, $data['panel_role']);
            $data['panelist_name'] = $data['panelist_name'] ?? $roleName ?? $item->panelist_name;
            $data['panelist_role'] = $data['panelist_role'] ?? $roleLabel;
        }

        if (!$isStaff) {
            // Students record what they did; only reviewers edit the comment
            // itself or sign off on it.
            abort_unless(empty(array_intersect(['panel_role', 'panelist_name', 'panelist_role', 'page_no', 'comment'], array_keys($data))), 403, 'Only reviewers can edit a panel comment.');
            abort_if(in_array($data['status'] ?? null, ['adviser_verified', 'verified'], true), 403, 'Your adviser checks your action taken first, then the panel member verifies it.');
            abort_if(in_array($item->status, ['adviser_verified', 'verified'], true), 403,
                $item->status === 'verified' ? 'This recommendation has already been verified.' : 'Your adviser already checked this and sent it to the panel member; it can no longer be changed.');
        }

        $oldStatus = $item->status;
        $next = $data['status'] ?? $oldStatus;
        if ($next !== $oldStatus) {
            $this->assertCanMove($user, $item, $project, $oldStatus, $next);
        }
        unset($data['return_note']);
        $item->fill($data);

        if ($next !== $oldStatus) {
            if ($next === 'addressed') {
                $item->addressed_by = $user->id;
                $item->addressed_at = now();
                $item->return_note = null;
            } elseif ($next === 'adviser_verified') {
                $item->adviser_checked_by = $user->id;
                $item->adviser_checked_at = now();
            } elseif ($next === 'verified') {
                // The adviser closing their own comment counts as their check too.
                if (!$item->adviser_checked_by && $this->isKeeper($user, $project)) {
                    $item->adviser_checked_by = $user->id;
                    $item->adviser_checked_at = now();
                }
                $item->verified_by = $user->id;
                $item->verified_at = now();
            }
            if (in_array($next, ['pending', 'addressed'], true)) {
                // Returned (or re-opened): earlier sign-offs no longer stand.
                $item->adviser_checked_by = $item->adviser_checked_at = null;
                $item->verified_by = $item->verified_at = null;
            }
            if ($next === 'pending' && in_array($oldStatus, ['addressed', 'adviser_verified'], true)) {
                $item->return_note = trim((string) $request->input('return_note')) ?: null;
            }
        }
        $item->save();

        $this->notifyMove($item, $project, $user, $oldStatus, $next, $notifications);

        if ($next === 'addressed' && $oldStatus !== 'addressed') {
            Contribution::create([
                'project_id'  => $project->id,
                'user_id'     => $user->id,
                'action'      => 'minutes_addressed',
                'description' => 'Addressed panel recommendation: "' . mb_strimwidth($item->comment, 0, 120, '...') . '"',
            ]);
        }
        $activity->broadcast($project->id, 'minutes_updated', ['minute_id' => $item->defense_minute_id]);

        return response()->json($item->fresh(['addresser:id,name', 'verifier:id,name', 'adviserChecker:id,name']));
    }

    public function destroyItem(Request $request, $id) {
        $user = $request->user();
        $item = MinuteItem::with('minute')->findOrFail($id);
        $project = $this->authorizeProject($user, $item->minute->project_id);
        abort_unless($this->isKeeper($user, $project), 403, "Only the group's adviser edits the minutes.");

        $item->delete();
        return response()->json(['message' => 'Comment deleted']);
    }

    // Fill the minutes from the defense's panel comments, each under its
    // panelist (name + role). Never imports the same comment twice.
    public function importPanelComments(Request $request, $minuteId, NotificationService $notifications, ActivityBroadcastService $activity) {
        $user = $request->user();
        $minute = DefenseMinute::findOrFail($minuteId);
        $project = $this->authorizeProject($user, $minute->project_id);
        abort_unless($this->isKeeper($user, $project), 403, "The group's adviser writes the minutes.");
        abort_unless($minute->defense_schedule_id, 422, 'Link these minutes to a scheduled defense first.');

        $already = MinuteItem::where('defense_minute_id', $minute->id)->whereNotNull('panel_comment_id')->pluck('panel_comment_id');
        $comments = \App\Models\PanelComment::with('user:id,name')
            ->where('defense_schedule_id', $minute->defense_schedule_id)->whereNotIn('id', $already)
            ->orderBy('created_at')->get()
            ->sortBy(fn ($c) => [['chair' => 0, 'member1' => 1, 'member2' => 2, 'adviser' => 3][$c->author_role] ?? 9, $c->created_at]);

        foreach ($comments as $c) {
            MinuteItem::create([
                'defense_minute_id' => $minute->id,
                'panel_comment_id'  => $c->id,
                'panel_role'        => $c->author_role,
                'panelist_name'     => $c->user?->name ?? 'Panelist',
                'panelist_role'     => self::ROLE_LABELS[$c->author_role] ?? null,
                'page_no'           => $c->page_no,
                'comment'           => $c->comment,
                'status'            => 'pending',
                'created_by'        => $user->id,
            ]);
        }

        if ($comments->isNotEmpty()) {
            foreach (ProjectMember::where('project_id', $project->id)->pluck('user_id') as $memberId) {
                $notifications->send(
                    $memberId, 'minutes_comment', 'Defense Minutes Updated',
                    'The panel\'s recommendations were added to your defense minutes for "' . $project->title . '". Record the action you took for each one.',
                    $project->id
                );
            }
            $activity->broadcast($project->id, 'minutes_updated', ['minute_id' => $minute->id]);
        }

        return response()->json(['imported' => $comments->count(), 'minute' => $minute->fresh()->load('items', 'schedule.panel')]);
    }

    private const ROLE_LABELS = ['chair' => 'Panel Chair', 'member1' => 'Panel Member 1', 'member2' => 'Panel Member 2', 'adviser' => 'Adviser'];

    // The group's adviser keeps the minutes (and the admin, who can do anything).
    // Who may move an item from one status to another.
    private function assertCanMove($user, MinuteItem $item, Project $project, string $from, string $to): void {
        $isAdmin = $user->role === 'admin';
        $isAdviser = $this->isKeeper($user, $project);
        $isPanelMember = $this->isItemPanelMember($user, $item, $project);
        $adviserComment = $item->panel_role === 'adviser';
        $ok = match ($to) {
            // The group answers (again); the adviser/admin may re-open.
            'addressed' => in_array($from, ['pending'], true) || $isAdmin,
            // Adviser checks the group's answer, then it goes to the panel member.
            'adviser_verified' => $from === 'addressed' && ($isAdviser || $isAdmin) && !$adviserComment,
            // Panel member signs off after the adviser's check; the adviser
            // closes a comment they gave themselves.
            'verified' => $isAdmin
                || ($from === 'adviser_verified' && $isPanelMember)
                || ($from === 'addressed' && $adviserComment && $isAdviser),
            // Returned to the group by the one whose turn it is.
            'pending' => $isAdmin
                || ($from === 'addressed' && $isAdviser)
                || ($from === 'adviser_verified' && ($isPanelMember || $isAdviser))
                || ($from === 'pending'),
            default => false,
        };
        if ($ok) return;

        $msg = match (true) {
            $to === 'adviser_verified' && $from !== 'addressed' => 'The group must record its action taken first.',
            $to === 'adviser_verified' => "Only the group's adviser checks the action taken first.",
            $to === 'verified' && $from === 'addressed' => "The adviser checks the action taken first; then the panel member verifies it.",
            $to === 'verified' && $from !== 'adviser_verified' => 'The group must record its action taken, and the adviser check it, first.',
            $to === 'verified' => 'Only the panel member who gave this comment verifies it.',
            default => 'You cannot change this recommendation now.',
        };
        abort(403, $msg);
    }

    // The panel member who gave this comment (by panel role on that defense,
    // else on the group's panel; older items: by name), or -- when the item
    // has no role -- anyone on that defense's panel.
    private function isItemPanelMember($user, MinuteItem $item, Project $project): bool {
        $minute = $item->minute;
        if (in_array($item->panel_role, ['chair', 'member1', 'member2'], true)) {
            $id = $minute->defense_schedule_id
                ? \App\Models\DefenseSchedulePanelist::where('defense_schedule_id', $minute->defense_schedule_id)->where('role', $item->panel_role)->value('user_id')
                : null;
            $id ??= $project->group_id ? \App\Models\GroupPanelist::where('group_id', $project->group_id)->where('role', $item->panel_role)->value('user_id') : null;
            if ($id) return (int) $id === (int) $user->id;
        }
        if ($item->panelist_name && strcasecmp(trim($item->panelist_name), trim($user->name)) === 0) return true;
        if ($item->panel_role) return false;
        return $minute->defense_schedule_id
            && \App\Models\DefenseSchedulePanelist::where('defense_schedule_id', $minute->defense_schedule_id)->where('user_id', $user->id)->exists();
    }

    // Tell the next person in line.
    private function notifyMove(MinuteItem $item, Project $project, $user, string $from, string $to, NotificationService $notifications): void {
        if ($from === $to) return;
        $short = '"' . mb_strimwidth($item->comment, 0, 80, '...') . '"';
        $send = fn ($ids, string $type, string $title, string $body) => collect($ids)->filter()->unique()
            ->reject(fn ($id) => (int) $id === (int) $user->id)
            ->each(fn ($id) => $notifications->send($id, $type, $title, $body, $project->id));
        $adviserId = $project->adviser_id ?: ($project->group_id ? \App\Models\Group::whereKey($project->group_id)->value('adviser_id') : null);
        $members = ProjectMember::where('project_id', $project->id)->pluck('user_id');

        if ($to === 'addressed') {
            $send([$adviserId], 'minutes_addressed', 'Action Taken: Please Check',
                "The group working on \"{$project->title}\" recorded its action taken on {$short}. Check it before it goes to the panel member.");
        } elseif ($to === 'adviser_verified') {
            $panel = $this->panelMemberIds($item, $project);
            $send($panel, 'minutes_for_verification', 'Please Verify an Action Taken',
                "The adviser checked the action taken on your comment {$short} for \"{$project->title}\". Please verify it.");
            $send($members, 'minutes_adviser_verified', 'Adviser Checked Your Action Taken',
                "Your adviser checked your action taken on {$short} and sent it to the panel member for verification.");
        } elseif ($to === 'verified') {
            $send($members->push($adviserId), 'minutes_verified', 'Action Taken Verified',
                "The action taken on {$short} for \"{$project->title}\" has been verified.");
        } elseif ($to === 'pending') {
            $send($members, 'minutes_returned', 'Action Taken Returned',
                "Your action taken on {$short} was returned" . ($item->return_note ? ": {$item->return_note}" : '.') . ' Please revise it.');
        }
    }

    private function panelMemberIds(MinuteItem $item, Project $project): array {
        $sid = $item->minute->defense_schedule_id;
        if (in_array($item->panel_role, ['chair', 'member1', 'member2'], true)) {
            $id = $sid ? \App\Models\DefenseSchedulePanelist::where('defense_schedule_id', $sid)->where('role', $item->panel_role)->value('user_id') : null;
            $id ??= $project->group_id ? \App\Models\GroupPanelist::where('group_id', $project->group_id)->where('role', $item->panel_role)->value('user_id') : null;
            if ($id) return [$id];
        }
        return $sid ? \App\Models\DefenseSchedulePanelist::where('defense_schedule_id', $sid)->pluck('user_id')->all() : [];
    }

    private function isKeeper($user, Project $project): bool {
        if ($user->role === 'admin') return true;
        if ($user->role !== 'adviser') return false;
        $adviserId = $project->adviser_id ?: ($project->group_id ? \App\Models\Group::whereKey($project->group_id)->value('adviser_id') : null);
        return $adviserId && (int) $adviserId === (int) $user->id;
    }

    private function scheduleBelongs(DefenseSchedule $schedule, Project $project): bool {
        return ($schedule->project_id && (int) $schedule->project_id === (int) $project->id)
            || ($project->group_id && (int) $schedule->group_id === (int) $project->group_id);
    }

    /** @return array{0: ?string, 1: ?string} [name, role label] for a panel role on this minute's defense */
    private function personFor(DefenseMinute $minute, Project $project, ?string $role): array {
        if (!$role) return [null, null];
        if ($role === 'adviser') {
            $adviserId = $project->adviser_id ?: ($project->group_id ? \App\Models\Group::whereKey($project->group_id)->value('adviser_id') : null);
            return [$adviserId ? \App\Models\User::whereKey($adviserId)->value('name') : null, 'Adviser'];
        }
        $userId = $minute->defense_schedule_id
            ? \App\Models\DefenseSchedulePanelist::where('defense_schedule_id', $minute->defense_schedule_id)->where('role', $role)->value('user_id')
            : null;
        $userId ??= $project->group_id ? \App\Models\GroupPanelist::where('group_id', $project->group_id)->where('role', $role)->value('user_id') : null;
        return [$userId ? \App\Models\User::whereKey($userId)->value('name') : null, self::ROLE_LABELS[$role] ?? null];
    }

    private function authorizeProject($user, $projectId): Project {
        $project = Project::findOrFail($projectId);
        abort_unless(static::userCanAccessProject($user, $project->id), 403, 'You do not have access to this project.');
        return $project;
    }
}

<?php
namespace App\Http\Controllers;
use App\Models\Contribution;
use App\Models\ProjectMember;
use App\Models\Project;
use Illuminate\Http\Request;

class ContributionController extends Controller {

    // Plain-language names for the actions that get logged. Only student
    // actions count toward a share; staff actions (approving a title,
    // scheduling, evaluating) are left out so the numbers describe the group.
    public const ACTION_LABELS = [
        'proposal_submitted'  => 'Proposal submitted',
        'document_uploaded'   => 'Document uploaded',
        'document_edited'     => 'Document edited',
        'document_comment'    => 'Comment written',
        'task_completed'      => 'Task completed',
        'checklist_completed' => 'Checklist item done',
        'minutes_addressed'   => 'Panel recommendation addressed',
        'title_chosen'        => 'Final title chosen',
    ];

    /**
     * How a share is computed (shown on the page too):
     *   share = this student's logged activities in the project
     *           / all students' logged activities in the same project x 100
     * Every logged activity counts once. Shares add up to 100% per project.
     * Members with no activity yet are listed at 0%.
     */
    public function index(Request $request, $projectId = null) {
        $user = $request->user();

        if ($projectId) {
            abort_unless(\App\Http\Controllers\Concerns\AuthorizesDocumentAccess::userCanAccessProject($user, $projectId), 403, 'You do not have access to this project.');
            $projectIds = collect([(int) $projectId]);
        } elseif ($user->role === 'student') {
            $groupIds   = \App\Models\GroupMember::where('user_id', $user->id)->pluck('group_id');
            $projectIds = Project::whereIn('group_id', $groupIds)->pluck('id')
                ->merge(ProjectMember::where('user_id', $user->id)->pluck('project_id'))
                ->unique()->values();
        } else {
            $projectIds = collect(\App\Http\Controllers\Concerns\AuthorizesDocumentAccess::accessibleProjectIds($user));
        }

        $projects = Project::with('members.user:id,name,role', 'group:id,group_name')
            ->whereIn('id', $projectIds)->get()->keyBy('id');

        // Student work only (item 27): staff entries never reach the numbers.
        $contributions = Contribution::with('user:id,name,role')
            ->whereIn('project_id', $projectIds)
            ->whereHas('user', fn ($q) => $q->where('role', 'student'))
            ->orderBy('created_at', 'desc')
            ->get();

        $analytics = collect();
        foreach ($contributions->groupBy('project_id') as $pid => $items) {
            $project = $projects->get($pid);
            $total   = $items->count();
            $byUser  = $items->groupBy('user_id');

            // Members who have not done anything yet still show, at 0%.
            $memberIds = $project
                ? $project->members->filter(fn ($m) => $m->user?->role === 'student')->pluck('user_id')->map(fn ($i) => (int) $i)
                : collect();
            $userIds = $memberIds->merge($byUser->keys()->map(fn ($i) => (int) $i))->unique();

            foreach ($userIds as $uid) {
                $mine = $byUser->get($uid, collect());
                $name = $mine->first()?->user?->name
                    ?? $project?->members->firstWhere('user_id', $uid)?->user?->name
                    ?? 'Unknown';
                $analytics->push($this->row($uid, $name, $project, $pid, $mine, $total));
            }
        }
        // A picked project with no student activity yet still lists its members
        // at 0%. (In the all-projects view such projects would only be clutter.)
        foreach ($projectId ? $projects : [] as $pid => $project) {
            if ($contributions->contains('project_id', $pid)) continue;
            foreach ($project->members->filter(fn ($m) => $m->user?->role === 'student') as $m) {
                $analytics->push($this->row((int) $m->user_id, $m->user->name, $project, $pid, collect(), 0));
            }
        }

        return response()->json([
            'total'         => $contributions->count(),
            'action_labels' => self::ACTION_LABELS,
            'analytics'     => $analytics
                ->sortBy([['project', 'asc'], ['count', 'desc']])->values(),
            'activities'    => $contributions->take(20)->map(fn ($c) => [
                'name'        => $c->user?->name ?? 'Unknown',
                'action'      => $c->action,
                'label'       => self::ACTION_LABELS[$c->action] ?? ucfirst(str_replace('_', ' ', $c->action)),
                'description' => $c->description,
                'date'        => $c->created_at?->format('M d, Y') ?? '—',
                'project'     => $projects->get($c->project_id)?->title ?? '—',
            ])->values(),
        ]);
    }

    private function row(int $userId, string $name, ?Project $project, $projectId, $mine, int $total): array {
        return [
            'user_id'     => $userId,
            'name'        => $name,
            'project_id'  => (int) $projectId,
            'project'     => $project?->title ?? '—',
            'group'       => $project?->group?->group_name,
            'count'       => $mine->count(),
            'project_total' => $total,
            'percentage'  => $total > 0 ? round($mine->count() / $total * 100, 1) : 0,
            'by_action'   => $mine->countBy('action'),
            'last_active' => $mine->first()?->created_at?->format('M d, Y'),
        ];
    }

    public function store(Request $request) {
        $data = $request->validate([
            'project_id'  => 'required|integer',
            'action'      => 'required|string',
            'description' => 'nullable|string',
        ]);
        $project = \App\Models\Project::findOrFail($data['project_id']);
        abort_unless(\App\Http\Controllers\Concerns\AuthorizesDocumentAccess::userCanManageProject($request->user(), $project), 403, 'You do not have access to this project.');
        $data['user_id'] = $request->user()->id;
        $contribution = Contribution::create($data);
        return response()->json($contribution, 201);
    }
}

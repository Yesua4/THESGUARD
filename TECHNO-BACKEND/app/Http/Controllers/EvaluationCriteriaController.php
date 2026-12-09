<?php

namespace App\Http\Controllers;

use App\Models\DefenseSchedule;
use App\Models\EvaluationCriteriaSet;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// Instructors (and the admin) manage the school's evaluation criteria:
// one set for every defense and/or one per defense type. Everyone in the
// school can read them (panelists score with them).
class EvaluationCriteriaController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $sets = EvaluationCriteriaSet::with('updater:id,name')
            ->where('school_id', $user->school_id)->get()
            ->map(fn ($s) => [
                'defense_type' => $s->defense_type,
                'individual' => $s->individual,
                'group' => $s->group,
                'updated_by_name' => $s->updater?->name,
                'updated_at' => $s->updated_at,
            ])->values();

        return response()->json([
            'default' => EvaluationCriteriaSet::DEFAULT,
            'sets' => $sets,
            'can_edit' => $this->canEdit($user),
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        abort_unless($this->canEdit($user), 403, 'Only instructors and the admin can change the evaluation criteria.');

        $data = $request->validate([
            'defense_type' => 'nullable|in:' . implode(',', array_keys(DefenseSchedule::TYPE_LABELS)),
            'individual' => 'required|array|min:1|max:12',
            'group' => 'required|array|min:1|max:12',
            'individual.*.label' => 'required|string|max:120',
            'group.*.label' => 'required|string|max:120',
            'individual.*.max' => 'required|numeric|min:1|max:100',
            'group.*.max' => 'required|numeric|min:1|max:100',
            'individual.*.key' => 'nullable|string|max:60',
            'group.*.key' => 'nullable|string|max:60',
            'individual.*.points' => 'nullable|array|max:40',
            'group.*.points' => 'nullable|array|max:40',
            'individual.*.points.*' => 'nullable|string|max:300',
            'group.*.points.*' => 'nullable|string|max:300',
        ], [
            '*.*.label.required' => 'Every criterion needs a name.',
            '*.*.max.min' => 'Every criterion needs a maximum score of at least 1.',
        ]);

        $clean = [];
        foreach (['individual' => 'Individual grade', 'group' => 'Group grade'] as $section => $name) {
            $clean[$section] = $this->normalize($data[$section]);
            $sum = array_sum(array_column($clean[$section], 'max'));
            if (abs($sum - 100) > 0.001) {
                throw ValidationException::withMessages([
                    $section => "The {$name} criteria must add up to 100 points (they add up to " . rtrim(rtrim(number_format($sum, 2, '.', ''), '0'), '.') . ').',
                ]);
            }
        }

        $set = EvaluationCriteriaSet::updateOrCreate(
            ['school_id' => $user->school_id, 'defense_type' => $data['defense_type'] ?? null],
            $clean + ['updated_by' => $user->id],
        );

        return response()->json($set);
    }

    // Back to the next level up: the all-defenses set, or the built-in sheet.
    public function destroy(Request $request)
    {
        $user = $request->user();
        abort_unless($this->canEdit($user), 403, 'Only instructors and the admin can change the evaluation criteria.');
        $request->validate(['defense_type' => 'nullable|in:' . implode(',', array_keys(DefenseSchedule::TYPE_LABELS))]);

        EvaluationCriteriaSet::where('school_id', $user->school_id)
            ->where('defense_type', $request->input('defense_type'))
            ->get()->each->delete();

        return response()->json(['message' => 'Reset']);
    }

    private function canEdit($user): bool
    {
        return in_array($user->role, ['instructor', 'admin'], true);
    }

    // Stable, unique keys (kept when given, so edits don't break old scores);
    // blank guide lines dropped.
    private function normalize(array $criteria): array
    {
        $used = [];
        $out = [];
        foreach ($criteria as $c) {
            $key = Str::slug($c['key'] ?? '', '_') ?: Str::slug($c['label'], '_') ?: 'criterion';
            $key = substr($key, 0, 50);
            if (in_array($key, EvaluationCriteriaSet::RESERVED_KEYS, true)) $key .= '_score';
            $base = $key;
            for ($i = 2; in_array($key, $used, true); $i++) $key = "{$base}_{$i}";
            $used[] = $key;
            $out[] = [
                'key' => $key,
                'label' => trim($c['label']),
                'max' => (float) $c['max'] == (int) $c['max'] ? (int) $c['max'] : round((float) $c['max'], 2),
                'points' => array_values(array_filter(array_map('trim', $c['points'] ?? []), fn ($p) => $p !== '')),
            ];
        }
        return $out;
    }
}

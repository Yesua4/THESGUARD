<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A school's evaluation criteria, for every defense (defense_type NULL) or one
// defense type. A criterion: { key, label, max, points: [guide lines] }; a guide
// line ending in ":" is shown as a sub-heading. Each section totals 100.
class EvaluationCriteriaSet extends Model
{
    protected $fillable = ['school_id', 'defense_type', 'individual', 'group', 'updated_by'];

    protected $casts = ['individual' => 'array', 'group' => 'array'];

    public function updater() {
        return $this->belongsTo(User::class, 'updated_by');
    }

    // The school's Pre-Deployment Defense Evaluation sheet (the built-in default).
    public const DEFAULT = [
        'individual' => [
            ['key' => 'disposition', 'label' => 'Disposition', 'max' => 30, 'points' => [
                'Generally neat appearance', 'Projects an aura of confidence', 'Preparedness and teamwork',
            ]],
            ['key' => 'delivery', 'label' => 'Delivery and Presentation', 'max' => 70, 'points' => [
                'Organization of Content:',
                'Sense of segmentation', 'Presentation not interrupted to reload a file', 'Smoothness of presentation flow', 'No inconsistencies within content',
                'Manner of Presentation:',
                'Presenter does not tend to talk to the screen', 'Does not have some hesitancy in speaking',
                'Less consulting of notes and has good eye contact with panelists', 'Volume of voice is adequate and can be heard by everyone',
                'Does not delve too long on a specific subject matter', 'Use of clear visuals and appropriate materials for presentation',
                'Ability to Defend Ideas and Technical Output:',
                'Ability to respond to questions and criticisms', 'Has good responses to critiques & comments',
                "Doesn't have any tendency to go into other issues when answering questions",
                'Attitude towards suggestions given (i.e., receptive, not hostile or indifferent)',
            ]],
        ],
        'group' => [
            ['key' => 'documentation', 'label' => 'Documentation', 'max' => 50, 'points' => [
                'Mechanics - Spelling/Punctuation/Grammar/Structure', 'Completeness', 'Content (should be correct and consistent)',
            ]],
            ['key' => 'software', 'label' => 'Software', 'max' => 50, 'points' => [
                'Successful implementation of the set objectives', 'Technical output as a reliable proof of concept of the study',
                'Degree of impact on the panelists', 'Exhibits ease of use and user friendliness',
            ]],
        ],
    ];

    // Keys an individual row already uses for other things.
    public const RESERVED_KEYS = ['user_id', 'name', 'total', 'scores'];

    /** The criteria that apply: this type's set, else the school's all-defenses set, else the default. */
    public static function resolve(?int $schoolId, ?string $defenseType): array
    {
        $sets = self::where('school_id', $schoolId)
            ->where(fn ($q) => $q->whereNull('defense_type')->when($defenseType, fn ($q) => $q->orWhere('defense_type', $defenseType)))
            ->get();
        $set = $sets->firstWhere('defense_type', $defenseType) ?? $sets->firstWhere('defense_type', null);

        return $set ? ['individual' => $set->individual, 'group' => $set->group] : self::DEFAULT;
    }
}

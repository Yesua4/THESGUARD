// The school's defense evaluation sheet (Pre-Deployment Defense Evaluation),
// mirrored by EvaluationController on the backend.

// The built-in sheet. A school's instructors can replace it (Evaluation
// Criteria page); each evaluation keeps a copy of the criteria it used.
// A criterion: { key, label, max, points }. A guide line ending in ":" is a
// sub-heading. Mirrors EvaluationCriteriaSet::DEFAULT on the backend.
export const DEFAULT_CRITERIA = {
  individual: [
    { key: 'disposition', label: 'Disposition', max: 30, points: ['Generally neat appearance', 'Projects an aura of confidence', 'Preparedness and teamwork'] },
    {
      key: 'delivery', label: 'Delivery and Presentation', max: 70, points: [
        'Organization of Content:', 'Sense of segmentation', 'Presentation not interrupted to reload a file', 'Smoothness of presentation flow', 'No inconsistencies within content',
        'Manner of Presentation:', 'Presenter does not tend to talk to the screen', 'Does not have some hesitancy in speaking', 'Less consulting of notes and has good eye contact with panelists', 'Volume of voice is adequate and can be heard by everyone', 'Does not delve too long on a specific subject matter', 'Use of clear visuals and appropriate materials for presentation',
        'Ability to Defend Ideas and Technical Output:', 'Ability to respond to questions and criticisms', 'Has good responses to critiques & comments', "Doesn't have any tendency to go into other issues when answering questions", 'Attitude towards suggestions given (i.e., receptive, not hostile or indifferent)',
      ],
    },
  ],
  group: [
    { key: 'documentation', label: 'Documentation', max: 50, points: ['Mechanics - Spelling/Punctuation/Grammar/Structure', 'Completeness', 'Content (should be correct and consistent)'] },
    { key: 'software', label: 'Software', max: 50, points: ['Successful implementation of the set objectives', 'Technical output as a reliable proof of concept of the study', 'Degree of impact on the panelists', 'Exhibits ease of use and user friendliness'] },
  ],
}

// The criteria that apply to a defense type, from GET /evaluation-criteria:
// that type's set, else the school's all-defenses set, else the built-in sheet.
export function resolveCriteria(data, defenseType) {
  const sets = data?.sets || []
  const set = sets.find(s => s.defense_type === defenseType) || sets.find(s => !s.defense_type)
  return set ? { individual: set.individual, group: set.group } : (data?.default || DEFAULT_CRITERIA)
}

// The criteria an evaluation was scored with (older ones: the built-in sheet).
export const criteriaOf = evaluation => evaluation?.criteria || DEFAULT_CRITERIA
// One presenter's / the group's score for a criterion (old rows kept them flat).
export const individualScore = (row, key) => row?.scores?.[key] ?? row?.[key]
export const groupScore = (evaluation, key) => evaluation?.group_scores?.[key] ?? evaluation?.[`group_${key}`]
export const sectionMax = list => (list || []).reduce((t, c) => t + Number(c.max || 0), 0)

export const VERDICTS = [
  ['passed_no_revisions', 'Passed (No revisions needed)'],
  ['passed_with_revisions', 'Passed (With revisions needed)'],
  ['conditional', 'Conditional Passed'],
  ['failed', 'Failed'],
]
export const VERDICT_LABEL = Object.fromEntries(VERDICTS)

export const verdictStyle = v =>
  v?.startsWith('passed') ? { background: '#d1fae5', color: '#065f46' }
    : v === 'failed' ? { background: '#fee2e2', color: '#9f1239' }
      : v === 'conditional' ? { background: '#fef3c7', color: '#92400e' }
        : { background: '#f1f5f9', color: '#64748b' }

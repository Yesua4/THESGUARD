// Defense types and panel roles (mirror DefenseSchedule::TYPE_LABELS /
// ROLE_LABELS on the backend).
export const DEFENSE_TYPES = [
  ['title', 'Title Defense'],
  ['outline', 'Outline / Proposal Defense'],
  ['pre_deployment', 'Pre-Deployment Defense'],
  ['final', 'Final Defense'],
]
export const DEFENSE_TYPE_LABEL = Object.fromEntries(DEFENSE_TYPES)

// How long each defense normally runs (panel recommendation: the end time
// follows from the type). Thesis groups' Proposal Defense is the 'outline' type.
export const DEFENSE_DURATION_MINUTES = { title: 60, outline: 120, pre_deployment: 120, final: 120 }

// "1 hour", "2 hours", "1 hour 30 minutes"
export function durationLabel(minutes) {
  const h = Math.floor(minutes / 60), m = minutes % 60
  return [h && `${h} hour${h === 1 ? '' : 's'}`, m && `${m} minutes`].filter(Boolean).join(' ')
}

// The end time for a defense of this type starting at "HH:MM" (capped at 23:59).
export function defenseEndTime(start, type) {
  const mins = DEFENSE_DURATION_MINUTES[type]
  if (!start || !mins) return ''
  const [h, m] = start.split(':').map(Number)
  const end = Math.min(h * 60 + m + mins, 23 * 60 + 59)
  return `${String(Math.floor(end / 60)).padStart(2, '0')}:${String(end % 60).padStart(2, '0')}`
}

export const PANEL_ROLES = [
  ['chair', 'Panel Chair'],
  ['member1', 'Panel Member 1'],
  ['member2', 'Panel Member 2'],
]
export const PANEL_ROLE_LABEL = Object.fromEntries(PANEL_ROLES)

// "13:00" -> "1:00 PM"
export function formatTime(t) {
  if (!t) return '—'
  const [h, m] = String(t).split(':')
  const hour = parseInt(h, 10)
  if (Number.isNaN(hour)) return t
  return `${hour % 12 || 12}:${(m || '00').slice(0, 2)} ${hour >= 12 ? 'PM' : 'AM'}`
}

// A schedule's time range; old schedules without an end time show the start only.
export function timeRange(s) {
  const start = s.start_time || s.defense_time
  return s.end_time ? `${formatTime(start)} – ${formatTime(s.end_time)}` : formatTime(start)
}

// The defense a group should have next, from the ones already scheduled.
export function nextDefenseType(groupSchedules) {
  const order = DEFENSE_TYPES.map(([v]) => v)
  const done = groupSchedules.map(s => order.indexOf(s.defense_type)).filter(i => i >= 0)
  const next = done.length ? Math.max(...done) + 1 : 0
  return order[Math.min(next, order.length - 1)]
}

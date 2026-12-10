import { useCallback, useEffect, useMemo, useState } from 'react'
import api from '../../api/axios'
import { useSchoolActivity } from '../../hooks/useSchoolActivity'
import { timeRange } from '../../constants/defense'
import { defenseLabel, researchTypeOf } from '../../utils/research'
import { scheduleStatus } from '../../utils/scheduleView'

// Dashboard calendar of defense schedules (panel recommendation,
// pre-deployment defense). Days with a defense are marked; picking a day
// lists its defenses. Uses the same schedule list each role already sees,
// and follows changes live. Cancelled defenses are left out.
const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']
const DAYS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa']
const keyOf = (y, m, d) => `${y}-${String(m + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`
const dayOf = s => String(s.defense_date || '').slice(0, 10)

function MiniCalendar() {
  const today = new Date()
  const todayKey = keyOf(today.getFullYear(), today.getMonth(), today.getDate())
  const [viewDate, setViewDate] = useState(new Date(today.getFullYear(), today.getMonth(), 1))
  const [schedules, setSchedules] = useState([])
  const [picked, setPicked] = useState(null)

  const load = useCallback(() => api.get('/schedules')
    .then(res => setSchedules((res.data || []).filter(s => scheduleStatus(s) !== 'cancelled' && s.defense_date)))
    .catch(() => {}), [])
  useEffect(() => { load() }, [load])
  useSchoolActivity(['schedules'], load)

  const byDay = useMemo(() => schedules.reduce((m, s) => {
    (m[dayOf(s)] ||= []).push(s)
    return m
  }, {}), [schedules])
  const nextDay = useMemo(() => Object.keys(byDay).filter(k => k >= todayKey).sort()[0], [byDay, todayKey])
  // Default: today if it has a defense, else the next day that does.
  const selected = picked || (byDay[todayKey] ? todayKey : nextDay || todayKey)

  const year = viewDate.getFullYear()
  const month = viewDate.getMonth()
  const firstDay = new Date(year, month, 1).getDay()
  const daysInMonth = new Date(year, month + 1, 0).getDate()
  const cells = Array(firstDay).fill(null).concat(Array.from({ length: daysInMonth }, (_, i) => i + 1))
  while (cells.length % 7 !== 0) cells.push(null)

  const goTo = key => {
    setPicked(key)
    const [y, m] = key.split('-').map(Number)
    setViewDate(new Date(y, m - 1, 1))
  }
  const dayList = (byDay[selected] || []).slice().sort((a, b) => String(a.start_time || a.defense_time).localeCompare(String(b.start_time || b.defense_time)))
  const selectedLabel = new Date(`${selected}T00:00:00`).toLocaleDateString('en-PH', { weekday: 'long', month: 'long', day: 'numeric' })
  const navBtn = { background: 'rgba(255,255,255,0.12)', border: 'none', color: '#fff', width: '26px', height: '26px', borderRadius: '6px', cursor: 'pointer', fontSize: '12px', display: 'flex', alignItems: 'center', justifyContent: 'center' }

  return (
    <div style={{ background: '#fff', borderRadius: '14px', border: '1px solid #e8ecf2', overflow: 'hidden' }}>
      <div style={{ background: 'linear-gradient(135deg,#1e3a5f,#1d4ed8)', padding: '12px 14px', display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
        <div>
          <div style={{ color: 'rgba(255,255,255,0.6)', fontSize: '9px', fontWeight: 700, letterSpacing: '0.08em', textTransform: 'uppercase' }}>Defense calendar</div>
          <div style={{ color: '#fff', fontSize: '12px', fontWeight: '700' }}>{MONTHS[month]} {year}</div>
        </div>
        <div style={{ display: 'flex', gap: '3px' }}>
          <button type="button" aria-label="Previous month" onClick={() => setViewDate(new Date(year, month - 1, 1))} style={navBtn}>←</button>
          <button type="button" aria-label="Next month" onClick={() => setViewDate(new Date(year, month + 1, 1))} style={navBtn}>→</button>
        </div>
      </div>

      <div style={{ padding: '10px 12px 12px' }}>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(7,1fr)', marginBottom: '4px' }}>
          {DAYS.map(d => <div key={d} style={{ textAlign: 'center', fontSize: '9px', fontWeight: '700', color: '#94a3b8', letterSpacing: '0.05em', padding: '3px 0' }}>{d}</div>)}
        </div>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(7,1fr)', gap: '2px' }}>
          {cells.map((d, i) => {
            if (!d) return <div key={i} />
            const key = keyOf(year, month, d)
            const n = byDay[key]?.length || 0
            const isToday = key === todayKey
            const isSel = key === selected
            return (
              <button key={i} type="button" onClick={() => setPicked(key)} aria-pressed={isSel}
                aria-label={`${new Date(`${key}T00:00:00`).toLocaleDateString('en-PH', { month: 'long', day: 'numeric' })}${n ? `, ${n} defense${n === 1 ? '' : 's'}` : ''}`}
                style={{
                  position: 'relative', border: 'none', fontFamily: 'inherit', cursor: 'pointer', borderRadius: '6px', padding: '5px 0 9px', fontSize: '12px',
                  background: isToday ? 'linear-gradient(135deg,#3b82f6,#8b5cf6)' : isSel ? '#eff6ff' : 'transparent',
                  color: isToday ? '#fff' : '#334155', fontWeight: isToday || n ? 700 : 400,
                  boxShadow: isSel && !isToday ? 'inset 0 0 0 1.5px #1d4ed8' : 'none',
                }}>
                {d}
                {n > 0 && (
                  <span aria-hidden="true" style={{ position: 'absolute', left: '50%', bottom: '2px', transform: 'translateX(-50%)', display: 'flex', gap: '2px' }}>
                    {Array.from({ length: Math.min(n, 3) }).map((_, j) => <span key={j} style={{ width: '4px', height: '4px', borderRadius: '50%', background: isToday ? '#fde68a' : '#f59e0b' }} />)}
                  </span>
                )}
              </button>
            )
          })}
        </div>

        {/* The picked day's defenses */}
        <div style={{ marginTop: '10px', paddingTop: '8px', borderTop: '1px solid #f1f5f9' }}>
          <div style={{ fontSize: '11px', fontWeight: 700, color: '#0a1f44', marginBottom: '6px' }}>
            {selected === todayKey ? `Today — ${selectedLabel}` : selectedLabel}
          </div>
          {dayList.length === 0 ? (
            <div style={{ fontSize: '11px', color: '#94a3b8' }}>
              No defense on this day.
              {nextDay && nextDay !== selected && (
                <> <button type="button" onClick={() => goTo(nextDay)} style={{ border: 'none', background: 'none', color: '#1d4ed8', cursor: 'pointer', padding: 0, fontSize: '11px', fontWeight: 700, fontFamily: 'inherit' }}>Next defense →</button></>
              )}
            </div>
          ) : dayList.map(s => (
            <div key={s.id} style={{ borderLeft: '3px solid #f59e0b', background: '#fffbeb', borderRadius: '6px', padding: '6px 8px', marginBottom: '6px' }}>
              <div style={{ fontSize: '11px', fontWeight: 700, color: '#92400e' }}>{timeRange(s)}</div>
              <div style={{ fontSize: '12px', fontWeight: 700, color: '#0a1f44' }}>{s.group?.group_name || s.project?.title || 'Defense'}</div>
              <div style={{ fontSize: '11px', color: '#64748b' }}>
                {defenseLabel(s.defense_type, researchTypeOf(s.group)) || 'Defense'}{s.venue ? ` · ${s.venue}` : ''}
              </div>
            </div>
          ))}
        </div>
      </div>
    </div>
  )
}

export default MiniCalendar

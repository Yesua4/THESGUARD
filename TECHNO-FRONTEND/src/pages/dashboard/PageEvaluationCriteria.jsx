import { useEffect, useMemo, useState } from 'react'
import api from '../../api/axios'
import { useToast } from '../../context/ToastContext'
import { useEvaluationCriteria } from '../../hooks/useEvaluationCriteria'
import { DEFENSE_TYPES } from '../../constants/defense'
import { resolveCriteria, sectionMax } from '../../constants/evaluation'
import CriteriaGuide from '../../components/dashboard/CriteriaGuide'
import { SkeletonCards } from '../../components/Skeleton'
import { useConfirm } from '../../context/ConfirmContext'

// Instructors (and the admin) manage the evaluation criteria panelists score
// with (panel recommendation, pre-deployment defense). One set can apply to
// every defense, and any defense type can have its own. Each section must
// add up to 100. Evaluations already submitted keep the criteria they used.
const SCOPES = [['', 'All defenses'], ...DEFENSE_TYPES]
const SECTIONS = [['individual', 'Individual grade', 'Scored for each presenter'], ['group', 'Group grade', 'Scored once for the whole group']]

// Criteria <-> editable rows (guide lines as one text block).
const toRows = list => (list || []).map(c => ({ key: c.key, label: c.label, max: String(c.max), guide: (c.points || []).join('\n') }))
const fromRows = rows => rows.map(r => ({ key: r.key || null, label: r.label.trim(), max: Number(r.max), points: r.guide.split('\n').map(x => x.trim()).filter(Boolean) }))

export default function PageEvaluationCriteria() {
  const ask = useConfirm()
  const { showToast } = useToast()
  const { data, loading, reload } = useEvaluationCriteria()
  const [scope, setScope] = useState('')
  const [draft, setDraft] = useState(null) // { individual: rows, group: rows } while editing
  const [saving, setSaving] = useState(false)

  const canEdit = !!data?.can_edit
  const ownSet = data?.sets?.find(s => (s.defense_type || '') === scope)
  const inEffect = useMemo(() => resolveCriteria(data, scope || null), [data, scope])
  const sourceLabel = ownSet ? 'Custom criteria'
    : scope && data?.sets?.some(s => !s.defense_type) ? 'Uses the "All defenses" criteria'
      : 'Uses the built-in evaluation sheet'

  // Switching tabs (or a live change from someone else) closes the editor.
  useEffect(() => { setDraft(null) }, [scope])

  const startEditing = () => setDraft({ individual: toRows(inEffect.individual), group: toRows(inEffect.group) })
  const setRow = (section, i, patch) => setDraft(d => ({ ...d, [section]: d[section].map((r, j) => (j === i ? { ...r, ...patch } : r)) }))
  const addRow = section => setDraft(d => ({ ...d, [section]: [...d[section], { key: '', label: '', max: '', guide: '' }] }))
  const removeRow = (section, i) => setDraft(d => ({ ...d, [section]: d[section].filter((_, j) => j !== i) }))
  const moveRow = (section, i, dir) => setDraft(d => {
    const rows = [...d[section]]; const j = i + dir
    if (j < 0 || j >= rows.length) return d
    ;[rows[i], rows[j]] = [rows[j], rows[i]]
    return { ...d, [section]: rows }
  })
  const draftTotal = section => (draft?.[section] || []).reduce((t, r) => t + (Number(r.max) || 0), 0)
  const problems = !draft ? [] : SECTIONS.flatMap(([k, name]) => [
    ...(draft[k].length === 0 ? [`${name}: add at least one criterion.`] : []),
    ...(draft[k].some(r => !r.label.trim()) ? [`${name}: every criterion needs a name.`] : []),
    ...(draft[k].some(r => !(Number(r.max) > 0)) ? [`${name}: every criterion needs a maximum score above 0.`] : []),
    ...(Math.abs(draftTotal(k) - 100) > 0.001 ? [`${name}: the maximum scores must add up to 100 (now ${+draftTotal(k).toFixed(2)}).`] : []),
  ])

  const save = async () => {
    if (problems.length) { showToast(problems[0]); return }
    setSaving(true)
    try {
      await api.put('/evaluation-criteria', { defense_type: scope || null, individual: fromRows(draft.individual), group: fromRows(draft.group) })
      showToast('Evaluation criteria saved.', 'success'); setDraft(null); reload()
    } catch (err) {
      const errs = err.response?.data?.errors
      showToast(errs ? Object.values(errs)[0][0] : (err.response?.data?.message || 'Could not save the criteria.'))
    } finally { setSaving(false) }
  }

  const reset = async () => {
    const fallback = scope && data?.sets?.some(s => !s.defense_type) ? 'the "All defenses" criteria' : 'the built-in evaluation sheet'
    if (!(await ask(`Remove the custom criteria for ${SCOPES.find(([v]) => v === scope)[1]}?\n\nNew evaluations will use ${fallback}. Evaluations already submitted keep the criteria they were scored with.`))) return
    setSaving(true)
    try { await api.delete('/evaluation-criteria', { data: { defense_type: scope || null } }); showToast('Custom criteria removed.', 'success'); setDraft(null); reload() }
    catch (err) { showToast(err.response?.data?.message || 'Could not remove the criteria.') }
    finally { setSaving(false) }
  }

  const card = { background: '#fff', borderRadius: '14px', border: '1px solid #e8ecf2', padding: '16px 18px' }
  const input = { border: '1.5px solid #e2e8f0', borderRadius: '8px', padding: '8px 10px', fontSize: '13px', outline: 'none', background: '#f8fafc', fontFamily: 'inherit', width: '100%', boxSizing: 'border-box' }
  const btn = (primary, danger) => ({ padding: '9px 16px', borderRadius: '8px', fontSize: '13px', fontWeight: 700, cursor: saving ? 'not-allowed' : 'pointer', fontFamily: 'inherit',
    border: primary ? 'none' : `1.5px solid ${danger ? '#fecdd3' : '#e2e8f0'}`, background: primary ? 'linear-gradient(135deg,#0a1f44,#1040a0)' : '#fff', color: primary ? '#fff' : danger ? '#be123c' : '#0a1f44' })
  const iconBtn = { border: '1px solid #e2e8f0', background: '#fff', borderRadius: '6px', width: '28px', height: '28px', cursor: 'pointer', color: '#475569', fontSize: '12px' }

  return (
    <div>
      <div style={{ fontSize: '18px', fontWeight: '700', color: '#0a1f44', marginBottom: '4px' }}>Evaluation Criteria</div>
      <div style={{ fontSize: '13px', color: '#64748b', marginBottom: '14px', maxWidth: '760px' }}>
        The criteria panelists score with in <strong>Evaluate Projects</strong>. Set one sheet for all defenses, or give a defense type its own.
        Evaluations already submitted keep the criteria they were scored with.
      </div>

      <div role="tablist" aria-label="Which defense" style={{ display: 'flex', gap: '6px', flexWrap: 'wrap', marginBottom: '14px' }}>
        {SCOPES.map(([v, l]) => {
          const custom = data?.sets?.some(s => (s.defense_type || '') === v)
          return (
            <button key={v || 'all'} role="tab" aria-selected={scope === v} type="button" onClick={() => setScope(v)} style={{
              fontSize: '12px', padding: '7px 14px', borderRadius: '8px', border: 'none', cursor: 'pointer', fontWeight: 600, fontFamily: 'inherit',
              background: scope === v ? 'linear-gradient(135deg,#0a1f44,#1040a0)' : '#fff', color: scope === v ? '#fff' : '#64748b',
              boxShadow: scope === v ? 'none' : 'inset 0 0 0 1.5px #e2e8f0',
            }}>{l}{custom ? ' · custom' : ''}</button>
          )
        })}
      </div>

      {loading ? <SkeletonCards count={2} icon={false} label="Loading criteria" /> : !draft ? (
        <div style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
          <div style={{ ...card, display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: '10px', flexWrap: 'wrap' }}>
            <div>
              <div style={{ fontSize: '14px', fontWeight: 700, color: '#0a1f44' }}>{sourceLabel}</div>
              {ownSet?.updated_by_name && <div style={{ fontSize: '12px', color: '#94a3b8' }}>Last changed by {ownSet.updated_by_name}{ownSet.updated_at ? ` on ${new Date(ownSet.updated_at).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' })}` : ''}</div>}
            </div>
            {canEdit && (
              <div style={{ display: 'flex', gap: '8px' }}>
                {ownSet && <button type="button" onClick={reset} disabled={saving} style={btn(false, true)}>Remove custom criteria</button>}
                <button type="button" onClick={startEditing} style={btn(true)}>{ownSet ? 'Edit criteria' : `Customize for ${SCOPES.find(([v]) => v === scope)[1]}`}</button>
              </div>
            )}
          </div>
          {SECTIONS.map(([k, name, hint]) => (
            <div key={k} style={card}>
              <div style={{ fontSize: '13px', fontWeight: 700, color: '#0a1f44' }}>{name} ({sectionMax(inEffect[k])}%)</div>
              <div style={{ fontSize: '12px', color: '#94a3b8', marginBottom: '10px' }}>{hint}</div>
              {inEffect[k].map(c => (
                <div key={c.key} style={{ borderTop: '1px solid #f1f5f9', padding: '10px 0', fontSize: '12px', color: '#475569', lineHeight: 1.6 }}>
                  <div style={{ fontSize: '13px', fontWeight: 700, color: '#0a1f44' }}>{c.label} <span style={{ color: '#1d4ed8' }}>· {c.max} points</span></div>
                  <CriteriaGuide points={c.points} indent="4px" />
                </div>
              ))}
            </div>
          ))}
        </div>
      ) : (
        <div style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
          {SECTIONS.map(([k, name, hint]) => {
            const total = draftTotal(k)
            const ok = Math.abs(total - 100) < 0.001
            return (
              <div key={k} style={card}>
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'baseline', gap: '10px', flexWrap: 'wrap', marginBottom: '10px' }}>
                  <div>
                    <div style={{ fontSize: '13px', fontWeight: 700, color: '#0a1f44' }}>{name}</div>
                    <div style={{ fontSize: '12px', color: '#94a3b8' }}>{hint}</div>
                  </div>
                  <div role="status" style={{ fontSize: '12px', fontWeight: 700, padding: '3px 10px', borderRadius: '20px', background: ok ? '#d1fae5' : '#fee2e2', color: ok ? '#065f46' : '#9f1239' }}>
                    Total: {+total.toFixed(2)} / 100
                  </div>
                </div>
                {draft[k].map((r, i) => (
                  <div key={i} style={{ borderTop: '1px solid #f1f5f9', padding: '10px 0', display: 'grid', gridTemplateColumns: 'minmax(0, 1fr) 110px auto', gap: '8px', alignItems: 'start' }}>
                    <label style={{ fontSize: '11px', fontWeight: 700, color: '#64748b' }}>
                      Criterion
                      <input value={r.label} onChange={e => setRow(k, i, { label: e.target.value })} placeholder="e.g. Disposition" style={{ ...input, marginTop: '3px' }} />
                    </label>
                    <label style={{ fontSize: '11px', fontWeight: 700, color: '#64748b' }}>
                      Max points
                      <input type="number" min="1" max="100" step="0.5" value={r.max} onChange={e => setRow(k, i, { max: e.target.value })} style={{ ...input, marginTop: '3px', textAlign: 'center' }} />
                    </label>
                    <div style={{ display: 'flex', gap: '4px', paddingTop: '18px' }}>
                      <button type="button" onClick={() => moveRow(k, i, -1)} disabled={i === 0} aria-label={`Move ${r.label || 'criterion'} up`} style={iconBtn}>↑</button>
                      <button type="button" onClick={() => moveRow(k, i, 1)} disabled={i === draft[k].length - 1} aria-label={`Move ${r.label || 'criterion'} down`} style={iconBtn}>↓</button>
                      <button type="button" onClick={() => removeRow(k, i)} aria-label={`Remove ${r.label || 'criterion'}`} style={{ ...iconBtn, color: '#be123c' }}>✕</button>
                    </div>
                    <label style={{ gridColumn: '1 / -1', fontSize: '11px', fontWeight: 700, color: '#64748b' }}>
                      What panelists look for <span style={{ fontWeight: 400, color: '#94a3b8' }}>(one per line; end a line with ":" to make it a sub-heading)</span>
                      <textarea value={r.guide} onChange={e => setRow(k, i, { guide: e.target.value })} rows={Math.min(8, Math.max(3, r.guide.split('\n').length))}
                        style={{ ...input, marginTop: '3px', resize: 'vertical', fontSize: '12px' }} />
                    </label>
                  </div>
                ))}
                <button type="button" onClick={() => addRow(k)} style={{ ...btn(false), marginTop: '6px', fontSize: '12px', padding: '7px 12px' }}>+ Add criterion</button>
              </div>
            )
          })}
          {problems.length > 0 && (
            <div role="alert" style={{ fontSize: '12px', color: '#9f1239', background: '#fff1f2', border: '1px solid #fecdd3', borderRadius: '8px', padding: '8px 12px' }}>
              {problems.map(p => <div key={p}>{p}</div>)}
            </div>
          )}
          <div style={{ display: 'flex', gap: '8px', justifyContent: 'flex-end' }}>
            <button type="button" onClick={() => setDraft(null)} disabled={saving} style={btn(false)}>Cancel</button>
            <button type="button" onClick={save} disabled={saving || problems.length > 0} style={{ ...btn(true), opacity: problems.length ? 0.5 : 1 }}>{saving ? 'Saving…' : 'Save criteria'}</button>
          </div>
        </div>
      )}
    </div>
  )
}

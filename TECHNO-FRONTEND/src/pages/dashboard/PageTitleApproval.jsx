import { useState, useEffect } from 'react'
import { useAuth } from '../../context/AuthContext'
import api from '../../api/axios'
import { useSchoolActivity } from '../../hooks/useSchoolActivity'
import SimilarityBreakdown from './SimilarityBreakdown'
import { similarityBadgeStyle } from '../../utils/similarityColors'
import { useToast } from '../../context/ToastContext'
import { useProjectsChannel } from '../../hooks/useProjectChannel'
import Icon from '../../components/Icon'
import { SkeletonTable } from '../../components/Skeleton'
import ObjectivesList from '../../components/ObjectivesList'
import { useConfirm } from '../../context/ConfirmContext'

function PageTitleApproval() {
  const ask = useConfirm()
  const { user } = useAuth()
  const { showToast } = useToast()
  const [projects, setProjects] = useState([])
  const [loading, setLoading]   = useState(true)
  const [selected, setSelected] = useState(null)
  const [feedback, setFeedback] = useState('')
  const [saving, setSaving]     = useState(false)
  const [filter, setFilter]     = useState('pending')
  const [search, setSearch]     = useState('')
  const [rejectedLog, setRejectedLog] = useState([])
  const [panelReason, setPanelReason] = useState('')

  const load = () => {
    setLoading(true)
    // The permanent record of rejected titles (adviser/instructor and panel).
    api.get('/rejected-titles').then(res => setRejectedLog(res.data)).catch(() => {})
    api.get('/projects').then(res => {
      setProjects(res.data)
      // Keep an open proposal in step with the fresh data (live updates).
      setSelected(cur => {
        if (!cur) return cur
        const fresh = res.data.find(p => p.id === cur.id)
        return fresh ? { ...cur, ...fresh } : cur
      })
    }).finally(() => setLoading(false))
  }

  useEffect(() => { load() }, [])

  // Live updates: a title edit or another reviewer's decision on any listed
  // project refreshes it without a manual reload.
  useProjectsChannel(projects.map(p => p.id), () => load())
  // Live: newly submitted proposals appear for approval right away.
  useSchoolActivity(['projects'], () => load())

  const approve = async (id) => {
    setSaving(true)
    try {
      const payload = { title_status: 'approved', title_feedback: feedback || 'Approved for title defense.' }
      if (user.role === 'instructor') payload.instructor_id = user.id
      if (user.role === 'adviser') payload.adviser_id = user.id
      await api.put(`/projects/${id}`, payload)
      setSelected(null); setFeedback(''); load()
    } catch { showToast('Error approving title.') }
    finally { setSaving(false) }
  }

  // Final title: set by faculty after the title defense (never automatic).
  const setFinal = async (p) => {
    if (!(await ask(`Set "${p.title}" as this group's FINAL title?\n\nDo this after the title defense. The group's other approved titles will be marked Not chosen.`))) return
    setSaving(true)
    try { await api.post(`/projects/${p.id}/choose-final`); setSelected(null); load(); showToast('Final title set.', 'success') }
    catch (err) { showToast(err.response?.data?.message || 'Could not set the final title.') }
    finally { setSaving(false) }
  }

  // After the title defense: record that the panel rejected this title.
  const panelReject = async (p) => {
    if (!panelReason.trim()) { showToast("Write the panel's reason first."); return }
    if (!(await ask(`Record that the panel REJECTED "${p.title}"?\n\nThe group will be notified and the title will be kept in the Rejected titles record.`))) return
    setSaving(true)
    try { await api.post(`/projects/${p.id}/panel-reject`, { reason: panelReason.trim() }); setSelected(null); setPanelReason(''); load(); showToast('Recorded as rejected by the panel.', 'success') }
    catch (err) { showToast(err.response?.data?.message || 'Could not record the rejection.') }
    finally { setSaving(false) }
  }

  const reject = async (id) => {
    if (!feedback) { showToast('Please provide feedback explaining why the title is rejected.'); return }
    setSaving(true)
    try {
      const payload = { title_status: 'rejected', title_feedback: feedback }
      if (user.role === 'instructor') payload.instructor_id = user.id
      if (user.role === 'adviser') payload.adviser_id = user.id
      await api.put(`/projects/${id}`, payload)
      setSelected(null); setFeedback(''); load()
    } catch { showToast('Error rejecting title.') }
    finally { setSaving(false) }
  }

  const scoreBadge = similarityBadgeStyle
  // Search by title, group, member names, adviser, section or batch.
  const words = search.trim().toLowerCase().split(/\s+/).filter(Boolean)
  const haystack = p => [
    p.title, p.group?.group_name, p.group?.section, p.batch, p.adviser?.name, p.group?.adviser?.name,
    ...(p.members || []).map(m => m.user?.name || m.name),
    ...(p.group?.members || []).map(m => m.user?.name),
  ].filter(Boolean).join(' ').toLowerCase()
  const matches = p => words.every(w => haystack(p).includes(w))
  const logHaystack = r => [r.title, r.group_name, r.batch, r.rejected_by_name, r.rejected_by_label, r.reason].filter(Boolean).join(' ').toLowerCase()
  const filteredLog = rejectedLog.filter(r => words.every(w => logHaystack(r).includes(w)))
  const countFor = f => f === 'rejected' ? filteredLog.length : projects.filter(p => p.title_status === f && matches(p)).length
  const filtered = projects.filter(p => p.title_status === filter && matches(p))

  // Group the titles by capstone group (panel recommendation): one card per
  // group, its titles numbered in the order they were submitted.
  const naturalCompare = (a, b) => String(a || '').localeCompare(String(b || ''), undefined, { numeric: true, sensitivity: 'base' })
  const groupedTitles = Object.values(filtered.reduce((acc, p) => {
    const key = p.group_id ? `g${p.group_id}` : 'none'
    ;(acc[key] ||= { key, group: p.group, titles: [] }).titles.push(p)
    return acc
  }, {}))
    .map(g => {
      // Number titles across ALL of the group's proposals, so "Title 2" stays
      // "Title 2" whichever tab (pending / approved / rejected) shows it.
      const all = projects.filter(p => (p.group_id ? `g${p.group_id}` : 'none') === g.key).sort((a, b) => a.id - b.id)
      const order = new Map(g.key === 'none' ? [] : all.map((p, i) => [p.id, i + 1]))
      return { ...g, titles: g.titles.sort((a, b) => a.id - b.id).map(p => ({ ...p, _order: order.get(p.id) })) }
    })
    .sort((a, b) => {
      if (a.key === 'none') return 1
      if (b.key === 'none') return -1
      return naturalCompare(a.group?.section, b.group?.section) || naturalCompare(a.group?.group_name, b.group?.group_name)
    })

  const panelLabelStyle = { fontSize:'10px', fontWeight:'700', color:'#94a3b8', letterSpacing:'0.1em', textTransform:'uppercase', marginBottom:'6px', display:'block' }
  const inputStyle = { border:'1.5px solid #e2e8f0', borderRadius:'8px', padding:'8px 12px', fontSize:'13px', outline:'none', background:'#f8fafc', fontFamily:'inherit', width:'100%', boxSizing:'border-box' }

  return (
    <div>
      {selected && (
        <div style={{ position:'fixed', inset:0, background:'rgba(10,31,68,0.35)', zIndex:50, display:'flex', alignItems:'flex-start', justifyContent:'flex-end' }}>
          <div style={{ width:'min(500px, 96vw)', height:'100dvh', background:'#fff', overflowY:'auto', boxShadow:'-8px 0 32px rgba(0,0,0,0.12)' }}>

            {/* Panel header */}
            <div style={{ background:'linear-gradient(135deg,#0a1f44,#1040a0)', padding:'20px' }}>
              <div style={{ display:'flex', justifyContent:'space-between', alignItems:'flex-start' }}>
                <div>
                  <div style={{ fontSize:'10px', color:'rgba(255,255,255,0.5)', fontWeight:'700', letterSpacing:'0.1em', textTransform:'uppercase', marginBottom:'4px' }}>Review Proposal</div>
                  <div style={{ fontSize:'14px', fontWeight:'700', color:'#fff', lineHeight:'1.4', marginBottom:'4px' }}>{selected.title}</div>
                  <div style={{ fontSize:'12px', color:'rgba(255,255,255,0.55)' }}>{selected.batch || 'No batch'}</div>
                </div>
                <button onClick={() => { setSelected(null); setFeedback(''); setPanelReason('') }} style={{ background:'rgba(255,255,255,0.15)', border:'none', color:'#fff', width:'28px', height:'28px', borderRadius:'6px', cursor:'pointer', fontSize:'14px', flexShrink:0 }}>✕</button>
              </div>
            </div>

            {/* Similarity */}
            <div style={{ padding:'16px 20px', borderBottom:'1px solid #f8fafc' }}>
              <div style={{ display:'flex', justifyContent:'space-between', alignItems:'center', marginBottom:'10px' }}>
                <span style={panelLabelStyle}>Similarity Score</span>
                <button
                  onClick={async () => {
                    try { await api.post(`/projects/${selected.id}/recheck-similarity`); load() }
                    catch { showToast('Error rechecking similarity.') }
                  }}
                  style={{ fontSize:'11px', color:'#1d4ed8', border:'1.5px solid #bfdbfe', background:'#eff6ff', padding:'4px 10px', borderRadius:'6px', cursor:'pointer', fontWeight:'600' }}>
                  ↻ Recheck
                </button>
              </div>
              <SimilarityBreakdown projectId={selected.id} overallScore={selected.similarity_score} />
            </div>

            {/* Members */}
            <div style={{ padding:'14px 20px', borderBottom:'1px solid #f8fafc' }}>
              <div style={panelLabelStyle}>Group Members</div>
              {selected.members?.map(m => (
                <div key={m.id} style={{ display:'flex', alignItems:'center', gap:'8px', marginBottom:'8px' }}>
                  <div style={{ width:'28px', height:'28px', borderRadius:'50%', background:'#dbeafe', color:'#1d4ed8', fontSize:'10px', display:'flex', alignItems:'center', justifyContent:'center', fontWeight:'700', flexShrink:0 }}>
                    {m.user?.name?.split(' ').map(x=>x[0]).join('').slice(0,2)}
                  </div>
                  <span style={{ fontSize:'13px', color:'#0a1f44', fontWeight:'500' }}>{m.user?.name}</span>
                  {!!m.is_leader && <span style={{ fontSize:'10px', background:'#ede9fe', color:'#6d28d9', padding:'2px 8px', borderRadius:'20px', fontWeight:'700' }}>Leader</span>}
                </div>
              ))}
            </div>

            {/* Project description (a proposal has no abstract yet) */}
            <div style={{ padding:'14px 20px', borderBottom:'1px solid #f8fafc' }}>
              <div style={panelLabelStyle}>{selected.abstract_is_final ? 'Final Abstract' : 'Project Description'}</div>
              <div style={{ fontSize:'13px', color:'#334155', lineHeight:'1.7', whiteSpace:'pre-line' }}>{selected.abstract || '—'}</div>
            </div>

            {/* Objectives */}
            <div style={{ padding:'14px 20px', borderBottom:'1px solid #f8fafc' }}>
              <div style={panelLabelStyle}>Objectives</div>
              <ObjectivesList text={selected.objectives} />
            </div>

            {/* Actions */}
            {/* Decision bar: pinned to the bottom of the panel so Approve and
                Reject are always reachable, also on phones. */}
            {selected.title_status === 'pending' && (
              <div style={{ position:'sticky', bottom:0, zIndex:1, background:'#fff', borderTop:'1px solid #e2e8f0', boxShadow:'0 -6px 16px rgba(10,31,68,0.06)', padding:'12px 16px calc(12px + env(safe-area-inset-bottom))' }}>
                <label htmlFor="ta-feedback" style={panelLabelStyle}>Remarks to the group <span style={{ textTransform:'none', fontWeight:500, letterSpacing:0 }}>(required to reject)</span></label>
                <textarea
                  id="ta-feedback"
                  value={feedback}
                  onChange={e => setFeedback(e.target.value)}
                  rows={2}
                  style={{ ...inputStyle, resize:'vertical', fontSize:'16px', minHeight:'52px' }}
                  placeholder="e.g. Good topic; narrow the scope to one department."
                />
                <div style={{ display:'flex', gap:'8px', marginTop:'10px', flexWrap:'wrap' }}>
                  <button type="button" onClick={() => approve(selected.id)} disabled={saving} style={{ flex:'1 1 150px', minHeight:'44px', padding:'10px', borderRadius:'8px', border:'none', background: saving ? '#cbd5e1' : 'linear-gradient(135deg,#059669,#047857)', color:'#fff', fontSize:'14px', fontWeight:'700', cursor:saving?'not-allowed':'pointer', touchAction:'manipulation' }}>
                    {saving ? 'Saving...' : '✓ Approve for title defense'}
                  </button>
                  <button type="button" onClick={() => reject(selected.id)} disabled={saving} style={{ flex:'1 1 110px', minHeight:'44px', padding:'10px', borderRadius:'8px', border:'1.5px solid #fecdd3', background:'#fff1f2', color:'#be123c', fontSize:'14px', fontWeight:'700', cursor:saving?'not-allowed':'pointer', touchAction:'manipulation' }}>
                    ✕ Reject
                  </button>
                </div>
              </div>
            )}
            {selected.title_status !== 'pending' && (
              <div style={{ padding:'14px 20px' }}>
                <div style={panelLabelStyle}>Instructor/Adviser Feedback</div>
                <div style={{ fontSize:'13px', color:'#334155' }}>{selected.title_feedback || '—'}</div>
              </div>
            )}
            {/* After the title defense, faculty record the group's final title. */}
            {selected.title_status === 'approved' && !selected.is_final_title && (
              <div style={{ margin:'0 20px 16px', background:'#f5f3ff', border:'1px solid #ddd6fe', borderRadius:'10px', padding:'14px' }}>
                <div style={{ fontSize:'13px', fontWeight:'700', color:'#4c1d95', marginBottom:'4px' }}>After the title defense</div>
                <div style={{ fontSize:'12px', color:'#5b21b6', marginBottom:'10px' }}>
                  When the panel has decided, set the group's final title. Their other approved titles will be marked Not chosen and the group will be notified.
                </div>
                <button onClick={() => setFinal(selected)} disabled={saving} style={{ padding:'8px 16px', borderRadius:'8px', border:'none', background:'linear-gradient(135deg,#4c1d95,#6d28d9)', color:'#fff', fontSize:'12px', fontWeight:'700', cursor:'pointer' }}>
                  <Icon name="award" /> Set as final title
                </button>
              </div>
            )}
            {selected.title_status === 'approved' && !selected.is_final_title && (
              <div style={{ margin:'0 20px 20px', background:'#fff1f2', border:'1px solid #fecdd3', borderRadius:'10px', padding:'14px' }}>
                <div style={{ fontSize:'13px', fontWeight:'700', color:'#9f1239', marginBottom:'4px' }}>Rejected by the panel?</div>
                <div style={{ fontSize:'12px', color:'#be123c', marginBottom:'10px' }}>
                  If the panel turned this title down at the title defense, record it here. It is kept in the Rejected titles record.
                </div>
                <textarea value={panelReason} onChange={e => setPanelReason(e.target.value)} aria-label="Panel's reason"
                  placeholder="The panel's reason (required)" style={{ ...inputStyle, height:'70px', resize:'none', background:'#fff', marginBottom:'8px' }} />
                <button onClick={() => panelReject(selected)} disabled={saving} style={{ padding:'8px 16px', borderRadius:'8px', border:'none', background:'linear-gradient(135deg,#dc2626,#b91c1c)', color:'#fff', fontSize:'12px', fontWeight:'700', cursor:'pointer' }}>
                  Rejected by the panel
                </button>
              </div>
            )}
          </div>
        </div>
      )}

      {/* Header */}
      <div style={{ display:'flex', justifyContent:'space-between', alignItems:'center', marginBottom:'12px', gap:'10px', flexWrap:'wrap' }}>
        <div style={{ fontSize:'18px', fontWeight:'700', color:'#0a1f44' }}>Title Approval</div>
        <div style={{ display:'flex', gap:'6px', flexWrap:'wrap' }}>
          {['pending','approved','rejected'].map(f => (
            <button key={f} onClick={() => setFilter(f)} style={{
              fontSize:'12px', padding:'7px 14px', borderRadius:'8px', border:'none',
              background: filter===f ? 'linear-gradient(135deg,#0a1f44,#1040a0)' : '#fff',
              color: filter===f ? '#fff' : '#64748b',
              cursor:'pointer', fontWeight:'600',
              boxShadow: filter===f ? 'none' : 'inset 0 0 0 1.5px #e2e8f0',
              textTransform:'capitalize',
            }}>{f} ({countFor(f)})</button>
          ))}
        </div>
      </div>

      <div style={{ position:'relative', marginBottom:'14px' }}>
        <input type="search" value={search} onChange={e => setSearch(e.target.value)} aria-label="Search proposals"
          placeholder="Search by title, group, member, adviser, section, or batch..."
          style={{ ...inputStyle, background:'#fff', padding:'10px 14px 10px 36px', fontSize:'13px' }} />
        <span aria-hidden="true" style={{ position:'absolute', left:'12px', top:'50%', transform:'translateY(-50%)', color:'#94a3b8', fontSize:'14px' }}><Icon name="search" /></span>
      </div>

      {loading ? (
        <SkeletonTable rows={6} cols={5} label="Loading proposals" />
      ) : filter === 'rejected' ? (
        <RejectedRecord rows={filteredLog} searching={words.length > 0}
          onOpen={r => { const p = projects.find(x => x.id === r.project_id); if (p) setSelected(p) }} />
      ) : filtered.length === 0 ? (
        <div style={{ background:'#fff', borderRadius:'14px', border:'1px solid #e8ecf2', padding:'48px', textAlign:'center', color:'#94a3b8', fontSize:'13px' }}>
          {words.length ? <>No {filter} proposals match "<strong>{search.trim()}</strong>".{' '}
            <button type="button" onClick={() => setSearch('')} style={{ background:'none', border:'none', color:'#1d4ed8', cursor:'pointer', fontWeight:600, fontSize:'13px' }}>Clear search</button></>
            : <>No {filter} proposals found.</>}
        </div>
      ) : (
        <div style={{ display:'flex', flexDirection:'column', gap:'14px' }}>
          <div style={{ fontSize:'12px', color:'#64748b' }}>
            {groupedTitles.length} group{groupedTitles.length === 1 ? '' : 's'} · {filtered.length} title{filtered.length === 1 ? '' : 's'}. Click a title to review it.
          </div>
          {groupedTitles.map(({ key, group, titles }) => {
            const memberNames = (group?.members || []).map(m => m.user?.name).filter(Boolean)
            const adviserName = group?.adviser?.name || titles.find(t => t.adviser?.name)?.adviser?.name
            return (
              <section key={key} aria-label={group?.group_name || 'Proposals without a group'}
                style={{ background:'#fff', borderRadius:'14px', border:'1px solid #e8ecf2', overflow:'hidden' }}>
                {/* Group header: who these titles belong to */}
                <div style={{ padding:'12px 16px', background:'#f8fafc', borderBottom:'1px solid #eef2f7', display:'flex', justifyContent:'space-between', alignItems:'flex-start', gap:'10px', flexWrap:'wrap' }}>
                  <div style={{ minWidth:0 }}>
                    <div style={{ fontSize:'14px', fontWeight:'700', color:'#0a1f44' }}>
                      {group?.group_name || 'No group'}
                      {group?.section && <span style={{ fontWeight:500, color:'#64748b' }}> · {group.section}</span>}
                    </div>
                    {memberNames.length > 0 && (
                      <div style={{ fontSize:'12px', color:'#64748b', marginTop:'3px' }}>{memberNames.join(', ')}</div>
                    )}
                  </div>
                  <div style={{ fontSize:'12px', color:'#64748b', textAlign:'right' }}>
                    <div>Adviser: {adviserName || <span style={{ color:'#cbd5e1' }}>Not assigned</span>}</div>
                    <div style={{ color:'#94a3b8', marginTop:'2px' }}>{titles.length} {filter} title{titles.length === 1 ? '' : 's'}{titles[0]?.batch ? ` · ${titles[0].batch}` : ''}</div>
                  </div>
                </div>
                {/* The group's proposed titles, in the order they were submitted */}
                {titles.map((p, i) => (
                  <button key={p.id} type="button" onClick={() => setSelected(p)}
                    style={{ display:'flex', width:'100%', alignItems:'center', gap:'12px', padding:'12px 16px', border:'none', borderTop: i ? '1px solid #f1f5f9' : 'none', background:'transparent', cursor:'pointer', textAlign:'left', fontFamily:'inherit' }}
                    onMouseOver={e => e.currentTarget.style.background='#f8fafc'}
                    onMouseOut={e => e.currentTarget.style.background='transparent'}>
                    <span style={{ fontSize:'11px', fontWeight:'700', color:'#94a3b8', flexShrink:0, width:'46px' }}>{p._order ? `Title ${p._order}` : ''}</span>
                    <span style={{ flex:1, minWidth:0, fontSize:'13px', fontWeight:'600', color:'#0a1f44', lineHeight:'1.4' }}>
                      {p.title}
                      {!!p.is_final_title && <span title="Final title (set by faculty after the title defense)" style={{ marginLeft:'6px' }}><Icon name="award" /></span>}
                    </span>
                    <span title="Similarity to archived projects" style={{ fontSize:'11px', padding:'3px 10px', borderRadius:'20px', fontWeight:'700', flexShrink:0, ...scoreBadge(p.similarity_score) }}>{p.similarity_score}%</span>
                  </button>
                ))}
              </section>
            )
          })}
        </div>
      )}
    </div>
  )
}

// The Rejected tab: every rejected title on record, grouped by capstone group,
// with who rejected it (adviser, instructor or the panel) and why.
function RejectedRecord({ rows, searching, onOpen }) {
  if (rows.length === 0) {
    return (
      <div style={{ background:'#fff', borderRadius:'14px', border:'1px solid #e8ecf2', padding:'48px', textAlign:'center', color:'#94a3b8', fontSize:'13px' }}>
        {searching ? 'No rejected titles match your search.' : 'No rejected titles yet.'}
      </div>
    )
  }
  const groups = Object.values(rows.reduce((acc, r) => {
    const key = r.group_id ? `g${r.group_id}` : (r.group_name || 'none')
    ;(acc[key] ||= { key, name: r.group_name, rows: [] }).rows.push(r)
    return acc
  }, {})).sort((a, b) => (a.name ? 0 : 1) - (b.name ? 0 : 1) || String(a.name || '').localeCompare(String(b.name || ''), undefined, { numeric: true }))
  const roleColor = role => role === 'panel' ? { background:'#ede9fe', color:'#5b21b6' } : role === 'adviser' ? { background:'#e0f2fe', color:'#075985' } : { background:'#f1f5f9', color:'#334155' }

  return (
    <div style={{ display:'flex', flexDirection:'column', gap:'14px' }}>
      <div style={{ fontSize:'12px', color:'#64748b' }}>
        Every rejected title is kept here, even if the proposal is later deleted. {rows.length} title{rows.length === 1 ? '' : 's'}.
      </div>
      {groups.map(g => (
        <section key={g.key} aria-label={g.name || 'No group'} style={{ background:'#fff', borderRadius:'14px', border:'1px solid #e8ecf2', overflow:'hidden' }}>
          <div style={{ padding:'12px 16px', background:'#f8fafc', borderBottom:'1px solid #eef2f7', fontSize:'14px', fontWeight:'700', color:'#0a1f44' }}>
            {g.name || 'No group'}
          </div>
          {g.rows.map((r, i) => (
            <button key={r.id} type="button" onClick={() => onOpen(r)}
              style={{ display:'block', width:'100%', padding:'12px 16px', border:'none', borderTop: i ? '1px solid #f1f5f9' : 'none', background:'transparent', textAlign:'left', fontFamily:'inherit', cursor: r.project_id ? 'pointer' : 'default' }}>
              <div style={{ display:'flex', gap:'8px', alignItems:'flex-start', flexWrap:'wrap' }}>
                <span style={{ flex:1, minWidth:'180px', fontSize:'13px', fontWeight:'600', color:'#0a1f44', lineHeight:'1.4' }}>{r.title}</span>
                <span style={{ fontSize:'10px', fontWeight:'700', padding:'3px 9px', borderRadius:'20px', ...roleColor(r.rejected_by_role) }}>Rejected by {r.rejected_by_label}</span>
              </div>
              {r.reason && <div style={{ fontSize:'12px', color:'#475569', marginTop:'4px' }}>Reason: {r.reason}</div>}
              <div style={{ fontSize:'11px', color:'#94a3b8', marginTop:'3px' }}>
                {new Date(r.created_at).toLocaleDateString(undefined, { year:'numeric', month:'short', day:'numeric' })}
                {r.rejected_by_name ? ` · recorded by ${r.rejected_by_name}` : ''}
                {r.batch ? ` · ${r.batch}` : ''}
              </div>
            </button>
          ))}
        </section>
      ))}
    </div>
  )
}

export default PageTitleApproval

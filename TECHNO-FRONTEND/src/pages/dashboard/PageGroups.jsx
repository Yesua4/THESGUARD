import { useState, useEffect } from 'react'
import { useAuth } from '../../context/AuthContext'
import { useToast } from '../../context/ToastContext'
import api from '../../api/axios'
import { useSchoolActivity } from '../../hooks/useSchoolActivity'
import { useAcademicTerms } from '../../hooks/useAcademicTerms'
import GroupPanelEditor from '../../components/dashboard/GroupPanelEditor'
import GroupRecommendation, { RecommendedBadge } from '../../components/dashboard/GroupRecommendation'
import StageInstructorsEditor from '../../components/dashboard/StageInstructorsEditor'
import Icon from '../../components/Icon'
import { SkeletonCards } from '../../components/Skeleton'
import { isSchoolAdmin, RESEARCH_LABEL } from '../../utils/research'
import { PANEL_ROLE_LABEL } from '../../constants/defense'
import { useConfirm } from '../../context/ConfirmContext'

function PageGroups() {
  const ask = useConfirm()
  const { user } = useAuth()
  const { showToast } = useToast()
  const [groups, setGroups]             = useState([])
  const [students, setStudents]         = useState([])
  const [advisers, setAdvisers]         = useState([])
  const [loading, setLoading]           = useState(true)
  const [showForm, setShowForm]         = useState(false)
  const [selectedGroup, setSelectedGroup] = useState(null)
  const [saving, setSaving]             = useState(false)
  const [memberSearch, setMemberSearch] = useState('')
  const [filterAdviser, setFilterAdviser] = useState('')
  const [filterPanel, setFilterPanel]     = useState('')
  const [groupSearch, setGroupSearch]     = useState('')
  const [groupedStudents, setGroupedStudents] = useState([])
  const [form, setForm] = useState({ group_name:'', batch:'', academic_term_id:'', section:'', adviser_id:'', members:[], leader_id:'', institute_id:null })
  const [institutes, setInstitutes] = useState([])
  useEffect(() => { api.get('/institutes').then(res => setInstitutes(res.data)).catch(() => {}) }, [])

  // Academic year + term come from the admin's calendar, pre-set to the
  // term today falls in (live: follows calendar edits and the date rolling
  // into the next term).
  const { terms, years, currentTerm } = useAcademicTerms()
  const termDefaults = () => currentTerm
    ? { batch: currentTerm.academic_year, academic_term_id: String(currentTerm.id) }
    : { batch: '', academic_term_id: '' }
  useEffect(() => {
    if (!currentTerm) return
    setForm(f => (f.academic_term_id || f.batch)
      ? f
      : { ...f, batch: currentTerm.academic_year, academic_term_id: String(currentTerm.id) })
  }, [currentTerm])
  const pickYear = year => {
    const inYear = terms.filter(t => t.academic_year === year)
    const pick = inYear.find(t => t.id === currentTerm?.id) || inYear[0]
    setForm(f => ({ ...f, batch: year, academic_term_id: pick ? String(pick.id) : '' }))
  }
  const termName = g => g.term?.name

  // The group's section comes from its members (they already have one).
  const normSection = v => (v || '').trim().replace(/\s+/g, ' ').toUpperCase()
  const memberSections = students.filter(st => form.members.includes(String(st.id))).map(st => normSection(st.section)).filter(Boolean)
  const sectionCounts = memberSections.reduce((m, sec) => ({ ...m, [sec]: (m[sec] || 0) + 1 }), {})
  const derivedSection = Object.keys(sectionCounts).sort((a, b) => sectionCounts[b] - sectionCounts[a] || a.localeCompare(b))[0] || ''

  // Current capstone stage badge (worked out by the server from the calendar).
  const StageBadge = ({ g }) => g.capstone?.stage ? (
    <span title={`${g.capstone.year_level ? `Year ${g.capstone.year_level} · ` : ''}${g.capstone.term || ''}`}
      style={{ fontSize: '10px', fontWeight: 700, padding: '2px 8px', borderRadius: '20px', background: '#ede9fe', color: '#5b21b6', whiteSpace: 'nowrap' }}>
      {g.capstone.stage}
    </span>
  ) : null

  const load = () => api.get('/groups').then(res => {
    setGroups(res.data)
    // Keep an open group panel in step with the fresh data (live updates).
    setSelectedGroup(cur => {
      if (!cur) return cur
      const fresh = res.data.find(g => g.id === cur.id)
      return fresh ? { ...cur, ...fresh } : cur
    })
  }).finally(() => setLoading(false))

  const loadAll = () => {
    load()
    if (user?.role === 'instructor') {
      api.get('/students').then(res => setStudents(res.data))
      api.get('/groups').then(res => {
        const grouped = []
        res.data.forEach(g => g.members?.forEach(m => grouped.push(String(m.user_id))))
        setGroupedStudents(grouped)
      })
    }
    if (user?.role === 'instructor' || user?.role === 'admin') {
      api.get('/advisers').then(res => setAdvisers(res.data))
    }
  }

  useEffect(() => { loadAll() }, [])

  // Live: groups created/edited/deleted, members moved, advisers assigned,
  // new students enrolled -- by anyone in the school.
  useSchoolActivity(['groups', 'users'], loadAll)

  const toggleMember = id => {
    const idStr = String(id)
    setForm(f => {
      const removing = f.members.includes(idStr)
      return {
        ...f,
        members: removing ? f.members.filter(m => m !== idStr) : [...f.members, idStr],
        // Unselecting the leader must clear the leader too.
        leader_id: removing && String(f.leader_id) === idStr ? '' : f.leader_id,
      }
    })
  }

  const initials = name => (name || '').split(/\s+/).filter(Boolean).map(w => w[0]).join('').slice(0, 2).toUpperCase()

  const submit = async e => {
    e.preventDefault()
    if (form.members.length < 1) { showToast('Please select at least 1 member.'); return }
    if (!form.leader_id) { showToast('Please select a group leader.'); return }
    setSaving(true)
    try {
      // Only the school admin picks; others' groups go to their own institute.
      await api.post('/groups', isSchoolAdmin(user) ? form : { ...form, institute_id: user?.institute_id ?? null })
      setShowForm(false)
      setForm({ group_name:'', ...termDefaults(), section:'', adviser_id:'', members:[], leader_id:'' })
      setMemberSearch('')
      load()
    } catch (err) {
      const errors = err.response?.data?.errors
      const message = err.response?.data?.message
      if (errors?.group_name) showToast('Group name already exists.')
      else if (errors?.members || message?.includes('already')) showToast(message || 'Some students already belong to a group.')
      else showToast('Error creating group: ' + (message || 'Unknown error.'))
    } finally { setSaving(false) }
  }

  const deleteGroup = async id => {
    if (!(await ask('Delete this group?'))) return
    try { await api.delete(`/groups/${id}`); load() }
    catch { showToast('Error deleting group.') }
  }

  const updateAdviser = async (groupId, adviserId) => {
    try { await api.put(`/groups/${groupId}`, { adviser_id: adviserId }); load() }
    catch { showToast('Error updating adviser.') }
  }

  const inputStyle = { border:'1.5px solid #e2e8f0', borderRadius:'8px', padding:'8px 12px', fontSize:'13px', outline:'none', background:'#f8fafc', fontFamily:'inherit', width:'100%', boxSizing:'border-box' }
  const labelStyle = { fontSize:'11px', fontWeight:'700', color:'#64748b', letterSpacing:'0.06em', textTransform:'uppercase', display:'block', marginBottom:'5px' }

  return (
    <div>
      {/* Group detail panel */}
      {selectedGroup && (
        <div style={{ position:'fixed', inset:0, background:'rgba(10,31,68,0.35)', zIndex:50, display:'flex', alignItems:'flex-start', justifyContent:'flex-end' }}>
          <div style={{ width:'min(460px, 96vw)', height:'100dvh', background:'#fff', overflowY:'auto', boxShadow:'-8px 0 32px rgba(0,0,0,0.12)' }}>
            <div style={{ background:'linear-gradient(135deg,#0a1f44,#1040a0)', padding:'20px' }}>
              <div style={{ display:'flex', justifyContent:'space-between', alignItems:'flex-start' }}>
                <div>
                  <div style={{ fontSize:'10px', color:'rgba(255,255,255,0.5)', fontWeight:'600', letterSpacing:'0.1em', textTransform:'uppercase', marginBottom:'4px' }}>Group Details</div>
                  <div style={{ fontSize:'16px', fontWeight:'700', color:'#fff', marginBottom:'2px' }}>{selectedGroup.group_name}</div>
                  <div style={{ fontSize:'12px', color:'rgba(255,255,255,0.55)' }}>
                    {[selectedGroup.section, selectedGroup.batch, termName(selectedGroup)].filter(Boolean).join(' · ') || 'No batch/section'} <StageBadge g={selectedGroup} />
                  </div>
                </div>
                <button onClick={() => setSelectedGroup(null)} style={{ background:'rgba(255,255,255,0.15)', border:'none', color:'#fff', width:'28px', height:'28px', borderRadius:'6px', cursor:'pointer', fontSize:'14px' }}>✕</button>
              </div>
            </div>

            <div style={{ padding:'14px 20px', borderBottom:'1px solid #f8fafc' }}>
              <div style={{ fontSize:'10px', fontWeight:'700', color:'#94a3b8', letterSpacing:'0.1em', textTransform:'uppercase', marginBottom:'8px' }}>Adviser</div>
              {user?.role === 'instructor' ? (
                <select value={selectedGroup.adviser_id || ''} onChange={e => { updateAdviser(selectedGroup.id, e.target.value); setSelectedGroup({...selectedGroup, adviser_id: e.target.value}) }} style={inputStyle}>
                  <option value="">No adviser assigned</option>
                  {advisers.map(a => <option key={a.id} value={a.id}>{a.name} — {a.groups_count || 0} group{a.groups_count === 1 ? '' : 's'}</option>)}
                </select>
              ) : (
                <div style={{ fontSize:'13px', color:'#0a1f44', fontWeight:'500' }}>{selectedGroup.adviser?.name || 'Not assigned'}</div>
              )}
            </div>

            <GroupRecommendation key={`rec-${selectedGroup.id}`} group={selectedGroup}
              canEdit={['instructor', 'admin'].includes(user?.role) || (user?.role === 'adviser' && String(selectedGroup.adviser_id) === String(user?.id))}
              onSaved={() => { api.get(`/groups/${selectedGroup.id}`).then(res => setSelectedGroup(res.data)); load() }} />

            <StageInstructorsEditor key={`si-${selectedGroup.id}`} group={selectedGroup}
              canEdit={['instructor', 'admin'].includes(user?.role)}
              onSaved={() => { api.get(`/groups/${selectedGroup.id}`).then(res => setSelectedGroup(res.data)); load() }} />

            <GroupPanelEditor key={selectedGroup.id} group={selectedGroup}
              canEdit={['instructor', 'admin'].includes(user?.role)}
              onSaved={() => { api.get(`/groups/${selectedGroup.id}`).then(res => setSelectedGroup(res.data)); load() }} />

            <div style={{ padding:'14px 20px', borderBottom:'1px solid #f8fafc' }}>
              <div style={{ fontSize:'10px', fontWeight:'700', color:'#94a3b8', letterSpacing:'0.1em', textTransform:'uppercase', marginBottom:'10px' }}>Members ({selectedGroup.members?.length || 0})</div>
              {selectedGroup.members?.map(m => (
                <div key={m.id} style={{ display:'flex', alignItems:'center', gap:'10px', marginBottom:'10px' }}>
                  <div style={{ width:'34px', height:'34px', borderRadius:'50%', background:'#dbeafe', color:'#1d4ed8', fontSize:'11px', display:'flex', alignItems:'center', justifyContent:'center', fontWeight:'700', flexShrink:0 }}>
                    {m.user?.name?.split(' ').map(x=>x[0]).join('').slice(0,2)}
                  </div>
                  <div style={{ flex:1 }}>
                    <div style={{ fontSize:'13px', fontWeight:'600', color:'#0a1f44' }}>{m.user?.name}</div>
                    <div style={{ fontSize:'11px', color:'#94a3b8' }}>{m.user?.student_id || m.user?.email}</div>
                  </div>
                  <span style={{ fontSize:'11px', padding:'2px 8px', borderRadius:'20px', fontWeight:'600', background: m.is_leader?'#ede9fe':'#f8fafc', color: m.is_leader?'#6d28d9':'#64748b' }}>
                    {m.is_leader ? '★ Leader' : 'Member'}
                  </span>
                </div>
              ))}
            </div>

            <div style={{ padding:'14px 20px', borderBottom:'1px solid #f8fafc' }}>
              {/* Approved titles only; pending and rejected ones live in Title Approval. */}
              {(() => {
                const all = selectedGroup.projects || []
                const approved = all.filter(p => p.title_status === 'approved').sort((a, b) => Number(b.is_final_title) - Number(a.is_final_title))
                const other = all.length - approved.length
                return (
                  <>
                    <div style={{ fontSize:'10px', fontWeight:'700', color:'#94a3b8', letterSpacing:'0.1em', textTransform:'uppercase', marginBottom:'8px' }}>Approved titles</div>
                    {approved.length > 0 ? approved.map(p => (
                      <div key={p.id} style={{ display:'flex', justifyContent:'space-between', alignItems:'center', gap:'8px', padding:'8px 0', borderBottom:'1px solid #f8fafc' }}>
                        <div style={{ fontSize:'13px', color:'#0a1f44' }}>{p.title}</div>
                        <span style={{ fontSize:'11px', padding:'2px 8px', borderRadius:'20px', fontWeight:'600', flexShrink:0, ...(p.is_final_title ? { background:'#ede9fe', color:'#5b21b6' } : p.status === 'archived' ? { background:'#f1f5f9', color:'#64748b' } : { background:'#d1fae5', color:'#065f46' }) }}>
                          {p.is_final_title ? 'Final title' : p.status === 'archived' ? 'Not chosen' : 'For title defense'}
                        </span>
                      </div>
                    )) : <div style={{ fontSize:'13px', color:'#94a3b8' }}>No approved title yet.</div>}
                    {other > 0 && <div style={{ fontSize:'11px', color:'#94a3b8', marginTop:'6px' }}>{other} pending or rejected title{other === 1 ? '' : 's'} not shown — see Title Approval.</div>}
                  </>
                )
              })()}
            </div>

            {user?.role === 'instructor' && (
              <div style={{ padding:'16px 20px' }}>
                <button onClick={() => deleteGroup(selectedGroup.id)} style={{ width:'100%', padding:'9px', borderRadius:'8px', border:'1.5px solid #fecaca', color:'#dc2626', background:'#fff', fontSize:'13px', cursor:'pointer', fontWeight:'600' }}>
                  Delete Group
                </button>
              </div>
            )}
          </div>
        </div>
      )}

      {/* Header */}
      <div style={{ display:'flex', justifyContent:'space-between', alignItems:'center', marginBottom:'16px' }}>
        <div style={{ fontSize:'18px', fontWeight:'700', color:'#0a1f44' }}>
          {user?.role === 'instructor' ? 'Manage Groups' : 'My Groups'}
        </div>
        {user?.role === 'instructor' && (
          <button onClick={() => setShowForm(!showForm)} style={{ background:'linear-gradient(135deg,#0a1f44,#1040a0)', color:'#fff', border:'none', borderRadius:'8px', padding:'9px 16px', fontSize:'13px', fontWeight:'600', cursor:'pointer' }}>
            {showForm ? 'Cancel' : '+ Create Group'}
          </button>
        )}
      </div>

      {/* Create form */}
      {showForm && user?.role === 'instructor' && (
        <div style={{ background:'#fff', borderRadius:'14px', border:'1px solid #e8ecf2', padding:'20px', marginBottom:'16px' }}>
          <div style={{ fontSize:'14px', fontWeight:'700', color:'#0a1f44', marginBottom:'14px' }}>Create New Group</div>
          <form onSubmit={submit} style={{ display:'flex', flexDirection:'column', gap:'12px' }}>
            <div className="dg-grid-2" style={{ display:'grid', gap:'12px' }}>
              <div>
                <label style={labelStyle}>Group Name</label>
                <input value={form.group_name} onChange={e => setForm({...form, group_name:e.target.value})} style={inputStyle} placeholder="e.g. Group Alpha" required />
              </div>
              {isSchoolAdmin(user) && institutes.length > 0 && (
                <div>
                  <label style={labelStyle}>Institute <span style={{ color:'#cbd5e1', textTransform:'none', fontWeight:'400' }}>(capstone or thesis)</span></label>
                  <select value={form.institute_id ?? ''} onChange={e => setForm({ ...form, institute_id: e.target.value === '' ? null : Number(e.target.value) })} style={inputStyle}>
                    <option value="">No institute (capstone)</option>
                    {institutes.map(i => <option key={i.id} value={i.id}>{i.name} · {RESEARCH_LABEL[i.research_type]}</option>)}
                  </select>
                </div>
              )}
              <div>
                <label style={labelStyle}>Academic Year</label>
                {years.length > 0 ? (
                  <select value={form.batch} onChange={e => pickYear(e.target.value)} style={inputStyle} required>
                    <option value="">Select academic year...</option>
                    {years.map(y => <option key={y} value={y}>A.Y. {y.replace('-', '–')}</option>)}
                  </select>
                ) : (
                  <input value={form.batch} onChange={e => setForm({...form, batch:e.target.value})} style={inputStyle} placeholder="e.g. 2025–2026" />
                )}
              </div>
            </div>
            {years.length > 0 ? (
              <div>
                <label style={labelStyle}>Semester / Term</label>
                <select value={form.academic_term_id} onChange={e => setForm({...form, academic_term_id:e.target.value})} style={inputStyle} required disabled={!form.batch}>
                  <option value="">{form.batch ? 'Select term...' : 'Choose the academic year first'}</option>
                  {terms.filter(t => t.academic_year === form.batch).map(t => (
                    <option key={t.id} value={t.id}>{t.name}{t.id === currentTerm?.id ? ' (current)' : ''}</option>
                  ))}
                </select>
              </div>
            ) : (
              <div style={{ fontSize:'11px', color:'#94a3b8', marginTop:'-6px' }}>
                The administrator hasn't set the academic calendar yet, so the semester can't be picked here.
              </div>
            )}
            <div>
              <label style={labelStyle}>Course / Section</label>
              <div style={{ ...inputStyle, background:'#f1f5f9', color: derivedSection ? '#0a1f44' : '#94a3b8' }}>
                {derivedSection || 'Taken from the members you select below'}
              </div>
              {Object.keys(sectionCounts).length > 1 && (
                <div style={{ fontSize:'11px', color:'#b45309', marginTop:'4px' }}>
                  <Icon name="alert" /> Selected students are from different sections ({Object.keys(sectionCounts).join(', ')}). The group will use {derivedSection}.
                </div>
              )}
            </div>
            <div>
              <label style={labelStyle}>Assign Adviser</label>
              <select value={form.adviser_id} onChange={e => setForm({...form, adviser_id:e.target.value})} style={inputStyle}>
                <option value="">Select adviser (can be assigned later)...</option>
                {advisers.map(a => <option key={a.id} value={a.id}>{a.name} — {a.groups_count || 0} group{a.groups_count === 1 ? '' : 's'}</option>)}
              </select>
            </div>
            <div>
              <label style={labelStyle}>Select Members <span style={{ color:'#cbd5e1', textTransform:'none', fontWeight:'400' }}>(3–4 students — type a name to add)</span></label>
              {/* Selected members as chips (like tagging people in a post):
                  × removes, clicking the name makes them the leader (★). */}
              {form.members.length > 0 && (
                <div style={{ display:'flex', flexWrap:'wrap', gap:'6px', marginBottom:'8px' }}>
                  {form.members.map(id => {
                    const s = students.find(st => String(st.id) === id)
                    if (!s) return null
                    const isLeader = String(form.leader_id) === id
                    return (
                      <span key={id} style={{
                        display:'inline-flex', alignItems:'center', gap:'6px', maxWidth:'100%',
                        padding:'3px 4px 3px 3px', borderRadius:'20px',
                        background: isLeader ? '#fef3c7' : '#dbeafe',
                        border: `1px solid ${isLeader ? '#fcd34d' : '#bfdbfe'}`,
                      }}>
                        <span style={{ width:'22px', height:'22px', borderRadius:'50%', flexShrink:0, display:'flex', alignItems:'center', justifyContent:'center', fontSize:'9px', fontWeight:'700', background: isLeader ? '#f59e0b' : '#1d4ed8', color:'#fff' }}>
                          {isLeader ? '★' : initials(s.name)}
                        </span>
                        <button type="button" onClick={() => setForm(f => ({ ...f, leader_id: String(s.id) }))}
                          title={isLeader ? 'Group leader' : 'Make group leader'}
                          style={{ border:'none', background:'none', padding:0, cursor:'pointer', fontSize:'12px', fontWeight:'600', color: isLeader ? '#92400e' : '#1e3a8a', whiteSpace:'nowrap', overflow:'hidden', textOverflow:'ellipsis', fontFamily:'inherit' }}>
                          {s.name}{isLeader && <span style={{ fontWeight:'700' }}> · Leader</span>}
                        </button>
                        <button type="button" onClick={() => toggleMember(s.id)} aria-label={`Remove ${s.name}`}
                          style={{ width:'18px', height:'18px', borderRadius:'50%', border:'none', flexShrink:0, background:'rgba(15,23,42,0.08)', color:'#475569', cursor:'pointer', fontSize:'12px', lineHeight:1, display:'flex', alignItems:'center', justifyContent:'center', padding:0 }}>
                          ×
                        </button>
                      </span>
                    )
                  })}
                </div>
              )}
              {/* Type to find a student (like tagging someone): no full list on
                  screen; only students without a group are suggested. */}
              {(() => {
                const q = memberSearch.trim().toLowerCase()
                const free = students.filter(s => !groupedStudents.includes(String(s.id)) && !form.members.includes(String(s.id)))
                const hits = q ? free.filter(s => [s.name, s.student_id, s.email].some(v => v?.toLowerCase().includes(q))) : []
                const takenHit = q && hits.length === 0 && students.find(s => groupedStudents.includes(String(s.id)) && s.name?.toLowerCase().includes(q))
                return (
                  <div style={{ position:'relative' }}>
                    <input value={memberSearch} onChange={e => setMemberSearch(e.target.value)} style={inputStyle} aria-label="Find a student to add"
                      placeholder={form.members.length ? 'Type another name or student ID...' : 'Type a name or student ID to add a member...'} />
                    {q && (
                      <div role="listbox" aria-label="Matching students" style={{ border:'1.5px solid #e2e8f0', borderRadius:'8px', marginTop:'4px', overflow:'hidden', background:'#fff' }}>
                        {hits.length === 0 ? (
                          <div style={{ padding:'10px 12px', fontSize:'12px', color:'#94a3b8' }}>
                            {takenHit ? `${takenHit.name} is already in a group.` : `No student without a group matches "${memberSearch.trim()}".`}
                          </div>
                        ) : hits.slice(0, 8).map(s => (
                          <button key={s.id} type="button" role="option" aria-selected="false"
                            onClick={() => { toggleMember(s.id); setMemberSearch('') }}
                            style={{ display:'flex', width:'100%', alignItems:'center', gap:'10px', padding:'8px 12px', border:'none', borderBottom:'1px solid #f8fafc', background:'#fff', cursor:'pointer', textAlign:'left', fontFamily:'inherit' }}
                            onMouseOver={e => { e.currentTarget.style.background = '#eff6ff' }} onMouseOut={e => { e.currentTarget.style.background = '#fff' }}>
                            <span style={{ width:'24px', height:'24px', borderRadius:'50%', background:'#dbeafe', color:'#1d4ed8', fontSize:'9px', fontWeight:'700', display:'flex', alignItems:'center', justifyContent:'center', flexShrink:0 }}>{initials(s.name)}</span>
                            <span style={{ flex:1, minWidth:0 }}>
                              <span style={{ display:'block', fontSize:'13px', fontWeight:'500', color:'#0a1f44' }}>{s.name}</span>
                              <span style={{ display:'block', fontSize:'11px', color:'#94a3b8' }}>{[s.student_id || s.email, s.section].filter(Boolean).join(' · ')}</span>
                            </span>
                            <span style={{ fontSize:'11px', color:'#1d4ed8', fontWeight:'700' }}>+ Add</span>
                          </button>
                        ))}
                        {hits.length > 8 && <div style={{ padding:'6px 12px', fontSize:'11px', color:'#94a3b8' }}>{hits.length - 8} more — keep typing to narrow it down.</div>}
                      </div>
                    )}
                    {!q && <div style={{ fontSize:'11px', color:'#94a3b8', marginTop:'4px' }}>{free.length} student{free.length === 1 ? '' : 's'} without a group yet.</div>}
                  </div>
                )
              })()}
              <div style={{ fontSize:'11px', color:'#94a3b8', marginTop:'4px' }}>
                {form.members.length} selected{form.members.length > 0 && !form.leader_id ? ' · click a name above to make them the leader' : ''}
              </div>
            </div>
            {form.members.length > 0 && (
              <div>
                <label style={labelStyle}>Select Group Leader</label>
                <select value={form.leader_id} onChange={e => setForm({...form, leader_id:e.target.value})} style={inputStyle} required>
                  <option value="">Choose leader from selected members...</option>
                  {students.filter(s => form.members.includes(String(s.id))).map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
                </select>
              </div>
            )}
            <button type="submit" disabled={saving} style={{ padding:'10px', borderRadius:'8px', border:'none', background: saving?'#cbd5e1':'linear-gradient(135deg,#0a1f44,#1040a0)', color:'#fff', fontSize:'13px', fontWeight:'600', cursor: saving?'not-allowed':'pointer' }}>
              {saving ? 'Creating...' : 'Create Group'}
            </button>
          </form>
        </div>
      )}

      {loading ? (
        <SkeletonCards count={4} label="Loading groups" />
      ) : groups.length === 0 ? (
        <div style={{ background:'#fff', borderRadius:'14px', border:'1px solid #e8ecf2', padding:'48px', textAlign:'center', color:'#94a3b8', fontSize:'13px' }}>
          {user?.role === 'instructor' ? 'No groups yet. Click "+ Create Group" to start.' : 'You are not assigned to any group yet.'}
        </div>
      ) : (
        <div>
          {/* Filters: find a group by its adviser or by who sits on its panel. */}
          {(() => {
            const panelPeople = Object.values(Object.fromEntries(groups.flatMap(g => (g.panel || []).filter(p => p.user).map(p => [p.user_id, p.user]))))
              .sort((a, b) => a.name.localeCompare(b.name))
            const sel = { border:'1.5px solid #e2e8f0', borderRadius:'8px', padding:'8px 12px', fontSize:'13px', outline:'none', background:'#f8fafc', fontFamily:'inherit', minWidth:0, flex:'1 1 180px' }
            const active = filterAdviser || filterPanel || groupSearch.trim()
            return groups.length > 1 && (
              <div style={{ display:'flex', gap:'8px', marginBottom:'14px', flexWrap:'wrap', alignItems:'center' }}>
                <input type="search" value={groupSearch} onChange={e => setGroupSearch(e.target.value)} aria-label="Search groups"
                  placeholder="Search group, member or section..." style={{ ...sel, background:'#fff', flex:'2 1 220px' }} />
                {advisers.length > 0 && <select value={filterAdviser} onChange={e => setFilterAdviser(e.target.value)} aria-label="Filter by adviser" style={sel}>
                  <option value="">Any adviser</option>
                  {advisers.map(a => <option key={a.id} value={a.id}>Adviser: {a.name} ({a.groups_count || 0})</option>)}
                  <option value="none">No adviser assigned</option>
                </select>}
                <select value={filterPanel} onChange={e => setFilterPanel(e.target.value)} aria-label="Filter by panel member" style={sel}>
                  <option value="">Any panel member</option>
                  {panelPeople.map(u => <option key={u.id} value={u.id}>Panel: {u.name} ({groups.filter(g => (g.panel || []).some(p => String(p.user_id) === String(u.id))).length})</option>)}
                  <option value="none">No panel assigned yet</option>
                </select>
                {active && (
                  <button type="button" onClick={() => { setFilterAdviser(''); setFilterPanel(''); setGroupSearch('') }} style={{ fontSize:'12px', padding:'8px 12px', border:'1.5px solid #e2e8f0', borderRadius:'8px', background:'#fff', cursor:'pointer', color:'#64748b', fontFamily:'inherit' }}>Clear filters</button>
                )}
              </div>
            )
          })()}
          {(() => {
            const q = groupSearch.trim().toLowerCase()
            const shown = groups.filter(g => {
              if (filterAdviser === 'none' ? g.adviser_id : filterAdviser && String(g.adviser_id) !== String(filterAdviser)) return false
              if (filterPanel === 'none' ? (g.panel || []).length > 0 : filterPanel && !(g.panel || []).some(p => String(p.user_id) === String(filterPanel))) return false
              if (q && ![g.group_name, g.section, g.batch, g.adviser?.name, ...(g.members || []).map(m => m.user?.name), ...(g.panel || []).map(p => p.user?.name)]
                .filter(Boolean).join(' ').toLowerCase().includes(q)) return false
              return true
            })
            return (
          <>
          {(filterAdviser || filterPanel || q) && (
            <div style={{ fontSize:'12px', color:'#64748b', marginBottom:'8px' }}>Showing {shown.length} of {groups.length} groups.</div>
          )}
          {shown.length === 0 && (
            <div style={{ background:'#fff', borderRadius:'14px', border:'1px solid #e8ecf2', padding:'32px', textAlign:'center', color:'#94a3b8', fontSize:'13px' }}>No groups match these filters.</div>
          )}
          <div style={{ display:'grid', gridTemplateColumns:'minmax(0, 1fr)', gap:'10px' }}>
            {shown.map(g => (
              <div key={g.id} onClick={() => setSelectedGroup(g)} style={{ background:'#fff', borderRadius:'14px', border:'1px solid #e8ecf2', padding:'16px 18px', cursor:'pointer', transition:'border-color 0.15s' }}
                onMouseOver={e => e.currentTarget.style.borderColor='#1d4ed8'}
                onMouseOut={e => e.currentTarget.style.borderColor='#e8ecf2'}>
                <div style={{ display:'flex', justifyContent:'space-between', alignItems:'flex-start', marginBottom:'10px' }}>
                  <div>
                    <div style={{ fontSize:'14px', fontWeight:'700', color:'#0a1f44', marginBottom:'6px' }}>{g.group_name}</div>
                    <div style={{ display:'flex', gap:'5px', flexWrap:'wrap' }}>
                      {g.instructor && <span style={{ fontSize:'11px', background:'#dbeafe', color:'#1e40af', padding:'2px 8px', borderRadius:'20px', fontWeight:'600' }}><Icon name="clipboard" /> {g.instructor.name}</span>}
                      {g.adviser
                        ? <span style={{ fontSize:'11px', background:'#d1fae5', color:'#065f46', padding:'2px 8px', borderRadius:'20px', fontWeight:'600' }}><Icon name="user" /> {g.adviser.name}</span>
                        : <span style={{ fontSize:'11px', background:'#fef3c7', color:'#92400e', padding:'2px 8px', borderRadius:'20px', fontWeight:'600' }}>No adviser yet</span>}
                      {g.institute && <span title={g.institute.name} style={{ fontSize:'11px', background: g.research_type === 'thesis' ? '#fef3c7' : '#e0f2fe', color: g.research_type === 'thesis' ? '#92400e' : '#075985', padding:'2px 8px', borderRadius:'20px', fontWeight:'600' }}>{RESEARCH_LABEL[g.research_type]} · {g.institute.name}</span>}
                      {String(g.instructor_id) === String(user.id) && <span style={{ fontSize:'11px', background:'#ede9fe', color:'#6d28d9', padding:'2px 8px', borderRadius:'20px', fontWeight:'600' }}>You created this</span>}
                      {String(g.adviser_id) === String(user.id) && <span style={{ fontSize:'11px', background:'#ccfbf1', color:'#0f766e', padding:'2px 8px', borderRadius:'20px', fontWeight:'600' }}>You are adviser</span>}
                    </div>
                    <div style={{ fontSize:'11px', color:'#94a3b8', marginTop:'4px' }}>
                      {[g.section, g.batch, termName(g)].filter(Boolean).join(' · ') || 'No batch/section'} <StageBadge g={g} /> <RecommendedBadge group={g} />
                    </div>
                  </div>
                  <span style={{ fontSize:'11px', background:'#f8fafc', color:'#64748b', padding:'4px 10px', borderRadius:'20px', fontWeight:'600', flexShrink:0 }}>{g.members?.length || 0} members</span>
                </div>
                <div style={{ display:'flex', gap:'5px', flexWrap:'wrap' }}>
                  {g.members?.map(m => (
                    <div key={m.id} style={{ display:'flex', alignItems:'center', gap:'5px', background:'#f8fafc', borderRadius:'20px', padding:'3px 8px 3px 4px' }}>
                      <div style={{ width:'20px', height:'20px', borderRadius:'50%', background:'#dbeafe', color:'#1d4ed8', fontSize:'9px', display:'flex', alignItems:'center', justifyContent:'center', fontWeight:'700' }}>
                        {m.user?.name?.split(' ').map(x=>x[0]).join('').slice(0,2)}
                      </div>
                      <span style={{ fontSize:'11px', color:'#475569' }}>{m.user?.name?.split(' ')[0]}</span>
                      {!!m.is_leader && <span style={{ fontSize:'10px', color:'#6d28d9' }}>★</span>}
                    </div>
                  ))}
                </div>
                {/* Who sits on the group's defense panel (outline to final). */}
                <div style={{ fontSize:'11px', color:'#64748b', marginTop:'8px', display:'flex', gap:'4px 12px', flexWrap:'wrap' }}>
                  {(g.panel || []).length > 0
                    ? g.panel.map(p => <span key={p.role}><span style={{ color:'#94a3b8' }}>{PANEL_ROLE_LABEL[p.role] || p.role}:</span> <strong style={{ fontWeight:600, color:'#334155' }}>{p.user?.name || '—'}</strong></span>)
                    : <span style={{ color:'#94a3b8' }}>No defense panel assigned yet</span>}
                </div>
              </div>
            ))}
          </div>
          </>
            )
          })()}
        </div>
      )}
    </div>
  )
}

export default PageGroups

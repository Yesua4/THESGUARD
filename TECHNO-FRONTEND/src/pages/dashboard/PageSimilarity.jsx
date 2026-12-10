import { useEffect, useState } from 'react'
import api from '../../api/axios'
import { similarityBarColor as barColor, similarityScoreColor as scoreColor, similarityBadgeStyle, SIMILARITY_HIGH, SIMILARITY_MODERATE } from '../../utils/similarityColors'
import { useAuth } from '../../context/AuthContext'
import { useSchoolActivity } from '../../hooks/useSchoolActivity'
import SimilarityBreakdown from './SimilarityBreakdown'
import { SkeletonTable } from '../../components/Skeleton'
import { useToast } from '../../context/ToastContext'
import Icon from '../../components/Icon'

// Similarity Detection: the results of the proposals this user handles
// (panel recommendation: instructors can view similarity results), and a
// tool to check a new idea before it's submitted.
function PageSimilarity() {
  const { user } = useAuth()
  const showResults = user?.role !== 'student'
  const [tab, setTab] = useState(showResults ? 'results' : 'check')
  const tabs = [...(showResults ? [['results', 'Proposal results']] : []), ['check', 'Check a new idea']]
  return (
    <div>
      <div style={{ fontSize:'18px', fontWeight:'700', color:'#0a1f44', marginBottom:'12px' }}>Similarity Detection</div>
      {tabs.length > 1 && (
        <div role="tablist" aria-label="Similarity views" style={{ display:'flex', gap:'6px', marginBottom:'14px' }}>
          {tabs.map(([k, l]) => (
            <button key={k} role="tab" aria-selected={tab === k} type="button" onClick={() => setTab(k)} style={{
              fontSize:'12px', padding:'7px 14px', borderRadius:'8px', border:'none', cursor:'pointer', fontWeight:600, fontFamily:'inherit',
              background: tab === k ? 'linear-gradient(135deg,#0a1f44,#1040a0)' : '#fff', color: tab === k ? '#fff' : '#64748b',
              boxShadow: tab === k ? 'none' : 'inset 0 0 0 1.5px #e2e8f0',
            }}>{l}</button>
          ))}
        </div>
      )}
      {tab === 'results' ? <ProposalResults /> : <SimilarityCheckTool />}
    </div>
  )
}

const BANDS = [
  ['all', 'All', () => true],
  ['high', `Needs review (${SIMILARITY_HIGH}% and up)`, s => s >= SIMILARITY_HIGH],
  ['moderate', `Moderate (${SIMILARITY_MODERATE}–${SIMILARITY_HIGH - 1}%)`, s => s >= SIMILARITY_MODERATE && s < SIMILARITY_HIGH],
  ['low', `Low (under ${SIMILARITY_MODERATE}%)`, s => s < SIMILARITY_MODERATE],
]
const STATUS_LABEL = { pending: 'Pending approval', approved: 'Approved for title defense', rejected: 'Rejected' }

// Every proposal the user can see (same rules as All Projects), highest
// similarity first; click one for its full breakdown.
function ProposalResults() {
  const [projects, setProjects] = useState([])
  const [loading, setLoading] = useState(true)
  const [band, setBand] = useState('all')
  const [search, setSearch] = useState('')
  const [openId, setOpenId] = useState(null)

  const load = () => api.get('/projects')
    .then(res => setProjects(res.data.filter(p => p.group_id && p.status !== 'archived')))
    .catch(() => {}).finally(() => setLoading(false))
  useEffect(() => { load() }, [])
  useSchoolActivity(['projects'], load)

  const words = search.trim().toLowerCase().split(/\s+/).filter(Boolean)
  const hay = p => [p.title, p.group?.group_name, p.group?.section, p.adviser?.name, p.group?.adviser?.name].filter(Boolean).join(' ').toLowerCase()
  const score = p => Number(p.similarity_score ?? 0)
  const inBand = k => BANDS.find(b => b[0] === k)[2]
  const rows = projects.filter(p => inBand(band)(score(p)) && words.every(w => hay(p).includes(w))).sort((a, b) => score(b) - score(a))
  const count = k => projects.filter(p => inBand(k)(score(p))).length

  const inputStyle = { border:'1.5px solid #e2e8f0', borderRadius:'8px', padding:'9px 12px', fontSize:'13px', outline:'none', background:'#fff', fontFamily:'inherit', width:'100%', boxSizing:'border-box' }
  return (
    <div style={{ display:'flex', flexDirection:'column', gap:'12px' }}>
      <div style={{ fontSize:'13px', color:'#64748b' }}>
        Each proposal is compared with the archived projects when it's submitted. Proposals at {SIMILARITY_HIGH}% or more need review before approval.
      </div>
      <div style={{ display:'flex', gap:'6px', flexWrap:'wrap' }}>
        {BANDS.map(([k, l]) => (
          <button key={k} type="button" onClick={() => setBand(k)} aria-pressed={band === k} style={{
            fontSize:'12px', padding:'6px 12px', borderRadius:'20px', cursor:'pointer', fontWeight:600, fontFamily:'inherit',
            border:`1.5px solid ${band === k ? '#1d4ed8' : '#e2e8f0'}`, background: band === k ? '#eff6ff' : '#fff', color: band === k ? '#1d4ed8' : '#475569',
          }}>{l} ({count(k)})</button>
        ))}
      </div>
      <input type="search" value={search} onChange={e => setSearch(e.target.value)} aria-label="Search proposals" placeholder="Search by title, group, section or adviser..." style={inputStyle} />
      {loading ? <SkeletonTable rows={5} cols={4} label="Loading proposals" /> : rows.length === 0 ? (
        <div style={{ background:'#fff', borderRadius:'14px', border:'1px solid #e8ecf2', padding:'40px', textAlign:'center', color:'#94a3b8', fontSize:'13px' }}>
          {projects.length === 0 ? 'No proposals yet.' : 'No proposals match.'}
        </div>
      ) : (
        <div style={{ background:'#fff', borderRadius:'14px', border:'1px solid #e8ecf2', overflow:'hidden' }}>
          {rows.map((p, i) => (
            <div key={p.id} style={{ borderTop: i ? '1px solid #f1f5f9' : 'none' }}>
              <button type="button" onClick={() => setOpenId(openId === p.id ? null : p.id)} aria-expanded={openId === p.id}
                style={{ display:'flex', width:'100%', gap:'12px', alignItems:'center', padding:'12px 16px', border:'none', background: openId === p.id ? '#f8fafc' : 'transparent', cursor:'pointer', textAlign:'left', fontFamily:'inherit' }}>
                <span style={{ fontSize:'12px', fontWeight:800, padding:'4px 10px', borderRadius:'20px', flexShrink:0, minWidth:'48px', textAlign:'center', ...similarityBadgeStyle(score(p)) }}>{score(p)}%</span>
                <span style={{ flex:1, minWidth:0 }}>
                  <span style={{ display:'block', fontSize:'13px', fontWeight:600, color:'#0a1f44', lineHeight:1.4 }}>{p.title}</span>
                  <span style={{ display:'block', fontSize:'11px', color:'#94a3b8', marginTop:'2px' }}>
                    {p.group?.group_name}{p.group?.section ? ` · ${p.group.section}` : ''} · {STATUS_LABEL[p.title_status] || p.title_status}{p.is_final_title ? ' · Final title' : ''}
                  </span>
                </span>
                <span aria-hidden="true" style={{ color:'#94a3b8', fontSize:'12px' }}>{openId === p.id ? '▲' : '▼'}</span>
              </button>
              {openId === p.id && (
                <div style={{ padding:'4px 16px 16px' }}>
                  <SimilarityBreakdown projectId={p.id} overallScore={score(p)} />
                </div>
              )}
            </div>
          ))}
        </div>
      )}
    </div>
  )
}

function SimilarityCheckTool() {
  const { showToast } = useToast()
  const [title, setTitle]           = useState('')
  const [abstract, setAbstract]     = useState('')
  const [objectives, setObjectives] = useState('')
  const [result, setResult]         = useState(null)
  const [loading, setLoading]       = useState(false)

  const check = async () => {
    setLoading(true)
    try {
      const res = await api.post('/similarity/check', { title, abstract, objectives })
      setResult(res.data)
    } catch { showToast('Error running similarity check.') }
    finally { setLoading(false) }
  }

  const inputStyle = { border:'1.5px solid #e2e8f0', borderRadius:'8px', padding:'9px 12px', fontSize:'13px', outline:'none', background:'#f8fafc', fontFamily:'inherit', width:'100%', boxSizing:'border-box' }
  const labelStyle = { fontSize:'11px', fontWeight:'700', color:'#64748b', letterSpacing:'0.06em', textTransform:'uppercase', display:'block', marginBottom:'5px' }


  return (
    <div>
      <div className="dg-grid-2" style={{ display:'grid', gap:'14px' }}>

        {/* Input panel */}
        <div style={{ background:'#fff', borderRadius:'14px', border:'1px solid #e8ecf2', overflow:'hidden' }}>
          <div style={{ background:'linear-gradient(135deg,#0a1f44,#1040a0)', padding:'14px 18px' }}>
            <div style={{ fontSize:'13px', fontWeight:'700', color:'#fff' }}>Check Proposal</div>
            <div style={{ fontSize:'11px', color:'rgba(255,255,255,0.55)', marginTop:'2px' }}>Enter title, abstract, and objectives to check similarity</div>
          </div>
          <div style={{ padding:'18px', display:'flex', flexDirection:'column', gap:'12px' }}>
            <div>
              <label style={labelStyle}>Title</label>
              <input value={title} onChange={e => setTitle(e.target.value)} style={inputStyle} placeholder="Enter project title..." />
            </div>
            <div>
              <label style={labelStyle}>Project Description</label>
              <textarea value={abstract} onChange={e => setAbstract(e.target.value)} style={{ ...inputStyle, height:'90px', resize:'none' }} placeholder="Paste abstract..." />
            </div>
            <div>
              <label style={labelStyle}>Objectives</label>
              <textarea value={objectives} onChange={e => setObjectives(e.target.value)} style={{ ...inputStyle, height:'90px', resize:'none' }} placeholder="List objectives..." />
            </div>
            <button onClick={check} disabled={loading} style={{ padding:'11px', borderRadius:'8px', border:'none', background: loading?'#cbd5e1':'linear-gradient(135deg,#0a1f44,#1040a0)', color:'#fff', fontSize:'13px', fontWeight:'700', cursor:loading?'not-allowed':'pointer' }}>
              {loading ? 'Checking...' : 'Run Similarity Check'}
            </button>

            {result && (
              <div style={{ background:'#f8fafc', borderRadius:'10px', padding:'14px', border:'1px solid #e8ecf2' }}>
                <div style={{ display:'flex', alignItems:'center', gap:'10px', marginBottom:'12px' }}>
                  <div style={{ fontSize:'28px', fontWeight:'800', color:scoreColor(result.overall_score) }}>{result.overall_score}%</div>
                  <span style={{ fontSize:'11px', padding:'3px 10px', borderRadius:'20px', fontWeight:'700', ...similarityBadgeStyle(result.overall_score) }}>
                    {result.overall_score>=60?'High similarity':result.overall_score>=30?'Moderate':'Low similarity'}
                  </span>
                </div>
                {[['Title', result.title_score], ['Description', result.abstract_score], ['Objectives', result.objectives_score]].map(([l, v]) => (
                  <div key={l} style={{ display:'flex', alignItems:'center', gap:'10px', marginBottom:'7px' }}>
                    <span style={{ fontSize:'11px', color:'#94a3b8', width:'70px', flexShrink:0, fontWeight:'600' }}>{l}</span>
                    <div style={{ flex:1, height:'8px', background:'#e2e8f0', borderRadius:'8px', overflow:'hidden' }}>
                      <div style={{ height:'100%', borderRadius:'8px', background:barColor(v), width:`${v}%` }} />
                    </div>
                    <span style={{ fontSize:'12px', width:'32px', textAlign:'right', flexShrink:0, fontWeight:'700', color:scoreColor(v) }}>{v}%</span>
                  </div>
                ))}
              </div>
            )}
          </div>
        </div>

        {/* Info panel */}
        <div style={{ display:'flex', flexDirection:'column', gap:'12px' }}>
          <div style={{ background:'#fff', borderRadius:'14px', border:'1px solid #e8ecf2', overflow:'hidden' }}>
            <div style={{ padding:'14px 18px', borderBottom:'1px solid #f1f5f9' }}>
              <div style={{ fontSize:'13px', fontWeight:'700', color:'#0a1f44' }}>Similarity Thresholds</div>
            </div>
            <div style={{ padding:'14px 18px', display:'flex', flexDirection:'column', gap:'8px' }}>
              {[
                ['0 – 29%', 'Low — acceptable', '#d1fae5', '#065f46', '#059669'],
                ['30 – 59%', 'Moderate — review carefully', '#fef3c7', '#92400e', '#d97706'],
                ['60% +', 'High — flagged for review', '#fee2e2', '#9f1239', '#dc2626'],
              ].map(([range, label, bg, color, dot]) => (
                <div key={range} style={{ display:'flex', alignItems:'center', gap:'12px', padding:'12px 14px', background:bg, borderRadius:'10px' }}>
                  <div style={{ width:'10px', height:'10px', borderRadius:'50%', background:dot, flexShrink:0 }} />
                  <div>
                    <div style={{ fontSize:'13px', fontWeight:'700', color }}>{range}</div>
                    <div style={{ fontSize:'11px', color, opacity:0.8 }}>{label}</div>
                  </div>
                </div>
              ))}
            </div>
          </div>

          <div style={{ background:'#fff', borderRadius:'14px', border:'1px solid #e8ecf2', padding:'16px 18px' }}>
            <div style={{ fontSize:'13px', fontWeight:'700', color:'#0a1f44', marginBottom:'8px' }}>How It Works</div>
            {[
              [<Icon name="edit" />, 'Title check', 'Compares your title against all archived and active projects.'],
              [<Icon name="file" />, 'Description check', 'Compares the project description with past projects’ abstracts, by keywords and by meaning.'],
              [<Icon name="target" />, 'Objectives check', 'Matches the objectives against existing project goals.'],
            ].map(([icon, label, desc]) => (
              <div key={label} style={{ display:'flex', gap:'10px', marginBottom:'10px' }}>
                <div style={{ fontSize:'16px', flexShrink:0 }}>{icon}</div>
                <div>
                  <div style={{ fontSize:'12px', fontWeight:'700', color:'#0a1f44' }}>{label}</div>
                  <div style={{ fontSize:'11px', color:'#94a3b8', lineHeight:'1.5' }}>{desc}</div>
                </div>
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  )
}

export default PageSimilarity

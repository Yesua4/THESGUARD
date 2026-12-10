import { useState, useEffect } from 'react'
import { useAuth } from '../../context/AuthContext'
import api from '../../api/axios'
import { useSchoolActivity } from '../../hooks/useSchoolActivity'
import { useProjectsChannel } from '../../hooks/useProjectChannel'
import Icon from '../../components/Icon'
import { SkeletonCards } from '../../components/Skeleton'

const initials = name => (name || '?').split(' ').map(x => x[0]).join('').slice(0, 2)

function groupByProject(rows) {
  const blocks = new Map()
  for (const r of rows) {
    if (!blocks.has(r.project_id)) blocks.set(r.project_id, { project_id: r.project_id, project: r.project, group: r.group, total: r.project_total, rows: [] })
    blocks.get(r.project_id).rows.push(r)
  }
  return [...blocks.values()]
}

// Panel recommendation 26: say plainly how a share is worked out.
function HowComputed() {
  const [open, setOpen] = useState(false)
  return (
    <div style={{ marginBottom:'16px', background:'#f8fafc', border:'1px solid #e2e8f0', borderRadius:'10px', fontSize:'12px', color:'#475569' }}>
      <button type="button" onClick={() => setOpen(o => !o)} aria-expanded={open}
        style={{ width:'100%', textAlign:'left', background:'none', border:'none', padding:'10px 12px', fontSize:'12px', fontWeight:'700', color:'#1d4ed8', cursor:'pointer' }}>
        {open ? '▾' : '▸'} How is a student's share computed?
      </button>
      {open && (
        <div style={{ padding:'0 12px 12px', lineHeight:1.6 }}>
          <div>ThesisGuard logs an activity each time a student:</div>
          <ul style={{ margin:'4px 0 8px', paddingLeft:'18px' }}>
            <li>submits a proposal or chooses the final title,</li>
            <li>uploads a new document version or edits a document,</li>
            <li>writes a comment on a document,</li>
            <li>finishes a task or a checklist item,</li>
            <li>marks a panel recommendation as addressed.</li>
          </ul>
          <div style={{ background:'#fff', border:'1px solid #e2e8f0', borderRadius:'8px', padding:'8px 10px', fontWeight:'600', color:'#0a1f44' }}>
            Share = the student's activities ÷ all students' activities in the same project × 100
          </div>
          <div style={{ marginTop:'8px' }}>
            Each activity counts once. Shares in a project add up to 100%. Advisers', instructors' and panelists'
            actions are not counted. A count shows how active a student is in the system, not the quality of
            the work, so read it together with the adviser's own assessment.
          </div>
        </div>
      )}
    </div>
  )
}

function PageContributions() {
  const { user } = useAuth()
  const [data, setData]                 = useState(null)
  const [projects, setProjects]         = useState([])
  const [selectedProject, setSelected] = useState('')
  const [projectSearch, setProjectSearch] = useState('')
  const [loading, setLoading]           = useState(true)
  const [githubData, setGithubData] = useState(null)
  const [githubLoading, setGithubLoading] = useState(false)

  const colors = ['#1d4ed8','#0891b2','#059669','#d97706','#dc2626']
  const labelOf = action => data?.action_labels?.[action] || action.replace(/_/g, ' ').replace(/^./, c => c.toUpperCase())
  // Header per project only when more than one project is on screen.
  const showProjectHeaders = new Set((data?.analytics || []).map(a => a.project_id)).size > 1

  const load = (pid='', silent=false) => {
    if (!silent) setLoading(true)
    api.get(pid ? `/contributions/${pid}` : '/contributions')
      .then(res => setData(res.data))
      .finally(() => setLoading(false))
  }

  useEffect(() => {
    load()
    if (['admin','adviser','instructor'].includes(user?.role))
      api.get('/projects').then(res => setProjects(res.data))
  }, [])

  // Live updates: a contribution log entry is a side effect of other
  // actions that already broadcast (a document edit, an evaluation, a
  // scheduled defense) -- refetch whichever project is currently selected
  // when any of them fire on a project this list knows about. Staff-only:
  // students don't get a `projects` list here, and the student contribution
  // response doesn't expose project ids to subscribe to.
  useProjectsChannel(projects.map(p => p.id), () => load(selectedProject, true))
  // Live: new tasks/contribution entries and new projects, school-wide.
  useSchoolActivity(['contributions', 'tasks', 'projects'], () => {
    load(selectedProject, true)
    if (['admin','adviser','instructor'].includes(user?.role))
      api.get('/projects').then(res => setProjects(res.data))
  })
  
  const fetchGithub = async (repoUrl) => {
  setGithubLoading(true)
  try {
    const match = repoUrl.match(/github\.com\/([^\/]+)\/([^\/]+)/)
    if (!match) return
    const [, owner, repo] = match
    const repoClean = repo.replace(/\.git$/, '')
    const res = await fetch(`https://api.github.com/repos/${owner}/${repoClean}/contributors`)
    if (!res.ok) throw new Error('Not found')
    const contributors = await res.json()
    setGithubData({ owner, repo: repoClean, contributors, url: repoUrl })
  } catch {
    setGithubData({ error: true, url: repoUrl })
  } finally { setGithubLoading(false) }
}

  return (
    <div>
      <div style={{ display:'flex', justifyContent:'space-between', alignItems:'center', flexWrap:'wrap', gap:'10px', marginBottom:'16px' }}>
        <div style={{ fontSize:'18px', fontWeight:'700', color:'#0a1f44' }}>
          {user?.role === 'student' ? 'My Contributions' : 'Contribution Analytics'}
        </div>
        {['admin','adviser','instructor'].includes(user?.role) && (
          <div style={{ display:'flex', gap:'8px', flexWrap:'wrap', flex:'1 1 260px', justifyContent:'flex-end', minWidth:0 }}>
            <input
              value={projectSearch}
              onChange={e => setProjectSearch(e.target.value)}
              placeholder="Search projects..."
              style={{ border:'1.5px solid #e2e8f0', borderRadius:'8px', padding:'8px 12px', fontSize:'13px', outline:'none', background:'#f8fafc', flex:'1 1 140px', minWidth:0, maxWidth:'220px' }}
            />
            <select value={selectedProject} onChange={e => {
            setSelected(e.target.value)
            load(e.target.value)
            const proj = projects.find(p => String(p.id) === e.target.value)
            if (proj?.github_url) fetchGithub(proj.github_url)
            else setGithubData(null)
          }}
              style={{ border:'1.5px solid #e2e8f0', borderRadius:'8px', padding:'8px 12px', fontSize:'13px', outline:'none', background:'#f8fafc', flex:'1 1 160px', minWidth:0, maxWidth:'260px' }}>
              <option value="">All projects</option>
              {projects
                .filter(p => p.title?.toLowerCase().includes(projectSearch.toLowerCase()))
                // Two different groups can submit the same title (the similarity
                // checker flags it, but both records still exist) -- append the
                // group name so entries that look identical in the list are
                // actually distinguishable before/after picking one.
                .map(p => (
                  <option key={p.id} value={p.id}>
                    {p.title}{p.group?.group_name ? ` — ${p.group.group_name}` : ''}
                  </option>
                ))}
            </select>
          </div>
        )}
      </div>

      {loading ? (
        <SkeletonCards count={4} columns={2} label="Loading contributions" />
      ) : !data || data.analytics.length === 0 ? (
        <div style={{ background:'#fff', borderRadius:'14px', border:'1px solid #e8ecf2', padding:'48px', textAlign:'center', color:'#94a3b8', fontSize:'13px' }}>
          No student contributions yet. Activities are logged automatically when students upload or edit documents, finish tasks, and address panel recommendations.
        </div>
      ) : (
        <div className="dg-grid-2" style={{ display:'grid', gap:'14px' }}>
          {/* Breakdown, one block per project */}
          <div style={{ background:'#fff', borderRadius:'14px', border:'1px solid #e8ecf2', overflow:'hidden' }}>
            <div style={{ background:'linear-gradient(135deg,#0a1f44,#1040a0)', padding:'14px 18px' }}>
              <div style={{ fontSize:'13px', fontWeight:'700', color:'#fff' }}>Contribution Breakdown (students only)</div>
            </div>
            <div style={{ padding:'18px' }}>
              <HowComputed />
              {groupByProject(data.analytics).map(block => (
                <div key={block.project_id} style={{ marginBottom:'18px' }}>
                  {showProjectHeaders && (
                    <div style={{ fontSize:'12px', fontWeight:'700', color:'#475569', margin:'0 0 10px', paddingBottom:'6px', borderBottom:'1px solid #f1f5f9' }}>
                      {block.project}{block.group ? ` — ${block.group}` : ''}
                      <span style={{ fontWeight:'500', color:'#94a3b8' }}> · {block.total} student activities</span>
                    </div>
                  )}
                  {block.rows.map((a, i) => (
                    <div key={a.user_id} style={{ marginBottom:'14px' }}>
                      <div style={{ display:'flex', alignItems:'center', gap:'10px', marginBottom:'6px' }}>
                        <div style={{ width:'28px', height:'28px', borderRadius:'50%', display:'flex', alignItems:'center', justifyContent:'center', fontSize:'10px', fontWeight:'700', color:'#fff', flexShrink:0, background:colors[i%colors.length] }}>
                          {initials(a.name)}
                        </div>
                        <span style={{ fontSize:'13px', fontWeight:'600', color:'#0a1f44', flex:1, minWidth:0 }}>{a.name}</span>
                        <span style={{ fontSize:'14px', fontWeight:'800', color:colors[i%colors.length] }}>{a.percentage}%</span>
                      </div>
                      <div style={{ display:'flex', alignItems:'center', gap:'8px' }}>
                        <div style={{ flex:1, height:'8px', background:'#f1f5f9', borderRadius:'8px', overflow:'hidden' }}>
                          <div style={{ height:'100%', borderRadius:'8px', background:colors[i%colors.length], width:`${a.percentage}%`, transition:'width 0.5s ease' }} />
                        </div>
                        <span style={{ fontSize:'11px', color:'#94a3b8', flexShrink:0 }}>
                          {a.count} of {a.project_total}
                        </span>
                      </div>
                      {a.count > 0 ? (
                        <div style={{ display:'flex', flexWrap:'wrap', gap:'4px', marginTop:'6px' }}>
                          {Object.entries(a.by_action || {}).map(([action, n]) => (
                            <span key={action} style={{ fontSize:'10.5px', color:'#475569', background:'#f1f5f9', borderRadius:'999px', padding:'2px 8px' }}>
                              {labelOf(action)} × {n}
                            </span>
                          ))}
                        </div>
                      ) : (
                        <div style={{ fontSize:'11px', color:'#d97706', marginTop:'4px' }}>No recorded activity yet</div>
                      )}
                    </div>
                  ))}
                </div>
              ))}
            </div>
          </div>

          {/* Activity log */}
          <div style={{ background:'#fff', borderRadius:'14px', border:'1px solid #e8ecf2', overflow:'hidden' }}>
            <div style={{ background:'linear-gradient(135deg,#0a1f44,#1040a0)', padding:'14px 18px' }}>
              <div style={{ fontSize:'13px', fontWeight:'700', color:'#fff' }}>Activity Log</div>
            </div>
            <div style={{ padding:'14px' }}>
              {data.activities.length === 0 ? (
                <div style={{ textAlign:'center', padding:'24px 0', color:'#94a3b8', fontSize:'13px' }}>No activities yet.</div>
              ) : (
                <div style={{ display:'flex', flexDirection:'column' }}>
                  {data.activities.map((a, i) => (
                    <div key={i} style={{ display:'flex', gap:'10px', padding:'10px 0', borderBottom:'1px solid #f8fafc' }}>
                      <div style={{ width:'26px', height:'26px', borderRadius:'50%', display:'flex', alignItems:'center', justifyContent:'center', fontSize:'10px', fontWeight:'700', color:'#fff', flexShrink:0, marginTop:'1px', background:colors[i%colors.length] }}>
                        {initials(a.name)}
                      </div>
                      <div style={{ flex:1, minWidth:0 }}>
                        <div style={{ fontSize:'13px', fontWeight:'600', color:'#0a1f44' }}>{a.name}</div>
                        <div style={{ fontSize:'11px', color:'#64748b', marginTop:'1px' }}>{a.label || a.action} — {a.description}</div>
                      </div>
                      <div style={{ fontSize:'11px', color:'#94a3b8', flexShrink:0, whiteSpace:'nowrap' }}>{a.date}</div>
                    </div>
                  ))}
                </div>
              )}
            </div>
          </div>
        </div>
      )}
      {/* GitHub Contributions */}
      {(githubData || githubLoading) && (
        <div style={{ marginTop:'14px', background:'#fff', borderRadius:'14px', border:'1px solid #e8ecf2', overflow:'hidden' }}>
          <div style={{ background:'linear-gradient(135deg,#24292e,#404448)', padding:'14px 18px', display:'flex', alignItems:'center', gap:'10px' }}>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="white"><path d="M12 0C5.37 0 0 5.37 0 12c0 5.31 3.435 9.795 8.205 11.385.6.105.825-.255.825-.57 0-.285-.015-1.23-.015-2.235-3.015.555-3.795-.735-4.035-1.41-.135-.345-.72-1.41-1.23-1.695-.42-.225-1.02-.78-.015-.795.945-.015 1.62.87 1.845 1.23 1.08 1.815 2.805 1.305 3.495.99.105-.78.42-1.305.765-1.605-2.67-.3-5.46-1.335-5.46-5.925 0-1.305.465-2.385 1.23-3.225-.12-.3-.54-1.53.12-3.18 0 0 1.005-.315 3.3 1.23.96-.27 1.98-.405 3-.405s2.04.135 3 .405c2.295-1.56 3.3-1.23 3.3-1.23.66 1.65.24 2.88.12 3.18.765.84 1.23 1.905 1.23 3.225 0 4.605-2.805 5.625-5.475 5.925.435.375.81 1.095.81 2.22 0 1.605-.015 2.895-.015 3.3 0 .315.225.69.825.57A12.02 12.02 0 0 0 24 12c0-6.63-5.37-12-12-12z"/></svg>
            <div style={{ fontSize:'13px', fontWeight:'700', color:'#fff' }}>GitHub Contributions</div>
            {githubData?.url && (
              <a href={githubData.url} target="_blank" rel="noreferrer" style={{ marginLeft:'auto', fontSize:'11px', color:'rgba(255,255,255,0.6)', textDecoration:'none', fontWeight:'600' }}>
                View Repo →
              </a>
            )}
          </div>
          <div style={{ padding:'16px 18px' }}>
            {githubLoading && <div style={{ fontSize:'13px', color:'#94a3b8' }}>Loading GitHub data...</div>}
            {githubData?.error && (
              <div style={{ fontSize:'13px', color:'#d97706' }}><Icon name="alert" /> Could not load GitHub data. Make sure the repo is public.</div>
            )}
            {githubData?.contributors && (
              <div style={{ display:'flex', flexDirection:'column', gap:'10px' }}>
                {githubData.contributors.map((c, i) => (
                  <div key={c.login} style={{ display:'flex', alignItems:'center', gap:'12px' }}>
                    <img src={c.avatar_url} alt={c.login} style={{ width:'32px', height:'32px', borderRadius:'50%', flexShrink:0 }} />
                    <div style={{ flex:1 }}>
                      <div style={{ display:'flex', justifyContent:'space-between', alignItems:'center', marginBottom:'4px' }}>
                        <a href={c.html_url} target="_blank" rel="noreferrer" style={{ fontSize:'13px', fontWeight:'600', color:'#0a1f44', textDecoration:'none' }}>{c.login}</a>
                        <span style={{ fontSize:'12px', fontWeight:'700', color:'#1d4ed8' }}>{c.contributions} commits</span>
                      </div>
                      <div style={{ height:'6px', background:'#f1f5f9', borderRadius:'6px', overflow:'hidden' }}>
                        <div style={{ height:'100%', borderRadius:'6px', background:'linear-gradient(90deg,#24292e,#1d4ed8)', width:`${Math.round((c.contributions / githubData.contributors[0].contributions) * 100)}%` }} />
                      </div>
                    </div>
                  </div>
                ))}
              </div>
            )}
          </div>
        </div>
      )}
    </div>
  )
}

export default PageContributions

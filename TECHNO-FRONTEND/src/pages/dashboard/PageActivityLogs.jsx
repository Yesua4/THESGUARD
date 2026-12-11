import { useCallback, useEffect, useRef, useState } from 'react'
import api from '../../api/axios'
import echo from '../../echo'
import { useToast } from '../../context/ToastContext'
import { SkeletonCards } from '../../components/Skeleton'

// Activity Logs (audit trail). Admins only. Read-only: entries can be
// searched, filtered, exported and checked for tampering, never edited.
// New entries appear live (School.{id}.audit broadcast -> refetch).

const EMPTY = { q: '', module: '', action: '', role: '', status: '', date_from: '', date_to: '' }

const STATUS_STYLE = {
  success: { background: '#dcfce7', color: '#166534' },
  failed:  { background: '#fee2e2', color: '#991b1b' },
  warning: { background: '#fef3c7', color: '#92400e' },
}

const label = s => (s || '').replace(/_/g, ' ').replace(/^\w/, c => c.toUpperCase())

const fmt = iso => iso
  ? new Date(iso.replace(' ', 'T')).toLocaleString('en-PH', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit', second: '2-digit' })
  : '—'

const inputStyle = { padding: '8px 10px', border: '1.5px solid #e2e8f0', borderRadius: '8px', fontSize: '12px', background: '#fff', color: '#0a1f44', minWidth: 0 }

export default function PageActivityLogs({ user }) {
  const { showToast } = useToast()
  const [filters, setFilters] = useState(EMPTY)
  const [applied, setApplied] = useState(EMPTY)
  const [page, setPage] = useState(1)
  const [result, setResult] = useState({ data: [], total: 0, last_page: 1 })
  const [options, setOptions] = useState({ modules: [], actions: [], roles: [], statuses: [] })
  const [loading, setLoading] = useState(true)
  const [open, setOpen] = useState(null)
  const [newCount, setNewCount] = useState(0)
  const [integrity, setIntegrity] = useState(null)
  const [checking, setChecking] = useState(false)
  const pageRef = useRef(page)
  pageRef.current = page

  const params = useCallback(() => {
    const p = {}
    Object.entries(applied).forEach(([k, v]) => { if (v) p[k] = v })
    return p
  }, [applied])

  const load = useCallback(async (quiet = false) => {
    if (!quiet) setLoading(true)
    try {
      const res = await api.get('/activity-logs', { params: { ...params(), page } })
      setResult(res.data)
      setNewCount(0)
    } catch (err) {
      showToast(err.response?.data?.message || 'Could not load the activity logs.')
    } finally {
      setLoading(false)
    }
  }, [params, page, showToast])

  const loadOptions = useCallback(() => {
    api.get('/activity-logs/options').then(res => setOptions(res.data)).catch(() => {})
  }, [])

  useEffect(() => { load() }, [load])
  useEffect(() => { loadOptions() }, [loadOptions])

  // Live: a new entry was logged. On page 1 it simply appears; on later
  // pages a banner offers to jump back to the newest entries.
  useEffect(() => {
    const schoolId = user?.school_id
    if (!schoolId) return
    const name = `School.${schoolId}.audit`
    const onLogged = () => {
      if (pageRef.current === 1) load(true)
      else setNewCount(n => n + 1)
      loadOptions()
    }
    echo.private(name).listen('.activity.logged', onLogged)
    return () => echo.private(name).stopListening('.activity.logged', onLogged)
  }, [user?.school_id, load, loadOptions])

  const apply = e => {
    e?.preventDefault()
    setPage(1)
    setApplied(filters)
  }
  const clear = () => { setFilters(EMPTY); setApplied(EMPTY); setPage(1) }
  const set = (k, v) => setFilters(f => ({ ...f, [k]: v }))

  const exportCsv = async () => {
    try {
      const res = await api.get('/activity-logs/export', { params: params(), responseType: 'blob' })
      const url = URL.createObjectURL(res.data)
      const a = document.createElement('a')
      a.href = url
      a.download = `thesisguard-activity-logs-${new Date().toISOString().slice(0, 10)}.csv`
      a.click()
      URL.revokeObjectURL(url)
    } catch {
      showToast('Could not export the activity logs.')
    }
  }

  const verify = async () => {
    setChecking(true)
    try {
      const res = await api.get('/activity-logs/verify')
      setIntegrity(res.data)
    } catch (err) {
      showToast(err.response?.data?.message || 'Could not check the activity logs.')
    } finally {
      setChecking(false)
    }
  }

  const btn = (primary = false) => ({
    padding: '8px 14px', borderRadius: '8px', fontSize: '12px', fontWeight: 700, cursor: 'pointer',
    border: primary ? 'none' : '1.5px solid #e2e8f0',
    background: primary ? 'linear-gradient(135deg,#0a1f44,#1040a0)' : '#fff',
    color: primary ? '#fff' : '#0a1f44',
  })

  const select = (key, list, all) => (
    <select value={filters[key]} onChange={e => set(key, e.target.value)} style={inputStyle} aria-label={all}>
      <option value="">{all}</option>
      {list.map(v => <option key={v} value={v}>{label(v)}</option>)}
    </select>
  )

  return (
    <div>
      <div style={{ display: 'flex', flexWrap: 'wrap', justifyContent: 'space-between', alignItems: 'flex-start', gap: '12px', marginBottom: '14px' }}>
        <div>
          <div style={{ fontSize: '18px', fontWeight: 700, color: '#0a1f44' }}>Activity Logs</div>
          <div style={{ fontSize: '12px', color: '#64748b', marginTop: '2px', maxWidth: '620px' }}>
            Every sign-in, account change and record change in your school, recorded automatically.
            Entries can't be edited or deleted, and each one is signed so changes made outside ThesisGuard can be detected.
          </div>
        </div>
        <div style={{ display: 'flex', gap: '8px', flexWrap: 'wrap' }}>
          <button onClick={verify} disabled={checking} style={btn()}>{checking ? 'Checking…' : 'Check integrity'}</button>
          <button onClick={exportCsv} style={btn(true)}>Export CSV</button>
        </div>
      </div>

      {integrity && (
        <div role="status" style={{
          marginBottom: '12px', padding: '10px 14px', borderRadius: '10px', fontSize: '12px', fontWeight: 600,
          ...(integrity.ok ? { background: '#dcfce7', color: '#166534' } : { background: '#fee2e2', color: '#991b1b' }),
        }}>
          {integrity.ok
            ? `All ${integrity.checked} entries are intact: none were changed outside ThesisGuard.`
            : `${integrity.tampered.length} of ${integrity.checked} entries were changed outside ThesisGuard (IDs: ${integrity.tampered.slice(0, 20).join(', ')}${integrity.tampered.length > 20 ? '…' : ''}).`}
        </div>
      )}

      <form onSubmit={apply} style={{ background: '#fff', border: '1px solid #e8ecf2', borderRadius: '14px', padding: '14px', marginBottom: '12px' }}>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: '8px' }}>
          <input value={filters.q} onChange={e => set('q', e.target.value)} placeholder="Search name, description…" style={{ ...inputStyle, gridColumn: 'span 2' }} aria-label="Search" />
          {select('module', options.modules, 'All modules')}
          {select('action', options.actions, 'All actions')}
          {select('role', options.roles, 'All roles')}
          {select('status', options.statuses, 'All statuses')}
          <label style={{ fontSize: '11px', color: '#64748b', display: 'flex', flexDirection: 'column', gap: '2px' }}>
            From<input type="date" value={filters.date_from} onChange={e => set('date_from', e.target.value)} style={inputStyle} />
          </label>
          <label style={{ fontSize: '11px', color: '#64748b', display: 'flex', flexDirection: 'column', gap: '2px' }}>
            To<input type="date" value={filters.date_to} onChange={e => set('date_to', e.target.value)} style={inputStyle} />
          </label>
        </div>
        <div style={{ display: 'flex', gap: '8px', marginTop: '10px', justifyContent: 'flex-end' }}>
          <button type="button" onClick={clear} style={btn()}>Clear</button>
          <button type="submit" style={btn(true)}>Apply filters</button>
        </div>
      </form>

      {newCount > 0 && (
        <button onClick={() => setPage(1)} style={{ ...btn(), width: '100%', marginBottom: '10px', background: '#eff6ff', borderColor: '#bfdbfe', color: '#1d4ed8' }}>
          {newCount} new {newCount === 1 ? 'entry' : 'entries'}: show the newest
        </button>
      )}

      <div style={{ fontSize: '12px', color: '#64748b', marginBottom: '8px' }}>
        {loading ? 'Loading…' : `${result.total} ${result.total === 1 ? 'entry' : 'entries'}`}
        <span style={{ marginLeft: '8px', color: '#16a34a', fontWeight: 600 }}>● Live</span>
      </div>

      {loading ? (
        <SkeletonCards count={6} lines={1} label="Loading activity logs" />
      ) : result.data.length === 0 ? (
        <div style={{ background: '#fff', borderRadius: '14px', border: '1px solid #e8ecf2', padding: '40px', textAlign: 'center', fontSize: '13px', color: '#94a3b8' }}>
          No activity matches these filters.
        </div>
      ) : (
        <div style={{ background: '#fff', borderRadius: '14px', border: '1px solid #e8ecf2', overflow: 'hidden' }}>
          <table className="tg-stack-table" style={{ width: '100%', borderCollapse: 'collapse', fontSize: '12px' }}>
            <thead>
              <tr style={{ background: '#f8fafc', textAlign: 'left', color: '#64748b' }}>
                {['Date and time', 'User', 'Role', 'Action', 'Module', 'Description', 'Status'].map(h => (
                  <th key={h} style={{ padding: '10px 12px', fontWeight: 700, fontSize: '11px', textTransform: 'uppercase', letterSpacing: '0.03em' }}>{h}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {result.data.map(log => {
                const changes = log.properties?.changes
                const expandable = !!changes || log.notified?.length > 0 || log.ip_address
                return (
                  <FragmentRow key={log.id}>
                    <tr onClick={() => expandable && setOpen(open === log.id ? null : log.id)}
                      style={{ borderTop: '1px solid #f1f5f9', cursor: expandable ? 'pointer' : 'default', background: open === log.id ? '#f8fafc' : '#fff' }}>
                      <td data-label="Date and time" style={{ padding: '10px 12px', whiteSpace: 'nowrap', color: '#475569' }}>{fmt(log.created_at)}</td>
                      <td data-label="User" style={{ padding: '10px 12px', color: '#0a1f44', fontWeight: 600 }}>
                        {log.user_name || 'System'}
                        {log.user_id && <div style={{ fontSize: '10px', color: '#94a3b8', fontWeight: 400 }}>ID {log.user_id}</div>}
                      </td>
                      <td data-label="Role" data-inline style={{ padding: '10px 12px', color: '#475569' }}>{label(log.user_role)}</td>
                      <td data-label="Action" data-inline style={{ padding: '10px 12px', color: '#0a1f44' }}>{label(log.action)}</td>
                      <td data-label="Module" data-inline style={{ padding: '10px 12px', color: '#475569' }}>{log.module}</td>
                      <td data-label="Description" style={{ padding: '10px 12px', color: '#334155', overflowWrap: 'anywhere' }}>
                        {log.description}
                        {log.notified?.length > 0 && (
                          <div style={{ fontSize: '10px', color: '#1d4ed8', marginTop: '3px', fontWeight: 600 }}>
                            Notified {log.notified.length} {log.notified.length === 1 ? 'person' : 'people'}
                          </div>
                        )}
                      </td>
                      <td data-label="Status" data-inline style={{ padding: '10px 12px' }}>
                        <span style={{ padding: '3px 9px', borderRadius: '20px', fontSize: '11px', fontWeight: 700, ...(STATUS_STYLE[log.status] || STATUS_STYLE.warning) }}>
                          {label(log.status)}
                        </span>
                      </td>
                    </tr>
                    {open === log.id && (
                      <tr style={{ background: '#f8fafc' }}>
                        <td colSpan={7} style={{ padding: '4px 14px 14px', fontSize: '12px', color: '#334155' }}>
                          {changes && (
                            <div style={{ marginBottom: '8px' }}>
                              <div style={{ fontWeight: 700, color: '#0a1f44', marginBottom: '4px' }}>What changed</div>
                              {Object.entries(changes).map(([field, [before, after]]) => (
                                <div key={field} style={{ overflowWrap: 'anywhere' }}>
                                  <strong>{label(field)}:</strong>{' '}
                                  <span style={{ color: '#991b1b', textDecoration: 'line-through' }}>{String(before ?? '—')}</span>{' → '}
                                  <span style={{ color: '#166534' }}>{String(after ?? '—')}</span>
                                </div>
                              ))}
                            </div>
                          )}
                          {log.notified?.length > 0 && (
                            <div style={{ marginBottom: '8px' }}>
                              <strong style={{ color: '#0a1f44' }}>Notifications sent to:</strong> {log.notified.join(', ')}
                            </div>
                          )}
                          <div style={{ color: '#64748b' }}>
                            Entry #{log.id}{log.subject_type ? ` · ${log.subject_type} #${log.subject_id}` : ''}{log.ip_address ? ` · IP ${log.ip_address}` : ''}
                          </div>
                        </td>
                      </tr>
                    )}
                  </FragmentRow>
                )
              })}
            </tbody>
          </table>
        </div>
      )}

      {result.last_page > 1 && (
        <div style={{ display: 'flex', justifyContent: 'center', alignItems: 'center', gap: '10px', marginTop: '14px', fontSize: '12px', color: '#475569' }}>
          <button disabled={page <= 1} onClick={() => setPage(p => p - 1)} style={{ ...btn(), opacity: page <= 1 ? 0.5 : 1 }}>← Newer</button>
          Page {result.current_page} of {result.last_page}
          <button disabled={page >= result.last_page} onClick={() => setPage(p => p + 1)} style={{ ...btn(), opacity: page >= result.last_page ? 0.5 : 1 }}>Older →</button>
        </div>
      )}
    </div>
  )
}

// Two table rows per entry (the row and its details) without a wrapper element.
function FragmentRow({ children }) {
  return <>{children}</>
}

import { createContext, useContext, useState, useCallback, useRef } from 'react'

const ToastContext = createContext()

let idCounter = 0

export function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([])
  const timers = useRef({})

  const dismiss = useCallback(id => {
    setToasts(t => t.filter(x => x.id !== id))
    clearTimeout(timers.current[id])
    delete timers.current[id]
  }, [])

  // type: 'error' | 'success' | 'info'. Replaces the app's scattered native alert()
  // calls (which look jarringly out of place next to the rest of the
  // custom-styled UI) with a consistent, non-blocking toast instead.
  const showToast = useCallback((message, type = 'error', duration = 5000) => {
    const id = ++idCounter
    setToasts(t => [...t, { id, message, type }])
    timers.current[id] = setTimeout(() => dismiss(id), duration)
  }, [dismiss])

  // Errors stay a little longer; hovering a toast keeps it open.
  const hold = id => clearTimeout(timers.current[id])
  const release = (id, type) => { timers.current[id] = setTimeout(() => dismiss(id), type === 'error' ? 4000 : 2500) }

  const STYLE = {
    success: { accent: '#16a34a', bg: '#f0fdf4', border: '#bbf7d0', icon: '✓', iconBg: '#16a34a' },
    error:   { accent: '#dc2626', bg: '#fff',    border: '#fecaca', icon: '!', iconBg: '#dc2626' },
    info:    { accent: '#1d4ed8', bg: '#fff',    border: '#bfdbfe', icon: 'i', iconBg: '#1d4ed8' },
  }

  return (
    <ToastContext.Provider value={{ showToast }}>
      {children}
      <style>{`.tg-toasts{position:fixed;top:16px;right:16px;z-index:10001;display:flex;flex-direction:column;gap:8px;width:min(380px,calc(100vw - 32px))}
        @media (max-width:600px){.tg-toasts{top:auto;bottom:16px;right:16px;left:16px;width:auto}}
        @keyframes tg-toast-in{from{transform:translateY(-6px);opacity:0}to{transform:none;opacity:1}}
        @media (prefers-reduced-motion: reduce){.tg-toast{animation:none !important}}`}</style>
      <div className="tg-toasts" aria-live="polite">
        {toasts.map(t => {
          const st = STYLE[t.type] || STYLE.error
          return (
            <div key={t.id} className="tg-toast" role={t.type === 'error' ? 'alert' : 'status'}
              onMouseEnter={() => hold(t.id)} onMouseLeave={() => release(t.id, t.type)}
              style={{
                display: 'flex', gap: '10px', alignItems: 'flex-start', padding: '11px 12px', borderRadius: '12px',
                background: st.bg, border: `1px solid ${st.border}`, borderLeft: `4px solid ${st.accent}`,
                boxShadow: '0 10px 30px rgba(10,31,68,0.15)', animation: 'tg-toast-in 140ms ease-out',
                fontSize: '13px', fontWeight: 500, color: '#0a1f44', lineHeight: 1.5, whiteSpace: 'pre-line',
              }}>
              <span aria-hidden="true" style={{ width: '20px', height: '20px', borderRadius: '50%', flexShrink: 0, marginTop: '1px', display: 'flex', alignItems: 'center', justifyContent: 'center', background: st.iconBg, color: '#fff', fontSize: '12px', fontWeight: 800 }}>{st.icon}</span>
              <span style={{ flex: 1, minWidth: 0 }}>{t.message}</span>
              <button type="button" onClick={() => dismiss(t.id)} aria-label="Dismiss"
                style={{ border: 'none', background: 'none', color: '#94a3b8', cursor: 'pointer', fontSize: '16px', lineHeight: 1, padding: '0 2px', flexShrink: 0 }}>×</button>
            </div>
          )
        })}
      </div>
    </ToastContext.Provider>
  )
}

export const useToast = () => useContext(ToastContext)

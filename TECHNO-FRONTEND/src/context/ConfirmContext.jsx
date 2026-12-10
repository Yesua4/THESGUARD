import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react'

// App-styled confirmation dialog (panel recommendation, pre-deployment
// defense: better alert and confirmation windows), replacing the browser's
// native confirm(). Usage:
//   const ask = useConfirm()
//   if (!(await ask('Delete this room?'))) return
//   await ask({ title, message, confirmText, tone: 'danger' | 'primary' })
// A plain string's first paragraph is the title, the rest the message.
// Destructive actions (delete, remove, reject, ...) get a red button named
// after the action, and Cancel is focused so Enter can't do harm by accident.
const ConfirmContext = createContext(null)

const DANGER = /^(delete|remove|reject|cancel|withdraw|reset|record that the panel rejected|permanently)/i
const VERB = /^(delete|remove|reject|cancel|withdraw|reset|approve|recommend|set|choose|record)\b/i

function normalize(input) {
  const opts = typeof input === 'string' ? { text: input } : { ...input }
  if (opts.text !== undefined) {
    const [first, ...rest] = String(opts.text).split(/\n\n+/)
    opts.title ??= first
    opts.message ??= rest.join('\n\n')
  }
  const title = String(opts.title || 'Are you sure?')
  const tone = opts.tone || (DANGER.test(title) ? 'danger' : 'primary')
  const verb = title.match(VERB)?.[1]
  const confirmText = opts.confirmText || (verb ? verb[0].toUpperCase() + verb.slice(1).toLowerCase() : 'Confirm')
  // "Cancel this defense?" -> the confirm button can't also say "Cancel".
  const fixed = confirmText.toLowerCase() === 'cancel' ? 'Yes, cancel it' : confirmText
  return { title, message: opts.message || '', tone, confirmText: fixed, cancelText: opts.cancelText || (fixed === 'Yes, cancel it' ? 'Keep it' : 'Cancel') }
}

export function ConfirmProvider({ children }) {
  const [dialog, setDialog] = useState(null)
  const resolver = useRef(null)

  const ask = useCallback(input => new Promise(resolve => {
    resolver.current?.(false) // a newer question replaces an open one
    resolver.current = resolve
    setDialog(normalize(input))
  }), [])

  const close = useCallback(answer => {
    resolver.current?.(answer)
    resolver.current = null
    setDialog(null)
  }, [])

  return (
    <ConfirmContext.Provider value={ask}>
      {children}
      {dialog && <ConfirmDialog {...dialog} onAnswer={close} />}
    </ConfirmContext.Provider>
  )
}

function ConfirmDialog({ title, message, tone, confirmText, cancelText, onAnswer }) {
  const cancelRef = useRef(null)
  const confirmRef = useRef(null)
  const lastFocus = useRef(typeof document !== 'undefined' ? document.activeElement : null)

  useEffect(() => {
    ;(tone === 'danger' ? cancelRef : confirmRef).current?.focus()
    const onKey = e => {
      if (e.key === 'Escape') { e.preventDefault(); onAnswer(false) }
      if (e.key === 'Tab') { // keep focus inside the dialog
        const els = [cancelRef.current, confirmRef.current].filter(Boolean)
        const i = els.indexOf(document.activeElement)
        e.preventDefault()
        els[(i + (e.shiftKey ? -1 : 1) + els.length) % els.length]?.focus()
      }
    }
    document.addEventListener('keydown', onKey)
    const prev = lastFocus.current
    return () => { document.removeEventListener('keydown', onKey); prev?.focus?.() }
  }, [tone, onAnswer])

  const danger = tone === 'danger'
  return (
    <div onMouseDown={e => { if (e.target === e.currentTarget) onAnswer(false) }}
      style={{ position: 'fixed', inset: 0, zIndex: 10000, background: 'rgba(10,31,68,0.45)', display: 'flex', alignItems: 'center', justifyContent: 'center', padding: '16px', animation: 'tg-fade 120ms ease-out' }}>
      <style>{`@keyframes tg-fade{from{opacity:0}to{opacity:1}} @keyframes tg-pop{from{transform:translateY(8px) scale(.98);opacity:0}to{transform:none;opacity:1}}
        @media (max-width: 480px){ .tg-confirm-actions{ flex-direction: column-reverse !important; } .tg-confirm-actions button{ width:100%; } }
        @media (prefers-reduced-motion: reduce){ .tg-confirm-box{ animation:none !important } }`}</style>
      <div role="alertdialog" aria-modal="true" aria-labelledby="tg-confirm-title" aria-describedby={message ? 'tg-confirm-msg' : undefined} className="tg-confirm-box"
        style={{ width: 'min(440px, 100%)', background: '#fff', borderRadius: '16px', boxShadow: '0 24px 60px rgba(10,31,68,0.3)', overflow: 'hidden', animation: 'tg-pop 140ms ease-out', fontFamily: "'Segoe UI', sans-serif" }}>
        <div style={{ padding: '20px 22px 8px', display: 'flex', gap: '14px', alignItems: 'flex-start' }}>
          <div aria-hidden="true" style={{ width: '38px', height: '38px', borderRadius: '50%', flexShrink: 0, display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '18px', fontWeight: 800,
            background: danger ? '#fee2e2' : '#dbeafe', color: danger ? '#dc2626' : '#1d4ed8' }}>{danger ? '!' : '?'}</div>
          <div style={{ minWidth: 0 }}>
            <div id="tg-confirm-title" style={{ fontSize: '15px', fontWeight: 700, color: '#0a1f44', lineHeight: 1.4 }}>{title}</div>
            {message && <div id="tg-confirm-msg" style={{ fontSize: '13px', color: '#475569', marginTop: '6px', lineHeight: 1.6, whiteSpace: 'pre-line' }}>{message}</div>}
          </div>
        </div>
        <div className="tg-confirm-actions" style={{ display: 'flex', gap: '8px', justifyContent: 'flex-end', padding: '14px 22px 18px' }}>
          <button ref={cancelRef} type="button" onClick={() => onAnswer(false)}
            style={{ minHeight: '40px', padding: '9px 18px', borderRadius: '8px', border: '1.5px solid #e2e8f0', background: '#fff', color: '#334155', fontSize: '13px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit' }}>
            {cancelText}
          </button>
          <button ref={confirmRef} type="button" onClick={() => onAnswer(true)}
            style={{ minHeight: '40px', padding: '9px 18px', borderRadius: '8px', border: 'none', color: '#fff', fontSize: '13px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit',
              background: danger ? 'linear-gradient(135deg,#dc2626,#b91c1c)' : 'linear-gradient(135deg,#0a1f44,#1040a0)' }}>
            {confirmText}
          </button>
        </div>
      </div>
    </div>
  )
}

export function useConfirm() {
  const ask = useContext(ConfirmContext)
  // Outside the provider (shouldn't happen): fall back to the browser's box.
  return ask || (input => Promise.resolve(window.confirm(typeof input === 'string' ? input : [input.title, input.message].filter(Boolean).join('\n\n'))))
}

import { useMemo } from 'react'
import { parseObjectives } from '../utils/objectives'

// Research objectives as an intro plus bullets, for easier reading.
export default function ObjectivesList({ text, fontSize = '13px', empty = '—' }) {
  const { intro, items } = useMemo(() => parseObjectives(text), [text])
  if (!intro.length && !items.length) return <div style={{ fontSize, color: '#94a3b8' }}>{empty}</div>
  return (
    <div style={{ fontSize, color: '#334155', lineHeight: 1.65 }}>
      {intro.map((p, i) => <p key={i} style={{ margin: '0 0 6px' }}>{p}</p>)}
      {items.length > 0 && (
        <ul style={{ listStyle: 'none', margin: 0, padding: 0 }}>
          {items.map((it, i) => (
            <li key={i} style={{ display: 'flex', gap: '8px', marginBottom: '4px', paddingLeft: it.level > 1 ? `${(it.level - 1) * 22}px` : 0 }}>
              <span aria-hidden="true" style={{ flexShrink: 0, minWidth: it.label ? '26px' : '10px', color: '#1d4ed8', fontWeight: 700 }}>
                {it.label || (it.level > 1 ? '◦' : '•')}
              </span>
              <span>{it.text}</span>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

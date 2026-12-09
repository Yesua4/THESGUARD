// Turns free-text research objectives into an intro plus bullet items, for
// easier reading (panel recommendation, pre-deployment defense). Handles the
// ways the archive writes them:
//   - numbered lines ("1. ...", "1.Detects ...", "3 Allow ...", "3.1 Sub-item")
//   - one paragraph with inline numbers ("... aims to: 1. ... 2. ...")
//   - bullets ("- ...", "• ...", "a) ...")
//   - plain sentences ("To develop ... To ensure ... To assess ...")
// Returns { intro: string[], items: { text, label, level }[] }.

const NUMBERED = /^(\d{1,2}(?:\.\d{1,2})*)(?:[.)]\s*|\s+)(?=\S)/
const BULLET = /^(?:[-•*●▪◦–]|[a-zA-Z][.)])\s+/
// Opening sentences that state the general objective, not a specific one.
const GENERAL = /\b(main|general|overall)\s+(objective|goal|aim)|\bthis\s+(study|project|research)\s+aims?\b|\baims? to\b.*\b(design|develop|build|create)\b/i

function splitSentences(text) {
  return text.split(/(?<=[.!?])\s+(?=[A-Z0-9"“(])/).map(s => s.trim()).filter(Boolean)
}

export function parseObjectives(raw) {
  const text = String(raw || '').replace(/\r/g, '').trim()
  if (!text) return { intro: [], items: [] }

  // "(1) ... (2) ..." -> one numbered line each.
  const normalized = /\(1\)/.test(text) && /\(2\)/.test(text)
    ? text.replace(/\s*\((\d{1,2})\)\s*/g, '\n$1. ')
    : text
  let lines = normalized.split('\n').map(l => l.trim()).filter(Boolean)

  // One paragraph with inline numbering: break it before "1.", "2.", ...
  if (!lines.some(l => NUMBERED.test(l))) {
    const joined = lines.join(' ')
    const marks = [...joined.matchAll(/(?:^|[\s:;])(\d{1,2})[.)]\s*(?=[A-Za-z])/g)].map(m => Number(m[1]))
    if (marks.length >= 2 && marks[0] === 1 && marks[1] === 2) {
      lines = joined.split(/(?:(?<=^)|(?<=[\s:;]))(?=\d{1,2}[.)]\s*[A-Za-z])/).map(l => l.trim()).filter(Boolean)
    }
  }

  const intro = []
  const items = []
  for (const line of lines) {
    const num = line.match(NUMBERED)
    const bullet = !num && line.match(BULLET)
    if (num && !/^\d{1,2}(\.\d+)?\s*(%|percent|years?|months?|days?)\b/i.test(line)) {
      items.push({ text: line.slice(num[0].length).trim(), label: num[1].replace(/\.$/, '') + '.', level: num[1].split('.').filter(Boolean).length })
    } else if (bullet) {
      items.push({ text: line.slice(bullet[0].length).trim(), label: null, level: 1 })
    } else if (items.length === 0) {
      intro.push(line)
    } else {
      items.push({ text: line, label: null, level: 1 })
    }
  }

  // No list at all: plain sentences. The general objective (if stated first)
  // stays as the intro; a "...the following: X" tail becomes an item.
  if (items.length === 0) {
    const sentences = splitSentences(intro.join(' '))
    if (sentences.length < 2 && !/:\s*\S/.test(intro.join(' '))) return { intro, items }
    const out = { intro: [], items: [] }
    sentences.forEach((s, i) => {
      if (i === 0 && GENERAL.test(s)) { out.intro.push(s); return }
      const colon = s.match(/^(.*?(?:following|are to|aims? to|seeks? to|specifically[^:]*)):\s*(.+)$/i)
      if (colon) { out.intro.push(colon[1] + ':'); out.items.push({ text: colon[2], label: null, level: 1 }); return }
      out.items.push({ text: s, label: null, level: 1 })
    })
    return out
  }
  return { intro, items }
}

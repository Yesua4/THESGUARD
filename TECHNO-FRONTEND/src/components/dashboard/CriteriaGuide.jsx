// A criterion's guide lines; a line ending in ":" is a sub-heading.
export default function CriteriaGuide({ points, indent = '10px' }) {
  return (points || []).map((pt, i) => pt.trim().endsWith(':')
    ? <div key={i} style={{ fontStyle: 'italic', paddingLeft: indent, marginTop: '4px' }}>{pt}</div>
    : <div key={i} style={{ paddingLeft: `calc(${indent} * 2)` }}>{pt}</div>)
}

import { useEffect, useMemo, useState, type CSSProperties } from 'react'
import { createPortal } from 'react-dom'
import { ICON_CATALOG, ICON_GROUPS, findIcon } from '../../data/icons'

export function IconMark({ name, size = 18 }: { name?: string; size?: number }) {
  const Icon = findIcon(name).Icon
  return <Icon size={size} strokeWidth={1.75} />
}

export function IconPicker({ value, onChange }: { value: string; onChange: (name: string) => void }) {
  const [open, setOpen] = useState(false)
  const [query, setQuery] = useState('')
  const [group, setGroup] = useState('All')
  const icons = useMemo(() => {
    const q = query.trim().toLowerCase()
    return ICON_CATALOG.filter((icon) => {
      if (group !== 'All' && icon.group !== group) return false
      if (!q) return true
      return icon.label.toLowerCase().includes(q) || icon.name.includes(q) || icon.group.toLowerCase().includes(q)
    })
  }, [query, group])
  const current = findIcon(value)
  useEffect(() => {
    if (!open) return
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setOpen(false)
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [open])
  return (
    <div>
      <button type="button" onClick={() => setOpen(true)} style={trigger}>
        <current.Icon size={16} strokeWidth={1.75} color="#f3f4f6" />
        <span>{current.label}</span>
      </button>
      {open ? createPortal(
        <div className="e-modal" style={backdrop} onMouseDown={() => setOpen(false)}>
          <div role="dialog" aria-label="Choose an icon" style={dialog} onMouseDown={(event) => event.stopPropagation()}>
            <div style={head}>
              <strong>Icons</strong>
              <button type="button" onClick={() => setOpen(false)} style={closeBtn}>Close</button>
            </div>
            <input autoFocus value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search icons" style={search} />
            <div style={tabs}>
              {['All', ...ICON_GROUPS].map((name) => (
                <button key={name} type="button" onClick={() => setGroup(name)} style={tab(group === name)}>{name}</button>
              ))}
            </div>
            <div style={grid}>
              {icons.map((icon) => (
                <button key={icon.name} type="button" title={icon.label} onClick={() => { onChange(icon.name); setOpen(false) }} style={cell(icon.name === value)}>
                  <icon.Icon size={18} strokeWidth={1.75} color="#f3f4f6" />
                </button>
              ))}
            </div>
          </div>
        </div>,
        document.body,
      ) : null}
    </div>
  )
}

const trigger: CSSProperties = { display: 'flex', alignItems: 'center', gap: 8, width: '100%', boxSizing: 'border-box', border: '1px solid #3a3e45', background: '#2a2d32', color: '#f3f4f6', borderRadius: 3, minHeight: 28, padding: '4px 8px', cursor: 'pointer', fontSize: 12 }
const backdrop: CSSProperties = { position: 'fixed', inset: 0, zIndex: 10000, background: 'rgba(0,0,0,.55)', display: 'grid', placeItems: 'center', padding: 24 }
const dialog: CSSProperties = { width: 'min(640px, 100%)', maxHeight: 'min(72vh, 640px)', overflow: 'auto', background: '#18191c', color: '#f3f4f6', border: '1px solid #2f333a', borderRadius: 8, padding: 12, boxShadow: '0 24px 60px rgba(0,0,0,.45)' }
const head: CSSProperties = { display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 8 }
const closeBtn: CSSProperties = { border: '1px solid #3a3e45', background: '#2a2d32', color: '#f3f4f6', borderRadius: 3, minHeight: 28, padding: '0 10px', cursor: 'pointer' }
const search: CSSProperties = { width: '100%', boxSizing: 'border-box', background: '#141517', color: '#f3f4f6', border: '1px solid #3a3e45', borderRadius: 3, minHeight: 28, padding: '4px 8px', marginBottom: 8 }
const tabs: CSSProperties = { display: 'flex', flexWrap: 'wrap', gap: 4, marginBottom: 8 }
const tab = (on: boolean): CSSProperties => ({ border: '1px solid #3a3e45', background: on ? '#34383e' : '#141517', color: on ? '#f0abfc' : '#f3f4f6', borderRadius: 3, minHeight: 28, padding: '0 8px', cursor: 'pointer', fontSize: 12 })
const grid: CSSProperties = { display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(36px, 1fr))', gap: 4 }
const cell = (on: boolean): CSSProperties => ({ height: 36, display: 'grid', placeItems: 'center', borderRadius: 3, border: on ? '1px solid #e2498a' : '1px solid #3a3e45', background: on ? '#34383e' : '#2a2d32', color: '#f3f4f6', cursor: 'pointer' })

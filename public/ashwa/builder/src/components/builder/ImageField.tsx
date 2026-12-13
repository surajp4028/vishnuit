import { useState, type CSSProperties } from 'react'
import { useBuilder } from '../../store/builderStore'

type MediaItem = { url?: string; thumb?: string; name?: string }

export function ImageField({ label, value, onChange }: { label: string; value: string; onChange: (url: string) => void }) {
  const api = useBuilder()
  const [open, setOpen] = useState(false)
  const [items, setItems] = useState<MediaItem[]>([])
  const [note, setNote] = useState('')
  const uploadUrl = api.boot.uploadUrl || api.boot.mediaUrl || ''

  const loadLibrary = async () => {
    if (!uploadUrl) {
      setNote('Media endpoint is missing')
      setOpen(true)
      return
    }
    setOpen(true)
    setNote('')
    try {
      const response = await fetch(uploadUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      const json = await response.json() as { items?: MediaItem[]; error?: string }
      setItems(Array.isArray(json.items) ? json.items : [])
      if (!json.items?.length) setNote('No images yet. Upload one.')
    } catch {
      setNote('Could not open the library')
    }
  }

  const upload = async (file: File) => {
    if (!uploadUrl) return
    setNote('Uploading…')
    const body = new FormData()
    body.append('file', file)
    body.append('_csrf', api.boot.csrf || '')
    try {
      const response = await fetch(uploadUrl, {
        method: 'POST',
        body,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-CSRF-Token': api.boot.csrf || '', 'X-Requested-With': 'fetch' },
      })
      const json = await response.json() as { ok?: boolean; url?: string; error?: string }
      if (!response.ok || !json.url) {
        setNote(json.error || 'Upload failed')
        return
      }
      onChange(json.url)
      setNote('')
      setOpen(false)
    } catch {
      setNote('Upload failed')
    }
  }

  return (
    <div style={{ marginBottom: 10 }}>
      <span style={labelStyle}>{label}</span>
      {value ? <img src={value} alt="" style={thumb} /> : null}
      <div style={{ display: 'flex', gap: 6, marginTop: 6 }}>
        <label style={btn}>
          Upload
          <input type="file" accept="image/*" hidden onChange={(event) => { const file = event.target.files?.[0]; if (file) void upload(file); event.target.value = '' }} />
        </label>
        <button type="button" style={btn} onClick={() => void loadLibrary()}>Library</button>
        {value ? <button type="button" style={btn} onClick={() => onChange('')}>Remove</button> : null}
      </div>
      <input value={value} placeholder="Image URL" onChange={(event) => onChange(event.target.value)} style={input} />
      {note ? <p style={{ margin: '4px 0 0', fontSize: 12, color: '#8b909a' }}>{note}</p> : null}
      {open && items.length ? (
        <div style={grid}>
          {items.slice(0, 24).map((item) => (
            <button key={item.url} type="button" onClick={() => { if (item.url) { onChange(item.url); setOpen(false) } }} style={cell}>
              <img src={item.thumb || item.url} alt={item.name || ''} style={{ width: '100%', height: '100%', objectFit: 'cover' }} />
            </button>
          ))}
        </div>
      ) : null}
    </div>
  )
}

const labelStyle: CSSProperties = { display: 'block', fontSize: 12, fontWeight: 700, marginBottom: 4, color: '#9da5ae' }
const thumb: CSSProperties = { width: '100%', height: 72, objectFit: 'cover', borderRadius: 3, display: 'block', background: '#141517' }
const btn: CSSProperties = { border: '1px solid #3a3e45', background: '#2a2d32', color: '#f3f4f6', borderRadius: 3, minHeight: 28, padding: '4px 8px', fontSize: 12, cursor: 'pointer' }
const input: CSSProperties = { width: '100%', boxSizing: 'border-box', background: '#141517', color: '#f3f4f6', border: '1px solid #3a3e45', borderRadius: 3, minHeight: 28, padding: '4px 8px', font: 'inherit', marginTop: 6 }
const grid: CSSProperties = { display: 'grid', gridTemplateColumns: 'repeat(4, 1fr)', gap: 4, marginTop: 8, maxHeight: 140, overflow: 'auto' }
const cell: CSSProperties = { height: 42, padding: 0, border: '1px solid #3a3e45', borderRadius: 3, overflow: 'hidden', cursor: 'pointer', background: '#141517' }

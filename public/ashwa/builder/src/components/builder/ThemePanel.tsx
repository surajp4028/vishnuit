import type { CSSProperties } from 'react'
import type { ThemeTokens } from '../../types/schema'
import { useBuilder } from '../../store/builderStore'

const FONTS = [
  ['jakarta', 'Plus Jakarta Sans'],
  ['inter', 'Inter'],
  ['serif', 'Georgia'],
] as const

export function themeVars(tokens?: ThemeTokens, fallback?: ThemeTokens): CSSProperties {
  const theme = { ...fallback, ...stripEmpty(tokens) }
  const font = (key?: string) => key === 'serif' ? 'Georgia, serif' : key === 'jakarta' ? '"Plus Jakarta Sans", sans-serif' : key === 'inter' ? 'Inter, sans-serif' : undefined
  const radius = theme.buttonRadius === 'pill' ? '999px' : theme.buttonRadius === 'sharp' ? '0px' : theme.buttonRadius === 'soft' ? '18px' : undefined
  return {
    ['--accent' as string]: theme.primary || undefined,
    ['--accent-2' as string]: theme.accent || undefined,
    ['--font-display' as string]: font(theme.headingFont),
    ['--font-sans' as string]: font(theme.bodyFont),
    ['--radius-pill' as string]: radius,
  }
}

function stripEmpty(tokens?: ThemeTokens): ThemeTokens {
  if (!tokens) return {}
  return Object.fromEntries(Object.entries(tokens).filter(([, value]) => value)) as ThemeTokens
}

export function ThemePanel() {
  const api = useBuilder()
  const saved = api.state.doc.theme || {}
  const base = api.boot.theme || {}
  const set = (key: keyof ThemeTokens, value: string) => api.setTheme({ [key]: value })
  return (
    <div style={{ padding: 12 }}>
      <p style={kicker}>Storefront</p>
      <p style={note}>Empty fields keep the live theme. Products and buttons pick these up.</p>
      <label style={field}>Primary
        <input type="color" value={saved.primary || base.primary || '#1d4ed8'} onChange={(event) => set('primary', event.target.value)} style={color} />
      </label>
      <label style={field}>Accent
        <input type="color" value={saved.accent || base.accent || '#d4a017'} onChange={(event) => set('accent', event.target.value)} style={color} />
      </label>
      <label style={field}>Heading font
        <select value={saved.headingFont || ''} onChange={(event) => set('headingFont', event.target.value)} style={input}>
          <option value="">Inherit ({base.headingFont || 'theme'})</option>
          {FONTS.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
        </select>
      </label>
      <label style={field}>Body font
        <select value={saved.bodyFont || ''} onChange={(event) => set('bodyFont', event.target.value)} style={input}>
          <option value="">Inherit ({base.bodyFont || 'theme'})</option>
          {FONTS.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
        </select>
      </label>
      <label style={field}>Button radius
        <select value={saved.buttonRadius || ''} onChange={(event) => set('buttonRadius', event.target.value)} style={input}>
          <option value="">Inherit ({base.buttonRadius || 'auto'})</option>
          <option value="pill">Pill</option>
          <option value="soft">Soft</option>
          <option value="sharp">Sharp</option>
        </select>
      </label>
      <button type="button" style={reset} onClick={() => api.setTheme({ primary: '', accent: '', headingFont: '', bodyFont: '', buttonRadius: '' })}>Reset to theme</button>
    </div>
  )
}

const kicker: CSSProperties = { fontSize: 11, letterSpacing: 1, textTransform: 'uppercase', color: '#9da5ae', margin: '4px 0 8px' }
const note: CSSProperties = { color: '#9da5ae', fontSize: 12, margin: '0 0 12px' }
const field: CSSProperties = { display: 'grid', gap: 4, marginBottom: 10, fontSize: 12, color: '#9da5ae' }
const input: CSSProperties = { width: '100%', boxSizing: 'border-box', background: '#141517', color: '#f3f4f6', border: '1px solid #3a3e45', borderRadius: 3, minHeight: 28, padding: '4px 8px' }
const color: CSSProperties = { width: '100%', height: 28, padding: 0, border: '1px solid #3a3e45', background: '#141517', borderRadius: 3 }
const reset: CSSProperties = { border: '1px solid #3a3e45', background: '#2a2d32', color: '#f3f4f6', borderRadius: 3, minHeight: 28, padding: '4px 10px', cursor: 'pointer' }

import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { useBuilder } from '../../store/builderStore'

export type MenuState = { x: number; y: number; id: string; canPaste: boolean }

export function ContextMenu({ menu, onClose }: { menu: MenuState; onClose: () => void }) {
  const api = useBuilder()
  const ref = useRef<HTMLDivElement>(null)
  const [pos, setPos] = useState({ left: menu.x, top: menu.y })
  useLayoutEffect(() => {
    const width = ref.current?.offsetWidth || 220
    const height = ref.current?.offsetHeight || 264
    setPos({
      left: Math.max(8, Math.min(menu.x, window.innerWidth - width - 8)),
      top: Math.max(8, Math.min(menu.y, window.innerHeight - height - 8)),
    })
  }, [menu.x, menu.y])
  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') onClose()
    }
    const onDown = (event: MouseEvent) => {
      if (ref.current?.contains(event.target as Node)) return
      onClose()
    }
    const canvas = document.getElementById('builder-canvas')
    window.addEventListener('keydown', onKey)
    window.addEventListener('mousedown', onDown)
    canvas?.addEventListener('scroll', onClose)
    return () => {
      window.removeEventListener('keydown', onKey)
      window.removeEventListener('mousedown', onDown)
      canvas?.removeEventListener('scroll', onClose)
    }
  }, [onClose])
  const run = (fn: () => void) => {
    fn()
    onClose()
  }
  const item = (label: string, fn: () => void, danger = false, disabled = false) => (
    <button
      type="button"
      disabled={disabled}
      onClick={() => run(fn)}
      style={{
        display: 'block',
        width: '100%',
        textAlign: 'left',
        border: 0,
        background: 'transparent',
        color: danger ? '#f07178' : '#f3f4f6',
        opacity: disabled ? 0.4 : 1,
        minHeight: 32,
        padding: '0 12px',
        cursor: disabled ? 'default' : 'pointer',
        fontSize: 13,
      }}
    >
      {label}
    </button>
  )
  return createPortal(
    <div ref={ref} data-context-menu role="menu" style={{ position: 'fixed', zIndex: 9999, left: pos.left, top: pos.top, width: 220, background: '#18191c', border: '1px solid #2f333a', borderRadius: 6, padding: '6px 0', boxShadow: '0 16px 40px rgba(0,0,0,.45)' }}>
      {item('Edit', () => { api.dispatch({ type: 'select', id: menu.id }); api.dispatch({ type: 'inspector', tab: 'content' }) })}
      {item('Duplicate', () => api.duplicate(menu.id))}
      {item('Copy', () => api.copyNode(menu.id))}
      {item('Paste', () => api.pasteAt(menu.id), false, !menu.canPaste)}
      {item('Paste Style', () => api.pasteStyle(menu.id), false, !menu.canPaste)}
      {item('Reset Style', () => api.resetStyle(menu.id))}
      {item('Delete', () => api.remove(menu.id), true)}
    </div>,
    document.body,
  )
}

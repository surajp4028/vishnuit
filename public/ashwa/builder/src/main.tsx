import { createRoot } from 'react-dom/client'
import { BuilderProvider } from './store/builderStore'
import { Studio } from './components/builder/Studio'
import './index.css'
import './widgets.css'

const boot = window.__ASHWA_BUILDER__
const root = document.getElementById('root')

// Native context menu off as soon as the module loads (edit mode only).
if (boot?.mode !== 'view') {
  const blockNativeMenu = (event: Event) => {
    const target = event.target as Node | null
    if (!target || !document.body.contains(target)) return
    if (!document.body.classList.contains('ashwa-builder') && !document.body.classList.contains('ashwa-studio')) return
    event.preventDefault()
  }
  window.addEventListener('contextmenu', blockNativeMenu, true)
  document.addEventListener('contextmenu', blockNativeMenu, true)
}

if (boot && root) {
  createRoot(root).render(
    <BuilderProvider boot={boot}>
      <Studio />
    </BuilderProvider>,
  )
}

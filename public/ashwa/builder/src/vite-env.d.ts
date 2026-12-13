/// <reference types="vite/client" />
import type { Boot } from './types/schema'

declare global {
  interface Window {
    __ASHWA_BUILDER__?: Boot
  }
}

export {}

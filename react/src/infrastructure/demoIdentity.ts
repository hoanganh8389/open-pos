import { BOOT } from './posBoot'

// A fixed scope for offline reloads in the standalone mock build.
export const DEMO_BRANCH_CODE = 'shop1'
export const DEMO_USER_ID = 'u-fake-1'

export const IS_STANDALONE_DEMO = !BOOT && (import.meta.env.VITE_API_MODE ?? 'mock') === 'mock'
  && !import.meta.env.VITE_API_REAL && !import.meta.env.VITE_API_BASE

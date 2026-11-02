import { setupWorker } from 'msw/browser'
import { MOCK_WORKER_URL } from '@/app/boot'
import { handlersExcept } from './handlers'
import { resetDb } from './db'
import { activeScenarios, initScenariosFromUrl, setLatency, setScenarios } from './scenarios'

declare global {
  interface Window {
    /** Điều khiển fake API khi đang chạy (dev / test e2e), ví dụ: __mockApi.setScenarios(['offline']). */
    __mockApi?: { setScenarios: typeof setScenarios; activeScenarios: typeof activeScenarios; setLatency: typeof setLatency; resetDb: typeof resetDb }
  }
}

// Chỉ được import động từ main.tsx khi VITE_API_MODE != real, để MSW không vào bản production.
export async function startMockApi(realGroups: readonly string[]): Promise<void> {
  initScenariosFromUrl(location.search)
  window.__mockApi = { setScenarios, activeScenarios, setLatency, resetDb }
  const worker = setupWorker(...handlersExcept(realGroups))
  await worker.start({
    serviceWorker: { url: MOCK_WORKER_URL },
    onUnhandledFrame: 'bypass',
    quiet: true,
  })
}

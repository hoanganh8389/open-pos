import { HttpResponse, http } from 'msw'
import { setupWorker } from 'msw/browser'
import { MOCK_WORKER_URL } from '@/infrastructure/posBoot'
import { markFake } from '@/app/fakeUsage'
import { handlersExcept } from './handlers'
import { resetDb } from './db'
import { url } from './respond'
import { activeScenarios, initScenariosFromUrl, setLatency, setScenarios } from './scenarios'

/** [2026-12-23] Ghi đè một đường của fake API khi chạy e2e (vd. 403 / lỗi máy chủ cho một lệnh). Chỉ có ở bản mock. */
type Override = (method: 'GET' | 'POST', path: string, status: number, body: unknown) => void

declare global {
  interface Window {
    /** Điều khiển fake API khi đang chạy (dev / test e2e), ví dụ: __mockApi.setScenarios(['offline']). */
    __mockApi?: {
      setScenarios: typeof setScenarios
      activeScenarios: typeof activeScenarios
      setLatency: typeof setLatency
      resetDb: typeof resetDb
      override: Override
      resetOverrides: () => void
    }
  }
}

// Chỉ được import động từ main.tsx ở bản mock (không vào bản hybrid / real — RULE-4-F1).
export async function startMockApi(realGroups: readonly string[]): Promise<void> {
  initScenariosFromUrl(location.search)
  const worker = setupWorker(...handlersExcept(realGroups))
  const override: Override = (method, path, status, body) => {
    const make = method === 'GET' ? http.get : http.post
    worker.use(make(url(path), () => HttpResponse.json(body as Record<string, unknown>, { status })))
  }
  window.__mockApi = { setScenarios, activeScenarios, setLatency, resetDb, override, resetOverrides: () => worker.resetHandlers() }
  // Yêu cầu nào do handler giả trả lời thì ghi lại để dải cảnh báo nói đúng phần còn giả (bản hybrid).
  worker.events.on('request:match', ({ request }) => markFake(request.method, request.url))
  await worker.start({
    serviceWorker: { url: MOCK_WORKER_URL },
    onUnhandledFrame: 'bypass',
    quiet: true,
  })
}

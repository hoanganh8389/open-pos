import { setupWorker } from 'msw/browser'
import { handlersExcept } from './handlers'
import { initScenariosFromUrl } from './scenarios'

// Chỉ được import động từ main.tsx khi VITE_API_MODE != real, để MSW không vào bản production.
export async function startMockApi(realGroups: readonly string[]): Promise<void> {
  initScenariosFromUrl(location.search)
  const worker = setupWorker(...handlersExcept(realGroups))
  await worker.start({
    serviceWorker: { url: `${import.meta.env.BASE_URL}mockServiceWorker.js` },
    onUnhandledFrame: 'bypass',
    quiet: true,
  })
}

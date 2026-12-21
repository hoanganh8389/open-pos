import { defineConfig } from '@playwright/test'

// Kiểm đầu-cuối trên trình duyệt thật (docs 11): chạy màn bán hàng với fake API.
// Mặc định dùng Edge cài sẵn trên máy (không tải trình duyệt); đổi bằng E2E_CHANNEL=chrome.
// Mỗi test một profile trình duyệt mới (IndexedDB trống) = một máy bán mới.
const PORT = Number(process.env.E2E_PORT ?? 5180)

export default defineConfig({
  testDir: 'e2e',
  timeout: 60_000,
  expect: { timeout: 10_000 },
  fullyParallel: true,
  retries: 0,
  reporter: [['list']],
  use: {
    baseURL: `http://localhost:${PORT}/pos/`,
    channel: process.env.E2E_CHANNEL ?? 'msedge',
    headless: true,
    viewport: { width: 1400, height: 860 },
    screenshot: 'only-on-failure',
  },
  webServer: {
    command: `npx vite --port ${PORT} --strictPort`,
    url: `http://localhost:${PORT}/pos/`,
    reuseExistingServer: process.env.E2E_PORT === undefined,
    timeout: 60_000,
  },
})

import { defineConfig } from '@playwright/test'

// [2026-12-23] RULE-4-F1: bản hybrid đã dựng (dist, `npm run build:hybrid`) chạy trong vỏ WP giả, KHÔNG có MSW. "Kế toán" và "WP" là một
// máy chủ HTTP trong bài kiểm (handler fake API chạy phía máy chủ), nên mọi yêu cầu của máy bán phải đi mạng thật tới gốc API của vỏ.
// Chạy: npm run build:hybrid && npm run e2e:hybrid
export default defineConfig({
  testDir: 'e2e-hybrid',
  timeout: 90_000,
  workers: 1,
  reporter: 'list',
  use: { channel: process.env.E2E_CHANNEL ?? 'msedge', viewport: { width: 1400, height: 860 } },
})

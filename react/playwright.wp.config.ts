import { defineConfig } from '@playwright/test'

// Kiểm bản build chạy trong vỏ WP (e2e-wp/). Chạy qua `npm run e2e:wp` (build trước).
export default defineConfig({
  testDir: 'e2e-wp',
  timeout: 90_000,
  // Một server giả WP trên một cổng: chạy tuần tự.
  workers: 1,
  reporter: 'list',
  use: { channel: process.env.E2E_CHANNEL ?? 'msedge' },
})

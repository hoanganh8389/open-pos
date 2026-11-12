import { defineConfig } from '@playwright/test'

// E2E THẬT: máy bán trong vỏ WP (LocalWP) gọi module pos của kế toán (Docker). Không server giả.
// Cần: bản build hybrid trong dist/ (`npm run build:hybrid`), shop bật POS React, wp-config có TGS_POS_API_BASE,
// tệp cookie đăng nhập WP (E2E_WP_COOKIES). Thiếu môi trường thì bài kiểm tự bỏ qua. Chạy: `npm run e2e:real`.
export default defineConfig({
  testDir: 'e2e-real',
  timeout: 120_000,
  workers: 1,
  reporter: 'list',
  use: {
    channel: process.env.E2E_CHANNEL ?? 'msedge',
    baseURL: (process.env.E2E_WP_URL ?? 'http://shop2.thegioisua.local') + '/pos/',
    viewport: { width: 1366, height: 800 },
    // Subdomain LocalWP thường không có trong tệp hosts của Windows: trình duyệt tự trỏ về máy.
    launchOptions: { args: ['--host-resolver-rules=MAP *.thegioisua.local 127.0.0.1'] },
    screenshot: 'only-on-failure',
  },
})

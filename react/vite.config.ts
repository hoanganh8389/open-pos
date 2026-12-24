import { rmSync } from 'node:fs'
import { join } from 'node:path'
import { fileURLToPath, URL } from 'node:url'
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import type { Plugin } from 'vite'
import { defineConfig } from 'vitest/config'

// Dev: SPA ở /pos/. Bản cho WP (`npm run build`) dùng đường dẫn tương đối: trang vỏ WP ở /pos/*
// nạp bundle từ thư mục plugin qua manifest (docs 04 §3). Bản demo Vercel: `npm run build:demo` (--base /).
const base = process.env.VITE_BASE ?? '/pos/'

/** Tệp service worker của MSW (public/) — chỉ bản mock cần. */
export const MOCK_WORKER_FILE = 'mockServiceWorker.js'

/**
 * [2026-12-23] RULE-4-F1 (chủ chốt 23/12): bản hybrid / real (vỏ WP, API thật) không mang MSW. main.tsx đã bỏ nhánh nạp MSW khi build;
 * Vite vẫn chép public/mockServiceWorker.js vào dist nên plugin này xoá nó sau khi build. Bản mock (npm run build, e2e:wp) giữ nguyên.
 */
export function dropMockWorker(): Plugin {
  let outDir = ''
  let mode = ''
  return {
    name: 'tgs-pos:drop-mock-worker',
    apply: 'build',
    configResolved(config) {
      outDir = config.build.outDir.startsWith('/') || /^[A-Za-z]:/.test(config.build.outDir) ? config.build.outDir : join(config.root, config.build.outDir)
      mode = String(config.env.VITE_API_MODE ?? 'mock')
    },
    closeBundle() {
      if (mode === 'hybrid' || mode === 'real') rmSync(join(outDir, MOCK_WORKER_FILE), { force: true })
    },
  }
}

export default defineConfig({
  base,
  plugins: [react(), tailwindcss(), dropMockWorker()],
  // Trang vỏ WP đọc dist/.vite/manifest.json để biết file JS / CSS của điểm vào.
  build: { manifest: true },
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },
  test: {
    environment: 'jsdom',
    include: ['src/**/*.test.{ts,tsx}', 'packages/*/src/**/*.test.ts'],
    setupFiles: ['src/test/setup.ts'],
  },
})

import { fileURLToPath, URL } from 'node:url'
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vitest/config'

// Dev: SPA ở /pos/. Bản cho WP (`npm run build`) dùng đường dẫn tương đối: trang vỏ WP ở /pos/*
// nạp bundle từ thư mục plugin qua manifest (docs 04 §3). Bản demo Vercel: `npm run build:demo` (--base /).
const base = process.env.VITE_BASE ?? '/pos/'

export default defineConfig({
  base,
  plugins: [react(), tailwindcss()],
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

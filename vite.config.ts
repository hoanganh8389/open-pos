import { fileURLToPath, URL } from 'node:url'
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vitest/config'

// WP phục vụ SPA ở /pos/ (docs 04 §3). Bản demo Vercel: `npm run build:demo` (--base /).
const base = process.env.VITE_BASE ?? '/pos/'

export default defineConfig({
  base,
  plugins: [react(), tailwindcss()],
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },
  test: {
    environment: 'jsdom',
    include: ['src/**/*.test.{ts,tsx}', 'packages/*/src/**/*.test.ts'],
    setupFiles: ['src/test/setup.ts'],
  },
})

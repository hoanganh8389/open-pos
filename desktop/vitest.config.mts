// [2027-01-02 Võ Hoàng] G11 — test của app máy tính: dùng thẳng pos-core (mã nguồn ở react/packages) và lớp kiểm G1 của máy bán (đóng góp)
import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vitest/config'

const here = (p: string) => fileURLToPath(new URL(p, import.meta.url))

export default defineConfig({
  resolve: {
    alias: {
      '@tgs/pos-core': here('../react/packages/pos-core/src/index.ts'),
      // pos-core / lớp kiểm G1 dùng zod: lấy bản của desktop/, không cần cài react/node_modules để chạy test này.
      zod: here('./node_modules/zod'),
    },
  },
  test: { environment: 'node', include: ['test/**/*.test.ts'] },
})

// [2027-01-02 Võ Hoàng] G11 — chạy server tại máy không giao diện (thử, kịch bản tự động) (đóng góp)
import { join } from 'node:path'
import { configFromEnv, startRuntime } from './server/runtime'

const root = join(__dirname, '..')
const cfg = configFromEnv({
  reactDist: join(root, '..', 'react', 'dist'),
  seedCatalog: join(root, 'build', 'catalog-mau.json'),
})

startRuntime(cfg).then((rt) => {
  // Dòng đầu là JSON để công cụ khác đọc cổng / mã máy.
  console.log(JSON.stringify({ ready: true, origin: rt.server.origin, port: rt.server.port, deviceId: rt.deviceId, paired: !!rt.wp(), pid: process.pid }))
  const stop = () => {
    void rt.stop().then(() => process.exit(0))
  }
  process.on('SIGINT', stop)
  process.on('SIGTERM', stop)
}).catch((e: unknown) => {
  console.error(String((e as Error).stack ?? e))
  process.exit(1)
})

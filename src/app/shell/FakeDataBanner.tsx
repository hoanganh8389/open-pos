import { API_MODE, REAL_GROUPS, USES_FAKE_DATA } from '@/app/env'

// Dải cảnh báo khi còn dùng fake API (docs 13 §1), để không ai nhầm với bán thật.
export function FakeDataBanner() {
  if (!USES_FAKE_DATA) return null
  return (
    <div role="status" className="bg-warning px-3 py-1 text-center text-xs font-semibold text-warning-foreground">
      DỮ LIỆU GIẢ — chưa nối API ({API_MODE}
      {REAL_GROUPS.length > 0 && `, thật: ${REAL_GROUPS.join(', ')}`})
    </div>
  )
}

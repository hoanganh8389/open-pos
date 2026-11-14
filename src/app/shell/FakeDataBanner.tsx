import { API_MODE, REAL_GROUPS, USES_FAKE_DATA } from '@/app/env'
import { useFakeUsage } from '@/app/fakeUsage'

// Dải cảnh báo dữ liệu giả (docs 13 §1), để không ai nhầm với bán thật.
//  - bản mock: luôn hiện (mọi thứ giả);
//  - bản hybrid: chỉ hiện khi máy THẬT SỰ vừa dùng một phần còn giả, nói rõ phần đó (đơn, ca, danh mục… đã đi kế toán thật);
//  - bản real: không có.
export function FakeDataBanner() {
  const used = useFakeUsage()
  if (!USES_FAKE_DATA) return null
  if (API_MODE === 'hybrid' && used.length === 0) return null
  return (
    <div role="status" className="bg-warning px-3 py-1 text-center text-xs font-semibold text-warning-foreground">
      {API_MODE === 'hybrid'
        ? `Còn dùng dữ liệu giả (chưa có API): ${used.join(', ')} — phần này không ghi sổ`
        : `DỮ LIỆU GIẢ — chưa nối API (${API_MODE}${REAL_GROUPS.length > 0 ? `, thật: ${REAL_GROUPS.join(', ')}` : ''})`}
    </div>
  )
}

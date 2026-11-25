// [2026-11-25 Võ Hoàng] Giả API phiếu chuyển kho KHO01 của Core kế toán cho hộp "Chuyển sang kho quà" (nhóm coreKhoTransfer) (đóng góp)
import { http } from 'msw'
import { CORE_BASE, apiUrl } from '@/api/client'
import type { GiftTransferInput, TransferDoc } from '@/api/khoTransfer'
import { fail, guard, ok } from '../../respond'

// 🧪 Máy thật: Core kế toán apps/api/src/phan-he/kho/phieu-chuyen-kho.ts (khuôn { ok, data }); chạy kế toán thật thì để `coreKhoTransfer`
// trong VITE_API_REAL. Bản giả theo luật của createTransfer / validate: cùng chi nhánh thì kho xuất ≠ kho nhập, có dòng, số lượng > 0;
// cùng chi nhánh lưu là nhận luôn (status 'received'). Số phiếu CK{yy}{5 số}.

const u = (path: string) => apiUrl(path, CORE_BASE)

let seq = 0
/** Thân yêu cầu lập phiếu đã nhận (test đọc). */
export const khoTransferCalls: { body: GiftTransferInput | null; idempotencyKey: string | null }[] = []
/** Test: lần lập kế tiếp bị kế toán từ chối với câu này. */
let rejectNext: string | null = null

export function resetKhoTransferMock() {
  seq = 0
  rejectNext = null
  khoTransferCalls.length = 0
}

export const setKhoTransferReject = (message: string | null) => {
  rejectNext = message
}

const invalid = (message: string) => fail('VALIDATION_ERROR', undefined, message, 422)

export const coreKhoTransferHandlers = [
  http.post(u('/kho/transfers'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const body = (await request.json().catch(() => null)) as GiftTransferInput | null
    khoTransferCalls.push({ body, idempotencyKey: request.headers.get('Idempotency-Key') })
    if (!body) return invalid('Thân yêu cầu không hợp lệ')
    if (rejectNext) {
      const m = rejectNext
      rejectNext = null
      return invalid(m)
    }
    if (!body.lines?.length) return invalid('Phiếu chưa có dòng hàng')
    if (body.lines.some((l) => !(l.qty > 0))) return invalid('Số lượng phải lớn hơn 0')
    if (body.fromBranchCode === body.toBranchCode && body.fromWarehouse === body.toWarehouse) return invalid('Cùng chi nhánh thì kho xuất và kho nhập phải khác nhau')
    seq++
    const same = body.fromBranchCode === body.toBranchCode
    const doc: TransferDoc = {
      id: String(seq), docNo: `CK${body.docDate.slice(2, 4)}${String(seq).padStart(5, '0')}`, docDate: body.docDate,
      fromBranchCode: body.fromBranchCode, fromWarehouse: body.fromWarehouse, toBranchCode: body.toBranchCode, toWarehouse: body.toWarehouse,
      status: same ? 'received' : 'shipped', note: body.note, lines: body.lines,
    }
    return ok(doc, { status: 201 })
  }),
]

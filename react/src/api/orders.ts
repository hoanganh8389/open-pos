import { ApiError, api } from './client'
import { useSession } from './session'
import type { CreateOrderResult, OrderDraft } from './types'

// Gửi đơn (docs 04 §5, 07 §4). `idempotencyKey` do người gọi sinh MỘT lần cho mỗi lần
// người dùng bấm thanh toán; mọi lần tự gửi lại ở đây dùng đúng key đó.

const RETRY_DELAYS_MS = [500, 1000, 2000]

/** fallback: đơn chốt ở chế độ dự phòng (chưa lên kế toán; nằm ở hàng đợi máy + WP). */
export type SubmitOrderResult = CreateOrderResult & { replayed: boolean; attempts: number; fallback?: boolean }

/** Chi nhánh bán ở thân đơn: module pos của kế toán chưa đọc được header X-Branch (D-MP-8). */
function withBranch(draft: OrderDraft): OrderDraft {
  const branchCode = draft.branchCode ?? useSession.getState().branchCode ?? undefined
  return branchCode ? { ...draft, branchCode } : draft
}

export async function submitOrder(
  draft: OrderDraft,
  idempotencyKey: string,
  opts: { retryDelaysMs?: readonly number[]; onRetry?: (attempt: number, err: ApiError) => void } = {},
): Promise<SubmitOrderResult> {
  const delays = opts.retryDelaysMs ?? RETRY_DELAYS_MS
  for (let attempt = 1; ; attempt++) {
    try {
      const res = await api.post<CreateOrderResult>('/pos/orders', withBranch(draft), { idempotencyKey })
      return { ...res.data, replayed: res.replayed, attempts: attempt }
    } catch (err) {
      const wait = delays[attempt - 1]
      if (!(err instanceof ApiError) || !err.retryable || wait === undefined) throw err
      opts.onRetry?.(attempt, err)
      await new Promise((r) => setTimeout(r, wait))
    }
  }
}

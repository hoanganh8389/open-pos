// [2026-11-25 Võ Hoàng] Hook của hai màn quỹ: Quản lý quỹ (sổ quỹ két), Phiếu chuyển tiền (đóng góp)
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { quyApi, type CashFundEntryInput, type CashFundSettingsInput, type CashFundState, type CashTransferInput, type FundRange } from '@/features/quy/api'

// Khoá 'cashFund' / 'cashTransfers' nằm trong TAB_DATA của PageTabHost: mở lại tab là lấy số mới (như trang cũ tự làm mới).

/**
 * Sổ quỹ theo khoảng ngày; khoảng rỗng thì máy chủ tự chọn (30 ngày tới hôm nay). Như trang cũ: tự làm mới mỗi phút và khi quay lại
 * cửa sổ — doanh thu tiền mặt nhích theo từng đơn bán trong ca.
 */
export function useCashFund(r: FundRange) {
  return useQuery({
    queryKey: ['cashFund', r],
    queryFn: ({ signal }) => quyApi.cashFund(r, signal),
    placeholderData: keepPreviousData,
    refetchInterval: 60_000,
    refetchIntervalInBackground: false,
    refetchOnWindowFocus: true,
    retry: false,
  })
}

/**
 * Ghi / xoá / cài đặt trả luôn state mới (như AJAX cũ) → đặt thẳng vào bộ đệm của khoảng đang xem (`key` = khoá truy vấn đang dùng);
 * `send` = khoảng đang hiện trên màn (như trang cũ gửi from / to của hai ô ngày).
 */
function useStateWrite<V>(key: FundRange, fn: (v: V) => Promise<{ state: CashFundState }>) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: fn,
    onSuccess: (res) => {
      qc.setQueryData(['cashFund', key], res.state)
      const mine = JSON.stringify(key)
      void qc.invalidateQueries({ queryKey: ['cashFund'], predicate: (q) => JSON.stringify(q.queryKey[1]) !== mine })
    },
  })
}

export const useAddCashFundEntry = (key: FundRange, send: FundRange) =>
  useStateWrite(key, (v: Omit<CashFundEntryInput, 'from' | 'to'>) => quyApi.addEntry({ ...v, ...send }))
export const useDeleteCashFundEntry = (key: FundRange, send: FundRange) => useStateWrite(key, (id: number) => quyApi.deleteEntry(id, send))
export const useSaveCashFundSettings = (key: FundRange, send: FundRange) =>
  useStateWrite(key, (v: Omit<CashFundSettingsInput, 'from' | 'to'>) => quyApi.saveSettings({ ...v, ...send }))

export function useCashTransfers() {
  return useQuery({ queryKey: ['cashTransfers', 'list'], queryFn: ({ signal }) => quyApi.transfers(signal), staleTime: 15_000, retry: false })
}

/** Form tạo / sửa: không đệm (mã phiếu xem trước, ca theo giờ, ngày hôm nay phải mới mỗi lần mở). */
export function useCashTransferForm(editId: number | string, enabled = true) {
  return useQuery({
    queryKey: ['cashTransfers', 'form', editId],
    queryFn: ({ signal }) => quyApi.transferForm(editId, signal),
    enabled,
    staleTime: 0,
    gcTime: 0,
    // Đang gõ dở mà quay lại cửa sổ thì không được tải lại (form dựng lại từ đầu, mất chữ).
    refetchOnWindowFocus: false,
    retry: false,
  })
}

export function useSaveCashTransfer(editId: number | string) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (input: CashTransferInput) => quyApi.saveTransfer(input, editId),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['cashTransfers'] })
      // Phiếu tiền mặt két trừ quỹ (sổ quỹ đọc bảng chuyển quỹ).
      void qc.invalidateQueries({ queryKey: ['cashFund'] })
    },
  })
}

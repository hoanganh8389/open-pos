import { useBootstrap } from '@/application/useBootstrap'

/**
 * Chi nhánh đang mở (bootstrap) — nhãn ở thanh lọc. Số liệu, tên nhóm hàng, hình thức thanh toán do máy chủ trả sẵn trong báo cáo
 * (NT-BH-043) nên không cần danh mục lưu trên máy.
 */
export function useReportCtx() {
  const branch = useBootstrap().data?.branch
  return { branchCode: branch?.code ?? '', branchLabel: branch ? `${branch.code} - ${branch.name}` : '' }
}

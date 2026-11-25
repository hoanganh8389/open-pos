import { useMemo } from 'react'
import { useBootstrap } from '@/api/hooks'
import { useCatalog } from '@/features/catalog/useCatalog'
import { productMap, type ReportCtx } from './salesFacts'

/** Hình thức thanh toán, chi nhánh (bootstrap) + nhóm hàng, ĐVT cơ bản, thuế suất theo mã hàng (danh mục lưu trên máy). */
export function useReportCtx() {
  const boot = useBootstrap().data
  const catalog = useCatalog().data
  return useMemo(() => {
    const ctx: ReportCtx = { methods: boot?.paymentMethods ?? [], products: productMap(catalog?.items) }
    const branch = boot?.branch
    return {
      ctx,
      branchCode: branch?.code ?? '',
      branchLabel: branch ? `${branch.code} - ${branch.name}` : '',
      /** Mã nhóm hàng có trong danh mục, xếp theo số. */
      groups: [...new Set((catalog?.items ?? []).map((p) => p.groupCode))].sort((a, b) => a.localeCompare(b, 'vi', { numeric: true })),
    }
  }, [boot, catalog])
}

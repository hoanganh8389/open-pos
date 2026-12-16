// [2026-12-03 Võ Hoàng] Bảng dòng hàng của các màn tạo phiếu (đề nghị điều chuyển, xuất điều chỉnh): cùng cột đầu + chọn ĐVT như bảng bán (đóng góp)
import { TableHead } from '@/components/ui/table'
import { Select } from '@/shared/ui/page'
import type { LineUnit } from './lineUnits'

/** Các cột đầu dùng chung: STT · SKU · Tên sản phẩm · SL · ĐVT · Tồn (cột riêng của từng màn đứng sau). */
export function LineHeadCells() {
  return (
    <>
      <TableHead className="w-12">STT</TableHead>
      <TableHead>SKU</TableHead>
      <TableHead className="min-w-64">Tên sản phẩm</TableHead>
      {/* [2026-12-16 11:20 PM Võ Hoàng] Ô SL rộng cố định — mũi tên tăng / giảm không che số (góp ý 16/12) (đóng góp) */}
      <TableHead className="w-32 min-w-32 text-right">SL</TableHead>
      <TableHead className="w-28">ĐVT</TableHead>
      <TableHead className="text-right">Tồn</TableHead>
    </>
  )
}

/** Ô ĐVT: nhiều ĐVT thì hộp chọn, một ĐVT thì chữ. */
export function UnitCell({ units, value, label, onChange }: { units: readonly LineUnit[]; value: string; label: string; onChange: (unit: string) => void }) {
  if (units.length <= 1) return <>{value}</>
  return (
    <Select aria-label={label} className="h-8 w-full" value={value} onChange={(e) => onChange(e.target.value)}>
      {units.map((u) => (
        <option key={u.unit} value={u.unit}>
          {u.unit}
        </option>
      ))}
    </Select>
  )
}

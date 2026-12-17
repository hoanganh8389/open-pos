// [2026-12-03 Võ Hoàng] Bố cục form tạo phiếu dùng chung (chốt 03/12): hai block bo viền cạnh nhau — "Thông tin phiếu" (lưới 2 cột) |
// "Tìm sản phẩm" (nút phụ như Nhập Excel ở góc phải); ô chỉ đọc nền xám. Dùng cho Tạo phiếu đề nghị điều chuyển và Tạo phiếu xuất điều
// chỉnh — hai form nhìn giống nhau. Bảng dòng hàng vẫn ở LineUnitCells (đóng góp)
// [2026-12-17 Võ Hoàng] Thêm phần DƯỚI dùng chung: DocLinesTable (khung bảng dòng hàng, cuộn trong khung) + DocFormFooter (nút lưu
//   NGOÀI khung bảng — trong hộp là dải xám chân hộp, dạng trang / tab là hàng nút canh phải). Trước đây mỗi form tự viết phần dưới nên
//   lệch nhau (đề nghị điều chuyển để nút trong khung bảng) (đóng góp)
import type { ComponentProps, ReactNode } from 'react'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { cn } from '@/lib/utils'
import { DialogFooter } from '@/components/ui/dialog'
import { DataTable, Section } from '@/shared/ui/page'
import { READONLY_FIELD_CLASS } from './docForm'

/** Hai block: trái "Thông tin phiếu" (3/5 bề ngang), phải "Tìm sản phẩm" (2/5); màn hẹp xếp dọc. */
export function DocFormLayout({
  info,
  search,
  searchActions,
  infoTitle = 'Thông tin phiếu',
  searchTitle = 'Tìm sản phẩm',
}: {
  /** Các ô của "Thông tin phiếu" — xếp lưới 2 cột (DocField className="md:col-span-2" để chiếm cả bề ngang). */
  info: ReactNode
  /** Ô tìm sản phẩm + tuỳ chọn bên dưới. */
  search: ReactNode
  /** Nút phụ ở góc phải block tìm sản phẩm (vd Nhập Excel). */
  searchActions?: ReactNode
  infoTitle?: string
  searchTitle?: string
}) {
  return (
    <div className="grid gap-3 lg:grid-cols-5">
      <Section title={infoTitle} className="lg:col-span-3">
        <div className="grid grid-cols-1 gap-2 md:grid-cols-2">{info}</div>
      </Section>
      <Section title={searchTitle} className="self-start lg:col-span-2" actions={searchActions}>
        {search}
      </Section>
    </div>
  )
}

/** Một ô trong form phiếu: nhãn nhỏ, ô nhập, dòng gợi ý (nếu có). */
export function DocField({ id, label, hint, className, children }: { id: string; label: string; hint?: ReactNode; className?: string; children: ReactNode }) {
  return (
    <div className={cn('flex flex-col gap-1', className)}>
      <Label htmlFor={id} className="text-xs text-muted-foreground">
        {label}
      </Label>
      {children}
      {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
    </div>
  )
}

/** Ô chỉ đọc (không nhập được) — nền xám, không nhận Tab. */
export function ReadOnlyInput({ className, ...props }: Omit<ComponentProps<typeof Input>, 'readOnly'>) {
  return <Input {...props} readOnly tabIndex={-1} className={cn(READONLY_FIELD_CLASS, className)} />
}

/** Khung bảng dòng hàng của form phiếu: viền, cao tối đa 50vh, cuộn ngang / dọc trong khung (không đẩy hộp rộng ra). */
export function DocLinesTable({ className, children }: { className?: string; children: ReactNode }) {
  return <DataTable className={cn('max-h-[50vh]', className)}>{children}</DataTable>
}

/** Chân form phiếu — nút lưu nằm ngoài khung bảng. `inDialog`: dải xám chân hộp (DialogFooter); không thì hàng nút canh phải. */
export function DocFormFooter({ inDialog, children }: { inDialog?: boolean; children: ReactNode }) {
  if (inDialog) return <DialogFooter>{children}</DialogFooter>
  return <div className="flex justify-end gap-2 border-t pt-3">{children}</div>
}

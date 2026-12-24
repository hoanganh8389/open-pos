// [2026-11-25 Võ Hoàng] Màn "Tạo phiếu chuyển tiền" thay trang pos-money-transfer-create (mở từ nút "Tạo phiếu nộp ngân hàng") (đóng góp)
import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { ErrorState } from '@/shared/ui/states'
import { List } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { PageShell } from '@/shared/ui/page'
import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'
import { useDirtyGuard } from '@/shared/overlay/useDirtyGuard'
import { pageTabs, useCurrentPageTab } from '@/features/sale/legacy/pageTabs'
import { TransferForm } from './TransferForm'
import { openQuyScreen } from './nav'

// Trang cũ lưu xong thì sang danh sách; ở đây mở tab danh sách (đã làm mới) và dựng lại form trống cho phiếu kế tiếp.
// Mở thẳng /pos/money-transfer-create?edit_ct_id=… (liên kết "Sửa" cũ) thì vào form sửa phiếu đó.

function parseEditId(value: string | null): number | string | null {
  if (!value || value === '0') return 0
  if (/^[0-9]+$/.test(value)) {
    const id = Number(value)
    return Number.isSafeInteger(id) && id > 0 ? id : null
  }
  return /^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i.test(value) ? value : null
}

export default function MoneyTransferCreatePage() {
  const [params, setParams] = useSearchParams()
  const tab = useCurrentPageTab()
  const editId = parseEditId(tab ? tab.param ?? null : params.get('edit_ct_id'))
  const submitGuard = useSubmitGuard()
  const [round, setRound] = useState(0)
  // Form dạng trang: còn thay đổi chưa lưu thì trình duyệt hỏi trước khi tải lại / rời trang.
  const [dirty, setDirty] = useState(false)
  useDirtyGuard({ dirty, onClose: () => {}, beforeUnload: true })
  const toList = () => openQuyScreen('Phiếu chuyển tiền', 'money-transfer')
  return (
    <PageShell
      title={editId === 0 ? 'Tạo phiếu chuyển tiền' : 'Sửa phiếu chuyển tiền'}
      actions={
        <Button size="sm" variant="outline" onClick={toList}>
          <List /> Danh sách
        </Button>
      }
    >
      <div className="max-w-5xl rounded-lg border bg-card p-4">
        {editId === null ? <ErrorState title="Mã phiếu chuyển tiền không hợp lệ." /> : <TransferForm
          key={`${editId}-${round}`}
          editId={editId}
          submitGuard={submitGuard}
          onDirtyChange={setDirty}
          onSaved={(res) => {
            toast.success(res.message || 'Đã lưu.')
            if (tab && editId) {
              pageTabs.close(tab.id)
              toList()
              return
            }
            if (editId) {
              const next = new URLSearchParams(params)
              next.delete('edit_ct_id')
              setParams(next, { replace: true })
            }
            setRound((n) => n + 1)
            toList()
          }}
        />}
      </div>
    </PageShell>
  )
}

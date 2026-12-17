// [2026-11-25 Võ Hoàng] Màn "Tạo phiếu chuyển tiền" thay trang pos-money-transfer-create (mở từ nút "Tạo phiếu nộp ngân hàng") (đóng góp)
import { useState } from 'react'
import { List } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { PageShell } from '@/shared/ui/page'
import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'
import { TransferForm } from './TransferForm'
import { openQuyScreen } from './nav'

// Trang cũ lưu xong thì sang danh sách; ở đây mở tab danh sách (đã làm mới) và dựng lại form trống cho phiếu kế tiếp.
// Mở thẳng /pos/money-transfer-create?edit_ct_id=… (liên kết "Sửa" cũ) thì vào form sửa phiếu đó.

function editIdFromUrl(): number {
  if (typeof location === 'undefined') return 0
  const n = Number(new URLSearchParams(location.search).get('edit_ct_id'))
  return Number.isFinite(n) && n > 0 ? Math.floor(n) : 0
}

export default function MoneyTransferCreatePage() {
  const [editId, setEditId] = useState(editIdFromUrl)
  const submitGuard = useSubmitGuard()
  const [round, setRound] = useState(0)
  const toList = () => openQuyScreen('Phiếu chuyển tiền', 'money-transfer')
  return (
    <PageShell
      title={editId ? 'Sửa phiếu chuyển tiền' : 'Tạo phiếu chuyển tiền'}
      actions={
        <Button size="sm" variant="outline" onClick={toList}>
          <List /> Danh sách
        </Button>
      }
    >
      <div className="max-w-5xl rounded-lg border bg-card p-4">
        <TransferForm
          key={`${editId}-${round}`}
          editId={editId}
          submitGuard={submitGuard}
          onSaved={(res) => {
            toast.success(res.message || 'Đã lưu.')
            setEditId(0)
            setRound((n) => n + 1)
            toList()
          }}
        />
      </div>
    </PageShell>
  )
}

import { act, fireEvent, render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { afterEach, expect, it, vi } from 'vitest'
import { pageTabs, PageTabContext, tabTarget } from '@/features/sale/legacy/pageTabs'
import MoneyTransferCreatePage from './MoneyTransferCreatePage'

vi.mock('./TransferForm', () => ({
  TransferForm: ({ editId, onSaved }: { editId: string | number; onSaved: (res: { message: string }) => void }) => (
    <>
      <div data-testid="cash-transfer-edit-id">{editId}</div>
      <button onClick={() => onSaved({ message: 'Đã lưu.' })}>Save</button>
    </>
  ),
}))

const open = (query: string) => render(
  <MemoryRouter initialEntries={['/money-transfer-create' + query]}><MoneyTransferCreatePage /></MemoryRouter>,
)

it.each(['11', '4e2ea75f-f614-4a24-a476-d9705330d391'])('opens the requested legacy cash transfer %s', (id) => {
  open('?edit_ct_id=' + id)
  expect(screen.getByRole('heading', { name: 'Sửa phiếu chuyển tiền' })).toBeInTheDocument()
  expect(screen.getByTestId('cash-transfer-edit-id')).toHaveTextContent(id)
})

it('rejects an invalid edit link before showing the transfer form', () => {
  open('?edit_ct_id=11.9')
  expect(screen.getByRole('alert')).toHaveTextContent('Mã phiếu chuyển tiền không hợp lệ.')
  expect(screen.queryByTestId('cash-transfer-edit-id')).toBeNull()
})

it('opens a blank form when no edit ID is specified', () => {
  open('')
  expect(screen.getByRole('heading', { name: 'Tạo phiếu chuyển tiền' })).toBeInTheDocument()
  expect(screen.getByTestId('cash-transfer-edit-id')).toHaveTextContent('0')
})

afterEach(() => pageTabs.reset())

it('opens the linked edit tab and closes only that tab after saving', () => {
  const uuid = '4e2ea75f-f614-4a24-a476-d9705330d391'
  const target = tabTarget('/pos-money-transfer-create?edit_ct_id=' + uuid)
  expect(target).toEqual({ route: 'money-transfer-create', param: uuid })
  act(() => {
    pageTabs.open('New transfer', { route: 'money-transfer-create' })
    pageTabs.open('Edit transfer', '/pos-money-transfer-create?edit_ct_id=' + uuid)
  })
  const editTab = pageTabs.get().tabs.find(t => t.param === uuid)!
  render(
    <MemoryRouter initialEntries={['/?edit_ct_id=11']}>
      <div id="pos-page-tab-host">
        <PageTabContext.Provider value={editTab}><MoneyTransferCreatePage /></PageTabContext.Provider>
      </div>
    </MemoryRouter>,
  )
  expect(screen.getByTestId('cash-transfer-edit-id')).toHaveTextContent(uuid)
  fireEvent.click(screen.getByRole('button', { name: 'Save' }))
  const { tabs, active } = pageTabs.get()
  expect(tabs.some(t => t.id === editTab.id)).toBe(false)
  expect(tabs.some(t => t.label === 'New transfer')).toBe(true)
  expect(tabs.find(t => t.id === active)?.route).toBe('money-transfer')
})

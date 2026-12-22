import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { expect, it, vi } from 'vitest'
import { toast } from 'sonner'
import { ExcelExportButton } from './ExcelExportButton'

vi.mock('sonner', () => ({ toast: { info: vi.fn(), error: vi.fn() } }))

it('blocks repeated clicks while writing and lets the operator retry after an error', async () => {
  const download = vi.fn<() => Promise<void>>()
  let rejectDownload!: (error: Error) => void
  const pending = new Promise<void>((_, reject) => { rejectDownload = reject })
  download.mockReturnValueOnce(pending).mockResolvedValueOnce(undefined)
  render(<ExcelExportButton hasRows emptyMessage="Không có dữ liệu." download={download} />)
  const button = screen.getByRole('button', { name: 'Xuất Excel' })
  act(() => {
    fireEvent.click(button)
    fireEvent.click(button)
  })
  expect(download).toHaveBeenCalledTimes(1)
  expect(button).toBeDisabled()

  await act(async () => rejectDownload(new Error('download failed')))
  expect(toast.error).toHaveBeenCalledExactlyOnceWith('Không xuất được Excel.')
  expect(button).toBeEnabled()

  fireEvent.click(button)
  await waitFor(() => expect(button).toBeEnabled())
  expect(download).toHaveBeenCalledTimes(2)
})

it('shows the empty message without writing a workbook', () => {
  const download = vi.fn()
  render(<ExcelExportButton hasRows={false} emptyMessage="Không có dữ liệu." download={download} />)
  fireEvent.click(screen.getByRole('button', { name: 'Xuất Excel' }))
  expect(toast.info).toHaveBeenCalledExactlyOnceWith('Không có dữ liệu.')
  expect(download).not.toHaveBeenCalled()
})

it('shows a custom label when the screen names the export', async () => {
  const download = vi.fn<() => Promise<void>>().mockResolvedValue(undefined)
  render(<ExcelExportButton hasRows emptyMessage="Không có dữ liệu." download={download}>Xuất đầy đủ</ExcelExportButton>)
  fireEvent.click(screen.getByRole('button', { name: 'Xuất đầy đủ' }))
  await waitFor(() => expect(download).toHaveBeenCalledTimes(1))
})

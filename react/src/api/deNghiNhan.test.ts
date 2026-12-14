// [2026-12-09 11:45 PM Võ Hoàng] NGHIEM-THU — NT-BH-107: shop nhận duyệt / từ chối đề nghị điều chuyển trên máy bán (đóng góp)
import { beforeEach, describe, expect, it, vi } from 'vitest'

const calls: { path: string; opts: Record<string, unknown> }[] = []
let reply: (path: string, opts: Record<string, unknown>) => unknown = () => ({})

vi.mock('@/api/client', () => ({
  KETOAN_MODULE: true,
  CORE_BASE: '/core',
  request: vi.fn(async (path: string, opts: Record<string, unknown> = {}) => {
    calls.push({ path, opts })
    return { data: reply(path, opts), replayed: false }
  }),
}))
vi.mock('@/features/checkout/checkout', () => ({ localBusinessDate: () => '2026-12-09' }))

const { useSession } = await import('@/api/session')
const { dnApproveReceive, dnCanApproveReceive, dnRejectReceive, isReceiveDecidable } = await import('./deNghiKetoan')

const step = (i: number) => (calls[i]?.opts.body as { step?: string } | undefined)?.step

beforeEach(() => {
  calls.length = 0
  useSession.setState({ branchCode: 'CH03', branches: [{ code: 'CH03', name: 'Cửa hàng 03' }], user: { id: 'u1', name: 'NV', roles: [] } } as never)
})

describe('NT-BH-107 — shop nhận duyệt đề nghị trên máy bán', () => {
  it('chỉ đề nghị Chờ duyệt chuyển về đúng shop mới có nút', () => {
    expect(isReceiveDecidable({ status: 'pending', htsoft_branch_to_code: 'CH03' })).toBe(true)
    expect(isReceiveDecidable({ status: 'pending', htsoft_branch_to_code: 'CN01' })).toBe(false)
    expect(isReceiveDecidable({ status: 'converted', htsoft_branch_to_code: 'CH03' })).toBe(false)
  })

  it('quyền theo danh mục kế toán; kế toán cũ thiếu trường → không', async () => {
    reply = () => ({ canApproveReceive: true, canCreateTransfer: true })
    expect(await dnCanApproveReceive()).toBe(true)
    reply = () => ({})
    expect(await dnCanApproveReceive()).toBe(false)
    reply = () => ({ canApproveReceive: true, canCreateTransfer: false })
    expect(await dnCanApproveReceive()).toBe(false)
  })

  it('duyệt: chuẩn bị → lập KHO01 ở lõi → ghi phiếu vào đề nghị', async () => {
    reply = (path) =>
      path === '/kho/transfers' ? { id: 41, docNo: 'CK2600041', status: 'shipped' } : { phieu: { docNo: 'DNDC-CH02-2612-0001' }, payload: { fromBranchCode: 'CH02' } }
    const msg = await dnApproveReceive(7, 'ok')
    expect(calls.map((c) => c.path)).toEqual(['/de-nghi-dieu-chuyen/phieu/7/duyet-nhan', '/kho/transfers', '/de-nghi-dieu-chuyen/phieu/7/duyet-nhan'])
    expect(calls[0]!.opts.body).toEqual({ branchCode: 'CH03', step: 'prepare', note: 'ok' })
    expect(calls[1]!.opts).toMatchObject({ base: '/core', method: 'POST', body: { fromBranchCode: 'CH02' } })
    expect(calls[2]!.opts.body).toEqual({ branchCode: 'CH03', step: 'record', transfer: { id: '41', docNo: 'CK2600041', status: 'shipped' } })
    expect(msg).toContain('CK2600041')
  })

  it('KHO01 lỗi (thiếu tồn…) → bỏ chuẩn bị, ném lỗi thật', async () => {
    reply = (path) => {
      if (path === '/kho/transfers') throw new Error('Không đủ tồn')
      return { phieu: { docNo: 'X' }, payload: {} }
    }
    await expect(dnApproveReceive(7)).rejects.toThrow('Không đủ tồn')
    expect(step(0)).toBe('prepare')
    expect(step(2)).toBe('abort')
  })

  it('từ chối: gửi lý do + chi nhánh nhận', async () => {
    reply = () => ({ docNo: 'DNDC-1' })
    expect(await dnRejectReceive(7, 'Shop đủ hàng')).toContain('DNDC-1')
    expect(calls[0]).toMatchObject({ path: '/de-nghi-dieu-chuyen/phieu/7/tu-choi-nhan', opts: { body: { branchCode: 'CH03', reason: 'Shop đủ hàng' } } })
  })
})

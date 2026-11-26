import 'fake-indexeddb/auto'
import { afterAll, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { exchangeTicket } from '@/api/auth'
import { fetchReportAll, REPORT_PATHS } from '@/api/hooks/reports'
import type { ItemGroup, SalesLineRow } from '@/api/types'
import { localBusinessDate } from '@/features/checkout/checkout'
import { resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { COST_COLUMN, DAILY_COLUMNS } from './columns'
import { footerValue, gridSheet } from './grid'
import { expText, flattenGroups, groupsParam, lotText, monthRange, rangeProblem, withDescendants } from './salesFacts'
import { SKU_A, line, order, seed } from './testFixtures'

const G = (code: string, name: string, parentCode: string | null = null): ItemGroup => ({ code, name, fullName: '', parentCode, isActive: true })
const groups = [G('SUA-NUOC', 'Sữa nước', 'SUA'), G('SUA', 'Sữa'), G('SUA-BOT', 'Sữa bột', 'SUA'), G('BIM', 'Bỉm'), G('SB-1', 'Sữa bột trẻ em', 'SUA-BOT')]

describe('salesFacts', () => {
  it('khoảng ngày: tối đa 92 ngày (hai đầu tính cả), đến trước từ, thiếu ngày', () => {
    expect(rangeProblem('2026-09-01', '2026-12-01')).toBeNull() // 92 ngày
    expect(rangeProblem('2026-09-01', '2026-12-02')).toMatch(/Khoảng ngày tối đa 92 ngày \(đang chọn 93 ngày\)/)
    expect(rangeProblem('2026-11-02', '2026-11-01')).toMatch(/Đến ngày/)
    expect(rangeProblem('', '2026-11-01')).toMatch(/Chọn đủ/)
  })

  it('tháng: tới hôm nay, tháng chưa tới rỗng', () => {
    expect(monthRange(2026, 11, '2026-11-25')).toEqual({ from: '2026-11-01', to: '2026-11-25' })
    expect(monthRange(2026, 2, '2026-11-25')).toEqual({ from: '2026-02-01', to: '2026-02-28' })
    expect(monthRange(2026, 12, '2026-11-25')).toBeNull()
  })

  it('cây nhóm: cha trước con, đường "Sữa / Sữa bột"; chọn cha gồm cả con cháu; tham số groups', () => {
    expect(flattenGroups(groups).map((n) => [n.path, n.depth])).toEqual([
      ['Bỉm', 0], ['Sữa', 0], ['Sữa / Sữa bột', 1], ['Sữa / Sữa bột / Sữa bột trẻ em', 2], ['Sữa / Sữa nước', 1],
    ])
    expect([...withDescendants(['SUA-BOT'], groups)].sort()).toEqual(['SB-1', 'SUA-BOT'])
    expect(withDescendants(['SUA'], groups).size).toBe(4)
    expect(groupsParam(new Set())).toBeUndefined()
    expect(groupsParam(new Set(['SUA', 'BIM']))).toBe('BIM,SUA')
  })

  it('số lô / hạn dùng: một lô, nhiều lô', () => {
    expect(lotText([])).toBe('')
    expect(lotText([{ lotNo: 'L2511', expDate: '2027-06-30', qty: 2 }])).toBe('L2511')
    const two = [{ lotNo: 'L1', expDate: '2027-01-31', qty: 2 }, { lotNo: 'L2', expDate: null, qty: 1 }]
    expect(lotText(two)).toBe('L1 (2), L2 (1)')
    expect(expText(two)).toBe('31/01/2027')
  })

  it('chân bảng: lấy meta.sums khi có; cột Giá vốn tháng chưa tính hiện ghi chú, không cộng', () => {
    const rows = [
      { costAmount: 500000, costStatus: 'ok' },
      { costAmount: null, costStatus: 'not_run', costNote: 'Chưa tính giá vốn tháng 11/2026' },
    ] as SalesLineRow[]
    expect(COST_COLUMN.value(rows[1]!)).toBe('Chưa tính giá vốn tháng 11/2026')
    expect(footerValue(COST_COLUMN, rows)).toBe(500000)
    expect(footerValue(COST_COLUMN, rows, { cost: 9_999_000 })).toBe(9_999_000)
    expect(footerValue(COST_COLUMN, rows, {})).toBeNull()
  })

  it('Excel theo ngày có dòng tổng', () => {
    const rows = [
      { key: '2026-11-01', date: '2026-11-01', qty: 0, revenue: 0, ratio: 0 },
      { key: '2026-11-02', date: '2026-11-02', qty: 1, revenue: 100000, ratio: 100 },
    ]
    const sheet = gridSheet(DAILY_COLUMNS, rows, 'ngày')
    expect(sheet[0]).toEqual(['STT', 'Ngày', 'Số lượng', 'Doanh thu', 'Tỉ trọng'])
    expect(sheet[1]?.[1]).toBe('01/11/2026')
    expect(sheet.at(-1)).toEqual(['', 'Tổng 2 ngày', 1, 100000, '100,00%'])
  })
})

describe('fetchReportAll (Xuất Excel)', () => {
  const today = localBusinessDate()
  beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
  afterAll(() => server.close())
  beforeEach(async () => {
    resetDb()
    setScenarios([])
    setLatency(0)
    await exchangeTicket('test-ticket')
    // 1.201 dòng hàng → 3 trang 500.
    const lines = Array.from({ length: 1201 }, (_, i) => line(`l${i}`, { sku: SKU_A, qty: 1, price: 1000 }))
    seed([order('o1', { code: 'S1BT00001', date: today, lines })])
  })

  it('tải đủ mọi trang 500 dòng của khoảng lọc', async () => {
    const r = await fetchReportAll<SalesLineRow>(REPORT_PATHS.lines, { from: today, to: today, kind: 'all' })
    expect(r).toMatchObject({ total: 1201, tooMany: false })
    expect(r.items).toHaveLength(1201)
    expect(new Set(r.items.map((x) => x.key)).size).toBe(1201)
  })

  it('quá trần thì không tải, báo tooMany', async () => {
    const r = await fetchReportAll<SalesLineRow>(REPORT_PATHS.lines, { from: today, to: today, kind: 'all' }, 1000)
    expect(r).toEqual({ items: [], total: 1201, tooMany: true })
  })
})

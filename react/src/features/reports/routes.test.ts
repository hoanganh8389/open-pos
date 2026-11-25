import { describe, expect, it } from 'vitest'
import { tabTarget } from '@/features/sale/legacy/pageTabs'

// Menu POS cũ mở 5 trang báo cáo bán hàng thành tab màn React (không còn iframe trang cũ).

describe('tab báo cáo bán hàng', () => {
  it.each([
    ['pos-sales-report', 'sales-report'],
    ['pos-sales-summary', 'sales-summary'],
    ['pos-sales-collection-report', 'sales-collection'],
    ['pos-category-sales-report', 'category-sales'],
    ['pos-daily-sales-report', 'daily-sales'],
  ])('/%s/ → màn React %s', (slug, route) => {
    expect(tabTarget(`http://localhost/${slug}/`, 'http://localhost')).toEqual({ route })
  })
})

// [2026-11-25 Võ Hoàng] Kiểm Excel phiếu cũ (website) của 2 màn đăng ký max: xuất danh sách / chi tiết (đóng góp)
import { describe, expect, it } from 'vitest'
import type { ExDetail, NwDetail } from '@/api/thietLap'
import { EX_DETAIL_HEADERS, EX_LIST_HEADERS, NW_LIST_HEADERS, exDetailSheets, exListSheet, nwDetailSheets, nwListSheet } from './stockMaxExcel'

describe('nội dung tệp xuất (hàm thuần)', () => {
  it('hàng có sẵn: danh sách + chi tiết (đầu phiếu, cột như PHP, cảnh báo lệch max) + sheet Lịch sử', () => {
    const list = exListSheet([{ request_id: 1, request_code: 'DK1', request_title: 'Max 11', status: 'submitted', status_label: 'Chờ kho duyệt', shop_blog_name_cache: 'Shop A', item_count: 3, changed_count: 2, summary: 'tóm tắt', created_at: '2026-11-20' }])
    expect(list.name).toBe('Phiếu đăng ký max')
    expect(list.rows[0]).toEqual(EX_LIST_HEADERS)
    expect(list.rows[1]).toEqual(['DK1', 'Max 11', 'Shop A', 'Chờ kho duyệt', 2, 'tóm tắt', '', '2026-11-20', ''])
    const d = {
      request: { request_id: 1, request_code: 'DK1', status: 'approved', status_label: 'Đã duyệt', shop_blog_name_cache: 'Shop A', note: 'n shop', warehouse_note: 'n kho' },
      items: [{ item_id: 11, product_sku: 'A', product_name: 'Hàng A', current_max_qty: '30.0000', latest_max_qty: '32', proposed_max_qty: '45', warehouse_max_qty: null, shop_note: 'Tết', warehouse_note: '', snapshot_changed: true }],
      logs: [{ action: 'approve', created_at: '2026-11-21 08:00', actor_user_id: 5, actor_blog_id: 1, note: 'Kho duyệt', new_value: null }],
    } as unknown as ExDetail
    const [detail, logs] = exDetailSheets(d)
    expect(detail!.name).toBe('Chi tiết')
    expect(detail!.rows[0]).toEqual(['Mã phiếu', 'DK1', 'Shop', 'Shop A', 'Trạng thái', 'Đã duyệt'])
    expect(detail!.rows[3]).toEqual(EX_DETAIL_HEADERS)
    expect(detail!.rows[4]).toEqual(['A', 'Hàng A', 30, 32, 45, '', 'Tết', '', 'Max hiện tại đã khác max lúc tạo phiếu'])
    expect(logs!.name).toBe('Lịch sử')
    expect(logs!.rows[1]).toEqual(['2026-11-21 08:00', 'approve', 5, 1, 'Kho duyệt'])
  })

  it('hàng mới: danh sách + ma trận sản phẩm × shop (tổng cộng), ghi chú shop, lịch sử có nhãn thao tác', () => {
    const list = nwListSheet([{ request_id: 7, request_code: 'DKMAX-7', request_title: 'Meiji', status: 'open', status_label: 'Đang đăng ký', item_count: 2, real_shop_count: 2, filled_cells: 3 }])
    expect(list.rows).toEqual([NW_LIST_HEADERS, ['DKMAX-7', 'Meiji', 'Đang đăng ký', 2, 2, 3]])
    const d = {
      request: { request_id: 7, request_code: 'DKMAX-7', status: 'open' },
      items: [{ request_item_id: 71, product_sku: 'MEIJI-01', product_name: 'Meiji Step', thumbnail_url: 'https://x/a.png', suggested_price: '520000' }],
      shops: [
        { request_shop_id: 81, target_blog_id: 2, target_blog_code_cache: 'SHOP2', target_blog_name_cache: 'Shop 2' },
        { request_shop_id: 82, target_blog_id: 3, target_blog_code_cache: null, target_blog_name_cache: 'Shop 3' },
      ],
      values: { '71': { '81': { max_qty: '6', note: 'kệ nhỏ' }, '82': { max_qty: '4', note: null } } },
      logs: [{ action: 'create_request', created_at: '2026-11-21', note: 'Tạo' }],
    } as unknown as NwDetail
    const [matrix, notes, logs] = nwDetailSheets(d)
    expect(matrix!.name).toBe('Đăng ký max')
    expect(matrix!.rows[0]).toEqual(['Mã SKU', 'Tên hàng', 'Hình ảnh (URL)', 'Giá bán lẻ đề xuất', 'Tổng cộng', 'SHOP2', '3'])
    expect(matrix!.rows[1]).toEqual(['', '', '', '', '', 'Shop 2', 'Shop 3'])
    expect(matrix!.rows[2]).toEqual(['MEIJI-01', 'Meiji Step', 'https://x/a.png', 520000, 10, 6, 4])
    expect(notes!.rows).toEqual([['Mã SKU', 'Tên hàng', 'Shop', 'Max', 'Ghi chú'], ['MEIJI-01', 'Meiji Step', 'SHOP2 — Shop 2', 6, 'kệ nhỏ']])
    expect(logs!.rows[1]![1]).toBe('Tạo phiếu')
    // PHP trả values = [] khi chưa có ô nào.
    expect(nwDetailSheets({ ...d, values: [] })[0]!.rows[2]).toEqual(['MEIJI-01', 'Meiji Step', 'https://x/a.png', 520000, 0, '', ''])
  })
})

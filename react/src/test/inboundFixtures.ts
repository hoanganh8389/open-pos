import type { Bootstrap, SequenceReservation } from '@/api/types'

// Dữ liệu mẫu HỢP LỆ cho test chỉ quan tâm phía gửi (query / thân) của bootstrap và xin dải số: từ G1 (api/inbound) phản hồi rỗng
// `{}` không còn qua được lớp kiểm. Khuôn theo output của module pos kế toán (actions/bootstrap-get.ts, sequence-reserve.ts).

export function validBootstrap(branch: string, sale: string[] = []): Bootstrap {
  return {
    branch: { code: branch, name: 'Shop ' + branch, taxCode: '0101234567', address: '' },
    user: { id: 'user:1', name: 'Thu ngân', roles: [] },
    menu: ['sale'],
    paymentMethods: [{ code: 'TM', name: 'Tiền mặt', kind: 'cash', accountingCode: 'TM' }],
    exportReasons: [{ code: 'XBA', name: 'Xuất bán' }],
    saleSources: [],
    minTotal: 0,
    openShift: null,
    reservedCodes: { sale },
    coreVersion: '',
    catalogVersion: '1-0',
    promotionsVersion: '',
  } as Bootstrap
}

export function validReservation(codes: string[] = []): SequenceReservation {
  return { kind: 'sale', codes, expiresAt: new Date(Date.now() + 3_600_000).toISOString() }
}

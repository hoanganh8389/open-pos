// [2026-12-23 10:59 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 4: test đo lệch giờ máy chủ kế toán (đóng góp)
import { beforeEach, describe, expect, it } from 'vitest'
import { measureSkew, noteServerTime, secondsLeft, skewMessage, skewText, skewWarn, useClockSkew } from './clockSkew'

const T = Date.parse('2026-12-23T10:00:00.000Z')

describe('lệch giờ máy chủ kế toán', () => {
  beforeEach(() => useClockSkew.setState({ skewMs: null, source: null }))

  it('độ lệch = giờ máy chủ − giữa lúc gửi và lúc nhận', () => {
    // Máy chủ chậm 1 giờ: trả lời lúc 09:00:01 (giờ nó), máy gửi 10:00:00, nhận 10:00:02.
    expect(measureSkew('2026-12-23T09:00:01.000Z', T, T + 2000)).toBe(-3_600_000)
    expect(measureSkew('2026-12-23T10:00:31.000Z', T, T + 2000)).toBe(30_000)
    // Header Date (giây, GMT).
    expect(measureSkew('Wed, 23 Dec 2026 09:00:00 GMT', T, T)).toBe(-3_600_000)
    expect(measureSkew(undefined, T, T)).toBeNull()
    expect(measureSkew('rác', T, T)).toBeNull()
  })

  it('cảnh báo khi lệch quá 1 phút, câu báo theo phút', () => {
    expect(skewWarn(null)).toBe(false)
    expect(skewWarn(60_000)).toBe(false)
    expect(skewWarn(-61_000)).toBe(true)
    expect(skewText(-3_600_000)).toBe('chậm 60 phút')
    expect(skewText(90_000)).toBe('nhanh 2 phút')
    expect(skewMessage(-3_600_000)).toBe('Giờ máy chủ kế toán chậm 60 phút so với giờ thật — báo kỹ thuật chỉnh giờ (NTP). Mã QR có thể hết hạn sai.')
  })

  it('thời gian còn lại của mã QR tính theo giờ máy chủ', () => {
    // Máy chủ chậm 1 giờ đặt hạn = 09:05 (giờ nó). Theo giờ máy bán thì đã qua; theo giờ máy chủ còn 5 phút.
    const exp = '2026-12-23T09:05:00.000Z'
    expect(secondsLeft(exp, T, null)).toBe(0)
    expect(secondsLeft(exp, T, -3_600_000)).toBe(300)
    expect(secondsLeft(Date.parse(exp), T, -3_600_000)).toBe(300)
    expect(secondsLeft('không phải ngày', T, 0)).toBe(0)
  })

  it('serverNow của bootstrap thắng header Date; không có nguồn thì không ghi', () => {
    noteServerTime(null, T, T, 'serverNow')
    expect(useClockSkew.getState().skewMs).toBeNull()
    noteServerTime('Wed, 23 Dec 2026 09:00:00 GMT', T, T, 'dateHeader')
    expect(useClockSkew.getState()).toMatchObject({ skewMs: -3_600_000, source: 'dateHeader' })
    noteServerTime('2026-12-23T10:00:05.000Z', T, T, 'serverNow')
    expect(useClockSkew.getState()).toMatchObject({ skewMs: 5000, source: 'serverNow' })
    noteServerTime('Wed, 23 Dec 2026 09:00:00 GMT', T, T, 'dateHeader')
    expect(useClockSkew.getState().skewMs).toBe(5000)
  })
})

// [2026-11-25 Võ Hoàng] Màn Nhật ký hoạt động (thay pos-activity-log.php, nhật ký website) (đóng góp)
import { useState } from 'react'
import { RefreshCw } from 'lucide-react'
import { useActivityLog } from '@/api/hooks/wpPages'
import type { ActivityLogReport, ActivityShop } from '@/api/types'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { DateRange, Empty, PageShell, Select } from '@/shared/ui/page'
import { cn } from '@/lib/utils'
import { BAND_TONE, boardView, coverTone, dayLabel, heightClass, hourBars, lastOrderText, minutesText, widthClass } from './activityLog'

// Giữ thứ tự trang cũ: lời nhắc "mọi thao tác đều được ghi", số của shop (mức tương tác, đơn, thao tác, đơn gần nhất), mục tiêu hôm
// nay, mở phần mềm suốt ca, khung giờ, từng ngày, các shop khác (không xếp hạng), nhật ký chi tiết. Lọc: khoảng ngày + loại thao tác.

const vi = (n: number, digits = 0) => n.toLocaleString('vi-VN', { maximumFractionDigits: digits, minimumFractionDigits: digits })
const viDay = (ymd: string) => ymd.split('-').reverse().join('/')

function Bar({ percent, tone, className }: { percent: number; tone: string; className?: string }) {
  return (
    <div className={cn('h-2 overflow-hidden rounded-full bg-muted', className)}>
      <div className={cn('h-full rounded-full', tone, widthClass(percent))} />
    </div>
  )
}

export default function ActivityLogPage() {
  const [f, setF] = useState<{ from?: string; to?: string; act?: string }>({})
  const [showAll, setShowAll] = useState(false)
  const q = useActivityLog(f)
  const d = q.data

  return (
    <PageShell
      title="Nhật ký hoạt động"
      actions={
        d && (
          <>
            <DateRange from={d.from} to={d.to} onChange={(from, to) => setF((x) => ({ ...x, from, to }))} />
            <Select aria-label="Loại thao tác" value={f.act ?? ''} onChange={(e) => setF((x) => ({ ...x, act: e.target.value }))}>
              <option value="">Mọi thao tác</option>
              {d.actionTypes.map((t) => (
                <option key={t.key} value={t.key}>
                  {t.label}
                </option>
              ))}
            </Select>
            <Button size="sm" variant="outline" onClick={() => void q.refetch()} disabled={q.isFetching}>
              <RefreshCw /> Làm mới
            </Button>
          </>
        )
      }
    >
      {q.isError ? (
        <Empty>Không tải được nhật ký: {(q.error as Error).message}</Empty>
      ) : !d ? (
        <Empty>Đang tải nhật ký...</Empty>
      ) : (
        <ActivityBody d={d} showAll={showAll} onShowAll={setShowAll} />
      )}
    </PageShell>
  )
}

function ActivityBody({ d, showAll, onShowAll }: { d: ActivityLogReport; showAll: boolean; onShowAll: (v: boolean) => void }) {
  const s = d.summary
  const bars = hourBars(s.byHour)
  const board = boardView(d.board, showAll)
  return (
    <>
      <div className="rounded-lg border border-warning/50 bg-warning/10 p-3 text-sm">
        <p>
          <strong>Mọi thao tác trên phần mềm đều được ghi lại</strong> kể từ ngày <strong>{viDay(d.announceFrom)}</strong>: đăng nhập, tìm
          sản phẩm, tạo đơn, xem báo cáo, mở lại đơn cũ…
        </p>
        <p>
          Ban lãnh đạo dùng số liệu này để nắm mức độ sử dụng phần mềm mới. Số của shop mình hiện ngay dưới đây, cùng hoạt động chung của
          các shop khác — không có gì giấu. Mỗi lần xem tối đa {d.maxDays} ngày.
        </p>
      </div>

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div className={cn('rounded-lg border-2 p-3', BAND_TONE[d.band.key] ?? BAND_TONE.none)}>
          <div className="text-xs font-semibold uppercase text-muted-foreground">Mức tương tác của shop</div>
          <div className="text-xl font-bold">{d.band.label}</div>
          <div className="text-xs text-muted-foreground">{d.band.hint}</div>
        </div>
        <Kpi label="Đơn đã tạo" value={vi(s.orders)} hint="trong khoảng ngày đã chọn" />
        <Kpi label="Lượt thao tác" value={vi(s.events)} hint="mọi thao tác đã ghi trong khoảng này" />
        <Kpi label="Đơn gần nhất" value={lastOrderText(s.lastOrderAt)} hint="tạo trên phần mềm mới" />
      </div>

      <Card size="sm" className={d.goal.reached ? 'ring-success/50' : undefined}>
        <CardHeader>
          <CardTitle>Mục tiêu hôm nay</CardTitle>
          <CardDescription>
            Hôm nay <strong>{vi(d.goal.today)}</strong> đơn · Hôm qua <strong>{vi(d.goal.yesterday)}</strong> đơn
          </CardDescription>
        </CardHeader>
        <CardContent className="space-y-2">
          <Bar percent={d.goal.percent} tone={d.goal.reached ? 'bg-success' : 'bg-primary'} className="h-3" />
          <p className="text-sm">
            {d.goal.yesterday === 0 && d.goal.today === 0
              ? 'Hôm qua shop chưa tạo đơn nào trên phần mềm mới, nên chưa có mốc để so. Tạo đơn đầu tiên hôm nay để bắt đầu có mốc.'
              : d.goal.reached
                ? 'Đã bằng hoặc vượt hôm qua. Giữ nhịp này là shop nằm trong nhóm dùng phần mềm đều nhất.'
                : `Cần thêm ${vi(d.goal.remaining)} đơn nữa để bằng hôm qua.`}
          </p>
        </CardContent>
      </Card>

      {s.orders === 0 && (
        <div className="rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive">
          <strong>Shop chưa tạo đơn nào trên phần mềm mới trong khoảng này.</strong> Số này đang được báo cáo lên cấp trên. Nếu shop vẫn
          đang bán bằng phần mềm cũ, hãy nhập song song để số liệu phản ánh đúng.
        </div>
      )}

      <Card size="sm">
        <CardHeader>
          <CardTitle>Mở phần mềm suốt ca</CardTitle>
          <CardDescription>
            Ca đề nghị: {String(d.shift.start).padStart(2, '0')}:00 – {String(d.shift.end).padStart(2, '0')}:59
          </CardDescription>
        </CardHeader>
        <CardContent className="grid gap-4 md:grid-cols-3">
          <div className="space-y-1">
            <div className="flex justify-between text-sm">
              <span className="text-muted-foreground">Giờ có dùng trong ca</span>
              <strong>
                {s.shiftHoursCovered}/{s.shiftHoursTotal} giờ
              </strong>
            </div>
            <Bar percent={Math.max(2, s.shiftPercent)} tone={coverTone(s.shiftPercent)} className="h-3" />
            <p className="text-xs text-muted-foreground">{s.shiftPercent}% khung giờ trong ca có thao tác</p>
          </div>
          <div>
            <div className="text-sm text-muted-foreground">Thời lượng dùng (ước lượng)</div>
            <div className="text-xl font-bold">{vi(s.hours, 1)} giờ</div>
            <p className="text-xs text-muted-foreground">cộng dồn cả khoảng đang xem</p>
          </div>
          <p className="text-sm">
            Mở phần mềm <strong>từ đầu giờ làm đến hết ca</strong> và nhập đơn song song. Giờ nào không có thao tác sẽ hiện là khoảng trống
            trong báo cáo gửi cấp trên.
          </p>
        </CardContent>
      </Card>

      <Card size="sm">
        <CardHeader>
          <CardTitle>Khung giờ hoạt động</CardTitle>
          <CardDescription>
            Cột đậm là số đơn, nền nhạt là tổng thao tác.{s.peakHour !== null && ` Đông nhất: ${String(s.peakHour).padStart(2, '0')}:00.`}
          </CardDescription>
        </CardHeader>
        <CardContent>
          <div className="flex h-36 items-end gap-1 overflow-x-auto" aria-label="Khung giờ hoạt động">
            {bars.map((b) => (
              <div key={b.hour} className="flex h-full min-w-6 flex-1 flex-col items-center justify-end" title={`${String(b.hour).padStart(2, '0')}:00 — ${b.orders} đơn, ${b.events} thao tác`}>
                <span className={cn('text-xs', b.hour === s.peakHour ? 'font-bold text-primary' : 'text-muted-foreground')}>{b.orders > 0 ? b.orders : ''}</span>
                <div className="relative flex h-28 w-full items-end">
                  <div className={cn('relative w-full rounded-t bg-muted', heightClass(Math.max(2, b.eventsPct)))}>
                    {b.ordersPct > 0 && (
                      <div className={cn('absolute bottom-0 w-full rounded-t', b.hour === s.peakHour ? 'bg-primary' : 'bg-primary/60', heightClass((b.ordersPct / Math.max(b.eventsPct, 1)) * 100))} />
                    )}
                  </div>
                </div>
                <span className="text-xs text-muted-foreground">{b.hour}</span>
              </div>
            ))}
          </div>
          {s.events === 0 && <p className="mt-2 text-center text-sm text-muted-foreground">Chưa có thao tác nào trong khoảng này.</p>}
        </CardContent>
      </Card>

      <Card size="sm">
        <CardHeader>
          <CardTitle>Từng ngày</CardTitle>
          <CardDescription>Mở lúc mấy giờ, thao tác cuối lúc nào, dùng bao lâu. Ngày trống là ngày phần mềm không được mở lần nào.</CardDescription>
        </CardHeader>
        <CardContent>
          <Table className="text-dense">
            <TableHeader>
              <TableRow>
                <TableHead>Ngày</TableHead>
                <TableHead className="text-right">Đơn</TableHead>
                <TableHead className="text-right">Thao tác</TableHead>
                <TableHead>Mở lúc</TableHead>
                <TableHead>Cuối lúc</TableHead>
                <TableHead className="text-right">Thời lượng</TableHead>
                <TableHead>Phủ ca</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {s.byDay.length === 0 && (
                <TableRow>
                  <TableCell colSpan={7} className="py-6 text-center text-muted-foreground">Chưa có ngày nào trong khoảng này.</TableCell>
                </TableRow>
              )}
              {s.byDay.map((day) => {
                const empty = day.events === 0
                const pct = (day.hoursActive / Math.max(1, s.shiftHoursTotal)) * 100
                return (
                  <TableRow key={day.date} className={cn(empty && 'bg-destructive/5 text-muted-foreground')}>
                    <TableCell className="font-medium">{dayLabel(day.date)}</TableCell>
                    <TableCell className={cn('text-right font-semibold', day.orders > 0 ? 'text-primary' : 'text-muted-foreground')}>{vi(day.orders)}</TableCell>
                    <TableCell className="text-right">{vi(day.events)}</TableCell>
                    <TableCell>{day.firstAt || '—'}</TableCell>
                    <TableCell>{day.lastAt || '—'}</TableCell>
                    <TableCell className="text-right">{minutesText(day.minutes)}</TableCell>
                    <TableCell>
                      <div className="flex items-center gap-2">
                        <Bar percent={pct} tone={coverTone(pct)} className="min-w-16 flex-1" />
                        <span className="w-12 text-right text-xs text-muted-foreground">
                          {day.hoursActive}/{s.shiftHoursTotal}h
                        </span>
                      </div>
                    </TableCell>
                  </TableRow>
                )
              })}
            </TableBody>
          </Table>
        </CardContent>
      </Card>

      <Card size="sm">
        <CardHeader>
          <CardTitle>Các shop khác đang hoạt động trên phần mềm mới</CardTitle>
          <CardDescription>
            {vi(d.board.shopCount)} shop có hoạt động trong khoảng này (cập nhật {d.board.builtAt.slice(11, 16)}). Chỉ so số giờ dùng phần mềm
            và lượt thao tác — không so số đơn, vì shop đông hay vắng khách là chuyện của địa bàn.
          </CardDescription>
        </CardHeader>
        <CardContent className="space-y-2">
          <Table className="text-dense">
            <TableHeader>
              <TableRow>
                <TableHead className="w-24">Mã shop</TableHead>
                <TableHead>Shop</TableHead>
                <TableHead className="w-24 text-right">Giờ dùng</TableHead>
                <TableHead className="w-28 text-right">Lượt thao tác</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {board.rows.length === 0 && (
                <TableRow>
                  <TableCell colSpan={4} className="py-6 text-center text-muted-foreground">Chưa shop nào có hoạt động trong khoảng này.</TableCell>
                </TableRow>
              )}
              {board.rows.map((r) => <ShopRow key={r.blogId} r={r} pct={board.pct(r.minutes)} />)}
              {board.pinned && <ShopRow r={board.pinned} pct={board.pct(board.pinned.minutes)} />}
            </TableBody>
          </Table>
          {board.hidden > 0 && (
            <Button size="sm" variant="link" onClick={() => onShowAll(true)}>
              Xem đủ {vi(d.board.shopCount)} shop (còn {vi(board.hidden)}) →
            </Button>
          )}
          {showAll && d.board.rows.length > 15 && (
            <Button size="sm" variant="link" onClick={() => onShowAll(false)}>
              Thu gọn danh sách
            </Button>
          )}
        </CardContent>
      </Card>

      <Card size="sm">
        <CardHeader>
          <CardTitle>Nhật ký của shop</CardTitle>
          <CardDescription>{vi(d.log.total)} thao tác trong khoảng đã chọn. Đây là đúng những gì được ghi lại và báo cáo lên.</CardDescription>
        </CardHeader>
        <CardContent className="space-y-3">
          {d.log.counts.length > 0 && (
            <div className="flex flex-wrap gap-2">
              {d.log.counts.slice(0, 12).map((c) => (
                <Badge key={c.action} variant="outline">
                  {c.label} <strong>{vi(c.count)}</strong>
                </Badge>
              ))}
            </div>
          )}
          <Table className="text-dense">
            <TableHeader>
              <TableRow>
                <TableHead className="w-36">Thời gian</TableHead>
                <TableHead className="w-40">Nhân viên</TableHead>
                <TableHead className="w-52">Thao tác</TableHead>
                <TableHead className="w-28">Thiết bị</TableHead>
                <TableHead>Chi tiết</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {d.log.rows.length === 0 && (
                <TableRow>
                  <TableCell colSpan={5} className="py-6 text-center text-muted-foreground">Chưa có thao tác nào được ghi trong khoảng này.</TableCell>
                </TableRow>
              )}
              {d.log.rows.map((r, i) => (
                <TableRow key={`${r.time}-${i}`}>
                  <TableCell className="whitespace-nowrap">{r.time}</TableCell>
                  <TableCell>{r.user}</TableCell>
                  <TableCell>
                    <Badge variant="secondary">{r.actionLabel}</Badge>
                  </TableCell>
                  <TableCell className="text-muted-foreground">{r.device}</TableCell>
                  <TableCell className="whitespace-normal text-muted-foreground">{r.detail || '—'}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </CardContent>
      </Card>
    </>
  )
}

function Kpi({ label, value, hint }: { label: string; value: string; hint: string }) {
  return (
    <div className="rounded-lg border bg-card p-3">
      <div className="text-xs font-semibold uppercase text-muted-foreground">{label}</div>
      <div className="text-xl font-bold">{value}</div>
      <div className="text-xs text-muted-foreground">{hint}</div>
    </div>
  )
}

function ShopRow({ r, pct }: { r: ActivityShop; pct: number }) {
  return (
    <TableRow className={cn(r.mine && 'bg-primary/10')}>
      <TableCell className="font-medium">{r.siteCode || '—'}</TableCell>
      <TableCell>
        {r.name}
        {r.mine && (
          <Badge variant="outline" className="ml-1">
            Shop mình
          </Badge>
        )}
        <Bar percent={Math.max(2, pct)} tone={r.mine ? 'bg-primary' : 'bg-muted-foreground/40'} className="mt-1 h-1.5" />
      </TableCell>
      <TableCell className="text-right font-semibold">{vi(r.hours, 1)}</TableCell>
      <TableCell className="text-right text-muted-foreground">{vi(r.events)}</TableCell>
    </TableRow>
  )
}

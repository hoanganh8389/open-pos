import { useState } from 'react'
import { toast } from 'sonner'
import { CORE_VERSION, cartTotals, formatVnd, parseVnd, unitPriceWithTax, uuidv7 } from '@tgs/pos-core'
import { ApiError } from '@/api/client'
import { useBootstrap, useCatalogSearch, useStock, useSubmitOrder } from '@/api/hooks'
import type { OrderDraft, Product } from '@/api/types'
import type { SubmitOrderResult } from '@/api/orders'
import { SCENARIOS } from '@/mocks/scenarios'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'

// /pos/dev/api: chạy thử cả chuỗi client → fake API (bootstrap, tìm hàng, tồn, chốt đơn, idempotency).
// Không phải màn nghiệp vụ; bỏ khi đã có màn bán hàng mới.

type Line = { product: Product; qty: number }

export default function ApiCheckPage() {
  const boot = useBootstrap()
  const [q, setQ] = useState('')
  const search = useCatalogSearch(q)
  const results = search.data ?? []
  const stock = useStock(results.map((p) => p.sku))
  const availableOf = (sku: string) => stock.data?.find((s) => s.sku === sku)?.available

  const [lines, setLines] = useState<Line[]>([])
  const [orderId, setOrderId] = useState(uuidv7)
  const [cashText, setCashText] = useState('')
  const [usedCodes, setUsedCodes] = useState<string[]>([])
  const [lastAttempt, setLastAttempt] = useState<{ draft: OrderDraft; key: string } | null>(null)
  const [result, setResult] = useState<SubmitOrderResult | null>(null)
  const submit = useSubmitOrder()

  const { total } = cartTotals(
    lines.map((l) => ({ sku: l.product.sku, unitPrice: l.product.price, qty: l.qty, taxRate: l.product.taxRate })),
  )
  const reservedCode = boot.data?.reservedCodes.sale.find((c) => !usedCodes.includes(c))

  function add(product: Product) {
    setLines((prev) => {
      const found = prev.find((l) => l.product.sku === product.sku)
      return found
        ? prev.map((l) => (l === found ? { ...l, qty: l.qty + 1 } : l))
        : [...prev, { product, qty: 1 }]
    })
  }

  function buildDraft(): OrderDraft | null {
    if (!boot.data?.openShift) return null
    return {
      id: orderId,
      reservedCode,
      businessDate: new Date().toISOString().slice(0, 10),
      shiftId: boot.data.openShift.id,
      exportReasonCode: 'XBA',
      customer: { retail: true },
      lines: lines.map((l, i) => ({
        lineId: `${orderId}-${i}`,
        productId: l.product.id,
        sku: l.product.sku,
        unitName: l.product.unitName,
        unitQty: l.qty,
        clientUnitPrice: l.product.price,
      })),
      promotionSelections: [],
      payment: { mode: 'cash', cashGiven: parseVnd(cashText) ?? 0 },
      clientTotal: total,
      coreVersion: CORE_VERSION,
      promotionsVersion: boot.data.promotionsVersion,
    }
  }

  function send(draft: OrderDraft, key: string) {
    setLastAttempt({ draft, key })
    submit.mutate(
      { draft, idempotencyKey: key },
      {
        onSuccess: (res) => {
          setResult(res)
          setUsedCodes((prev) => [...prev, res.order.code])
          setLines([])
          setCashText('')
          setOrderId(uuidv7())
          toast.success(`Đã tạo đơn ${res.order.code}${res.replayed ? ' (replay)' : ''}`)
        },
        onError: (err) => toast.error(err.message, { description: err instanceof ApiError ? err.code : undefined }),
      },
    )
  }

  return (
    <div className="mx-auto grid max-w-6xl gap-4 p-4 lg:grid-cols-2">
      <Card className="lg:col-span-2">
        <CardHeader>
          <CardTitle>Kiểm tra fake API</CardTitle>
          <CardDescription>
            Kịch bản lỗi: thêm <code>?scenario=</code> vào URL, ví dụ <code>?scenario=lost_response</code>. Có:{' '}
            {SCENARIOS.join(', ')}.
          </CardDescription>
        </CardHeader>
        <CardContent className="flex flex-wrap gap-2 text-sm">
          {boot.isPending && <Skeleton className="h-5 w-64" />}
          {boot.error && <span className="text-destructive">{boot.error.message}</span>}
          {boot.data && (
            <>
              <Badge variant="secondary">{boot.data.branch.name}</Badge>
              <Badge variant="secondary">{boot.data.user.name}</Badge>
              <Badge variant="outline">Số phiếu kế tiếp: {reservedCode ?? 'hết dải'}</Badge>
              <Badge variant="outline">core {boot.data.coreVersion}</Badge>
            </>
          )}
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Tìm hàng</CardTitle>
        </CardHeader>
        <CardContent className="space-y-3">
          <Input placeholder="Tên (bỏ dấu được) hoặc mã SKU" value={q} onChange={(e) => setQ(e.target.value)} />
          <Table className="text-dense">
            <TableHeader>
              <TableRow>
                <TableHead>Mã</TableHead>
                <TableHead>Tên</TableHead>
                <TableHead className="text-right">Giá</TableHead>
                <TableHead className="text-right">Tồn</TableHead>
                <TableHead />
              </TableRow>
            </TableHeader>
            <TableBody>
              {results.map((p) => (
                <TableRow key={p.sku}>
                  <TableCell className="font-mono">{p.sku}</TableCell>
                  <TableCell className="whitespace-normal">{p.name}</TableCell>
                  <TableCell className="text-right">{formatVnd(unitPriceWithTax(p.price, p.taxRate))}</TableCell>
                  <TableCell className="text-right">{availableOf(p.sku) ?? '…'}</TableCell>
                  <TableCell>
                    <Button size="sm" variant="outline" onClick={() => add(p)}>
                      Thêm
                    </Button>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
          {search.error && <p className="text-sm text-destructive">{search.error.message}</p>}
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Giỏ thử</CardTitle>
          <CardDescription className="font-mono">id đơn: {orderId}</CardDescription>
        </CardHeader>
        <CardContent className="space-y-3">
          {lines.length === 0 && <p className="text-sm text-muted-foreground">Chưa có hàng.</p>}
          {lines.map((l) => (
            <div key={l.product.sku} className="flex justify-between gap-2 text-sm">
              <span>
                {l.qty} × {l.product.name}
              </span>
              <span className="shrink-0">{formatVnd(unitPriceWithTax(l.product.price, l.product.taxRate) * l.qty)}</span>
            </div>
          ))}
          <div className="flex justify-between border-t pt-2 font-semibold">
            <span>Tổng</span>
            <span>{formatVnd(total)}</span>
          </div>
          <div className="space-y-1">
            <Label htmlFor="cash">Khách đưa</Label>
            <Input id="cash" inputMode="numeric" value={cashText} onChange={(e) => setCashText(e.target.value)} />
          </div>
          <div className="flex flex-wrap gap-2">
            <Button
              disabled={lines.length === 0 || submit.isPending}
              onClick={() => {
                const draft = buildDraft()
                // Mỗi lần bấm là một Idempotency-Key mới (docs 06 §1).
                if (draft) send(draft, uuidv7())
              }}
            >
              {submit.isPending ? 'Đang gửi…' : 'Thanh toán tiền mặt'}
            </Button>
            <Button
              variant="outline"
              disabled={!lastAttempt || submit.isPending}
              onClick={() => lastAttempt && send(lastAttempt.draft, lastAttempt.key)}
            >
              Gửi lại lần trước (cùng key)
            </Button>
          </div>
          {result && (
            <div className="space-y-1 rounded-md bg-muted p-3 text-sm">
              <div className="flex flex-wrap items-center gap-2">
                <span className="font-semibold">{result.order.code}</span>
                <Badge>{result.order.status}</Badge>
                {result.replayed && <Badge variant="secondary">replay</Badge>}
                <span className="text-muted-foreground">lần gửi: {result.attempts}</span>
              </div>
              <div>
                Tổng {formatVnd(result.order.total)} · Thối {formatVnd(result.order.payment.change ?? 0)}
              </div>
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  )
}

import { useEffect, useMemo, useRef, useState } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { toast } from 'sonner';
import { Orders } from '@/api';
import type { PaymentGateway, SaveOrderInput, SaveOrderResult } from '@/api/orders';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogBody, DialogFooter } from '@/components/ui/dialog';
import { Banknote, CheckCircle2, CreditCard, Loader2, Printer, QrCode } from 'lucide-react';
import { formatVND } from '@/lib/format';
import { useCartStore, type CartLine } from '@/stores/cart-store';
import type { Customer } from '@/api/customers';
import { printReceipt } from './Receipt';
import { cn } from '@/lib/utils';

interface CheckoutModalProps {
  open: boolean;
  onClose: () => void;
}

type Method = 'cash' | 'transfer';

function generateReceiptNo(): string {
  // Format: HD + unix seconds (compact, ~10 digits) e.g. HD1777441304
  return `HD${Math.floor(Date.now() / 1000)}`;
}

/** Dummy barcode for non-tracking HSD child units (legacy contract). */
function makeNoTrackBarcode(childId: number): string {
  return `NO_TRACK_${childId}_${Date.now()}_${Math.random().toString(36).slice(2, 11)}`;
}

export function CheckoutModal({ open, onClose }: CheckoutModalProps) {
  const lines = useCartStore((s) => s.lines);
  const customer = useCartStore((s) => s.customer);
  const subtotal = useCartStore((s) => s.subtotal());
  const clearCart = useCartStore((s) => s.clear);

  const [method, setMethod] = useState<Method>('cash');
  const [gatewayId, setGatewayId] = useState<string>('');
  const [cashGiven, setCashGiven] = useState<number>(0);
  const [success, setSuccess] = useState<SaveOrderResult | null>(null);
  /** Snapshot of order amount at moment of success (cart is cleared after). */
  const [successAmount, setSuccessAmount] = useState(0);
  /** Snapshot of lines + customer + receipt no at the moment we sent save_order,
   *  used to render the printable receipt after the cart is cleared. */
  const [printSnapshot, setPrintSnapshot] = useState<{
    lines: CartLine[];
    customer: Customer | null;
    receiptNo: string;
    cashGiven: number;
    change: number;
    paymentMethod: string;
  } | null>(null);
  /** When save_order returns requires_qr_payment, we sit in QR-pending state. */
  const [qrPending, setQrPending] = useState<SaveOrderResult | null>(null);
  /** Snapshot amount at the time QR pending starts. */
  const [pendingAmount, setPendingAmount] = useState(0);
  const [qrAttempts, setQrAttempts] = useState(0);
  const [verifying, setVerifying] = useState(false);
  const pollRef = useRef<number | null>(null);
  const wasOpenRef = useRef(false);

  // Reset only on closed→open transition (not on every subtotal change)
  useEffect(() => {
    if (open && !wasOpenRef.current) {
      setMethod('cash');
      setCashGiven(subtotal);
      setSuccess(null);
      setPrintSnapshot(null);
      setQrPending(null);
      setQrAttempts(0);
      setGatewayId('');
    }
    wasOpenRef.current = open;
  }, [open, subtotal]);

  const gateways = useQuery({
    queryKey: ['payment-gateways'],
    queryFn: () => Orders.getPaymentGateways(),
    enabled: open,
    staleTime: 10 * 60 * 1000,
  });

  // Default gateway pick when transfer selected
  useEffect(() => {
    if (method === 'transfer' && !gatewayId && gateways.data && gateways.data.length > 0) {
      const first = gateways.data[0];
      if (first) setGatewayId(first.id);
    }
  }, [method, gateways.data, gatewayId]);

  const change = useMemo(() => Math.max(0, cashGiven - subtotal), [cashGiven, subtotal]);

  const saveMut = useMutation({
    mutationFn: async () => {
      // Build save_order payload
      const items: SaveOrderInput['items'] = [];
      for (const l of lines) {
        if (l.isHsdChild) {
          // Each HSD child unit gets a dummy NO_TRACK barcode
          for (let i = 0; i < l.qty; i++) {
            items.push({
              product_id: l.productId,
              qty: 1,
              price: l.price,
              sku: l.sku,
              lot_barcode: makeNoTrackBarcode(l.productId),
            });
          }
        } else {
          items.push({
            product_id: l.productId,
            qty: l.qty,
            price: l.price,
            sku: l.sku,
            lot_barcode: l.lotBarcode,
          });
        }
      }

      // Aggregate `products` array (by productId) with their lot barcodes
      const productMap = new Map<number, SaveOrderInput['products'][number]>();
      for (const it of items) {
        const cur = productMap.get(it.product_id);
        if (cur) {
          cur.quantity += it.qty;
          if (it.lot_barcode) {
            cur.lot_barcodes = cur.lot_barcodes ?? [];
            cur.lot_barcodes.push(it.lot_barcode);
          }
        } else {
          productMap.set(it.product_id, {
            product_id: it.product_id,
            quantity: it.qty,
            price: it.price,
            lot_barcodes: it.lot_barcode ? [it.lot_barcode] : undefined,
          });
        }
      }

      const paymentMethod = method === 'cash' ? 'cash' : (gatewayId || 'bank_transfer');

      const receiptNo = generateReceiptNo();
      // Snapshot cart + customer BEFORE clear so we can print after success.
      setPrintSnapshot({
        lines: lines.map((l) => ({ ...l })),
        customer: customer ? { ...customer } : null,
        receiptNo,
        cashGiven: method === 'cash' ? cashGiven : subtotal,
        change: method === 'cash' ? change : 0,
        paymentMethod,
      });

      const payload: SaveOrderInput = {
        items,
        products: Array.from(productMap.values()),
        total: subtotal,
        payment_method: paymentMethod,
        cash: method === 'cash' ? cashGiven : undefined,
        change: method === 'cash' ? change : undefined,
        receipt_no: receiptNo,
        customer_id: customer ? customer.id : undefined,
        customer_phone: customer?.phone,
        customer_name: customer?.name,
        customer_email: customer?.email,
        customer_address: customer?.address,
        tgs_person_id: customer?.tgs_person_id,
        discount: 0,
        discount_type: 'amount',
      };
      return Orders.saveOrder(payload);
    },
    onSuccess: (result) => {
      // If WooCommerce gateway flow, server returns requires_qr_payment=true
      // and the sale ledger is NOT yet committed. Sit in QR pending state.
      if (result.requires_qr_payment && result.wc_order_id) {
        setPendingAmount(subtotal);
        setQrPending(result);
        setQrAttempts(0);
      } else {
        setSuccessAmount(subtotal);
        setSuccess(result);
        clearCart();
      }
    },
  });

  /** Poll payment status every 3s, max 40 attempts (~2 min). */
  useEffect(() => {
    if (!qrPending) return;
    let cancelled = false;

    function stop() {
      if (pollRef.current !== null) {
        window.clearInterval(pollRef.current);
        pollRef.current = null;
      }
    }

    pollRef.current = window.setInterval(async () => {
      if (cancelled || !qrPending) return;
      setQrAttempts((n) => n + 1);
      try {
        const status = await Orders.checkPaymentStatus({
          wcOrderId: qrPending.wc_order_id,
          saleLedgerId: qrPending.order_id,
        });
        if (cancelled) return;
        if (status.is_paid && status.payment_synced) {
          stop();
          const merged: SaveOrderResult = {
            ...qrPending,
            ...(status.order_id ? { order_id: status.order_id } : {}),
            ...(status.sale_code ? { sale_code: status.sale_code } : {}),
            ...(status.payment_method ? { payment_method: status.payment_method } : {}),
            ...(status.payment_method_label ? { payment_method_label: status.payment_method_label } : {}),
            requires_qr_payment: false,
          };
          setSuccessAmount(pendingAmount);
          setSuccess(merged);
          setQrPending(null);
          clearCart();
          toast.success('Đã thanh toán thành công');
        }
      } catch {
        /* keep polling */
      }
    }, 3000) as unknown as number;

    // Auto-stop at max attempts
    const maxTimer = window.setTimeout(() => {
      if (cancelled) return;
      stop();
      toast.info('Hết thời gian chờ. Bấm "Đã thanh toán" để xác nhận thủ công.');
    }, 40 * 3000);

    return () => {
      cancelled = true;
      stop();
      window.clearTimeout(maxTimer);
    };
  }, [qrPending, clearCart]);

  /** Manual confirm → force commit ledger. */
  async function confirmManually() {
    if (!qrPending || verifying) return;
    setVerifying(true);
    try {
      const status = await Orders.checkPaymentStatus({
        wcOrderId: qrPending.wc_order_id,
        saleLedgerId: qrPending.order_id,
        forceCommit: true,
      });
      if (!status.payment_synced) {
        toast.error('Không đồng bộ được phiếu thu. Thử lại sau vài giây.');
        return;
      }
      const merged: SaveOrderResult = {
        ...qrPending,
        ...(status.order_id ? { order_id: status.order_id } : {}),
        ...(status.sale_code ? { sale_code: status.sale_code } : {}),
        ...(status.payment_method ? { payment_method: status.payment_method } : {}),
        ...(status.payment_method_label ? { payment_method_label: status.payment_method_label } : {}),
        requires_qr_payment: false,
      };
      setSuccessAmount(pendingAmount);
      setSuccess(merged);
      setQrPending(null);
      clearCart();
      toast.success('Đã xác nhận thanh toán thủ công');
    } catch (e) {
      toast.error((e as { message?: string })?.message ?? 'Không xác nhận được thanh toán');
    } finally {
      setVerifying(false);
    }
  }

  function handleClose() {
    if (saveMut.isPending || verifying) return;
    if (qrPending) {
      // Block close while QR pending unless user confirms
      const ok = window.confirm(
        'Đơn đang chờ thanh toán QR. Đóng bây giờ sẽ để đơn lại ở trạng thái chờ. Tiếp tục?',
      );
      if (!ok) return;
      setQrPending(null);
    }
    onClose();
  }

  const canSubmit =
    lines.length > 0 &&
    !saveMut.isPending &&
    (method === 'cash' ? cashGiven >= subtotal : !!gatewayId);

  return (
    <Dialog open={open} onOpenChange={(o) => !o && handleClose()}>
      <DialogContent size="lg">
        <DialogHeader>
          <DialogTitle>
            {success ? 'Thanh toán thành công' : qrPending ? 'Chờ thanh toán QR' : 'Thanh toán'}
          </DialogTitle>
        </DialogHeader>

        <DialogBody className="space-y-5">
          {success ? (
            <SuccessView
              result={success}
              amount={successAmount}
              snapshot={printSnapshot}
            />
          ) : qrPending ? (
            <QrPendingView
              result={qrPending}
              attempts={qrAttempts}
              maxAttempts={40}
              verifying={verifying}
            />
          ) : (
            <>
              <SummaryBox subtotal={subtotal} customerName={customer?.name ?? 'Khách lẻ'} lineCount={lines.length} />

              <div>
                <div className="mb-2 text-sm font-medium">Phương thức thanh toán</div>
                <div className="grid grid-cols-2 gap-2">
                  <MethodTile
                    icon={<Banknote className="h-5 w-5" />}
                    label="Tiền mặt"
                    selected={method === 'cash'}
                    onClick={() => setMethod('cash')}
                  />
                  <MethodTile
                    icon={<CreditCard className="h-5 w-5" />}
                    label="Chuyển khoản"
                    selected={method === 'transfer'}
                    onClick={() => setMethod('transfer')}
                  />
                </div>
              </div>

              {method === 'cash' && (
                <div>
                  <label className="mb-1 block text-sm font-medium">Khách đưa</label>
                  <input
                    type="number"
                    min={0}
                    step={1000}
                    value={cashGiven}
                    onChange={(e) => setCashGiven(Number(e.target.value) || 0)}
                    className="h-11 w-full rounded-md border border-input bg-background px-3 text-base font-semibold tabular-nums outline-none focus-visible:ring-2 focus-visible:ring-ring"
                  />
                  <div className="mt-2 flex flex-wrap gap-1.5">
                    {[subtotal, 50_000, 100_000, 200_000, 500_000].map((v, i) => (
                      <button
                        key={i}
                        type="button"
                        onClick={() => setCashGiven(v === subtotal ? subtotal : cashGiven + v)}
                        className="rounded-md border bg-background px-2 py-1 text-xs hover:bg-accent"
                      >
                        {i === 0 ? `Đủ ${formatVND(v)}` : `+${formatVND(v)}`}
                      </button>
                    ))}
                  </div>
                  <div className="mt-3 flex items-baseline justify-between rounded-md bg-muted/50 px-3 py-2">
                    <span className="text-sm text-muted-foreground">Tiền thừa</span>
                    <span className="text-lg font-semibold tabular-nums text-primary">
                      {formatVND(change)}
                    </span>
                  </div>
                </div>
              )}

              {method === 'transfer' && (
                <div>
                  <label className="mb-1 block text-sm font-medium">Cổng thanh toán</label>
                  {gateways.isLoading && (
                    <div className="flex items-center gap-2 text-sm text-muted-foreground">
                      <Loader2 className="h-4 w-4 animate-spin" /> Đang tải…
                    </div>
                  )}
                  {gateways.data && gateways.data.length === 0 && (
                    <p className="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-700">
                      Chưa cấu hình cổng thanh toán nào.
                    </p>
                  )}
                  {gateways.isError && (
                    <p className="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive">
                      Lỗi tải cổng thanh toán: {(gateways.error as { message?: string })?.message ?? 'unknown'}
                    </p>
                  )}
                  {gateways.data && gateways.data.length > 0 && (
                    <div className="grid gap-2">
                      {gateways.data.map((g) => (
                        <GatewayRow
                          key={g.id}
                          gw={g}
                          selected={gatewayId === g.id}
                          onClick={() => setGatewayId(g.id)}
                        />
                      ))}
                    </div>
                  )}
                </div>
              )}

              {saveMut.isError && (
                <div className="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive">
                  {(saveMut.error as { message?: string })?.message ?? 'Lỗi lưu đơn'}
                </div>
              )}
            </>
          )}
        </DialogBody>

        <DialogFooter>
          {success ? (
            <button
              type="button"
              onClick={handleClose}
              className="rounded-md bg-primary px-5 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary/90"
            >
              Đơn mới
            </button>
          ) : qrPending ? (
            <>
              <button
                type="button"
                onClick={handleClose}
                disabled={verifying}
                className="rounded-md border bg-background px-4 py-2 text-sm font-medium hover:bg-accent disabled:opacity-50"
              >
                Đóng
              </button>
              <button
                type="button"
                onClick={confirmManually}
                disabled={verifying}
                className={cn(
                  'inline-flex items-center gap-2 rounded-md bg-primary px-5 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary/90',
                  'disabled:cursor-not-allowed disabled:opacity-50',
                )}
              >
                {verifying && <Loader2 className="h-4 w-4 animate-spin" />}
                Đã thanh toán
              </button>
            </>
          ) : (
            <>
              <button
                type="button"
                onClick={handleClose}
                disabled={saveMut.isPending}
                className="rounded-md border bg-background px-4 py-2 text-sm font-medium hover:bg-accent disabled:opacity-50"
              >
                Hủy
              </button>
              <button
                type="button"
                onClick={() => saveMut.mutate()}
                disabled={!canSubmit}
                className={cn(
                  'inline-flex items-center gap-2 rounded-md bg-primary px-5 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary/90',
                  'disabled:cursor-not-allowed disabled:opacity-50',
                )}
              >
                {saveMut.isPending && <Loader2 className="h-4 w-4 animate-spin" />}
                Hoàn tất {formatVND(subtotal)}
              </button>
            </>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function SummaryBox({
  subtotal,
  customerName,
  lineCount,
}: {
  subtotal: number;
  customerName: string;
  lineCount: number;
}) {
  return (
    <div className="rounded-lg border bg-muted/30 p-4">
      <div className="grid grid-cols-2 gap-3 text-sm">
        <div>
          <div className="text-xs text-muted-foreground">Khách hàng</div>
          <div className="font-medium">{customerName}</div>
        </div>
        <div className="text-right">
          <div className="text-xs text-muted-foreground">Số mặt hàng</div>
          <div className="font-medium">{lineCount}</div>
        </div>
      </div>
      <div className="mt-3 flex items-baseline justify-between border-t pt-3">
        <span className="text-sm text-muted-foreground">Tổng tiền</span>
        <span className="text-2xl font-bold tabular-nums text-primary">{formatVND(subtotal)}</span>
      </div>
    </div>
  );
}

function MethodTile({
  icon,
  label,
  selected,
  onClick,
}: {
  icon: React.ReactNode;
  label: string;
  selected: boolean;
  onClick: () => void;
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      className={cn(
        'flex flex-col items-center gap-2 rounded-lg border p-4 text-sm font-medium transition',
        selected
          ? 'border-primary bg-primary/5 text-primary ring-1 ring-primary'
          : 'hover:border-primary/40 hover:bg-accent/40',
      )}
    >
      {icon}
      {label}
    </button>
  );
}

function GatewayRow({
  gw,
  selected,
  onClick,
}: {
  gw: PaymentGateway;
  selected: boolean;
  onClick: () => void;
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      className={cn(
        'flex items-center justify-between rounded-md border p-3 text-left text-sm transition',
        selected
          ? 'border-primary bg-primary/5 ring-1 ring-primary'
          : 'hover:border-primary/40 hover:bg-accent/40',
      )}
    >
      <div className="flex items-center gap-3">
        {gw.icon ? (
          <img src={gw.icon} alt={gw.title} className="h-8 w-8 rounded object-contain" />
        ) : (
          <div className="flex h-8 w-8 items-center justify-center rounded bg-muted">
            <CreditCard className="h-4 w-4 text-muted-foreground" />
          </div>
        )}
        <div>
          <div className="font-medium">{gw.title}</div>
          {gw.name && <div className="text-xs text-muted-foreground">{gw.name}</div>}
        </div>
      </div>
      <div
        className={cn(
          'h-4 w-4 rounded-full border-2',
          selected ? 'border-primary bg-primary' : 'border-muted-foreground/30',
        )}
      />
    </button>
  );
}

function formatGatewayLabel(s: string): string {
  if (!s) return '';
  return s
    .split(/\s+/)
    .map((w) => {
      if (w.length === 0) return w;
      // Keep ALL-CAPS tokens longer than 3 chars (e.g. VIETCOMBANK, ACB ok, MB ok)
      const upper = w.toUpperCase();
      if (w === upper && w.length > 3) return w;
      const lower = w.toLocaleLowerCase('vi');
      return lower.charAt(0).toLocaleUpperCase('vi') + lower.slice(1);
    })
    .join(' ');
}

function SuccessView({
  result,
  amount,
  snapshot,
}: {
  result: SaveOrderResult;
  amount: number;
  snapshot: {
    lines: CartLine[];
    customer: Customer | null;
    receiptNo: string;
    cashGiven: number;
    change: number;
    paymentMethod: string;
  } | null;
}) {
  const canPrint = !!snapshot && snapshot.lines.length > 0;
  return (
    <div className="space-y-4 text-center">
      <div className="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-primary/10">
        <CheckCircle2 className="h-9 w-9 text-primary" />
      </div>
      <div>
        <div className="text-2xl font-bold tabular-nums text-primary">{formatVND(amount)}</div>
        <div className="mt-1 text-sm text-muted-foreground">
          Mã đơn: <span className="font-mono font-medium text-foreground">{result.sale_code}</span>
        </div>
        {result.payment_method_label && (
          <div className="mt-1 text-xs text-muted-foreground normal-case">
            {formatGatewayLabel(result.payment_method_label)}
          </div>
        )}
      </div>
      {canPrint && (
        <button
          type="button"
          onClick={() =>
            printReceipt({
              result,
              lines: snapshot.lines,
              customer: snapshot.customer,
              total: amount,
              cashGiven: snapshot.cashGiven,
              change: snapshot.change,
              receiptNo: snapshot.receiptNo,
              paymentMethod: snapshot.paymentMethod,
              paymentMethodLabel: result.payment_method_label,
            })
          }
          className="mx-auto inline-flex items-center gap-2 rounded-md border border-primary bg-background px-4 py-2 text-sm font-semibold text-primary hover:bg-primary/5"
        >
          <Printer className="h-4 w-4" /> In hóa đơn
        </button>
      )}
    </div>
  );
}

function QrPendingView({
  result,
  attempts,
  maxAttempts,
  verifying,
}: {
  result: SaveOrderResult;
  attempts: number;
  maxAttempts: number;
  verifying: boolean;
}) {
  const gw = (result.gateway_info ?? {}) as {
    account_number?: string;
    account_name?: string;
    bank_name?: string;
    content?: string;
    amount?: number | string;
  };
  const amount =
    typeof gw.amount !== 'undefined' && gw.amount !== ''
      ? Number(gw.amount)
      : 0;

  return (
    <div className="space-y-3">
      <div className="rounded-md border bg-muted/30 p-3 text-center">
        <div className="mb-1 inline-flex items-center gap-2 text-sm font-medium text-muted-foreground">
          <QrCode className="h-4 w-4" /> Quét QR để thanh toán
        </div>
        {result.qr_url ? (
          <img
            src={result.qr_url}
            alt="QR"
            className="mx-auto h-56 w-56 object-contain"
          />
        ) : (
          <div className="flex h-56 items-center justify-center text-sm text-muted-foreground">
            <Loader2 className="mr-2 h-4 w-4 animate-spin" /> Đang tạo QR…
          </div>
        )}
        {amount > 0 && (
          <div className="mt-1 text-lg font-bold tabular-nums text-primary">
            {formatVND(amount)}
          </div>
        )}
      </div>

      {(gw.account_number || gw.account_name || gw.content) && (
        <div className="grid grid-cols-1 gap-1 rounded-md border bg-card p-3 text-sm">
          {gw.bank_name && (
            <div className="flex items-baseline justify-between gap-3">
              <span className="text-xs text-muted-foreground">Ngân hàng</span>
              <span className="font-medium">{gw.bank_name}</span>
            </div>
          )}
          {gw.account_number && (
            <div className="flex items-baseline justify-between gap-3">
              <span className="text-xs text-muted-foreground">Số TK</span>
              <span className="font-mono font-medium">{gw.account_number}</span>
            </div>
          )}
          {gw.account_name && (
            <div className="flex items-baseline justify-between gap-3">
              <span className="text-xs text-muted-foreground">Tên TK</span>
              <span className="font-medium">{gw.account_name}</span>
            </div>
          )}
          {(gw.content || result.sale_code) && (
            <div className="flex items-baseline justify-between gap-3">
              <span className="text-xs text-muted-foreground">Nội dung</span>
              <span className="font-mono font-medium">{gw.content || result.sale_code}</span>
            </div>
          )}
        </div>
      )}

      <div className="flex items-center justify-center gap-2 text-xs text-muted-foreground">
        {verifying ? (
          <>
            <Loader2 className="h-3.5 w-3.5 animate-spin" />
            Đang xác nhận thanh toán…
          </>
        ) : (
          <>
            <Loader2 className="h-3.5 w-3.5 animate-spin" />
            Đang chờ thanh toán… ({attempts}/{maxAttempts})
          </>
        )}
      </div>
      <p className="text-center text-[11px] text-muted-foreground">
        QR có hiệu lực ~2 phút. Nếu khách đã thanh toán mà chưa nhận về tự động,
        bấm <b>Đã thanh toán</b>.
      </p>
    </div>
  );
}

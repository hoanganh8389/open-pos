import {
  availableOf,
  balanceOf,
  calculateEarnPoints,
  determineTier,
  expireDue,
  expiryDaysOf,
  expiryFrom,
  lotsOf,
  nextTier,
  planDeduction,
  rewardsForCustomer,
  totalEarnedOf,
  uuidv7,
  type LedgerEntry,
  type LoyaltyReward,
} from "@tgs/pos-core";
import type {
  Customer,
  CustomerLoyalty,
  LoyaltyProgramDto,
  LoyaltyVoucherDto as LoyaltyVoucher,
  OrderLoyalty,
} from "@/api/types";

// 🧪 Điểm thành viên giả: chương trình (bản thật: tgs_loyalty_points nhánh react) + sổ điểm từng khách (bản thật: phần
// mềm kế toán, docs 19). Luật dùng chung @tgs/pos-core/loyalty; module pos thật làm đúng các bước của settleLoyalty.

export const FAKE_LOYALTY: LoyaltyProgramDto = {
  version: "fake-diem-1",
  settings: {
    enablePosEarn: true,
    enablePosRedeem: true,
    enableTierMultiplier: true,
    minRedeemPoints: 0,
    pointLabel: "điểm",
  },
  tiers: [
    { key: "member", name: "Thành viên", minPoints: 0, multiplier: 1 },
    { key: "silver", name: "Bạc", minPoints: 1000, multiplier: 1.2 },
    { key: "gold", name: "Vàng", minPoints: 5000, multiplier: 1.5 },
    { key: "vip", name: "VIP", minPoints: 20000, multiplier: 2 },
  ],
  policies: [
    {
      id: 1,
      code: "TICH10K",
      title: "1 điểm cho mỗi 10.000đ",
      type: 1,
      priority: 1,
      status: 1,
      autoApply: true,
      startDate: 0,
      endDate: 0,
      applyToBlogIds: [],
      rules: { earn_rate: 1, earn_unit: 10000, point_expiry_days: 365 },
    },
    {
      id: 2,
      code: "THUONG1TR",
      title: "Đơn từ 1.000.000đ thưởng 20 điểm",
      type: 4,
      priority: 2,
      status: 1,
      autoApply: true,
      startDate: 0,
      endDate: 0,
      applyToBlogIds: [],
      rules: {
        point_expiry_days: 365,
        rules: [{ min_amount: 1000000, bonus_points: 20 }],
      },
    },
    {
      id: 3,
      code: "DOIQUA",
      title: "Đổi điểm lấy quà",
      type: 5,
      priority: 3,
      status: 1,
      autoApply: true,
      startDate: 0,
      endDate: 0,
      applyToBlogIds: [],
      // Cấu trúc như bảng cũ: loyalty_rules.rules.rewards.
      rules: {
        rules: {
          rewards: [
            {
              reward_code: "MENMIL",
              sku: "100045001Z",
              name: "Me n' Mil UHT 200ml",
              points_required: 100,
              quantity: 1,
            },
            {
              reward_code: "HIPP3",
              sku: "110123010Z",
              name: "Hipp 3 Organic 800g",
              points_required: 2000,
              tier_costs: { gold: 1500, vip: 1200 },
              min_tier: "silver",
            },
          ],
        },
      },
    },
    {
      id: 4,
      code: "DOIVC",
      title: "Đổi điểm lấy voucher",
      type: 6,
      priority: 3,
      status: 1,
      autoApply: true,
      startDate: 0,
      endDate: 0,
      applyToBlogIds: [],
      rules: {
        rules: {
          rewards: [
            {
              reward_code: "VC50K",
              name: "Voucher 50.000đ",
              points_required: 500,
              discount_type: "fixed",
              discount_value: 50000,
              expires_in_days: 30,
              voucher_prefix: "TGS50-",
            },
          ],
        },
      },
    },
  ],
};

const iso = (ms: number) => new Date(ms).toISOString();
const DAY = 86400000;

/** Sổ điểm mẫu khớp hạng đã gắn cho khách (fakeCustomers): vàng ~6.000, bạc ~1.500, một phần khách thường 300. */
export function seedLedgers(
  customers: readonly Customer[],
  now = Date.now(),
): Map<string, LedgerEntry[]> {
  const out = new Map<string, LedgerEntry[]>();
  customers.forEach((c, i) => {
    const earned =
      c.memberLevel === "gold"
        ? 6000
        : c.memberLevel === "silver"
          ? 1500
          : i % 3 === 0
            ? 300
            : 0;
    if (!earned) return;
    const old = `seed-${c.id}-1`;
    const soon = `seed-${c.id}-2`;
    out.set(c.id, [
      {
        id: `seed-${c.id}-0`,
        kind: "earn",
        points: 40,
        at: iso(now - 400 * DAY),
        expiresAt: iso(now - 35 * DAY),
        note: "Lô cũ đã quá hạn",
      },
      {
        id: old,
        kind: "earn",
        points: earned - 140,
        at: iso(now - 200 * DAY),
        expiresAt: iso(now + 165 * DAY),
      },
      {
        id: soon,
        kind: "earn",
        points: 100,
        at: iso(now - 340 * DAY),
        expiresAt: iso(now + 25 * DAY),
      },
      {
        id: `seed-${c.id}-r`,
        kind: "redeem",
        points: -20,
        at: iso(now - 30 * DAY),
        allocations: [{ lotId: soon, points: 20 }],
        note: "Đổi quà (dữ liệu mẫu)",
      },
    ]);
  });
  return out;
}

/**
 * Voucher mẫu: mỗi khách hạng Vàng có một voucher 50.000đ còn dùng (`VC50-<số thứ tự>`) và một voucher đã dùng
 * (`VCDA-<số thứ tự>`) — để thử ô mã giảm giá.
 */
export function seedVouchers(
  customers: readonly Customer[],
  now = Date.now(),
): Map<string, LoyaltyVoucher> {
  const out = new Map<string, LoyaltyVoucher>();
  customers.forEach((c, i) => {
    if (c.memberLevel !== "gold") return;
    const base = {
      name: "Voucher 50.000đ",
      customerId: c.id,
      discountType: "fixed" as const,
      discountValue: 50000,
      maxDiscount: 0,
      minOrderAmount: 200000,
      expiresAt: iso(now + 60 * DAY),
    };
    const n = String(i).padStart(4, "0");
    out.set(`VC50-${n}`, { ...base, code: `VC50-${n}`, status: "active" });
    out.set(`VCDA-${n}`, { ...base, code: `VCDA-${n}`, status: "used", usedOrderCode: "26001BT09999" });
  });
  return out;
}

/** Voucher còn dùng được của khách (chưa dùng, chưa hết hạn). */
export function activeVouchersOf(
  vouchers: ReadonlyMap<string, LoyaltyVoucher>,
  customerId: string,
  now = new Date(),
): LoyaltyVoucher[] {
  return [...vouchers.values()].filter(
    (v) =>
      v.customerId === customerId &&
      v.status === "active" &&
      (!v.expiresAt || Date.parse(v.expiresAt) >= now.getTime()),
  );
}

export function customerLoyalty(
  customerId: string,
  entries: readonly LedgerEntry[],
  now = new Date(),
  vouchers: readonly LoyaltyVoucher[] = [],
): CustomerLoyalty {
  const at = now.toISOString();
  const totalEarned = totalEarnedOf(entries);
  const tierKey = determineTier(FAKE_LOYALTY.tiers, totalEarned);
  const tiers = FAKE_LOYALTY.tiers;
  const next = nextTier(tiers, tierKey, totalEarned);
  const soonLimit = new Date(now.getTime() + 30 * DAY).toISOString();
  const soon = lotsOf(entries).filter(
    (l) =>
      l.remaining > 0 &&
      l.expiresAt !== null &&
      l.expiresAt > at &&
      l.expiresAt <= soonLimit,
  );
  return {
    customerId,
    balance: balanceOf(entries),
    available: availableOf(entries, at),
    totalEarned,
    tierKey,
    tierName: tiers.find((t) => t.key === tierKey)?.name ?? tierKey,
    nextTierName: next.tier?.name ?? null,
    pointsToNext: next.pointsToNext,
    ...(soon.length
      ? {
          expiringSoon: {
            points: soon.reduce((t, l) => t + l.remaining, 0),
            at: soon.map((l) => l.expiresAt!).sort()[0]!,
          },
        }
      : {}),
    lots: lotsOf(entries).filter((l) => l.remaining > 0),
    history: [...entries].reverse().slice(0, 50),
    vouchers: [...vouchers],
  };
}

export type SettleInput = {
  customerId: string;
  entries: readonly LedgerEntry[];
  /** Tổng đơn sau khuyến mãi (gồm thuế). */
  orderTotal: number;
  /** SKU + số lượng theo đơn vị nhỏ nhất của các dòng bán. */
  items: { sku: string; qty: number }[];
  redeem: readonly string[];
  /** Dòng quà đổi điểm máy gửi (giftKey = lp:<index>) → số lượng. */
  rewardGiftQty: ReadonlyMap<string, number>;
  orderRef: { id: string; code: string };
  now?: Date;
};

/**
 * Chốt điểm của đơn (module pos làm đúng các bước này, cùng transaction với đơn):
 * 1) ghi hết hạn các lô quá hạn; 2) kiểm từng phần đổi (có trong danh mục, đủ hạng, đủ điểm, quà có dòng quà đúng số
 * lượng), trừ lô hết hạn sớm nhất trước; 3) tích điểm theo tổng đơn với hệ số hạng TRƯỚC đơn, lô mới có hạn dùng.
 */
export function settleLoyalty(
  input: SettleInput,
): { error: string } | { loyalty: OrderLoyalty; append: LedgerEntry[] } {
  const now = input.now ?? new Date();
  const at = now.toISOString();
  const program = { ...FAKE_LOYALTY, settings: FAKE_LOYALTY.settings };
  const append: LedgerEntry[] = [
    ...expireDue(input.entries, at, () => uuidv7()),
  ];
  const ledger = () => [...input.entries, ...append];
  const tierBefore = determineTier(program.tiers, totalEarnedOf(input.entries));
  const vouchers: OrderLoyalty["vouchers"] = [];
  let redeemed = 0;

  if (input.redeem.length) {
    if (!program.settings.enablePosRedeem)
      return { error: "Shop chưa bật đổi điểm." };
    const available = availableOf(ledger(), at);
    const rewards = rewardsForCustomer(program, {
      storeId: 2,
      now: wallClockNow(now),
      orderTotal: input.orderTotal,
      tierKey: tierBefore,
      points: available,
    });
    const total = input.redeem.reduce(
      (t, idx) =>
        t + (rewards.find((r) => r.index === idx)?.points ?? Number.NaN),
      0,
    );
    if (!Number.isFinite(total))
      return {
        error: "Quà đổi điểm không còn trong danh mục hoặc chưa đủ hạng.",
      };
    if (
      program.settings.minRedeemPoints > 0 &&
      total < program.settings.minRedeemPoints
    )
      return {
        error: `Đổi tối thiểu ${program.settings.minRedeemPoints} điểm.`,
      };
    for (const idx of input.redeem) {
      const r = rewards.find((x) => x.index === idx) as LoyaltyReward;
      if (
        r.rewardType === "product" &&
        (input.rewardGiftQty.get(`lp:${idx}`) ?? 0) !== r.quantity
      )
        return {
          error: `Thiếu dòng quà "${r.productName}" của phần đổi điểm.`,
        };
      const plan = planDeduction(ledger(), r.points, at);
      if (!plan)
        return { error: `Không đủ điểm: cần ${total}, còn ${available}.` };
      append.push({
        id: uuidv7(),
        kind: "redeem",
        points: -r.points,
        at,
        allocations: plan,
        ref: { type: "order", ...input.orderRef },
        note: `Đổi ${r.productName}`,
      });
      redeemed += r.points;
      if (r.voucher) {
        vouchers.push({
          code: `${r.voucher.prefix}${uuidv7().replace(/-/g, "").slice(-8).toUpperCase()}`,
          discountType: r.voucher.discountType,
          discountValue: r.voucher.discountValue,
          maxDiscount: r.voucher.maxDiscount,
          minOrderAmount: r.voucher.minOrderAmount,
          expiresAt: r.voucher.expiresInDays
            ? new Date(
                now.getTime() + r.voucher.expiresInDays * DAY,
              ).toISOString()
            : null,
        });
      }
    }
  }
  for (const [key] of input.rewardGiftQty)
    if (!input.redeem.includes(key.slice(3)))
      return {
        error: "Có dòng quà đổi điểm nhưng không có phần đổi điểm tương ứng.",
      };

  let earned = 0;
  if (program.settings.enablePosEarn) {
    const earn = calculateEarnPoints(program, {
      storeId: 2,
      now: Math.floor(now.getTime() / 1000),
      orderTotal: input.orderTotal,
      tierKey: tierBefore,
      items: input.items,
    });
    earned = earn.totalPoints;
    if (earned > 0) {
      append.push({
        id: uuidv7(),
        kind: "earn",
        points: earned,
        at,
        expiresAt: expiryFrom(at, expiryDaysOf(program, earn)),
        ref: { type: "order", ...input.orderRef },
        note: earn.details
          .map((d) => `${d.policyTitle}: +${d.points}`)
          .join("; "),
      });
    }
  }
  const after = ledger();
  const tierKey = determineTier(program.tiers, totalEarnedOf(after));
  return {
    loyalty: {
      earned,
      redeemed,
      balanceAfter: balanceOf(after),
      tierKey,
      tierName: program.tiers.find((t) => t.key === tierKey)?.name ?? tierKey,
      vouchers,
    },
    append,
  };
}

/** Giờ shop dạng "đồng hồ treo tường" cho ngày bắt đầu / kết thúc của quà (xem RewardContext). */
export function wallClockNow(d = new Date()): number {
  return Math.floor((d.getTime() - d.getTimezoneOffset() * 60000) / 1000);
}

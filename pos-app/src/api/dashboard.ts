import { z } from 'zod';
import { ajaxPost } from '@/lib/ajax';
import { zInt, zNum, zStr, zArrayOrEmpty } from './_zod';

export type DashboardPreset = 'today' | 'yesterday' | '7days' | 'month' | 'custom';

export interface DashboardStatsInput {
  preset?: DashboardPreset;
  start_date?: string;
  end_date?: string;
}

const DateRange = z.object({
  preset: zStr,
  start: zStr,
  end: zStr,
  start_date: zStr,
  end_date: zStr,
  label: zStr,
});

const Summary = z.object({
  total_revenue: zNum,
  total_orders: zInt,
  average_order_value: zNum,
  total_items: zInt,
  unprinted_orders: zInt,
  pending_orders: zInt,
  promo_orders: zInt,
  guest_orders: zInt,
  member_orders: zInt,
});

const HourBucket = z.object({
  hour: zInt,
  hour_label: zStr,
  orders: zInt,
  revenue: zNum,
});

const PeakHour = z.object({
  hour: z.union([zInt, z.null()]).optional(),
  hour_label: zStr.optional().default(''),
  orders: zInt.optional().default(0),
  revenue: zNum.optional().default(0),
});

const TopProduct = z.object({
  product_id: zInt,
  product_name: zStr,
  barcode_main: zStr.optional().default(''),
  qty_sold: zInt,
  revenue: zNum,
});

const DashboardStatsResp = z.object({
  date_range: DateRange,
  range_label: zStr,
  summary: Summary,
  peak_hour: PeakHour,
  hourly_breakdown: zArrayOrEmpty(HourBucket),
  top_products: zArrayOrEmpty(TopProduct),
});

export type DashboardSummary = z.infer<typeof Summary>;
export type DashboardHourBucket = z.infer<typeof HourBucket>;
export type DashboardPeakHour = z.infer<typeof PeakHour>;
export type DashboardTopProduct = z.infer<typeof TopProduct>;
export type DashboardStats = z.infer<typeof DashboardStatsResp>;

export async function getStats(input: DashboardStatsInput = {}): Promise<DashboardStats> {
  const data = await ajaxPost(
    'tgs_pos_get_dashboard_stats',
    {
      preset: input.preset ?? 'today',
      start_date: input.start_date ?? '',
      end_date: input.end_date ?? '',
    },
    { legacy: true },
  );
  return DashboardStatsResp.parse(data);
}

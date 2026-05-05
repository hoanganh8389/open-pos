import { z } from 'zod';
import { ajaxPost } from '@/lib/ajax';
import { zArrayOrEmpty, zBool, zStr } from './_zod';

export const SettingsSchema = z.object({
  store_phone: zStr,
  store_website: zStr,
  store_hours: zStr,
  store_logo: zStr,
  theme_color: zStr,
  bank_id: zStr,
  bank_account_no: zStr,
  bank_account_name: zStr,
  selected_categories: zArrayOrEmpty(zStr),
  can_manage: zBool,
});
export type Settings = z.infer<typeof SettingsSchema>;

export async function getSettings(): Promise<Settings> {
  const data = await ajaxPost('tgs_pos_get_settings');
  return SettingsSchema.parse(data);
}

export interface SaveSettingsInput {
  store_phone: string;
  store_website: string;
  store_hours: string;
  store_logo: string;
  theme_color: string;
  bank_id: string;
  bank_account_no: string;
  bank_account_name: string;
  selected_categories: string[];
}

const SaveResp = z.object({
  message: zStr.optional().default('Đã lưu'),
  theme_color: zStr.optional().default(''),
});

export async function saveSettings(input: SaveSettingsInput) {
  const data = await ajaxPost(
    'tgs_pos_save_receipt_settings',
    {
      ...input,
      selected_categories: JSON.stringify(input.selected_categories),
    },
    { nonceField: 'tgs_nonce' },
  );
  return SaveResp.parse(data);
}

export const PaymentGatewaySchema = z.object({
  id: zStr,
  bank_id: zStr,
  title: zStr,
  name: zStr,
  icon: zStr.optional().default(''),
});
export type PaymentGateway = z.infer<typeof PaymentGatewaySchema>;

const PaymentGatewaysResp = zArrayOrEmpty(PaymentGatewaySchema);

export async function getPaymentGateways(): Promise<PaymentGateway[]> {
  const data = await ajaxPost('tgs_pos_get_payment_gateways', {}, { legacy: true });
  return PaymentGatewaysResp.parse(data);
}

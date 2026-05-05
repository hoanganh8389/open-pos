import { z } from 'zod';
import { ajaxPost } from '@/lib/ajax';
import { zArrayOrEmpty, zBool, zInt, zNum, zStr } from './_zod';

/* ----------------------------------------------------------------------------
 * search_customer / save_customer / points / orders
 * ------------------------------------------------------------------------- */

export const CustomerSchema = z.object({
  id: zStr,
  name: zStr,
  phone: zStr,
  address: zStr.optional().default(''),
  email: zStr.optional().default(''),
  baby_birthdate: zStr.optional().default(''),
  is_tgs_customer: zBool.optional().default(true),
  tgs_person_id: zInt,
  user_wp_id: zInt.optional(),
  user_login: zStr.optional().default(''),
  loyalty_points: zNum.optional().default(0),
  order_count: zNum.optional().default(0),
});
export type Customer = z.infer<typeof CustomerSchema>;

export async function searchCustomer(query: string, getAll = false): Promise<Customer[]> {
  const data = await ajaxPost(
    'tgs_pos_search_customer',
    {
      query,
      get_all: getAll ? '1' : undefined,
    },
    { legacy: true },
  );
  return zArrayOrEmpty(CustomerSchema).parse(data);
}

const SaveCustomerResp = z.object({
  id: z.union([z.string(), z.number()]).transform((v) => String(v)),
  name: zStr,
  phone: zStr,
  address: zStr.optional().default(''),
  email: zStr.optional().default(''),
  note: zStr.optional().default(''),
  baby_birthdate: zStr.optional().default(''),
  user_wp_id: zInt.optional(),
  user_login: zStr.optional().default(''),
  message: zStr,
  updated: z.boolean().optional(),
});
export type SaveCustomerResult = z.infer<typeof SaveCustomerResp>;

export async function saveCustomer(args: {
  phone: string;
  name: string;
  address?: string;
  email?: string;
  note?: string;
  babyBirthdate?: string;
  customerId?: number;
}): Promise<SaveCustomerResult> {
  const data = await ajaxPost('tgs_pos_save_customer', {
    phone: args.phone,
    name: args.name,
    address: args.address,
    email: args.email,
    note: args.note,
    baby_birthdate: args.babyBirthdate ?? '',
    customer_id: args.customerId,
  });
  return SaveCustomerResp.parse(data);
}

const CustomerPointsResp = z.object({
  points: zNum,
  customer_id: zInt,
  user_wp_id: zInt.optional(),
});
export type CustomerPoints = z.infer<typeof CustomerPointsResp>;

export async function getCustomerPoints(customerId: number): Promise<CustomerPoints> {
  const data = await ajaxPost(
    'tgs_pos_get_customer_points',
    { customer_id: customerId },
    { legacy: true },
  );
  return CustomerPointsResp.parse(data);
}

const CustomerOrderRowSchema = z.object({
  id: zInt,
  code: zStr,
  total: zNum,
  created_at: zStr,
  printed: zNum,
});
const CustomerOrdersResp = z.object({
  data: zArrayOrEmpty(CustomerOrderRowSchema),
  customer: z.object({
    id: zInt,
    name: zStr,
    phone: zStr,
    loyalty_points: zNum.optional().default(0),
    order_count: zNum.optional().default(0),
  }),
});
export type CustomerOrdersResponse = z.infer<typeof CustomerOrdersResp>;

export async function getCustomerOrders(customerId: number): Promise<CustomerOrdersResponse> {
  const data = await ajaxPost(
    'tgs_pos_get_customer_orders',
    { customer_id: customerId },
    { legacy: true },
  );
  return CustomerOrdersResp.parse(data);
}

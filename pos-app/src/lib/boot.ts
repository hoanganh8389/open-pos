import { z } from 'zod';

const BootConfigSchema = z.object({
  ajaxUrl: z.string().url(),
  nonce: z.string().min(1),
  legacyNonce: z.string().min(1),
  restUrl: z.string().url().optional(),
  currentUser: z.object({
    id: z.number(),
    name: z.string(),
    role: z.string().optional(),
  }),
  shopId: z.number().nullable().optional(),
  posBase: z.string().url(),
  themeAccent: z.string().default('#059669'),
  store: z
    .object({
      name: z.string().default(''),
      address: z.string().default(''),
      phone: z.string().default(''),
      website: z.string().default(''),
      hours: z.string().default(''),
      logo: z.string().default(''),
    })
    .partial()
    .default({}),
});

export type BootConfig = z.infer<typeof BootConfigSchema>;

export function readBootConfig(root: HTMLElement): BootConfig {
  const raw = root.dataset.config;
  if (!raw) {
    throw new Error('TGS POS: #pos-root[data-config] is missing.');
  }
  let parsed: unknown;
  try {
    parsed = JSON.parse(raw);
  } catch (err) {
    throw new Error(`TGS POS: data-config is not valid JSON. ${(err as Error).message}`);
  }
  return BootConfigSchema.parse(parsed);
}

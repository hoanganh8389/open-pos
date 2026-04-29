import { z } from 'zod';

/**
 * Shared Zod helpers — coerce numeric strings (PHP often returns "123" as string).
 */
export const zNum = z.coerce.number();
export const zInt = z.coerce.number().int();
export const zBool = z.union([z.boolean(), z.literal(0), z.literal(1), z.literal('0'), z.literal('1')])
  .transform((v) => v === true || v === 1 || v === '1');
export const zStr = z.coerce.string();
export const zNullableStr = z.union([z.string(), z.null()]).transform((v) => v ?? '');

/** Empty arrays may be serialized as `[]` or as objects in PHP. */
export const zArrayOrEmpty = <T extends z.ZodTypeAny>(schema: T) =>
  z.preprocess(
    (v) => (Array.isArray(v) ? v : v && typeof v === 'object' ? Object.values(v) : []),
    z.array(schema),
  );

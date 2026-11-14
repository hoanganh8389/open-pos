// HTML khối đầu trang (menu màn POS cũ) do vỏ WP gửi kèm — tách riêng khỏi LegacyHeader.tsx để file đó chỉ xuất component.

let cached: string | null | undefined
/** HTML khối đầu trang vỏ WP gửi kèm; null nếu không chạy trong vỏ WP. */
export function legacyHeaderHtml(): string | null {
  if (cached !== undefined) return cached
  const tpl = typeof document === 'undefined' ? null : (document.getElementById('pos-legacy-header') as HTMLTemplateElement | null)
  cached = tpl?.innerHTML.trim() || null
  return cached
}

// [2026-11-25 Võ Hoàng] Mở màn quỹ khác từ màn quỹ (đóng góp)
import { ROUTER_BASENAME } from '@/infrastructure/posBoot'
import { pageTabs, type ReactRoute } from '@/features/sale/legacy/pageTabs'

/**
 * Như trang cũ (postMessage tgs_pos_open_page → POS cha mở tab mới): đang ở trong khung tab của màn bán thì mở thành tab; mở thẳng
 * đường /pos/<màn> (ngoài màn bán) thì chuyển trang.
 */
export function openQuyScreen(label: string, route: ReactRoute) {
  if (typeof document !== 'undefined' && document.getElementById('pos-page-tab-host')) {
    pageTabs.open(label, { route })
    return
  }
  window.location.assign(`${ROUTER_BASENAME.replace(/\/$/, '')}/${route}/`)
}

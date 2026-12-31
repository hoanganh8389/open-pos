# Open POS

<!-- [2026-12-31 11:58 PM Johnny Chu - Chu Hoàng Anh] README-OWNER-FIRST — the shared owner-first template (opensilk-growth docs/README-STANDARD.md) -->

[Tiếng Việt](README.md) · **English**

_An ecosystem that empowers as many Vietnamese businesses as possible to become capable of owning and controlling their technology._

**Contact:** Johnny Chu (Chu Hoàng Anh) · 📞 0931576886 · ✉️ [hoanganh.itm@gmail.com](mailto:hoanganh.itm@gmail.com)

**An open-source point-of-sale plugin for WordPress, for stores and store chains, paired with Open Kế toán (accounting) so that sales, stock and books agree.**

Each website is one store; on multisite the whole chain shares one installation.

**[Open POS on Bizcity.vn](https://bizcity.vn/san-pham/open-pos/)** · **[Get started](#get-started)**

> **Status (31 December 2026):** real selling needs [Open Kế toán](https://github.com/hoanganh8389/open-ketoan) connected through the [bridge](https://github.com/hoanganh8389/open-ketoan-bridge); a store that is not connected cannot open the sales screen. There is no install guide for a blank WordPress and no release yet. Contact us before putting it into a store.

## How is it different from a regular POS?

<!-- [2027-01-01 12:16 AM Johnny Chu - Chu Hoàng Anh] README-OWNER-FIRST — comparison section from the owner text -->

Open POS aims to fully replace, and go far beyond, traditional SaaS point-of-sale software, so that a business no longer depends on its software vendor.

- Own 100% of the source code, data and technology infrastructure.
- Use AI on your own terms to adapt features, screens and processes to your business.
- Run it on its own or connect it seamlessly to the open-source ecosystem: [Open Kế toán](https://github.com/hoanganh8389/open-ketoan) (accounting), [Open Cake (CRM)](https://github.com/hoanganh8389/open-cake), stock management, automatic collection of input invoices, e-invoice issuing and accounting automation.
- Grow from one store to hundreds on the same system, in sync from end to end.

More than point-of-sale software, Open POS aims to be part of an open, automated business management system that the business itself owns.

## Ways to use it

| Setup | What you get | Status |
|---|---|---|
| **Open POS + Open Kế toán** | Counter sales, order posting, stock, invoicing, the accounting ledger | The setup for real selling |
| **Try the screens (developers)** | The sales screen on fake data | Not for selling |
| **Add open-pos-backend (catalog and price administration)** | A buffer for catalog, prices and tax | Private repository, contact us; POS keeps running without it |

## Get started

You need WordPress 5.1+, PHP 7.4+, a running Open Kế toán (with its `pos` module) and the [open-ketoan-bridge](https://github.com/hoanganh8389/open-ketoan-bridge) plugin.

```bash
git clone https://github.com/hoanganh8389/open-pos.git wp-content/plugins/open-pos
```

The built sales screen is already in `react/dist`. Activate the plugin, create a page with the slug `pos`, enter the Open Kế toán address and API key under **Cổng kế toán → Cài đặt**, set `TGS_POS_API_BASE` and `TGS_POS_SSO_SECRET` in `wp-config.php`, then open `/pos/`. Configuration detail (Vietnamese): [react/README.md](react/README.md).

## Features and progress

- **At the counter:** cart and payment, shifts, returns, customers, loyalty, vouchers, promotions.
- **Management:** stock, transfers, cash funds, reports, e-invoicing, QR configuration.
- **When accounting is briefly unavailable** (already connected), the sales screen has a fallback mode.

This lists what has code; there are no acceptance records per feature yet ([docs/nghiem-thu](docs/nghiem-thu/README.md)).

## Learn more and join

- [Repository rules](LUAT-TOI-THUONG.md) · [Cross-app canon](docs/canon/README.md) · [AGENTS.md](AGENTS.md)
- [Open Kế toán](https://github.com/hoanganh8389/open-ketoan) · [open-ketoan-bridge](https://github.com/hoanganh8389/open-ketoan-bridge) · [Open Cake](https://github.com/hoanganh8389/open-cake) · [Open CRM](https://github.com/hoanganh8389/open-crm) · [Open Kiot](https://github.com/hoanganh8389/open-kiot) · [Open Backend](https://github.com/hoanganh8389/open-backend)
- Feedback and bugs: [Issues](https://github.com/hoanganh8389/open-pos/issues)
- [License GPL-2.0-or-later](LICENSE) ([NOTICE](NOTICE.md)): no license fee.

### Try the demo

A shared system: do not enter real data; data may be reset; the demo may run an older version than the repository.

| Accounting | Sign in |
|---|---|
| <https://ketoan.bizcity.vn/> | Tenant code: otchuong / Email: admin@otchuongmart.local  / Password: Otcfa8719fd1c0b! |

| Stock and POS administration | Sign in |
|---|---|
| <https://quantri.bizcity.vn/> | Admin: admin / Otc-464cb5973c |

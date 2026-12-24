import { expect, test, type Page } from '@playwright/test'
import { openSale } from './helpers'

// POS-26 / POS-24: thao tác chỉ bằng bàn phím ở khổ quầy (1366×768): Tab có viền focus, Enter mở / gửi, Esc đóng lớp trên cùng,
// focus bị giữ trong hộp đang mở và quay về chỗ mở hộp khi đóng. Màn bán chỉ kiểm (không đổi mã màn bán — luật I-0).

test.use({ viewport: { width: 1366, height: 768 } })

const focusInfo = (page: Page) =>
  page.evaluate(() => {
    const el = document.activeElement as HTMLElement | null
    return {
      tag: el?.tagName ?? '',
      name: (el?.getAttribute('aria-label') || el?.textContent || '').trim().slice(0, 40),
      visible: !!el && el !== document.body && el.matches(':focus-visible'),
      inDialog: !!el?.closest('[role="dialog"], [role="alertdialog"]'),
    }
  })

test('màn bán: Tab đi qua các ô có viền focus, Shift+Tab quay lại ô tìm hàng', async ({ page }) => {
  await openSale(page)
  const search = page.getByRole('combobox', { name: 'Tìm sản phẩm' })
  await search.focus()
  const seen: string[] = []
  for (let i = 0; i < 6; i++) {
    await page.keyboard.press('Tab')
    const f = await focusInfo(page)
    expect(f.tag, `Tab lần ${i + 1} rơi về body`).not.toBe('BODY')
    expect(f.visible, `Tab lần ${i + 1} (${f.name}) không có viền focus`).toBe(true)
    seen.push(f.name)
  }
  expect(new Set(seen).size).toBeGreaterThan(1)
  await search.focus()
  await page.keyboard.press('Tab')
  await page.keyboard.press('Shift+Tab')
  await expect(search).toBeFocused()
})

test('Sổ quỹ: mở hộp bằng Enter, Tab giữ trong hộp, Esc hỏi lại khi đã nhập, Enter = tiếp tục sửa, bỏ thay đổi thì focus về nút mở', async ({ page }) => {
  await page.goto('./cash-fund')
  const opener = page.getByRole('button', { name: /Ghi sổ quỹ/ })
  await expect(opener).toBeVisible({ timeout: 30_000 })
  await opener.focus()
  await page.keyboard.press('Enter')
  const dialog = page.getByRole('dialog', { name: 'Ghi sổ quỹ' })
  await expect(dialog).toBeVisible()
  for (let i = 0; i < 25; i++) await page.keyboard.press('Tab')
  expect((await focusInfo(page)).inDialog, 'Tab thoát ra ngoài hộp').toBe(true)
  for (let i = 0; i < 25; i++) await page.keyboard.press('Shift+Tab')
  expect((await focusInfo(page)).inDialog, 'Shift+Tab thoát ra ngoài hộp').toBe(true)

  await dialog.getByLabel('Số tiền').fill('150000')
  await page.keyboard.press('Escape')
  const ask = page.getByRole('alertdialog', { name: 'Bỏ thay đổi chưa lưu?' })
  await expect(ask).toBeVisible()
  await expect(ask.getByRole('button', { name: 'Tiếp tục sửa' })).toBeFocused()
  await page.keyboard.press('Enter')
  await expect(ask).toBeHidden()
  await expect(dialog).toBeVisible()
  await expect(dialog.getByLabel('Số tiền')).toHaveValue('150.000')

  await page.keyboard.press('Escape')
  await expect(ask).toBeVisible()
  await page.keyboard.press('Tab')
  await expect(ask.getByRole('button', { name: 'Bỏ thay đổi' })).toBeFocused()
  await page.keyboard.press('Enter')
  await expect(dialog).toBeHidden()
  await expect(opener).toBeFocused()
  expect((await focusInfo(page)).visible).toBe(true)
})

test('Xuất điều chỉnh: Enter trên dòng mở chi tiết, Esc đóng và focus về dòng; hộp tạo: Esc trong ô tìm chỉ xoá chữ', async ({ page }) => {
  await page.goto('./adjustment-export')
  const row = page.locator('tbody tr[tabindex="0"]').first()
  await expect(row).toBeVisible({ timeout: 30_000 })
  await row.focus()
  await page.keyboard.press('Enter')
  const detail = page.getByRole('dialog')
  await expect(detail).toBeVisible()
  await page.keyboard.press('Escape')
  await expect(detail).toBeHidden()
  await expect(row).toBeFocused()

  await page.getByRole('button', { name: /Tạo phiếu mới/ }).click()
  const create = page.getByRole('dialog', { name: 'Tạo phiếu xuất điều chỉnh mới' })
  const search = create.getByLabel('Ô tìm sản phẩm')
  await search.fill('túi')
  await expect(create.getByRole('listbox', { name: 'Kết quả tìm sản phẩm' })).toBeVisible()
  await page.keyboard.press('Escape')
  await expect(search).toHaveValue('')
  await expect(create).toBeVisible()
  await page.keyboard.press('Escape')
  await expect(create).toBeHidden()
})

test('Cài đặt: Enter trong ô gửi đúng một lần, nút khoá trong lúc lưu', async ({ page }) => {
  let posts = 0
  page.on('request', (r) => {
    if (r.method() === 'POST' && /\/settings(\?|$)/.test(r.url())) posts++
  })
  await page.goto('./settings')
  const phone = page.getByLabel('Số điện thoại cửa hàng')
  await expect(phone).toBeVisible({ timeout: 30_000 })
  await phone.fill('0281234567')
  await phone.press('Enter')
  await phone.press('Enter')
  await expect(page.getByText('Đã lưu cấu hình.')).toBeVisible()
  await expect(page.getByRole('button', { name: /Lưu cấu hình/ })).toBeDisabled()
  expect(posts).toBe(1)
})

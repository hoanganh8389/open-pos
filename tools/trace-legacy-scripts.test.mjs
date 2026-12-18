import assert from 'node:assert/strict'
import test from 'node:test'
import { summarizeLegacyCapture, traceLegacyScripts } from './trace-legacy-scripts.mjs'

const plugin = '/wp-content/plugins/tgs_pos/'
const entry = (path, status) => ({
  request: { url: 'https://shop.example.test' + path },
  response: { status },
})

test('separates POS scripts from equal basenames in other plugins', () => {
  const entries = [
    entry(plugin + 'assets/js/ajax.js?ver=1&secret=sample', 200),
    entry(plugin + 'assets/js/ajax.js', 304),
    entry('/wp-content/plugins/tgs_shop_management/assets/js/common/tgs-barcode-scanner.js', 200),
    entry(plugin + 'assets/js/tgs-pos-lot-handler.js', 404),
  ]
  assert.deepEqual(traceLegacyScripts({ log: { entries } }, plugin), [
    { asset: 'ajax.js', statuses: { 200: 1, 304: 1 } },
    { asset: 'gift-product-functions.js', statuses: {} },
    { asset: 'tgs-barcode-scanner.js', statuses: {} },
    { asset: 'tgs-pos-lot-handler.js', statuses: { 404: 1 } },
  ])
})

test('handles path prefixes and rejects an empty capture', () => {
  const prefix = '/shop-test' + plugin
  const entries = [entry(prefix + 'assets/js/tgs-barcode-scanner.js', 200)]
  assert.deepEqual(traceLegacyScripts({ log: { entries } }, prefix)[2].statuses, { 200: 1 })
  assert.throws(() => traceLegacyScripts({ log: { entries: [] } }, prefix), /contain requests/)
})

test('scopes observed scripts to the selected origin and requires positive evidence', () => {
  const origin = 'https://shop.example.test'
  const foreign = { request: { url: 'https://other.test' + plugin + 'assets/js/ajax.js' }, response: { status: 200 } }
  const redirect = entry(plugin + 'react/dist/main.js', 302)
  const rejected = [foreign, redirect, entry('/login', 200)]
  assert.throws(() => summarizeLegacyCapture({ log: { entries: rejected } }, plugin, origin), /no successful script requests/)
  const main = entry(plugin + 'react/dist/main.js?ticket=private', 200)
  const report = summarizeLegacyCapture({ log: { entries: [...rejected, main, entry(plugin + 'assets/js/ajax.js', 404)] } }, plugin, origin)
  assert.equal(report.loadedPluginScripts, 1)
  assert.deepEqual(report.assets[0].statuses, { 404: 1 })
  assert.doesNotMatch(JSON.stringify(report), /private|other\.test|shop\.example/)
})

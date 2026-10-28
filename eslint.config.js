import js from '@eslint/js'
import globals from 'globals'
import reactHooks from 'eslint-plugin-react-hooks'
import reactRefresh from 'eslint-plugin-react-refresh'
import tseslint from 'typescript-eslint'
import { defineConfig, globalIgnores } from 'eslint/config'

// D18 / docs 07 §1.1: code mới không viết mã màu hex hay giá trị [..px] trong class,
// chỉ dùng token (bg-primary, text-dense…). Áp cho thư mục mới; prototype cũ chưa áp.
const NO_RAW_DESIGN_VALUES = [
  'error',
  {
    selector: 'Literal[value=/(#[0-9a-fA-F]{3,8}\\b|\\[\\d+(\\.\\d+)?px\\])/]',
    message: 'Dùng token giao diện (src/index.css) thay cho mã màu hex hoặc [..px] (D18).',
  },
  {
    selector: 'TemplateElement[value.raw=/(#[0-9a-fA-F]{3,8}\\b|\\[\\d+(\\.\\d+)?px\\])/]',
    message: 'Dùng token giao diện (src/index.css) thay cho mã màu hex hoặc [..px] (D18).',
  },
]

export default defineConfig([
  globalIgnores(['dist', 'public/mockServiceWorker.js']),
  {
    files: ['**/*.{js,jsx}'],
    extends: [js.configs.recommended, reactHooks.configs.flat.recommended, reactRefresh.configs.vite],
    languageOptions: {
      globals: globals.browser,
      parserOptions: { ecmaFeatures: { jsx: true } },
    },
  },
  {
    files: ['**/*.{ts,tsx}'],
    extends: [
      js.configs.recommended,
      tseslint.configs.recommended,
      reactHooks.configs.flat.recommended,
      reactRefresh.configs.vite,
    ],
    languageOptions: { globals: globals.browser },
  },
  {
    files: ['src/app/**', 'src/api/**', 'src/core/**', 'src/features/**', 'src/shared/**', 'packages/**'],
    rules: { 'no-restricted-syntax': NO_RAW_DESIGN_VALUES },
  },
  {
    // Component sinh bởi shadcn, file khai báo route và file cấu hình Node.
    files: ['src/components/ui/**', 'src/app/router.tsx', 'vite.config.ts', 'scripts/**'],
    rules: { 'react-refresh/only-export-components': 'off' },
    languageOptions: { globals: globals.node },
  },
])

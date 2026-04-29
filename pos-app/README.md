# TGS POS — React App

React 18 + TypeScript + Vite + Tailwind + shadcn/ui rewrite of the POS frontend.

> Bundled output is committed at `../assets/dist/`.
> WordPress plugin loads via PHP shell that reads `assets/dist/.vite/manifest.json`.
> Employees only need a browser — Node is required only on dev machines.

## Setup (one time)

```powershell
cd tgs_pos\pos-app
npm install
```

## Develop

```powershell
npm run dev          # Vite dev server on http://localhost:5173
```

For dev against the live WP site, the PHP shell can be put in "dev mode"
(loads `http://localhost:5173/src/main.tsx` instead of `assets/dist`).

## Build (commit output to git)

```powershell
npm run build
git add ..\assets\dist
git commit -m "build(pos-app): <change>"
```

## Architecture

- **Routing:** `react-router-dom` v6, basename = `posBase` from boot config.
- **State:** TanStack Query v5 (server) + Zustand (client/cart).
- **Forms:** react-hook-form + zod resolver.
- **Tables:** TanStack Table v8.
- **HTTP:** `ky` POST to `admin-ajax.php` with WP nonce; envelope `{success,data}`.
- **Print:** `react-to-print`.
- **Boot:** `#pos-root[data-config]` JSON validated by Zod (`src/lib/boot.ts`).

## Migration strategy (Strangler Fig)

PHP renders both shells. A query flag (`?app=react`) routes to React; default
keeps Alpine until each page is verified. See `/memories/repo/tgs-pos-react-rebuild-plan.md`.

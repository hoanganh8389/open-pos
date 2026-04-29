import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import path from 'node:path';
// Build output is COMMITTED to git at tgs_pos/assets/dist/.
// PHP loader reads `assets/dist/.vite/manifest.json` to enqueue hashed entry.
export default defineConfig(function (_a) {
    var mode = _a.mode;
    return ({
        plugins: [react()],
        resolve: {
            alias: {
                '@': path.resolve(__dirname, 'src'),
            },
        },
        base: '/wp-content/plugins/tgs_pos/assets/dist/',
        build: {
            outDir: path.resolve(__dirname, '../assets/dist'),
            emptyOutDir: true,
            manifest: true,
            sourcemap: mode !== 'production',
            target: 'es2020',
            rollupOptions: {
                input: {
                    'pos-app': path.resolve(__dirname, 'src/main.tsx'),
                },
                output: {
                    entryFileNames: 'assets/[name]-[hash].js',
                    chunkFileNames: 'assets/[name]-[hash].js',
                    assetFileNames: 'assets/[name]-[hash][extname]',
                },
            },
        },
        server: {
            port: 5173,
            strictPort: true,
            cors: true,
        },
    });
});

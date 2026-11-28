import { fileURLToPath, URL } from 'node:url';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    server: {
        // Docker dev: VITE_HMR_HOST=localhost (konteyner ichida --host 0.0.0.0 bilan ishlaydi).
        ...(process.env.VITE_HMR_HOST ? { host: '0.0.0.0', hmr: { host: process.env.VITE_HMR_HOST } } : {}),
        watch: {
            ignored: ['**/storage/framework/views/**', '**/vendor/**', '**/node_modules/**'],
            // Docker (macOS bind-mount) fayl hodisalarini uzatmaydi — polling kerak.
            ...(process.env.VITE_HMR_HOST ? { usePolling: true, interval: 500 } : {}),
        },
    },
});

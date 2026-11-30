import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import path from 'path';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
        }),
        react({
            babel: {
                plugins: ['babel-plugin-react-compiler'],
            },
        }),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            '@': path.resolve(__dirname, './resources/js'),
        },
    },
    esbuild: {
        jsx: 'automatic',
    },
    server: {
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        // Pas de polling : le dépôt est sur le disque de WSL, les événements de fichiers traversent le
        // montage. Vérifié le 30/11/2026 ; le polling relisait le dépôt chaque seconde (~9 % de CPU au repos).
        // vendor et storage (des Go de fichiers importés) ne sont jamais importés par le front.
        watch: {
            ignored: ['**/vendor/**', '**/storage/**'],
        },
        hmr: {
            host: 'localhost',
            protocol: 'ws',
            port: 5173,
        },
    },
});

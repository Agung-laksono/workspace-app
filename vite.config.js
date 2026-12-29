import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import fs from 'fs';
import path from 'path';

const updateServiceWorkerVersion = () => {
    return {
        name: 'update-sw-version',
        closeBundle() {
            const swPath = path.resolve(__dirname, 'public/sw.js');
            if (fs.existsSync(swPath)) {
                let content = fs.readFileSync(swPath, 'utf-8');
                const timestamp = new Date().getTime();
                content = content.replace(
                    /const CACHE_NAME = '[^']+';/g,
                    `const CACHE_NAME = 'workspace-pwa-cache-v${timestamp}';`
                );
                fs.writeFileSync(swPath, content, 'utf-8');
            }
        }
    };
};

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/passkeys.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
        updateServiceWorkerVersion(),
    ],
    server: {
        host: '127.0.0.1',
    },
});

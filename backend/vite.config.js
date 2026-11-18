import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/customer/main.js',
                'resources/js/merchant/main.js',
                'resources/js/admin/main.js',
            ],
            refresh: true,
        }),
        vue(),
        tailwindcss(),
    ],
    server: {
        host: '0.0.0.0',
        origin: 'http://192.168.0.102:5173',
        hmr: {
            host: '192.168.0.102',
        },
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});

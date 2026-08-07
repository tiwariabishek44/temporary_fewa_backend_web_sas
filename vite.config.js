import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/api-tester/codemirror-json.js',
                'resources/js/api-tester/json-viewer.js',
                'resources/js/accounting-charts.js',
                'resources/js/reader/book-reader.js',
                'resources/js/web-push.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    build: {
        rollupOptions: {
            output: {
                manualChunks(id) {
                    if (id.includes('node_modules/apexcharts')) {
                        return 'accounting-charts-vendor';
                    }
                },
            },
        },
    },
});

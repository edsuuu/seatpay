import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/guest.css',
                'resources/css/station.css',
                'resources/css/floor.css',
                'resources/css/cashier.css',
                'resources/css/manage.css',
                'resources/js/app.js',
            ],
            refresh: false,
        }),
        tailwindcss(),
    ],
});

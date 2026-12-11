import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/sitio.css', 'resources/js/sitio.js'],
            refresh: true,
        }),
    ],
});

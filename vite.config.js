import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        // Fonts are fetched cross-origin from the dev server, so the app's host must be allowed.
        // Same defaults as laravel-vite-plugin (localhost, *.test) plus Flock's local ".devs" domains.
        cors: {
            origin: [
                /^https?:\/\/(?:(?:[^:]+\.)?localhost|127\.0\.0\.1|\[::1\])(?::\d+)?$/,
                /^https?:\/\/.*\.test(:\d+)?$/,
                /^https?:\/\/.*\.devs(:\d+)?$/,
            ],
        },
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});

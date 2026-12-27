import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        laravel({ input: ['resources/css/app.css', 'resources/js/app.tsx'], refresh: true }),
        inertia(),
        react(),
        tailwindcss(),
        // Writes typed functions for every Laravel route, so a renamed route breaks the type check.
        wayfinder(),
    ],
    server: { watch: { ignored: ['**/vendor/**', '**/storage/**'] } },
});

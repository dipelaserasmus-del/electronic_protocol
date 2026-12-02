import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

// N03: frontend of the rebuilt pages (layouts/modern). Legacy pages keep their prebuilt files in public/css, public/js.
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/modern/app.scss', 'resources/modern/app.js'],
            refresh: true,
        }),
    ],
    build: {
        // HD01: the holiday drawings of the inbox's envelopes (resources/modern/seasons, < 1.5 KB each) go inside
        // app.css, so they cost no extra download; everything else as the Laravel plugin has it (never inlined)
        assetsInlineLimit: file => (file.replaceAll('\\', '/').includes('/resources/modern/seasons/') ? true : false),
    },
    css: {
        preprocessorOptions: {
            // Bootstrap 5.3 still uses @import and colour functions that Dart Sass reports as deprecated
            scss: { quietDeps: true, silenceDeprecations: ['import', 'global-builtin', 'color-functions'] },
        },
    },
});

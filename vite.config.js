import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/js/app.js',
                'resources/css/storefront.css',
                'resources/css/storefront-home.css',
                'resources/css/storefront-catalog.css',
                'resources/css/storefront-page.css',
                'resources/css/storefront-checkout.css',
                'resources/css/storefront-product.css',
                'resources/css/landing-pajamas.css',
                'resources/js/landing-pajamas.js',
                'resources/js/storefront-product.js',
            ],
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
    ],
});

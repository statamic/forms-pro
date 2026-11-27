import { defineConfig } from 'vite';
import path from 'path';

const bundles = {
    // Published by developers with the forms-pro-frontend tag.
    frontend: {
        outDir: 'resources/dist-frontend/js',
        entry: 'resources/js/frontend.js',
        name: 'FormsPro',
        fileName: 'forms-pro.js',
        format: 'umd',
    },

    // Loaded by the payment field's view and served by Forms Pro, so it ships with releases.
    payments: {
        outDir: 'resources/dist/frontend',
        entry: 'resources/js/frontend-payments.js',
        name: 'FormsProPayments',
        fileName: 'forms-pro-payments.js',
        format: 'iife',
    },
};

export default defineConfig(({ mode }) => {
    const bundle = bundles[mode] ?? bundles.frontend;

    return {
        build: {
            outDir: bundle.outDir,
            lib: {
                entry: bundle.entry,
                name: bundle.name,
                fileName: () => bundle.fileName,
                formats: [bundle.format],
            },
        },
        resolve: {
            alias: {
                '@': path.resolve(__dirname, 'resources/js'),
            },
        },
    };
});

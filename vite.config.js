/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import { licenseBanner } from './template-kit/banner.mjs';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

/**
 * BoholwebAI builds templates in the browser with esbuild-wasm (a devDependency). If it isn't installed yet
 * (e.g. "npm install" not run after updating), the admin still builds; that one feature reports what to do.
 */
function optionalEsbuildWasm() {
    const root = path.dirname(fileURLToPath(import.meta.url));
    const installed = fs.existsSync(path.join(root, 'node_modules', 'esbuild-wasm', 'esbuild.wasm'));
    const STUB = '\0esbuild-wasm-missing';
    return {
        name: 'cms-optional-esbuild-wasm',
        enforce: 'pre',
        buildStart() {
            if (!installed) this.warn('esbuild-wasm is not installed, so BoholwebAI can\'t build templates in the browser. Run "npm install" and build again.');
        },
        resolveId(id) {
            if (!installed && (id === 'esbuild-wasm' || id.startsWith('esbuild-wasm/'))) return STUB;
            return null;
        },
        load(id) {
            if (id !== STUB) return null;
            return 'const missing = () => { throw new Error("The in-browser template builder (esbuild-wasm) was not included when the admin was built. Run \\"npm install\\" and \\"npm run build\\" in the site folder."); };\n'
                + 'export const initialize = missing; export const build = missing; export default { initialize: missing, build: missing };';
        },
    };
}

const banner = '/*! BoholwebCMS — Copyright (c) 2026 BoholwebWP — MIT License — https://boholwebcms.com */';

export default defineConfig(({ isSsrBuild }) => ({
    plugins: [
        optionalEsbuildWasm(),
        laravel({
            input: ['resources/js/admin.jsx', 'resources/js/front.jsx'],
            // Server-side rendering of the public site → bootstrap/ssr/ssr.mjs (`vite build --ssr`).
            ssr: 'resources/js/ssr.jsx',
            refresh: ['resources/views/**', 'routes/**', 'app/**', 'content/**/*.php', 'content/**/dist/**'],
        }),
        react(),
        tailwindcss(),
        licenseBanner(banner),
    ],
    build: {
        chunkSizeWarningLimit: 1200,
        // The SSR bundle is committed like public/build: keep it small.
        ...(isSsrBuild ? { minify: true } : {}),
    },
    // The SSR bundle includes its dependencies, so the server needs Node.js but not node_modules.
    ssr: {
        noExternal: true,
    },
}));

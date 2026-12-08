/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

/**
 * BoholwebCMS template kit — builds every template in content/templates that
 * has a src/index.(jsx|js|tsx) into dist/template.js (+ dist/template.css).
 *
 *   npm run build:templates            # all templates
 *   npm run build:templates -- aurora  # one template
 *   node template-kit/build-all.mjs aurora --watch
 *
 * React, the JSX runtime, @inertiajs/react and @boholwebcms/template are NOT
 * bundled: they map to the globals exposed by the CMS runtime (window.CMS),
 * so a template bundle is tiny and shares one React instance with the site.
 * The bundle is an IIFE that ends with CMS.registerTemplate(<slug>, <default export>).
 */
import { build } from 'vite';
import react from '@vitejs/plugin-react';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { licenseBanner } from './banner.mjs';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '..');
const templatesDir = path.join(root, 'content', 'templates');
const args = process.argv.slice(2);
const watch = args.includes('--watch');
const only = args.filter((a) => !a.startsWith('--'));

export const externals = {
    react: 'CMS.React',
    'react-dom': 'CMS.ReactDOM',
    'react-dom/client': 'CMS.ReactDOM',
    'react/jsx-runtime': 'CMS.jsxRuntime',
    'react/jsx-dev-runtime': 'CMS.jsxRuntime',
    '@inertiajs/react': 'CMS.Inertia',
    '@boholwebcms/template': 'CMS.template',
};

export async function buildTemplate(slug, { watch: w = false } = {}) {
    const dir = path.join(templatesDir, slug);
    const entry = ['src/index.jsx', 'src/index.js', 'src/index.tsx'].map((f) => path.join(dir, f)).find((f) => fs.existsSync(f));
    if (!entry) return false;

    // License banner from the template's own template.json (kept in the minified bundle).
    let manifest = {};
    try {
        const file = [path.join(dir, 'template.json')].find((f) => fs.existsSync(f));
        manifest = JSON.parse(fs.readFileSync(file, 'utf8'));
    } catch {}
    const credit = manifest.copyright || (manifest.author ? `by ${manifest.author}` : '');
    const banner = `/*! ${manifest.name || slug}${manifest.version ? ' ' + manifest.version : ''}${credit ? ' — ' + credit : ''}${manifest.license ? ' — ' + manifest.license + ' License' : ''} */`.replace(/\*\//g, '* /').replace(/\* \/$/, '*/');

    console.log(`\n▸ Building template "${slug}"`);
    await build({
        configFile: false,
        root: dir,
        logLevel: 'warn',
        plugins: [react({ jsxRuntime: 'automatic' }), licenseBanner(banner)],
        define: { 'process.env.NODE_ENV': JSON.stringify('production') },
        build: {
            outDir: path.join(dir, 'dist'),
            emptyOutDir: true,
            sourcemap: false,
            cssCodeSplit: false,
            minify: true,
            watch: w ? {} : null,
            lib: {
                entry,
                formats: ['iife'],
                name: '__cmsTemplate',
                fileName: () => 'template.js',
                cssFileName: 'template',
            },
            rollupOptions: {
                external: Object.keys(externals),
                output: {
                    globals: externals,
                    exports: 'auto',
                    footer: `(window.CMS ? window.CMS.registerTemplate(${JSON.stringify(slug)}, __cmsTemplate) : (window.__cmsPendingTemplates = window.__cmsPendingTemplates || []).push([${JSON.stringify(slug)}, __cmsTemplate]));`,
                },
            },
        },
    });
    console.log(`  ✓ ${path.relative(root, dir)}/dist/template.js`);
    return true;
}

if (process.argv[1] && fileURLToPath(import.meta.url) === path.resolve(process.argv[1])) {
    const slugs = fs.readdirSync(templatesDir).filter((s) => fs.statSync(path.join(templatesDir, s)).isDirectory() && (!only.length || only.includes(s)));
    let built = 0;
    for (const slug of slugs) {
        if (await buildTemplate(slug, { watch })) built++;
    }
    console.log(`\nBuilt ${built} template(s).`);
}

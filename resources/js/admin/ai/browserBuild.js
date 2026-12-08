/*!
 * BoholwebCMS — BoholwebAI. Copyright (c) 2026 BoholwebWP. Licensed under the MIT License. https://boholwebcms.com
 */

/**
 * Builds a template in the admin's browser when the server can't run the template kit (no Node.js, or "npm ci" not
 * run). Produces the same output as template-kit/build-all.mjs: an IIFE dist/template.js that maps React, the JSX
 * runtime, Inertia and @boholwebcms/template to the CMS runtime globals and ends with CMS.registerTemplate(slug, …),
 * plus dist/template.css. Imported assets are inlined, as in the kit's library build.
 *
 * esbuild (WebAssembly) is loaded on first use only.
 */

export const EXTERNALS = {
  react: 'CMS.React',
  'react-dom': 'CMS.ReactDOM',
  'react-dom/client': 'CMS.ReactDOM',
  'react/jsx-runtime': 'CMS.jsxRuntime',
  'react/jsx-dev-runtime': 'CMS.jsxRuntime',
  '@inertiajs/react': 'CMS.Inertia',
  '@boholwebcms/template': 'CMS.template',
};

const LOADERS = { js: 'jsx', jsx: 'jsx', mjs: 'jsx', ts: 'tsx', tsx: 'tsx', css: 'css', json: 'json', svg: 'dataurl', png: 'dataurl', jpg: 'dataurl', jpeg: 'dataurl', gif: 'dataurl', webp: 'dataurl', woff: 'dataurl', woff2: 'dataurl', txt: 'text' };
const RESOLVE_EXT = ['', '.jsx', '.js', '.tsx', '.ts', '.mjs', '.json', '.css', '/index.jsx', '/index.js', '/index.tsx'];

let esbuildPromise = null;

async function loadEsbuild() {
  if (!esbuildPromise) {
    esbuildPromise = (async () => {
      const [esbuild, wasm] = await Promise.all([import('esbuild-wasm'), import('esbuild-wasm/esbuild.wasm?url')]);
      const api = esbuild.default?.build ? esbuild.default : esbuild;
      await api.initialize({ wasmURL: wasm.default, worker: typeof Worker !== 'undefined' });
      return api;
    })().catch((e) => { esbuildPromise = null; throw e; });
  }
  return esbuildPromise;
}

/** Normalise "a/b/../c" → "a/c" (paths are relative to the template folder). */
function normalize(path) {
  const out = [];
  for (const part of String(path).split('/')) {
    if (!part || part === '.') continue;
    if (part === '..') out.pop();
    else out.push(part);
  }
  return out.join('/');
}

const dirname = (p) => p.split('/').slice(0, -1).join('/');
const ext = (p) => (p.match(/\.([a-z0-9]+)$/i)?.[1] || '').toLowerCase();

function bannerFor(manifest, slug) {
  const credit = manifest.copyright || (manifest.author ? `by ${manifest.author}` : '');
  return `/*! ${manifest.name || slug}${manifest.version ? ' ' + manifest.version : ''}${credit ? ' — ' + credit : ''}${manifest.license ? ' — ' + manifest.license + ' License' : ''} */`
    .replace(/\*\//g, '* /').replace(/\* \/$/, '*/');
}

function formatMessage(m) {
  const loc = m.location ? `${m.location.file.replace(/^tpl:/, '')}:${m.location.line}:${m.location.column + 1}: ` : '';
  const line = m.location?.lineText ? `\n    ${m.location.lineText.trim().slice(0, 200)}` : '';
  return `${loc}${m.text}${line}`;
}

/**
 * @param {{ slug: string, files: Record<string,string>, entry?: string }} job  files: path (relative to the template) → text
 * @returns {Promise<{ ok: boolean, js?: string, css?: string, errors: string[], warnings: string[] }>}
 */
export async function buildTemplateInBrowser(job, onProgress = () => {}) {
  const files = job.files || {};
  const entry = job.entry || ['src/index.jsx', 'src/index.js', 'src/index.tsx'].find((f) => f in files);
  if (!entry) return { ok: false, errors: ['src/index.jsx is missing.'], warnings: [] };

  let manifest = {};
  try { manifest = JSON.parse(files['template.json'] || '{}'); } catch { /* reported by the server check */ }

  onProgress('loading the bundler');
  let esbuild;
  try {
    esbuild = await loadEsbuild();
  } catch (e) {
    return { ok: false, errors: [`The in-browser bundler could not load: ${e.message}`], warnings: [], setup: true };
  }

  const find = (path) => RESOLVE_EXT.map((x) => normalize(path + x)).find((p) => p in files);

  const plugin = {
    name: 'cms-template',
    setup(build) {
      build.onResolve({ filter: /.*/ }, (args) => {
        if (args.path in EXTERNALS) return { path: args.path, namespace: 'cms-global' };
        if (args.kind === 'entry-point') return { path: normalize(args.path), namespace: 'tpl' };
        if (/^(https?:|data:|\/\/|\/|#)/.test(args.path)) return { path: args.path, external: true };
        if (args.path.startsWith('.')) {
          const base = args.namespace === 'tpl' ? dirname(args.importer) : '';
          const found = find(base ? `${base}/${args.path}` : args.path);
          if (found) return { path: found, namespace: 'tpl' };
          return { errors: [{ text: `Cannot find "${args.path}" (imported from ${args.importer}). Only files inside the template can be imported.` }] };
        }
        return { errors: [{ text: `"${args.path}" is not available to templates. Import only react, @inertiajs/react, @boholwebcms/template and the template's own files.` }] };
      });
      build.onLoad({ filter: /.*/, namespace: 'cms-global' }, (args) => ({
        contents: `module.exports = window.${EXTERNALS[args.path]};`,
        loader: 'js',
      }));
      build.onLoad({ filter: /.*/, namespace: 'tpl' }, (args) => {
        const loader = LOADERS[ext(args.path)];
        if (!loader) return { errors: [{ text: `${args.path}: this file type can't be imported.` }] };
        const text = files[args.path];
        const contents = loader === 'dataurl' ? new TextEncoder().encode(text) : text;
        return { contents, loader, resolveDir: dirname(args.path) };
      });
    },
  };

  onProgress('bundling');
  const footer = `(window.CMS ? window.CMS.registerTemplate(${JSON.stringify(job.slug)}, __cmsTemplate) : (window.__cmsPendingTemplates = window.__cmsPendingTemplates || []).push([${JSON.stringify(job.slug)}, __cmsTemplate]));`;
  let result;
  try {
    result = await esbuild.build({
      entryPoints: [entry],
      bundle: true,
      write: false,
      outdir: 'dist',
      entryNames: 'template',
      assetNames: 'template',
      format: 'iife',
      globalName: '__cmsTemplateModule',
      platform: 'browser',
      target: ['es2019'],
      jsx: 'automatic',
      minify: true,
      legalComments: 'none',
      logLevel: 'silent',
      define: { 'process.env.NODE_ENV': '"production"' },
      footer: { js: `var __cmsTemplate = __cmsTemplateModule && 'default' in __cmsTemplateModule ? __cmsTemplateModule.default : __cmsTemplateModule;\n${footer}` },
      plugins: [plugin],
    });
  } catch (e) {
    const errors = (e.errors || []).map(formatMessage);
    return { ok: false, errors: errors.length ? errors : [String(e.message || e)], warnings: (e.warnings || []).map(formatMessage) };
  }

  const banner = bannerFor(manifest, job.slug);
  let js = '';
  let css = '';
  for (const f of result.outputFiles) {
    if (f.path.endsWith('.js')) js = f.text;
    else if (f.path.endsWith('.css')) css = f.text;
  }
  if (!js) return { ok: false, errors: ['The bundler produced no JavaScript.'], warnings: [] };

  // The bundle must parse (the server-side build runs `node --check`).
  try {
    // eslint-disable-next-line no-new-func
    new Function(js);
  } catch (e) {
    return { ok: false, errors: [`dist/template.js has a syntax error: ${e.message}`], warnings: [] };
  }

  return {
    ok: true,
    js: `${banner}\n${js}`,
    css: css ? `${banner}\n${css}` : '',
    errors: [],
    warnings: result.warnings.map(formatMessage),
  };
}

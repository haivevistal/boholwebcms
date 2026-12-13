// FlexiBuild editor build — `npm run build` (or `npm run watch`).
import * as esbuild from 'esbuild';
import fs from 'node:fs';
const watch = process.argv.includes('--watch');
const version = (fs.readFileSync('../flexibuild.php', 'utf8').match(/define\('FLEXIBUILD_VERSION', '([^']+)'\)/) || [])[1] || 'dev';
const banner = { js: `/*! FlexiBuild ${version} — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. Includes React, React DOM, scheduler (MIT), morphdom (MIT), Lucide icons (ISC) — see THIRD-PARTY-LICENSES.md. */` };
// Stamp the version into editor.css so the editor can tell when a browser or CDN serves an old copy.
const cssPath = '../assets/editor.css';
let css = fs.readFileSync(cssPath, 'utf8').replace(/\n?:root\{--flx-build:"[^"]*"\}\n?/, '\n');
fs.writeFileSync(cssPath, css.trimEnd() + `\n:root{--flx-build:"${version}"}\n`);
const common = { bundle: true, minify: !watch, sourcemap: false, target: ['es2020'], banner, legalComments: 'eof', define: { 'process.env.NODE_ENV': '"production"', __FLX_BUILD__: JSON.stringify(version) }, jsx: 'automatic', loader: { '.js': 'jsx' } };
const builds = [
  { ...common, entryPoints: ['src/index.jsx'], outfile: '../assets/editor.js', format: 'iife' },
  { ...common, banner: { js: `/*! FlexiBuild ${version} front-end runtime — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */` }, entryPoints: ['src/runtime/frontend.js'], outfile: '../assets/frontend.js', format: 'iife' },
];
if (watch) {
  for (const b of builds) (await esbuild.context(b)).watch();
  console.log('watching…');
} else {
  for (const b of builds) await esbuild.build(b);
  for (const f of ['editor.js', 'frontend.js']) console.log(f, (fs.statSync('../assets/' + f).size / 1024).toFixed(1) + ' KB');
}

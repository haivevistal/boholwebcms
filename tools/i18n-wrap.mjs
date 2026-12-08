/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 *
 * Wraps visible text in React files with __() so it can be translated:
 *   <h1>Settings</h1>            →  <h1>{__('Settings')}</h1>
 *   <Input placeholder="Title"/> →  <Input placeholder={__('Title')} />
 *   { value: 'x', label: 'Y' }   →  { value: 'x', label: __('Y') }
 *
 *   node tools/i18n-wrap.mjs <files…> [--domain=my-domain] [--import=@boholwebcms/template] [--dry]
 *
 * Only string literals are touched (template literals and expressions are
 * left alone); edits are spliced into the original text so formatting stays.
 * Review the diff afterwards.
 */
import fs from 'node:fs';
import path from 'node:path';
import { parse } from '@babel/parser';
import traverseModule from '@babel/traverse';

const traverse = traverseModule.default || traverseModule;

const args = process.argv.slice(2);
const opts = Object.fromEntries(args.filter((a) => a.startsWith('--')).map((a) => a.slice(2).split('=')));
const files = args.filter((a) => !a.startsWith('--'));
const DOMAIN = opts.domain || 'default';
const ATTRS = new Set(['label', 'placeholder', 'title', 'description', 'aria-label', 'message', 'prevLabel', 'nextLabel', 'buttonLabel', 'emptyText', 'confirmLabel', 'cancelLabel', 'heading', 'alt']);
const PROPS = new Set(['label', 'title', 'description', 'placeholder', 'heading', 'message']);
const SKIP_PARENTS = new Set(['code', 'pre', 'kbd', 'script', 'style', 'samp']);
const hasWords = (s) => /[A-Za-z]{2,}/.test(s) && !/^(https?:|\/|#|[a-z0-9_.-]+\/[a-z0-9_./-]+$)/i.test(s.trim()) && !/^[a-z0-9_-]+$/.test(s.trim()) && !/^[A-Z0-9_]+$/.test(s.trim());
const call = (s) => (DOMAIN === 'default' ? `__(${JSON.stringify(s)})` : `__(${JSON.stringify(s)}, ${JSON.stringify(DOMAIN)})`);

let total = 0;
for (const file of files) {
    const code = fs.readFileSync(file, 'utf8');
    let ast;
    try {
        ast = parse(code, { sourceType: 'module', plugins: ['jsx'] });
    } catch (e) {
        console.error(`skip ${file}: ${e.message}`);
        continue;
    }
    const edits = [];

    traverse(ast, {
        JSXText(p) {
            const node = p.node;
            const el = p.parentPath?.node;
            const name = el?.openingElement?.name?.name;
            if (SKIP_PARENTS.has(name)) return;
            const text = node.value.replace(/\s*\n\s*/g, ' ');
            if (!hasWords(text) || /[{}]/.test(text)) return;
            const raw = code.slice(node.start, node.end);
            const lead = raw.match(/^\s*/)[0].length;
            const trail = raw.match(/\s*$/)[0].length;
            const inner = text.trim();
            edits.push([node.start + lead, node.end - trail, `{${call(inner)}}`]);
        },
        JSXAttribute(p) {
            const { name, value } = p.node;
            const attr = name.name;
            if (!ATTRS.has(attr) || value?.type !== 'StringLiteral' || !hasWords(value.value)) return;
            edits.push([value.start, value.end, `{${call(value.value)}}`]);
        },
        ObjectProperty(p) {
            const key = p.node.key?.name || p.node.key?.value;
            const v = p.node.value;
            if (!PROPS.has(key) || v.type !== 'StringLiteral' || !hasWords(v.value)) return;
            // Only inside JSX-producing modules' option lists, not in API payloads.
            if (p.findParent((q) => q.isCallExpression() && /^(router|axios|post|put|form)$/.test(q.node.callee?.object?.name || q.node.callee?.name || ''))) return;
            edits.push([v.start, v.end, call(v.value)]);
        },
        CallExpression(p) {
            const c = p.node.callee;
            const isConfirm = (c.type === 'MemberExpression' && c.object?.name === 'window' && ['confirm', 'alert'].includes(c.property?.name)) || (c.type === 'Identifier' && ['confirm', 'alert'].includes(c.name));
            const a = p.node.arguments[0];
            if (isConfirm && a?.type === 'StringLiteral' && hasWords(a.value)) edits.push([a.start, a.end, call(a.value)]);
        },
        // Default values of props: function X({ placeholder = 'Search…' })
        AssignmentPattern(p) {
            const key = p.node.left?.name;
            const r = p.node.right;
            if (r?.type === 'StringLiteral' && (ATTRS.has(key) || PROPS.has(key)) && hasWords(r.value) && p.parentPath?.isObjectProperty()) {
                edits.push([r.start, r.end, call(r.value)]);
            }
        },
    });

    if (!edits.length) continue;
    // Already wrapped? (re-runs are safe)
    const filtered = edits.filter(([s]) => !/__\(\s*$/.test(code.slice(Math.max(0, s - 6), s)));
    filtered.sort((a, b) => b[0] - a[0]);
    let out = code;
    for (const [s, e, rep] of filtered) out = out.slice(0, s) + rep + out.slice(e);

    // Import __ when missing.
    if (!/\b__\b[^(]/.test(code.split('\n').filter((l) => l.startsWith('import')).join('\n'))) {
        let source = opts.import;
        if (!source) {
            const target = path.resolve('resources/js/shared/i18n');
            source = path.relative(path.dirname(path.resolve(file)), target).replace(/\\/g, '/');
            if (!source.startsWith('.')) source = './' + source;
        }
        const importRe = new RegExp(`import \\{([^}]*)\\} from '${source.replace(/[.*+?^${}()|[\]\\/]/g, '\\$&')}';`);
        if (importRe.test(out)) {
            out = out.replace(importRe, (m, names) => `import {${names.trimEnd()}, __ } from '${source}';`.replace('{ ', '{ ').replace(/\{\s*,/, '{'));
        } else {
            const lines = out.split('\n');
            let last = -1;
            lines.forEach((l, i) => {
                if (/^import .* from .*;$/.test(l) || /^import '.*';$/.test(l)) last = i;
            });
            lines.splice(last + 1, 0, `import { __ } from '${source}';`);
            out = lines.join('\n');
        }
    }
    total += filtered.length;
    if (opts.dry === undefined) fs.writeFileSync(file, out);
    console.log(`${String(filtered.length).padStart(4)}  ${file}`);
}
console.log(`${total} strings wrapped`);

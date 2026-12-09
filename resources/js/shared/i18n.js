/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

/**
 * Translations in the browser — the same functions as in PHP:
 *
 *   import { __, plural, context, format } from '@/shared/i18n';  // core code
 *   const { __, plural, format } = CMS.i18n;                     // extensions & templates
 *   __('Save Draft')  ·  __('Add to cart', 'simple-shop')
 *   format(plural('%d comment', '%d comments', count), count)
 *   context('Post', 'verb')
 *
 * The server prints window.cmsI18n = {locale, plural, rtl, domains: {domain: {text: translation}}}
 * for the current language (core + every loaded translation domain).
 */

const GLUE = '\u0004';
const data = typeof window !== 'undefined' && window.cmsI18n ? window.cmsI18n : { locale: 'en', domains: {} };
data.domains = data.domains || {};
const runtimeCMS = () => (typeof window !== 'undefined' ? window.CMS : globalThis.CMS);

/* -------------------------------------------------- plural expressions */
const LEVELS = [['||'], ['&&'], ['==', '!='], ['<', '>', '<=', '>='], ['+', '-'], ['*', '/', '%']];

function compilePlural(expr) {
    const tokens = String(expr || 'n != 1').match(/\d+|n|&&|\|\||==|!=|<=|>=|[<>?:!%*/+\-()]|\S/g) || [];
    if (tokens.some((t) => !/^(\d+|n|&&|\|\||==|!=|<=|>=|[<>?:!%*/+\-()])$/.test(t))) return (n) => (n !== 1 ? 1 : 0);
    return (n) => {
        let pos = 0;
        const peek = () => tokens[pos];
        const take = () => tokens[pos++];
        const unary = () => {
            const t = take();
            if (t === '!') return !unary();
            if (t === '(') {
                const v = ternary();
                take();
                return v;
            }
            return t === 'n' ? n : Number(t);
        };
        const binary = (level) => {
            if (level >= LEVELS.length) return unary();
            let left = binary(level + 1);
            while (LEVELS[level].includes(peek())) {
                const op = take();
                const right = binary(level + 1);
                // prettier-ignore
                left = { '||': left || right, '&&': left && right, '==': +left === +right, '!=': +left !== +right, '<': left < right, '>': left > right,
                    '<=': left <= right, '>=': left >= right, '+': +left + +right, '-': +left - +right, '*': +left * +right,
                    '/': +right ? Math.trunc(+left / +right) : 0, '%': +right ? +left % +right : 0 }[op];
            }
            return left;
        };
        const ternary = () => {
            const c = binary(0);
            if (peek() === '?') {
                take();
                const a = ternary();
                take();
                const b = ternary();
                return c ? a : b;
            }
            return c;
        };
        return Number(ternary()) || 0;
    };
}

let pluralIndex = compilePlural(data.plural);

/* --------------------------------------------------------------- lookups */
const lookup = (key, domain) => data.domains?.[domain || 'default']?.[key];

const filter = (name, value, ...args) => (runtimeCMS()?.Hook ? runtimeCMS().Hook.process(`i18n:${name}`, value, ...args) : value);

export function __(text, domain = 'default') {
    const found = lookup(text, domain);
    const value = Array.isArray(found) ? found[0] || text : found || text;
    return filter('text', value, text, domain);
}

/** Translate text that needs a context: context('Post', 'verb'). */
export function context(text, context, domain = 'default') {
    const found = lookup(`${context}${GLUE}${text}`, domain);
    const value = Array.isArray(found) ? found[0] || text : found || text;
    return filter('text_context', value, text, context, domain);
}

/** Singular or plural form: plural('%d comment', '%d comments', count). */
export function plural(single, many, number, domain = 'default') {
    const found = lookup(single, domain);
    const index = pluralIndex(Number(number));
    let value = number === 1 ? single : many;
    if (Array.isArray(found) && found[index]) value = found[index];
    else if (typeof found === 'string' && found && index === 0) value = found;
    return filter('plural', value, single, many, number, domain);
}

export function pluralContext(single, many, number, ctx, domain = 'default') {
    const found = lookup(`${ctx}${GLUE}${single}`, domain);
    const index = pluralIndex(Number(number));
    if (Array.isArray(found) && found[index]) return found[index];
    return number === 1 ? single : many;
}

/** format('%s of %d', a, b) and numbered '%1$s'. Supports %s %d %f %%. */
export function format(pattern, ...args) {
    let i = 0;
    return String(pattern).replace(/%(?:(\d+)\$)?([sdf%])/g, (m, n, type) => {
        if (type === '%') return '%';
        const value = n ? args[Number(n) - 1] : args[i++];
        if (type === 'd') return String(parseInt(value, 10) || 0);
        if (type === 'f') return String(parseFloat(value) || 0);
        return value === undefined ? '' : String(value);
    });
}

export const getLocale = () => data.locale || 'en';
export const isRTL = () => !!data.rtl;

/**
 * Server-side rendering: use the language data the server would print as window.cmsI18n for this page
 * (resources/js/ssr.jsx calls it right before each render).
 */
export function setI18nData(next) {
    const d = next && typeof next === 'object' ? next : { locale: 'en', domains: {} };
    for (const key of Object.keys(data)) delete data[key];
    Object.assign(data, d, { domains: d.domains && typeof d.domains === 'object' ? d.domains : {} });
    pluralIndex = compilePlural(data.plural);
}

/** Add or replace translations at runtime (e.g. from an extension's own JSON). */
export function addTranslations(domain, messages, plural) {
    data.domains[domain] = { ...(data.domains[domain] || {}), ...messages };
    if (plural) pluralIndex = compilePlural(plural);
}

export const i18n = { __, context, plural, pluralContext, format, getLocale, isRTL, addTranslations };
export default i18n;

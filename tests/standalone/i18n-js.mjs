/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 *
 * Tests for resources/js/shared/i18n.js:  node tests/standalone/i18n-js.mjs
 */
globalThis.window = {
    cmsI18n: {
        locale: 'ru', plural: '(n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2)', rtl: false,
        domains: { default: { Save: 'Сохранить', '%d file': ['%d файл', '%d файла', '%d файлов'], 'verb\u0004Post': 'Опубликовать' }, shop: { Cart: 'Корзина' } },
    },
};
const { __, context, plural, format, addTranslations, getLocale } = await import('../../resources/js/shared/i18n.js');
let pass = 0, fail = 0;
const check = (label, actual, expected) => {
    const ok = JSON.stringify(actual) === JSON.stringify(expected);
    ok ? pass++ : fail++;
    console.log(`  ${ok ? '✓' : '✗'} ${label}${ok ? '' : `\n      expected: ${JSON.stringify(expected)}\n      actual:   ${JSON.stringify(actual)}`}`);
};
check('translate', [__('Save'), __('Missing')], ['Сохранить', 'Missing']);
check('domains', [__('Cart', 'shop'), __('Cart')], ['Корзина', 'Cart']);
check('context', [context('Post', 'verb'), context('Post', 'noun')], ['Опубликовать', 'Post']);
check('Russian plurals', [1, 3, 5, 21].map((n) => format(plural('%d file', '%d files', n), n)), ['1 файл', '3 файла', '5 файлов', '21 файл']);
check('untranslated plural', [plural('%d dog', '%d dogs', 1), plural('%d dog', '%d dogs', 2)], ['%d dog', '%d dogs']);
check('format', [format('%s of %d', 'a', 3), format('%2$s %1$s', 'b', 'a'), format('100%%')], ['a of 3', 'a b', '100%']);
addTranslations('shop', { Checkout: 'Оформление' });
check('add translations at runtime', __('Checkout', 'shop'), 'Оформление');
check('locale', getLocale(), 'ru');
console.log(`\n${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);

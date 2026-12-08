<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

/**
 * Framework-free tests for interface translations:  php tests/standalone/i18n.php
 */

$base = dirname(__DIR__, 2);
require $base.'/app/Cms/I18n/PluralForms.php';
require $base.'/app/Cms/I18n/Translations.php';

use App\Cms\I18n\PluralForms;
use App\Cms\I18n\Translations;

$pass = 0; $fail = 0;
function check(string $label, $actual, $expected) {
    global $pass, $fail;
    if ($actual === $expected) { $pass++; echo "  ✓ {$label}\n"; return; }
    $fail++; echo "  ✗ {$label}\n      expected: ".var_export($expected, true)."\n      actual:   ".var_export($actual, true)."\n";
}

echo "Plural rules\n";
$ru = PluralForms::forLocale('ru');
check('Russian: 1, 2, 5, 11, 21, 22, 111', array_map([$ru, 'index'], [1, 2, 5, 11, 21, 22, 111]), [0, 1, 2, 2, 0, 1, 2]);
check('Filipino: 0 and 1 singular', array_map([PluralForms::forLocale('fil'), 'index'], [0, 1, 2]), [0, 0, 1]);
check('English default', array_map([PluralForms::forLocale('en'), 'index'], [0, 1, 2]), [1, 0, 1]);
check('Japanese one form', PluralForms::forLocale('ja')->count, 1);
check('header from file wins', PluralForms::forLocale('xx', 'nplurals=3; plural=(n==1 ? 0 : n==2 ? 1 : 2);')->index(2), 1);
try { new PluralForms('nplurals=2; plural=exec("rm");'); check('code in plural rule rejected', 'accepted', 'rejected'); }
catch (InvalidArgumentException) { check('code in plural rule rejected', 'rejected', 'rejected'); }

echo "\nLoading and lookups\n";
$tmp = sys_get_temp_dir().'/cms-i18n-'.bin2hex(random_bytes(3));
mkdir("$tmp/lang", 0777, true); mkdir("$tmp/ext", 0777, true); mkdir("$tmp/override", 0777, true);
file_put_contents("$tmp/lang/fil.json", json_encode(['' => ['plural-forms' => 'nplurals=2; plural=(n > 1);'], 'Save' => 'I-save', 'Delete' => 'Burahin', '%d comment' => ['%d komento', '%d mga komento'], "verb\u{4}Post" => 'Mag-post', 'Empty' => '']));
file_put_contents("$tmp/ext/shop-fil.po", <<<'PO'
msgid ""
msgstr ""
"Language: fil\n"
"Plural-Forms: nplurals=2; plural=(n > 1);\n"

#: src/Shop.php:10
msgid "Add to cart"
msgstr "Idagdag sa cart"

msgctxt "noun"
msgid "Order"
msgstr "Order"

msgid "%d item"
msgid_plural "%d items"
msgstr[0] "%d item"
msgstr[1] "%d mga item"

#, fuzzy
msgid "Fuzzy one"
msgstr "Hindi pa sigurado"

msgid ""
"A long "
"line"
msgstr ""
"Isang mahabang "
"linya"
PO);
file_put_contents("$tmp/override/default-fil.json", json_encode(['Delete' => 'Tanggalin']));
$t = new Translations("$tmp/lang", ["$tmp/override"]);
check('English needs no files', [$t->translate('Save'), $t->getLocale()], ['Save', 'en']);
$t->setLocale('fil');
check('core string', $t->translate('Save'), 'I-save');
check('override folder wins', $t->translate('Delete'), 'Tanggalin');
check('missing string stays English', $t->translate('Settings'), 'Settings');
check('empty translation ignored', $t->translate('Empty'), 'Empty');
check('context', [$t->translate('Post', 'default', 'verb'), $t->translate('Post')], ['Mag-post', 'Post']);
check('plurals with the language rule', [$t->plural('%d comment', '%d comments', 1), $t->plural('%d comment', '%d comments', 0), $t->plural('%d comment', '%d comments', 5)], ['%d komento', '%d komento', '%d mga komento']);
check('untranslated plural falls back', $t->plural('%d file', '%d files', 3), '%d files');
$t->addPath('shop', "$tmp/ext");
check('extension .po file', $t->translate('Add to cart', 'shop'), 'Idagdag sa cart');
check('.po context and plural', [$t->translate('Order', 'shop', 'noun'), $t->plural('%d item', '%d items', 2, 'shop')], ['Order', '%d mga item']);
check('fuzzy entries skipped', $t->translate('Fuzzy one', 'shop'), 'Fuzzy one');
check('multi-line .po strings', $t->translate('A long line', 'shop'), 'Isang mahabang linya');
check('domains are separate', $t->translate('Add to cart'), 'Add to cart');
$t->setLocale('fil-PH');
check('fil_PH falls back to fil files', [$t->getLocale(), $t->translate('Save')], ['fil_PH', 'I-save']);
$t->setLocale('fil');
check('installed languages', array_keys($t->installed()), ['fil']);
check('locale names normalized', [Translations::normalize('en-us'), Translations::normalize('ZH_cn'), Translations::normalize('../etc'), Translations::normalize('fil')], ['en_US', 'zh_CN', '', 'fil']);
check('RTL languages', [$t->isRtl('ar'), $t->isRtl('he_IL'), $t->isRtl('fil')], [true, true, false]);
$js = $t->jsData(['default', 'shop']);
check('browser data', [$js['locale'], $js['nplurals'], $js['domains']->default['Save'], $js['domains']->shop['Add to cart']], ['fil', 2, 'I-save', 'Idagdag sa cart']);
$log = [];
$t->setFilter(function ($hook, $value, ...$args) use (&$log) { $log[] = $hook; return $hook === 'gettext' && $args[0] === 'Save' ? 'SAVE!' : $value; });
check('gettext filter', [$t->translate('Save'), $log[0]], ['SAVE!', 'gettext']);
check('Jed/WordPress JSON format', Translations::parseJson(json_encode(['locale_data' => ['messages' => ['' => ['plural_forms' => 'nplurals=2; plural=(n != 1);'], 'Hello' => ['Kumusta']]]])), ['Hello' => 'Kumusta']);

echo "\nTemplate generator (tools/make-pot.php)\n";
mkdir("$tmp/my-ext/src", 0777, true);
file_put_contents("$tmp/my-ext/my-ext.php", "<?php\n/**\n * Extension Name: My Ext\n * Translation Domain: my-ext\n */\nuse App\\Sdk\\I18n;\necho __('Hello', 'my-ext'); echo __('Core string'); echo I18n::context('Post', 'noun', 'my-ext'); printf(I18n::plural('%d apple', '%d apples', \$n, 'my-ext'), \$n); echo __(\$dynamic, 'my-ext');");
file_put_contents("$tmp/my-ext/src/app.jsx", "const a = __('From JS', 'my-ext'); const b = <b>{__(\"Double \\\"quoted\\\"\", 'my-ext')}</b>; plural('%d pear', '%d pears', n, 'my-ext'); __('Other domain', 'x');");
exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($base.'/tools/make-pot.php').' '.escapeshellarg("$tmp/my-ext").' --domain=my-ext 2>&1', $out, $code);
$pot = (string) @file_get_contents("$tmp/my-ext/languages/my-ext.pot");
$ids = Translations::parsePo(str_replace('msgstr ""', 'msgstr "x"', str_replace('msgstr[0] ""', 'msgstr[0] "x"', $pot)));
check('make-pot exits 0', $code, 0);
check('strings of the domain only', array_keys($ids), ['%d apple', '%d pear', 'Double "quoted"', 'From JS', 'Hello', "noun\u{4}Post"]);
check('plural kept', str_contains($pot, 'msgid_plural "%d apples"'), true);

exec('rm -rf '.escapeshellarg($tmp));
echo "\n{$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);

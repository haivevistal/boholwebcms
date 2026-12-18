<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp;

use App\Sdk\Account;
use App\Sdk\I18n;
use App\Sdk\Site;
use Illuminate\Http\Request;

/** The approval page: which app, where the sign-in goes, and how much it may do. */
final class Consent
{
    public static function levels(): array
    {
        return [
            'read' => [__('Look only', 'boholweb-mcp'), __('Read pages, entries, media, menus and settings. Change nothing.', 'boholweb-mcp')],
            'build' => [__('Build the site', 'boholweb-mcp'), __('Also create and change pages, entries, media, menus, design and settings.', 'boholweb-mcp')],
            'code' => [__('Build the site and fix code', 'boholweb-mcp'), __('Also read and change the code of extensions and templates, and install, update or switch them. That code runs on your server, so this is full control of the site.', 'boholweb-mcp')],
        ];
    }

    public static function ask(array $r, Request $request): string
    {
        $host = (string) parse_url($r['redirect_uri'], PHP_URL_HOST);
        $loopback = OAuth::isLoopback($r['redirect_uri']);
        $levels = Plugin::levelsFor();
        $pick = in_array('build', $levels, true) ? 'build' : 'read';
        $radios = '';
        foreach ($levels as $l) {
            [$name, $text] = self::levels()[$l];
            $radios .= '<label class="lvl"><input type="radio" name="access" value="'.$l.'"'.($l === $pick ? ' checked' : '').'><span><b>'.e($name).'</b><small>'.e($text).'</small></span></label>';
        }
        $hidden = '';
        foreach (['client_id', 'redirect_uri', 'response_type', 'state', 'code_challenge', 'code_challenge_method', 'scope', 'resource'] as $k) {
            $hidden .= '<input type="hidden" name="'.$k.'" value="'.e(is_string($v = $request->query($k)) ? $v : '').'">';
        }
        $user = Account::user();

        return self::shell(e(str_replace(':app', $r['client']['name'], __('Connect :app to this site?', 'boholweb-mcp'))),
            '<dl><dt>'.e(__('Site', 'boholweb-mcp')).'</dt><dd>'.e(Site::info('title')).' <span>'.e(parse_url(Plugin::base(), PHP_URL_HOST)).'</span></dd>'
            .'<dt>'.e(__('Acts as', 'boholweb-mcp')).'</dt><dd>'.e($user->name ?: $user->username).'</dd>'
            .'<dt>'.e(__('Sign-in goes to', 'boholweb-mcp')).'</dt><dd>'.e($host).'</dd></dl>'
            .($loopback ? '<p class="warn">'.e(__('This sends the sign-in to a program on your own computer. Continue only if you just started connecting it yourself.', 'boholweb-mcp')).'</p>' : '')
            .'<form method="post" action="'.e(Plugin::base().'/boholweb-mcp/authorize').'">'.csrf_field().$hidden
            .'<fieldset><legend>'.e(__('What may it do?', 'boholweb-mcp')).'</legend>'.$radios.'</fieldset>'
            .'<p class="hint">'.e(__('It can never do more than your own account. Disconnect it any time in Configuration → Boholweb MCP.', 'boholweb-mcp')).'</p>'
            .'<div class="row"><button name="decision" value="allow" class="yes">'.e(__('Connect', 'boholweb-mcp')).'</button><button name="decision" value="deny">'.e(__('Cancel', 'boholweb-mcp')).'</button></div></form>');
    }

    public static function message(string $text): string
    {
        return self::shell(e(__('Can’t connect', 'boholweb-mcp')), '<p>'.e($text).'</p>');
    }

    private static function shell(string $title, string $body): string
    {
        return '<!DOCTYPE html><html lang="'.e(str_replace('_', '-', I18n::locale())).'"'.(I18n::rtl() ? ' dir="rtl"' : '').'><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>'.$title.'</title><style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px 16px;background:#eef1f6;color:#172033;font:16px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif}
main{width:100%;max-width:480px;background:#fff;border:1px solid #d5dbe6;border-radius:12px;padding:28px}h1{margin:0 0 18px;font-size:1.35rem;line-height:1.3;text-wrap:balance}
dl{display:grid;grid-template-columns:auto 1fr;gap:6px 16px;margin:0 0 18px}dt{color:#56627a}dd{margin:0;font-weight:600;overflow-wrap:anywhere}dd span{font-weight:400;color:#56627a}
fieldset{border:0;margin:0;padding:0}legend{font-weight:600;margin-bottom:8px}.lvl{display:flex;gap:12px;padding:12px;border:1px solid #d5dbe6;border-radius:8px;margin-bottom:8px;cursor:pointer}.lvl:has(:checked){border-color:#1d4ed8;background:#f1f5ff}
.lvl input{margin:4px 0 0;accent-color:#1d4ed8}.lvl b,.lvl small{display:block}small,.hint{color:#56627a;font-size:.875rem}.warn{background:#fff6e0;border:1px solid #e8c66a;border-radius:8px;padding:10px 12px;margin:0 0 16px;font-size:.925rem}
.row{display:flex;gap:10px;margin-top:16px}button{flex:1;font:inherit;font-weight:600;padding:11px 16px;border-radius:8px;border:1px solid #b9c2d3;background:#fff;color:#172033;cursor:pointer}.yes{background:#1d4ed8;border-color:#1d4ed8;color:#fff}
button:focus-visible,input:focus-visible{outline:3px solid #93b4ff;outline-offset:2px}@media(prefers-color-scheme:dark){body{background:#0e1420;color:#e6ebf5}main{background:#171f2e;border-color:#2c374b}dt,dd span,small,.hint{color:#9fabc2}.lvl{border-color:#2c374b}.lvl:has(:checked){border-color:#7aa2ff;background:#1b2740}button{background:#171f2e;color:#e6ebf5;border-color:#3d4a63}.yes{background:#3b6cf0;border-color:#3b6cf0;color:#fff}.warn{background:#332a12;border-color:#6d5a24}}
</style></head><body><main><h1>'.$title.'</h1>'.$body.'</main></body></html>';
    }
}

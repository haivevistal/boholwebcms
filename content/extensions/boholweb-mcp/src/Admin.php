<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp;

use App\Models\User;
use App\Sdk\Account;
use App\Sdk\Asset;
use App\Sdk\Extension;
use App\Sdk\Hook;
use App\Sdk\Panel;
use App\Sdk\Respond;
use App\Sdk\Setting;
use Illuminate\Http\Request;

/** Configuration → Boholweb MCP. */
final class Admin
{
    private const SLUG = 'boholweb-mcp';

    public static function register(): void
    {
        Hook::on('admin:menu', fn () => Panel::submenu('settings', self::SLUG, [
            'title' => __('Boholweb MCP', 'boholweb-mcp'), 'permission' => Plugin::PERMISSION, 'order' => 91, 'render' => fn () => self::page(),
        ]));
        Hook::on('admin:assets', function () {
            Asset::style('boholweb-mcp', Extension::url(BWMCP_FILE, 'assets/admin.css'), ['version' => BWMCP_VERSION]);
            Asset::script('boholweb-mcp', Extension::url(BWMCP_FILE, 'assets/admin.js'), ['version' => BWMCP_VERSION]);
        });
        Hook::modify('admin:extension_links:'.Extension::key(BWMCP_FILE), fn (array $links) => ['connect' => '<a href="'.e(Panel::pageUrl(self::SLUG)).'">'.e(__('Connect', 'boholweb-mcp')).'</a>'] + $links);

        Hook::on('admin:form:bwmcp_disconnect', function (Request $r) {
            self::allow();
            $c = Store::connection((int) $r->input('id'));
            if (! $c || ((int) $c->user_id !== Account::id() && ! self::manages())) {
                abort(403);
            }
            Store::disconnect((int) $c->id);
            self::back(__('Disconnected. The app can’t reach this site any more.', 'boholweb-mcp'));
        });
        Hook::on('admin:form:bwmcp_settings', function (Request $r) {
            self::allow();
            abort_unless(self::manages(), 403);
            Setting::set('bwmcp_paused', $r->boolean('paused'));
            in_array($r->input('max_access'), Plugin::LEVELS, true) && ($r->input('max_access') !== 'code' || Plugin::codeUnlocked()) && Setting::set('bwmcp_max_access', $r->input('max_access'));
            self::back(__('Saved.', 'boholweb-mcp'));
        });
        Hook::on('admin:form:bwmcp_discovery', function () {
            self::allow();
            abort_unless(self::manages(), 403);
            try {
                Discovery::writeFile();
            } catch (\RuntimeException $e) {
                self::back($e->getMessage(), 'error');
            }
            self::back(__('The file was made. The check runs again below.', 'boholweb-mcp'));
        });
    }

    private static function allow(): void
    {
        abort_unless(Account::can(Plugin::PERMISSION), 403);
    }

    private static function manages(): bool
    {
        return Account::can('settings.manage');
    }

    private static function back(string $message, string $type = 'success'): never
    {
        Respond::with(redirect()->to(Panel::pageUrl(self::SLUG))->with($type, $message));
    }

    private static function page(): string
    {
        $d = 'boholweb-mcp';
        $url = Plugin::mcpUrl();
        $text = [
            'ok' => __('Ready', $d),
            'local' => __('This is a local address. Claude connects over the internet, so use a public site.', $d),
            'http' => __('Claude needs https. Add an SSL certificate first.', $d),
            'endpoint' => __('The address answered :n instead of asking for a sign-in. A firewall, cache or bot protection may be in the way.', $d),
            'discovery' => __('The web server answers /.well-known/ itself, so Claude can’t find the sign-in.', $d),
        ];
        $h = '<div class="bwmcp" data-base="'.e(Plugin::base()).'" data-text="'.e(json_encode($text)).'">';
        if (Plugin::paused()) {
            $h .= '<div class="pm-notice pm-notice-warning">'.e(__('Connections are paused. No app can reach this site until you turn them on below.', $d)).'</div>';
        }
        $h .= '<p>'.e(__('Connect this site to Claude, then ask it to build pages, change the design or fix an extension.', $d)).'</p>'
            .'<section aria-labelledby="bwmcp-connect"><h2 id="bwmcp-connect">'.e(__('Connect Claude', $d)).'</h2>'
            .'<label for="bwmcp-url">'.e(__('Connector address', $d)).'</label>'
            .'<div class="bwmcp-address"><input id="bwmcp-url" type="text" readonly value="'.e($url).'"><button type="button" class="pm-btn" data-bwmcp-copy="bwmcp-url" data-done="'.e(__('Copied', $d)).'">'.e(__('Copy', $d)).'</button></div>'
            .'<ol class="bwmcp-steps"><li>'.e(__('In Claude, open Settings → Connectors and choose Add custom connector.', $d)).'</li>'
            .'<li>'.e(__('Paste the connector address and add it. No client ID or secret is needed.', $d)).'</li>'
            .'<li>'.e(__('Choose Connect. This site opens, you sign in, and you choose what Claude may do.', $d)).'</li>'
            .'<li>'.e(__('In a chat, turn the connector on and ask, for example: “Look at my site and make an About page draft.”', $d)).'</li></ol>'
            .'<p class="bwmcp-muted">'.e(__('Claude Code:', $d)).' <code>claude mcp add --transport http my-site '.e($url).'</code></p></section>'
            .'<section aria-labelledby="bwmcp-checks"><h2 id="bwmcp-checks">'.e(__('Connection check', $d)).'</h2><dl class="bwmcp-checks" aria-live="polite">';
        foreach (['address' => __('Public https address', $d), 'endpoint' => __('Connector answers', $d), 'discovery' => __('Sign-in can be found', $d)] as $k => $label) {
            $h .= '<dt>'.e($label).'</dt><dd><span class="bwmcp-state" data-check="'.$k.'">'.e(__('Checking', $d)).'</span></dd>';
        }
        $h .= '</dl>';
        if (self::manages()) {
            $h .= '<div data-fix hidden><p>'.e(__('Make a small file that gives the same answer. This is usual on CloudPanel.', $d)).'</p>'.self::form('bwmcp_discovery', '<button type="submit" class="pm-btn pm-btn-primary">'.e(__('Make the file', $d)).'</button>').'</div>';
        }
        if (Extension::active('boholwebshield')) {
            $h .= '<p class="bwmcp-muted">'.e(__('BoholwebShield lets signed-in connectors through. If you use its extended protection, also allowlist Claude’s addresses in BoholwebShield → Firewall: 160.79.104.0/21.', $d)).'</p>';
        }
        $h .= '</section>'.self::connections().self::settings().self::activity();

        return $h.'</div>';
    }

    private static function form(string $handler, string $inner): string
    {
        return '<form method="post" action="'.e(Panel::url('form')).'">'.csrf_field().'<input type="hidden" name="handler" value="'.$handler.'">'.$inner.'</form>';
    }

    private static function connections(): string
    {
        $d = 'boholweb-mcp';
        $list = Store::connections(self::manages() ? null : Account::id());
        $h = '<section aria-labelledby="bwmcp-apps"><h2 id="bwmcp-apps">'.e(__('Connected apps', $d)).'</h2>';
        if (! $list) {
            return $h.'<p>'.e(__('Nothing is connected yet.', $d)).'</p></section>';
        }
        $users = User::whereIn('id', array_column($list, 'user_id'))->get()->keyBy('id');
        $rows = '';
        foreach ($list as $c) {
            $u = $users[$c->user_id] ?? null;
            $access = Plugin::allows(Plugin::maxAccess(), $c->access) ? $c->access : Plugin::maxAccess();
            $rows .= '<tr><td>'.e($c->client_name).'<br><span class="bwmcp-muted">'.e($c->redirect_host).'</span></td><td>'.e($u?->name ?: ($u?->username ?? '—')).'</td><td>'.e(Consent::levels()[$access][0]).'</td><td>'
                .e($c->last_used_at ? \Illuminate\Support\Carbon::parse($c->last_used_at)->diffForHumans() : __('Not yet', $d)).'</td><td>'
                .self::form('bwmcp_disconnect', '<input type="hidden" name="id" value="'.(int) $c->id.'"><button type="submit" class="pm-btn pm-btn-danger" aria-label="'.e(__('Disconnect', $d).' '.$c->client_name).'">'.e(__('Disconnect', $d)).'</button>').'</td></tr>';
        }

        return $h.'<div class="bwmcp-scroll"><table class="pm-table"><thead><tr><th>'.e(__('App', $d)).'</th><th>'.e(__('Acts as', $d)).'</th><th>'.e(__('May', $d)).'</th><th>'.e(__('Last used', $d)).'</th><th><span class="pm-sr-only">'.e(__('Action', $d)).'</span></th></tr></thead><tbody>'.$rows.'</tbody></table></div></section>';
    }

    private static function settings(): string
    {
        if (! self::manages()) {
            return '';
        }
        $d = 'boholweb-mcp';
        $radios = '';
        foreach (Consent::levels() as $k => [$name, $text]) {
            $locked = $k === 'code' && ! Plugin::codeUnlocked();
            $radios .= '<label><input type="radio" name="max_access" value="'.$k.'"'.($k === Plugin::maxAccess() ? ' checked' : '').($locked ? ' disabled' : '').'><span>'.e($name).'<br><span class="bwmcp-muted">'.e($text).'</span>'
                .($locked ? '<br><span class="bwmcp-muted"><strong>'.e(__('Locked.', $d)).'</strong> '.e(__('Code access lets an app write PHP that runs on your server, like FTP access. To allow it, add this line to the site\'s .env file on the server, then choose it here:', $d)).' <code>BOHOLWEB_MCP_CODE=true</code></span>' : '')
                .'</span></label>';
        }

        return '<section aria-labelledby="bwmcp-limits"><h2 id="bwmcp-limits">'.e(__('Limits', $d)).'</h2>'.self::form('bwmcp_settings',
            '<fieldset class="bwmcp-levels"><legend>'.e(__('The most any app may do on this site', $d)).'</legend>'.$radios.'</fieldset>'
            .'<p><label><input type="checkbox" name="paused" value="1"'.(Plugin::paused() ? ' checked' : '').'> '.e(__('Pause all connections', $d)).'</label></p>'
            .'<p><button type="submit" class="pm-btn pm-btn-primary">'.e(__('Save limits', $d)).'</button></p>').'</section>';
    }

    private static function activity(): string
    {
        if (! self::manages()) {
            return '';
        }
        $d = 'boholweb-mcp';
        $h = '<section aria-labelledby="bwmcp-activity"><h2 id="bwmcp-activity">'.e(__('Changes made by apps', $d)).'</h2>';
        $rows = '';
        foreach (Store::activity(50, true) as $a) {
            $rows .= '<tr><td>'.e(\Illuminate\Support\Carbon::parse($a->created_at)->diffForHumans()).'</td><td>'.e($a->tool).'</td><td>'.e($a->summary).'</td><td>'.e($a->ok ? __('Done', $d) : __('Refused or failed', $d)).'</td></tr>';
        }

        return $h.($rows === '' ? '<p>'.e(__('No changes yet. They are listed here for 90 days.', $d)).'</p>'
            : '<div class="bwmcp-scroll"><table class="pm-table pm-striped"><thead><tr><th>'.e(__('When', $d)).'</th><th>'.e(__('Tool', $d)).'</th><th>'.e(__('What', $d)).'</th><th>'.e(__('Result', $d)).'</th></tr></thead><tbody>'.$rows.'</tbody></table></div>').'</section>';
    }
}

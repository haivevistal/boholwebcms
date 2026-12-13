<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Admin screens: FlexiBuild menu (Pages, Headers, Footers, Site Layouts, Global Blocks,
 * Popups, Saved Sections, Form Submissions, Global Styles, Settings, Tools), entry row
 * actions and the "FlexiBuild" meta box on the entry editor.
 */

namespace FlexiBuild;

use Illuminate\Support\Facades\DB;

final class Admin
{
    public const CAP = 'entries.edit';

    public static function register(): void
    {
        Guard::on('admin:menu', [self::class, 'menu']);
        Guard::on('admin:ready', [self::class, 'errorNotice']);
        Guard::on('admin:ready', [self::class, 'metaBox']);
        Guard::on('admin:menu', [self::class, 'tools']);
        Guard::modify('admin:entries:row_actions', [self::class, 'rowActions']);
        // A "FlexiBuild" badge next to the title of pages built with it (like "Front Page").
        Guard::on('admin:assets', fn () => Compat::process('flexibuild:show_state', true) ? Compat::script('flexibuild-admin-states', Compat::assetUrl('assets/admin-states.js')) : null);
        foreach (['flx_create_entry', 'flx_create_template', 'flx_template_action', 'flx_save_settings', 'flx_import', 'flx_submission_action', 'flx_disable_entry', 'flx_header_scope'] as $a) {
            Guard::on('admin:form:'.$a, [self::class, 'handle_'.$a]);
        }
        Guard::on('routes:register', function ($router) {
            $routes = function ($r) {
                $r->get('/flexibuild/export/{what}', fn (string $what) => self::download($what))->where('what', '[a-z0-9-]+');
            };
            try {
                $router->middleware('web')->group($routes);
            } catch (\Throwable) {
                $routes($router);
            }
        });
    }

    public static function pageUrl(string $slug, array $query = []): string
    {
        $url = Compat::pageUrl($slug);
        if ($query) {
            $url .= (str_contains($url, '?') ? '&' : '?').http_build_query($query);
        }

        return (string) Compat::process('flexibuild:admin:page_url', $url, $slug, $query);
    }

    public static function menu(): void
    {
        $items = [['menu', 'FlexiBuild', 'FlexiBuild', self::CAP, 'flexibuild', [self::class, 'pagesScreen']]];
        $items[] = ['sub', 'Pages', 'Pages', self::CAP, 'flexibuild', [self::class, 'pagesScreen']];
        foreach (Storage::kinds() as $kind => $info) {
            $items[] = ['sub', $info['label'], $info['label'], 'templates.customize', 'flexibuild-'.$kind, fn () => self::templatesScreen($kind)];
        }
        $items[] = ['sub', 'Form Submissions', 'Form Submissions', 'templates.customize', 'flexibuild-forms', [self::class, 'submissionsScreen']];
        $items[] = ['sub', 'Global Styles', 'Global Styles', 'templates.customize', 'flexibuild-global', [self::class, 'globalScreen']];
        $items[] = ['sub', 'Settings', 'Settings', 'settings.manage', 'flexibuild-settings', [self::class, 'settingsScreen']];
        $items[] = ['sub', 'Import & Export', 'Import & Export', 'settings.manage', 'flexibuild-tools', [self::class, 'toolsScreen']];
        $items[] = ['sub', 'FlexiBuild Documentation', 'Documentation', self::CAP, 'flexibuild-docs', [self::class, 'docsScreen']];
        foreach ($items as [$t, $title, $menu, $permission, $slug, $cb]) {
            $render = fn () => Guard::run('admin page '.$slug, fn () => $cb(), '<div class="pm-notice pm-notice-error flx-notice flx-notice--error"><p>FlexiBuild could not render this screen. See storage/logs/laravel.log.</p></div>');
            $options = ['title' => $title, 'menu_title' => $menu, 'permission' => $permission, 'render' => $render];
            Guard::run('admin menu '.$slug, $t === 'menu'
                ? fn () => Compat::menu($slug, $options + ['icon' => 'layout-template', 'order' => 26])
                : fn () => Compat::submenu('flexibuild', $slug, $options));
        }
        Compat::trigger('flexibuild:admin:menu');
    }

    /** Show the last caught error to administrators (once per error). */
    public static function errorNotice(): void
    {
        $e = Guard::lastError();
        if (! $e || ! Compat::can('settings.manage')) {
            return;
        }
        Compat::notice('FlexiBuild caught an error in “'.$e['where'].'”: '.$e['message'].' ('.$e['file'].'). The rest of the site keeps working. Please send this message to the developer.', 'warning');
    }

    // ------------------------------------------------------------------ helpers

    private static function e($s): string
    {
        return Compat::esc((string) $s);
    }

    /** A form posted to Panel::url('form'); the hidden `handler` field triggers admin:form:{handler}. */
    private static function form(string $handler, string $inner, string $attrs = ''): string
    {
        return '<form method="post" action="'.self::e(Compat::formUrl()).'" '.$attrs.'>'
            .'<input type="hidden" name="_token" value="'.self::e(Compat::csrf()).'">'
            .'<input type="hidden" name="handler" value="'.self::e($handler).'">'.$inner.'</form>';
    }

    private static function header(string $title, string $actions = '', string $intro = ''): string
    {
        $tabs = [
            'flexibuild' => 'Pages', 'flexibuild-header' => 'Headers', 'flexibuild-footer' => 'Footers',
            'flexibuild-layout' => 'Site Layouts', 'flexibuild-block' => 'Global Blocks', 'flexibuild-popup' => 'Popups',
            'flexibuild-section' => 'Saved Sections', 'flexibuild-forms' => 'Forms', 'flexibuild-global' => 'Global Styles',
            'flexibuild-settings' => 'Settings', 'flexibuild-docs' => 'Documentation',
        ];
        $current = function_exists('request') ? basename(trim(request()->path(), '/')) : '';
        $nav = '<nav class="flx-admin-tabs">';
        $pro = Pro::active();
        foreach ($tabs as $slug => $label) {
            $locked = ! $pro && ($slug === 'flexibuild-forms' || Pro::isProKind(substr($slug, 11)));
            $nav .= '<a class="'.($slug === $current ? 'is-active' : '').'" href="'.self::e(self::pageUrl($slug)).'">'.self::e($label).($locked ? ' <span class="flx-badge pro">PRO</span>' : '').'</a>';
        }
        $nav .= '</nav>';

        return self::styles().'<div class="flx-admin">'
            .'<div class="flx-admin-head"><div class="flx-admin-brand"><span class="flx-admin-logo">F</span><div><p class="flx-admin-title">FlexiBuild'.(Pro::active() ? ' <span class="flx-badge pro">PRO</span>' : ' <span class="flx-badge off">FREE</span>').'<span class="pm-sr-only"> — '.self::e($title).'</span></p>'
            .($intro ? '<p class="pm-help flx-intro">'.$intro.'</p>' : '').'</div></div><div class="flx-admin-actions">'.$actions.'</div></div>'.$nav;
    }

    private static function styles(): string
    {
        return '<style>
:is(:has(> .flx-admin),:has(> * > .flx-admin),:has(> * > * > .flx-admin),:has(> * > * > * > .flx-admin),:has(> * > * > * > * > .flx-admin)):not(body):not(html){max-width:none!important}
.flx-admin{max-width:none;width:100%;color:#0f172a;font-size:14px;line-height:1.5}
.flx-admin *,.flx-admin *::before,.flx-admin *::after{box-sizing:border-box}
.flx-admin-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin:4px 0 16px;flex-wrap:wrap}
.flx-admin-brand{display:flex;gap:14px;align-items:center}
.flx-admin-title{margin:0;font-size:15px;font-weight:700;line-height:1.3;display:flex;gap:8px;align-items:center}
.pm-sr-only{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
.flx-admin-brand p.flx-intro{margin:2px 0 0;color:#475569}
.flx-admin-logo{width:36px;height:36px;border-radius:10px;background:linear-gradient(135deg,#6d5dfc,#a855f7);color:#fff;display:grid;place-items:center;font-weight:800;font-size:20px;flex:none}
.flx-admin-actions{display:flex;gap:8px;flex-wrap:wrap}
.flx-admin-tabs{display:flex;gap:4px;flex-wrap:wrap;border-bottom:1px solid #e2e8f0;margin-bottom:18px}
.flx-admin-tabs a{padding:8px 12px;text-decoration:none;color:#475569;border-bottom:2px solid transparent;margin-bottom:-1px;font-size:13px;font-weight:500}
.flx-admin-tabs a.is-active,.flx-admin-tabs a:hover{color:#5b4cf0;border-color:#5b4cf0}
.flx-admin .flx-card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:18px 20px;margin-bottom:18px}
.flx-admin .flx-card h2{margin:0 0 12px;font-size:16px;font-weight:600}
.flx-inline{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.flx-admin form{margin:0}
.flx-admin .flx-input,.flx-admin input[type=text],.flx-admin input[type=number],.flx-admin input[type=email],.flx-admin input[type=url],.flx-admin input[type=file],.flx-admin select,.flx-admin textarea{font:inherit;font-size:14px;color:#0f172a;background:#fff;border:1px solid #cbd5e1;border-radius:8px;padding:8px 10px;min-height:38px;max-width:100%}
.flx-inline input[type=text],.flx-inline select{min-width:220px}
.flx-admin input:focus,.flx-admin select:focus,.flx-admin textarea:focus{outline:2px solid #c7d2fe;border-color:#6366f1}
.flx-admin .flx-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;font:inherit;font-size:14px;font-weight:500;line-height:1.2;padding:9px 16px;min-height:38px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#0f172a;text-decoration:none;cursor:pointer;white-space:nowrap;transition:background .15s,border-color .15s}
.flx-admin .flx-btn:hover{background:#f8fafc;border-color:#94a3b8;color:#0f172a}
.flx-admin .flx-btn--primary{background:#5b4cf0;border-color:#5b4cf0;color:#fff}
.flx-admin .flx-btn--primary:hover{background:#4c3dd8;border-color:#4c3dd8;color:#fff}
.flx-admin .flx-btn--sm{font-size:13px;padding:6px 12px;min-height:32px;border-radius:7px}
.flx-admin .flx-btn--danger{color:#b91c1c}
.flx-table-wrap{overflow-x:auto;margin:0 -4px}
.flx-admin .flx-table{width:100%;border-collapse:collapse;font-size:14px;background:#fff}
.flx-admin .flx-table th,.flx-admin .flx-table td{padding:10px 12px;text-align:left;vertical-align:middle;border-bottom:1px solid #eef2f7}
.flx-admin .flx-table th{font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:#64748b;background:#f8fafc;white-space:nowrap}
.flx-admin .flx-table tbody tr:hover td{background:#fafbff}
.flx-admin .flx-table tbody tr:last-child td{border-bottom:0}
.flx-admin .flx-table td strong{font-weight:600}
.flx-badge{display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:600;background:#eef2ff;color:#4338ca;white-space:nowrap}
.flx-badge.off{background:#f1f5f9;color:#64748b}
.flx-badge.green{background:#dcfce7;color:#166534}
.flx-badge.pro{background:linear-gradient(135deg,#6d5dfc,#a855f7);color:#fff;letter-spacing:.04em}
.flx-table-actions{display:flex;gap:6px;flex-wrap:wrap;align-items:center}
.flx-table-actions form{display:inline-flex}
.flx-muted{color:#64748b;font-size:12px}
.flx-nowrap{white-space:nowrap}
.flx-empty{padding:28px;text-align:center;color:#64748b}
.flx-grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:18px}
.flx-admin .flx-form-table{width:100%;border-collapse:collapse}
.flx-admin .flx-form-table th{width:220px;text-align:left;vertical-align:top;padding:12px 12px 12px 0;font-weight:600}
.flx-admin .flx-form-table td{padding:10px 0}
.flx-admin .pm-help,.flx-admin .flx-help{color:#64748b;font-size:13px;margin:4px 0 0}
.flx-notice{padding:10px 14px;border-radius:8px;border-left:4px solid #16a34a;background:#f0fdf4;margin:0 0 16px}
.flx-notice p{margin:0}
.flx-notice--error{border-color:#dc2626;background:#fef2f2}
.flx-notice--pro{border-color:#7c3aed;background:#f5f3ff}
.flx-sub-data{white-space:pre-wrap;font-family:ui-monospace,monospace;font-size:12px;background:#f8fafc;padding:10px;border-radius:8px;max-height:260px;overflow:auto}
.flx-radio{display:flex;gap:10px;align-items:flex-start;margin:0 0 10px;cursor:pointer;line-height:1.4}
.flx-radio input{margin-top:3px}
.flx-upsell{text-align:center;padding:40px 24px}
.flx-upsell h2{font-size:20px!important}
.flx-upsell ul{display:inline-block;text-align:left;margin:12px auto 20px;padding-left:18px;color:#334155}
@media (max-width:700px){.flx-inline input[type=text],.flx-inline select{min-width:0;width:100%}.flx-admin .flx-form-table th{width:auto;display:block;padding-bottom:0}.flx-admin .flx-form-table td{display:block}}
</style>';
    }

    private static function notice(): string
    {
        $msg = function_exists('session') ? session('flx_notice') : null;

        return $msg ? '<div class="pm-notice pm-notice-success flx-notice flx-notice--ok"><p>'.self::e($msg).'</p></div>' : '';
    }

    private static function flash(string $msg): void
    {
        if (function_exists('session')) {
            session()->flash('flx_notice', $msg);
        }
    }

    private static function back(string $slug, array $query = [])
    {
        $url = self::pageUrl($slug, $query);

        return Compat::redirect($url);
    }

    private static function req()
    {
        return request();
    }

    private static function guard(string $cap): void
    {
        if (! Compat::can($cap)) {
            abort(403);
        }
    }

    private static function conditionsSummary(array $c): string
    {
        $types = Conditions::types();
        $parts = [];
        foreach ((array) ($c['include'] ?? []) as $r) {
            $parts[] = ($types[$r['type'] ?? '']['label'] ?? $r['type'] ?? '?').(! empty($r['value']) ? ': '.$r['value'] : '');
        }
        $ex = [];
        foreach ((array) ($c['exclude'] ?? []) as $r) {
            $ex[] = ($types[$r['type'] ?? '']['label'] ?? $r['type'] ?? '?').(! empty($r['value']) ? ': '.$r['value'] : '');
        }

        return $parts ? self::e(implode(', ', $parts)).($ex ? '<br><span class="flx-muted">Except: '.self::e(implode(', ', $ex)).'</span>' : '') : '<span class="flx-muted">Not assigned — set conditions in the editor</span>';
    }

    // ------------------------------------------------------------------ screens

    public static function pagesScreen(): string
    {
        $types = array_intersect_key(Compat::entryTypes(), array_flip(Storage::enabledTypes()));
        $typeOpts = '';
        foreach ($types as $slug => $label) {
            $typeOpts .= '<option value="'.self::e($slug).'">'.self::e($label).'</option>';
        }
        $html = self::header('FlexiBuild', '', 'Design pages visually. Pick a page below or create a new one.').self::notice();
        $html .= '<div class="pm-card flx-card"><h2>Create a new page with FlexiBuild</h2>'.self::form('flx_create_entry',
            '<div class="flx-inline"><input type="text" name="title" placeholder="Page title" required class="flx-input">'
            .'<select name="type">'.$typeOpts.'</select>'
            .'<select name="mode"><option value="template">Inside the active Template</option><option value="canvas">Canvas (FlexiBuild header & footer)</option><option value="blank">Blank canvas</option></select>'
            .'<button class="pm-btn pm-btn-primary flx-btn flx-btn--primary">Create &amp; open builder</button></div>').'</div>';

        foreach ($types as $slug => $label) {
            $rows = Compat::entries(['type' => $slug, 'number' => 40, 'status' => 'any', 'orderby' => 'modified']);
            $html .= '<div class="pm-card flx-card"><h2>'.self::e($label).'</h2>';
            if (! $rows) {
                $html .= '<div class="flx-empty">Nothing here yet.</div></div>';
                continue;
            }
            $html .= '<div class="flx-table-wrap"><table class="pm-table pm-striped flx-table"><thead><tr><th>Title</th><th>Builder</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
            foreach ($rows as $e) {
                $on = Storage::usesBuilder((int) $e['id']);
                $mode = $on ? ((Storage::decode(Compat::getMeta($e['id'], '_flx_settings', '')) ?: [])['mode'] ?? 'template') : '';
                $modeLabel = ['template' => 'Inside template', 'canvas' => 'Canvas', 'blank' => 'Blank'][$mode] ?? '';
                $html .= '<tr><td><strong>'.self::e($e['title'] ?: '(no title)').'</strong></td>'
                    .'<td>'.($on ? '<span class="flx-badge">'.self::e($modeLabel).'</span>' : '<span class="flx-badge off">Not used</span>').'</td>'
                    .'<td>'.self::e($e['status']).'</td><td><div class="flx-table-actions">'
                    .'<a class="pm-btn pm-btn-primary flx-btn flx-btn--primary flx-btn--sm" href="'.self::e(Editor::url('entry', $e['id'])).'">'.($on ? 'Edit with FlexiBuild' : 'Use FlexiBuild').'</a>'
                    .'<a class="pm-btn flx-btn flx-btn--sm" href="'.self::e($e['url']).'" target="_blank" rel="noopener">View</a>'
                    .($on ? self::form('flx_disable_entry', '<input type="hidden" name="id" value="'.$e['id'].'"><button class="pm-btn flx-btn flx-btn--sm" onclick="return confirm(\'Stop using FlexiBuild on this page? The design is kept and can be restored by opening the builder again.\')">Back to normal editor</button>') : '')
                    .'</div></td></tr>';
            }
            $html .= '</tbody></table></div></div>';
        }

        return $html.'</div>';
    }

    public static function templatesScreen(string $kind): string
    {
        $info = Storage::kinds()[$kind] ?? ['label' => ucfirst($kind), 'singular' => ucfirst($kind), 'conditions' => false];
        $intro = [
            'header' => 'Site-wide headers. Assign them with display conditions; the most specific match wins.',
            'footer' => 'Site-wide footers, assigned with display conditions.',
            'layout' => 'Layouts for single entries, archives, search and 404 pages. Use the <em>Entry Content</em>, <em>Entry Title</em> and <em>Entry Loop</em> elements inside.',
            'block' => 'Reusable designs. Insert them anywhere with the <em>Global Block</em> element — edit once, update everywhere.',
            'popup' => 'Popups with triggers (on load, delay, scroll, exit intent, click) and frequency limits.',
            'section' => 'Sections you saved from the editor. Insert copies from the Library panel.',
        ][$kind] ?? '';
        $html = self::header($info['label'], '', $intro).self::notice();
        if (Pro::isProKind($kind) && ! Pro::active()) {
            return $html.Pro::upsell($info['label']).'</div>';
        }
        if (in_array($kind, ['header', 'footer'], true) && Compat::can('templates.customize')) {
            $the = $kind === 'footer' ? 'footer' : 'header';
            $html .= '<div class="pm-card flx-card flx-scope"><h2>Where '.$the.'s replace the Template’s '.$the.'</h2>'
                .'<p class="pm-help flx-help" style="margin:-6px 0 12px">Each '.$the.'’s <strong>display conditions</strong> pick <em>which</em> '.$the.' a page gets. This setting picks <em>which pages</em> swap the Template’s own '.$the.' for it'.($the === 'header' ? ' — footers have their own setting under Footers' : ' — headers have their own setting under Headers').'.</p>'
                .self::form('flx_header_scope',
                '<input type="hidden" name="part" value="'.$the.'">'.self::scopeRadios($the)
                .'<p><button class="pm-btn pm-btn-primary flx-btn flx-btn--primary flx-btn--sm">Save</button></p>').'</div>';
        }
        if ($kind !== 'section') {
            $html .= '<div class="pm-card flx-card"><h2>Add new '.self::e(strtolower($info['singular'])).'</h2>'.self::form('flx_create_template',
                '<input type="hidden" name="kind" value="'.self::e($kind).'"><div class="flx-inline"><input type="text" name="title" required class="flx-input" placeholder="'.self::e($info['singular']).' name">'
                .'<button class="pm-btn pm-btn-primary flx-btn flx-btn--primary">Create &amp; open builder</button></div>').'</div>';
        }
        $rows = Storage::templateList($kind);
        $html .= '<div class="pm-card flx-card">';
        if (! $rows) {
            return $html.'<div class="flx-empty">No '.self::e(strtolower($info['label'])).' yet.</div></div></div>';
        }
        $html .= '<div class="flx-table-wrap"><table class="pm-table pm-striped flx-table"><thead><tr><th>Title</th>'.($info['conditions'] ? '<th>Display conditions</th><th>Priority</th>' : '<th>Shortcode</th>').'<th>Status</th><th>Updated</th><th>Actions</th></tr></thead><tbody>';
        foreach ($rows as $t) {
            $btn = fn (string $op, string $label, string $confirm = '') => self::form('flx_template_action',
                '<input type="hidden" name="id" value="'.$t['id'].'"><input type="hidden" name="op" value="'.$op.'"><input type="hidden" name="kind" value="'.self::e($kind).'">'
                .'<button class="pm-btn flx-btn flx-btn--sm"'.($confirm ? ' onclick="return confirm(\''.self::e($confirm).'\')"' : '').'>'.self::e($label).'</button>');
            $html .= '<tr><td><strong>'.self::e($t['title']).'</strong><div class="flx-muted">#'.$t['id'].'</div></td>'
                .($info['conditions'] ? '<td>'.self::conditionsSummary($t['conditions']).'</td><td>'.(int) $t['priority'].'</td>' : '<td><code>[flexibuild_block id="'.$t['id'].'"]</code></td>')
                .'<td>'.($t['status'] === 'publish' ? '<span class="flx-badge green">Active</span>' : '<span class="flx-badge off">Disabled</span>').'</td>'
                .'<td class="flx-muted flx-nowrap">'.self::e($t['updated_at']).'</td><td><div class="flx-table-actions">'
                .'<a class="pm-btn pm-btn-primary flx-btn flx-btn--primary flx-btn--sm" href="'.self::e(Editor::url('template', $t['id'])).'">Edit</a>'
                .$btn('duplicate', 'Duplicate')
                .($t['status'] === 'publish' ? $btn('disable', 'Disable') : $btn('enable', 'Enable'))
                .$btn('delete', 'Delete', 'Delete this '.strtolower($info['singular']).'? This cannot be undone.')
                .'</div></td></tr>';
        }

        return $html.'</tbody></table></div></div></div>';
    }

    public static function submissionsScreen(): string
    {
        Storage::ensureTables();
        $r = self::req();
        if (! Pro::active()) {
            return self::header('Form Submissions', '', 'Entries sent through FlexiBuild forms.').Pro::upsell('Forms').'</div>';
        }
        $html = self::header('Form Submissions', '<a class="pm-btn flx-btn" download href="'.self::e(Compat::url('/flexibuild/export/submissions')).'" target="_blank">Export CSV</a>', 'Entries sent through FlexiBuild forms.').self::notice();
        $viewId = (int) $r->query('view', 0);
        if ($viewId && ($s = DB::table(Storage::SUBMISSIONS)->where('id', $viewId)->first())) {
            if (! $s->read_at) {
                DB::table(Storage::SUBMISSIONS)->where('id', $viewId)->update(['read_at' => now()]);
            }
            $html .= '<div class="pm-card flx-card"><h2>'.self::e($s->form_name).' — #'.$s->id.'</h2><table class="pm-form-table flx-form-table">';
            foreach ((array) Storage::decode($s->data) as $f) {
                $html .= '<tr><th>'.self::e($f['label'] ?? '').'</th><td><div class="flx-sub-data">'.self::e($f['value'] ?? '').'</div></td></tr>';
            }
            $html .= '<tr><th>Page</th><td>'.self::e($s->page_url).'</td></tr><tr><th>Date</th><td>'.self::e($s->created_at).'</td></tr><tr><th>IP</th><td>'.self::e($s->ip).'</td></tr></table>'
                .'<p><a class="pm-btn flx-btn" href="'.self::e(self::pageUrl('flexibuild-forms')).'">← All submissions</a></p></div>';
        }
        $form = (string) $r->query('form', '');
        $q = DB::table(Storage::SUBMISSIONS)->orderByDesc('id');
        if ($form !== '') {
            $q->where('form_name', $form);
        }
        $rows = $q->limit(200)->get();
        $forms = DB::table(Storage::SUBMISSIONS)->select('form_name', DB::raw('count(*) as c'))->groupBy('form_name')->get();
        $html .= '<div class="pm-card flx-card"><div class="flx-inline" style="margin-bottom:12px"><a class="pm-btn flx-btn flx-btn--sm" href="'.self::e(self::pageUrl('flexibuild-forms')).'">All</a>';
        foreach ($forms as $f) {
            $html .= '<a class="pm-btn flx-btn flx-btn--sm" href="'.self::e(self::pageUrl('flexibuild-forms', ['form' => $f->form_name])).'">'.self::e($f->form_name).' ('.(int) $f->c.')</a>';
        }
        $html .= '</div>';
        if (! count($rows)) {
            return $html.'<div class="flx-empty">No submissions yet.</div></div></div>';
        }
        $html .= '<div class="flx-table-wrap"><table class="pm-table pm-striped flx-table"><thead><tr><th>Form</th><th>Summary</th><th>Date</th><th>Actions</th></tr></thead><tbody>';
        foreach ($rows as $s) {
            $data = (array) Storage::decode($s->data);
            $summary = implode(' · ', array_slice(array_filter(array_map(fn ($f) => mb_substr((string) ($f['value'] ?? ''), 0, 60), $data)), 0, 3));
            $html .= '<tr><td>'.($s->read_at ? '' : '<span class="flx-badge">New</span> ').self::e($s->form_name).'</td><td>'.self::e($summary).'</td><td class="flx-muted">'.self::e($s->created_at).'</td>'
                .'<td><div class="flx-table-actions"><a class="pm-btn flx-btn flx-btn--sm" href="'.self::e(self::pageUrl('flexibuild-forms', ['view' => $s->id])).'">View</a>'
                .self::form('flx_submission_action', '<input type="hidden" name="id" value="'.(int) $s->id.'"><button class="pm-btn flx-btn flx-btn--sm" onclick="return confirm(\'Delete this submission?\')">Delete</button>')
                .'</div></td></tr>';
        }

        return $html.'</tbody></table></div></div></div>';
    }

    public static function globalScreen(): string
    {
        $g = Globals::get();
        $sw = '';
        foreach ($g['colors'] as $c) {
            $sw .= '<div style="display:flex;gap:8px;align-items:center"><span style="width:28px;height:28px;border-radius:8px;border:1px solid #e2e8f0;background:'.self::e($c['value']).'"></span>'.self::e($c['name']).' <code>var(--flx-color-'.self::e($c['id']).')</code></div>';
        }

        return self::header('Global Styles', '<a class="pm-btn pm-btn-primary flx-btn flx-btn--primary" href="'.self::e(Editor::url('global', 0)).'">Open Global Styles editor</a>', 'Colours, fonts, container width, buttons and links used by every FlexiBuild design.')
            .'<div class="flx-grid2"><div class="pm-card flx-card"><h2>Colours</h2><div style="display:grid;gap:8px">'.$sw.'</div></div>'
            .'<div class="pm-card flx-card"><h2>Typography</h2><p>Body: <strong>'.self::e($g['typography']['bodyFont']).'</strong> '.self::e($g['typography']['baseSize']).'</p><p>Headings: <strong>'.self::e($g['typography']['headingFont']).'</strong></p><p>Container: '.self::e($g['layout']['containerWidth']).'</p></div></div></div>';
    }

    public static function settingsScreen(): string
    {
        $enabled = Storage::enabledTypes();
        $types = '';
        foreach (Compat::entryTypes() as $slug => $label) {
            $types .= '<label style="display:block;margin:4px 0"><input type="checkbox" name="types[]" value="'.self::e($slug).'"'.(in_array($slug, $enabled, true) ? ' checked' : '').'> '.self::e($label).' <code>'.self::e($slug).'</code></label>';
        }
        $chk = fn (string $opt, string $default, string $label, string $desc) => '<tr><th>'.$label.'</th><td><label><input type="checkbox" name="'.$opt.'" value="1"'.(Compat::option($opt, $default) ? ' checked' : '').'> '.$desc.'</label></td></tr>';

        return self::header('FlexiBuild Settings').self::notice().'<div class="pm-card flx-card">'.self::form('flx_save_settings',
            '<table class="pm-form-table flx-form-table"><tr><th>Edition</th><td>'.(Pro::active()
                ? '<span class="flx-badge pro">PRO</span> FlexiBuild Pro is active — every feature is unlocked.'
                : '<span class="flx-badge off">FREE</span> FlexiBuild Free. <a href="'.self::e(Pro::buyUrl()).'" target="_blank" rel="noopener">Get Pro</a> or <a href="'.self::e(Pro::licenseUrl()).'">enter your license key</a> (install <em>FlexiBuild Pro</em> with your key in Extensions → Add New Extension → I have a license key).')
            .'</td></tr><tr><th>Use FlexiBuild for</th><td>'.$types.'</td></tr>'
            .'<tr><th>Headers</th><td>'.self::scopeRadios('header').'</td></tr>'
            .'<tr><th>Footers</th><td>'.self::scopeRadios('footer')
            .'<p class="pm-help flx-help">If the Template’s header or footer isn’t swapped, enter its CSS selector (e.g. <code>.site-header</code>). Empty = found automatically.</p>'
            .'<div class="flx-inline"><input type="text" class="flx-input" name="swap_header" placeholder="Template header selector" value="'.self::e(Compat::option('flexibuild_swap_header', '')).'">'
            .'<input type="text" class="flx-input" name="swap_footer" placeholder="Template footer selector" value="'.self::e(Compat::option('flexibuild_swap_footer', '')).'"></div></td></tr>'
            .'<tr><th>Blog / entries page</th><td>'.self::entriesPageSelect()
            .'<p class="pm-help flx-help">The page that lists your latest entries (e.g. News or Blog). FlexiBuild treats it as an archive, so Site Layouts with <em>Archive of type</em> or <em>Blog / entries index</em> apply there. <em>Automatic</em> uses Configuration → Reading.</p></td></tr>'
            .$chk('flexibuild_google_fonts', '1', 'Google Fonts', 'Load Google Fonts chosen in the builder')
            .$chk('flexibuild_shortcodes', '1', 'Shortcodes', 'Run shortcodes inside builder text')
            .$chk('flexibuild_css_priority', '1', 'Style priority', 'Give FlexiBuild styles priority over the template’s CSS on pages with FlexiBuild designs (the template’s stylesheets load in a lower CSS layer)')
            .'</table><p><button class="pm-btn pm-btn-primary flx-btn flx-btn--primary">Save settings</button></p>').'</div></div>';
    }

    private static function entriesPageSelect(): string
    {
        $chosen = (int) Compat::option('flexibuild_entries_page', 0);
        $auto = Compat::readingEntriesPageId();
        $autoTitle = '';
        $opts = '';
        foreach (Compat::entries(['type' => 'page', 'number' => 300, 'orderby' => 'title', 'order' => 'asc']) as $p) {
            $opts .= '<option value="'.(int) $p['id'].'"'.($chosen === (int) $p['id'] ? ' selected' : '').'>'.self::e($p['title']).' (#'.(int) $p['id'].')</option>';
            if ((int) $p['id'] === $auto) {
                $autoTitle = $p['title'];
            }
        }

        return '<select class="flx-input" name="entries_page"><option value="0">Automatic'.($auto ? ' — '.self::e($autoTitle ?: '#'.$auto) : ' — none found').'</option>'
            .'<option value="-1"'.($chosen === -1 ? ' selected' : '').'>None — my home page lists the entries</option>'.$opts.'</select>';
    }

    /** FlexiBuild → Documentation: the user guide and the developer reference, shipped with the extension. */
    public static function docsScreen(): string
    {
        $tab = function_exists('request') && request()->query('tab') === 'developers' ? 'developers' : 'guide';
        if ($tab === 'developers') {
            $readme = (string) @file_get_contents(FLEXIBUILD_DIR.'/README.md');
            $a = strpos($readme, '## How it works');
            $b = strpos($readme, '## Notes for this release');
            $md = "# FlexiBuild for developers\n\n".($a !== false ? substr($readme, $a, $b !== false && $b > $a ? $b - $a : null) : $readme);
        } else {
            $md = (string) @file_get_contents(FLEXIBUILD_DIR.'/docs/documentation.md');
        }
        $md = (string) Compat::process('flexibuild:docs:markdown', $md, $tab);
        $mdr = new Markdown();
        $body = $mdr->render($md);
        $toc = '';
        foreach ($mdr->toc as $h) {
            $toc .= '<a class="flx-docs__toc-l'.$h['level'].'" href="#'.self::e($h['id']).'">'.self::e($h['text']).'</a>';
        }
        $tabs = '';
        foreach (['guide' => 'User guide', 'developers' => 'Developers'] as $k => $label) {
            $tabs .= '<a class="pm-btn flx-btn flx-btn--sm'.($k === $tab ? ' pm-btn-primary flx-btn--primary' : '').'" href="'.self::e(self::pageUrl('flexibuild-docs', $k === 'guide' ? [] : ['tab' => $k])).'">'.$label.'</a>';
        }

        return self::header('Documentation', '<div class="flx-inline">'.$tabs.'</div>', 'How to use FlexiBuild, version '.self::e(FLEXIBUILD_VERSION).'.')
            .self::docsStyles()
            .'<div class="flx-docs"><nav class="flx-docs__toc" aria-label="On this page"><div class="flx-docs__toc-title">On this page</div>'.$toc.'</nav>'
            .'<article class="pm-card flx-card flx-docs__body">'.$body.'</article></div></div>';
    }

    private static function docsStyles(): string
    {
        return '<style>
.flx-docs{display:grid;grid-template-columns:220px minmax(0,1fr);gap:20px;align-items:start}
.flx-docs__toc{position:sticky;top:16px;max-height:calc(100vh - 32px);overflow:auto;font-size:13px;padding:4px 0}
.flx-docs__toc-title{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#64748b;margin:0 0 8px}
.flx-docs__toc a{display:block;padding:4px 10px;border-left:2px solid #e2e8f0;color:#475569;text-decoration:none;line-height:1.35}
.flx-docs__toc a:hover{color:#5b4cf0;border-color:#5b4cf0}
.flx-docs__toc .flx-docs__toc-l3{padding-left:22px;font-size:12px}
.flx-docs__body{padding:28px 34px!important;font-size:14.5px;line-height:1.7;color:#1e293b}.flx-docs__body p,.flx-docs__body li,.flx-docs__body blockquote{max-width:80ch}
.flx-docs__body h1{font-size:26px;margin:0 0 12px;line-height:1.25}
.flx-docs__body h2{font-size:20px;margin:34px 0 10px;padding-top:18px;border-top:1px solid #eef2f7;scroll-margin-top:16px}
.flx-docs__body h3{font-size:16px;margin:24px 0 8px;scroll-margin-top:16px}
.flx-docs__body h4{font-size:14.5px;margin:18px 0 6px}
.flx-docs__body p,.flx-docs__body ul,.flx-docs__body ol{margin:0 0 12px}
.flx-docs__body ul,.flx-docs__body ol{padding-left:22px}
.flx-docs__body li{margin:3px 0}
.flx-docs__body code{background:#f1f5f9;border-radius:5px;padding:1px 5px;font:12.5px/1.5 ui-monospace,SFMono-Regular,Menlo,monospace;color:#4338ca}
.flx-docs__body pre{background:#0f172a;color:#e2e8f0;border-radius:10px;padding:14px 16px;overflow:auto;margin:0 0 14px}
.flx-docs__body pre code{background:none;color:inherit;padding:0}
.flx-doc-table{overflow-x:auto;margin:0 0 14px}
.flx-docs__body table{width:100%;border-collapse:collapse;font-size:13.5px}
.flx-docs__body th,.flx-docs__body td{border:1px solid #e2e8f0;padding:8px 10px;text-align:left;vertical-align:top}
.flx-docs__body th{background:#f8fafc;font-weight:600}
.flx-docs__body blockquote{margin:0 0 14px;padding:10px 14px;border-left:4px solid #a78bfa;background:#f5f3ff;border-radius:6px}
.flx-docs__body a{color:#5b4cf0}
.flx-docs__body hr{border:0;border-top:1px solid #e2e8f0;margin:24px 0}
@media (max-width:900px){.flx-docs{grid-template-columns:1fr}.flx-docs__toc{position:static;max-height:none}.flx-docs__body{padding:20px!important}}
</style>';
    }

    public static function toolsScreen(): string
    {
        return self::header('Import & Export').self::notice()
            .'<div class="flx-grid2"><div class="pm-card flx-card"><h2>Export</h2><p>Download Global Styles and every header, footer, layout, global block, popup and saved section as JSON.</p>'
            .'<a class="pm-btn pm-btn-primary flx-btn flx-btn--primary" download target="_blank" href="'.self::e(Compat::url('/flexibuild/export/site')).'">Download export</a></div>'
            .'<div class="pm-card flx-card"><h2>Import</h2>'.self::form('flx_import',
                '<p>Paste the contents of a FlexiBuild export file. Imported items are added as <em>disabled</em> so you can review them first. Global Styles are replaced.</p>'
                .'<textarea name="json" rows="8" style="width:100%;font-family:monospace" required></textarea><p><button class="pm-btn pm-btn-primary flx-btn flx-btn--primary">Import</button></p>').'</div></div></div>';
    }

    // ------------------------------------------------------------------ handlers

    public static function handle_flx_create_entry($request = null)
    {
        self::guard(self::CAP);
        $r = self::req();
        $type = (string) $r->input('type', 'page');
        if (! in_array($type, Storage::enabledTypes(), true)) {
            abort(403);
        }
        $title = trim((string) $r->input('title', '')) ?: 'Untitled';
        $id = Compat::createEntry(['title' => $title, 'type' => $type, 'status' => 'draft', 'content' => '', 'author_id' => Compat::userId()]);
        if (! $id && ($model = Compat::entryModel())) {
            $m = $model::query()->create(['title' => $title, 'slug' => \Illuminate\Support\Str::slug($title), 'type' => $type, 'status' => 'draft', 'content' => '', 'author_id' => Compat::userId()]);
            $id = (int) $m->id;
        }
        if (! $id) {
            self::flash('Could not create the page.');

            return self::back('flexibuild');
        }
        $mode = in_array($r->input('mode'), ['template', 'canvas', 'blank'], true) ? $r->input('mode') : 'template';
        Compat::setMeta($id, '_flx_settings', Storage::encodeMeta(['mode' => $mode]));
        $url = Editor::url('entry', $id);

        return Compat::redirect($url);
    }

    public static function handle_flx_disable_entry($request = null)
    {
        self::guard(self::CAP);
        $id = (int) self::req()->input('id');
        if (! Editor::canEdit('entry', $id)) {
            abort(403);
        }
        Storage::disable($id);
        self::flash('The page is back on the normal editor. Its design is kept.');

        return self::back('flexibuild');
    }

    public static function handle_flx_create_template($request = null)
    {
        self::guard('templates.customize');
        $r = self::req();
        $kind = (string) $r->input('kind');
        if (! isset(Storage::kinds()[$kind])) {
            abort(400);
        }
        if (Pro::isProKind($kind) && ! Pro::active()) {
            return self::back('flexibuild-'.$kind);
        }
        $defaults = [
            'header' => ['include' => [['type' => 'everywhere']], 'exclude' => []],
            'footer' => ['include' => [['type' => 'everywhere']], 'exclude' => []],
            'layout' => ['include' => [['type' => 'entry_type', 'value' => 'entry']], 'exclude' => []],
            'popup' => ['include' => [['type' => 'everywhere']], 'exclude' => []],
        ];
        $settings = $kind === 'popup' ? ['trigger' => 'delay', 'delay' => 3, 'frequency' => 'session', 'position' => 'center', 'width' => '560px'] : [];
        $id = Storage::createTemplate($kind, (string) $r->input('title', ''), [
            'status' => 'publish',
            'conditions' => $defaults[$kind] ?? [], 'settings' => $settings,
        ]);
        $url = Editor::url('template', $id);

        return Compat::redirect($url);
    }

    public static function handle_flx_template_action($request = null)
    {
        self::guard('templates.customize');
        $r = self::req();
        $id = (int) $r->input('id');
        $kind = (string) $r->input('kind', 'header');
        if (Pro::isProKind($kind) && ! Pro::active()) {
            return self::back('flexibuild-'.$kind);
        }
        switch ((string) $r->input('op')) {
            case 'duplicate':
                Storage::duplicateTemplate($id);
                self::flash('Duplicated (the copy is disabled).');
                break;
            case 'enable':
                Storage::setTemplateStatus($id, 'publish');
                self::flash('Enabled.');
                break;
            case 'disable':
                Storage::setTemplateStatus($id, 'draft');
                self::flash('Disabled.');
                break;
            case 'delete':
                Storage::deleteTemplate($id);
                self::flash('Deleted.');
                break;
        }

        return self::back('flexibuild-'.preg_replace('/[^a-z]/', '', $kind));
    }

    public static function handle_flx_save_settings($request = null)
    {
        self::guard('settings.manage');
        $r = self::req();
        $types = array_values(array_intersect((array) $r->input('types', []), array_keys(Compat::entryTypes())));
        Compat::updateOption('flexibuild_entry_types', $types);
        foreach (['flexibuild_google_fonts', 'flexibuild_shortcodes', 'flexibuild_css_priority'] as $opt) {
            Compat::updateOption($opt, $r->boolean($opt) ? '1' : '0');
        }
        Compat::updateOption('flexibuild_entries_page', max(-1, (int) $r->input('entries_page', 0)));
        self::saveScope('header', (string) $r->input('header_scope'));
        self::saveScope('footer', (string) $r->input('footer_scope'));
        foreach (['swap_header', 'swap_footer'] as $k) {
            $v = trim((string) $r->input($k, ''));
            Compat::updateOption('flexibuild_'.$k, preg_match('/^[\w\s.#\-\[\]="\':>,()*]{0,200}$/u', $v) ? $v : '');
        }
        Cache::flush();
        self::flash('Settings saved.');

        return self::back('flexibuild-settings');
    }

    /** Headers/Footers screen: change where they show (each has its own setting). */
    public static function handle_flx_header_scope($request = null)
    {
        self::guard('templates.customize');
        $part = self::req()->input('part') === 'footer' ? 'footer' : 'header';
        self::saveScope($part, (string) self::req()->input($part.'_scope'));
        self::flash('Saved. FlexiBuild '.$part.'s now show '.self::scopeLabel(Frontend::headerScope($part)).'.');

        return self::back('flexibuild-'.$part);
    }

    private static function saveScope(string $part, string $scope): void
    {
        if (in_array($scope, ['swap', 'builder', 'canvas'], true)) {
            Compat::updateOption('flexibuild_'.$part.'_scope', $scope);
            Compat::updateOption('flexibuild_override_template', '0');
            Cache::flush();
        }
    }

    private static function scopeLabel(string $scope): string
    {
        return ['swap' => 'on every page', 'builder' => 'only on pages built with FlexiBuild', 'canvas' => 'only on Canvas pages and Site Layouts'][$scope] ?? $scope;
    }

    private static function scopeRadios(string $part): string
    {
        $cur = Frontend::headerScope($part);
        $the = $part === 'footer' ? 'footer' : 'header';
        $opts = [
            'swap' => ['On every page (recommended)', 'Every page gets the FlexiBuild '.$the.' its display conditions match. On pages the Template draws (shop, cart, blog …) the Template keeps its page layout and only its '.$the.' is swapped for yours.'],
            'builder' => ['Only on pages built with FlexiBuild', 'Other pages keep the Template’s '.$the.'.'],
            'canvas' => ['Only on Canvas pages and Site Layouts', 'Pages inside the Template keep its '.$the.'.'],
        ];
        $html = '';
        foreach ($opts as $v => [$label, $help]) {
            $html .= '<label class="flx-radio"><input type="radio" name="'.$part.'_scope" value="'.$v.'"'.($cur === $v ? ' checked' : '').'> <span><strong>'.$label.'</strong><br><span class="flx-muted">'.$help.'</span></span></label>';
        }

        return $html;
    }

    public static function handle_flx_import($request = null)
    {
        self::guard('settings.manage');
        $data = json_decode((string) self::req()->input('json', ''), true);
        if (! is_array($data)) {
            self::flash('That is not a valid export file.');

            return self::back('flexibuild-tools');
        }
        $n = Api::importAll($data);
        self::flash("Imported {$n} item(s). They are disabled until you enable them.");

        return self::back('flexibuild-tools');
    }

    public static function handle_flx_submission_action($request = null)
    {
        self::guard('templates.customize');
        Storage::ensureTables();
        DB::table(Storage::SUBMISSIONS)->where('id', (int) self::req()->input('id'))->delete();
        self::flash('Submission deleted.');

        return self::back('flexibuild-forms');
    }

    public static function download(string $what)
    {
        if (function_exists('request') && request()->header('X-Inertia')) {
            return response('', 409)->header('X-Inertia-Location', request()->fullUrl());
        }
        if (! Compat::loggedIn()) {
            abort(403);
        }
        if ($what === 'site') {
            self::guard('settings.manage');

            return response()->json(Api::exportAll(), 200, ['Content-Disposition' => 'attachment; filename="flexibuild-export-'.date('Y-m-d').'.json"'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        if ($what === 'submissions') {
            self::guard('templates.customize');
            Storage::ensureTables();
            $rows = DB::table(Storage::SUBMISSIONS)->orderByDesc('id')->get();
            $cols = [];
            foreach ($rows as $s) {
                foreach ((array) Storage::decode($s->data) as $k => $f) {
                    $cols[$k] = $f['label'] ?? $k;
                }
            }
            $out = fopen('php://temp', 'r+');
            fputcsv($out, array_merge(['ID', 'Form', 'Date', 'Page'], array_values($cols)));
            foreach ($rows as $s) {
                $d = (array) Storage::decode($s->data);
                $line = [$s->id, $s->form_name, $s->created_at, $s->page_url];
                foreach (array_keys($cols) as $k) {
                    $v = (string) ($d[$k]['value'] ?? '');
                    $line[] = preg_match('/^[=+\-@]/', $v) ? "'".$v : $v; // CSV formula injection guard
                }
                fputcsv($out, $line);
            }
            rewind($out);
            $csv = stream_get_contents($out);

            return response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="form-submissions-'.date('Y-m-d').'.csv"']);
        }
        abort(404);
    }

    // ------------------------------------------------------------------ entry editor integration

    public static function rowActions($actions, $entry = null)
    {
        if (! is_array($actions) || ! $entry || ! Compat::can('html.unfiltered')) {
            return $actions;
        }
        $e = Compat::normalizeEntry($entry);
        if (! $e || ! in_array($e['type'], Storage::enabledTypes(), true)) {
            return $actions;
        }
        $url = Editor::url('entry', $e['id']);
        $label = Storage::usesBuilder((int) $e['id']) ? 'Edit with FlexiBuild' : 'FlexiBuild';
        $sample = reset($actions);
        $actions['flexibuild'] = is_array($sample)
            ? ['label' => $label, 'url' => $url, 'href' => $url, 'external' => true]
            : '<a href="'.self::e($url).'">'.self::e($label).'</a>';

        return $actions;
    }

    public static function metaBox(): void
    {
        $render = fn ($a = null, $b = null, $c = null) => Guard::run('meta box', fn () => self::metaBoxHtml(self::entryFromArgs([$a, $b, $c])), '');
        Compat::editorPanel('flexibuild', [
            'title' => 'FlexiBuild',
            'types' => Storage::enabledTypes(),
            'column' => 'side',
            'order' => 1,
            'permission' => 'html.unfiltered',
            'render' => $render,
        ]);
    }

    /** Cards in Tools → Available Tools. */
    public static function tools(): void
    {
        Compat::tool('flexibuild-tools', [
            'title' => 'FlexiBuild Import & Export',
            'description' => 'Move FlexiBuild templates and global styles between sites as one JSON file.',
            'icon' => 'layout-template',
            'permission' => 'settings.manage',
            'url' => self::pageUrl('flexibuild-tools'),
            'action_label' => 'Open',
        ]);
    }

    /** The CMS may pass the entry, an array of props, or the request — find the entry in there. */
    private static function entryFromArgs(array $args)
    {
        foreach ($args as $a) {
            if (is_object($a) && (isset($a->id) || method_exists($a, 'getKey')) && ! ($a instanceof \Illuminate\Http\Request)) {
                return $a;
            }
            if (is_array($a)) {
                if (isset($a['entry'])) {
                    return $a['entry'];
                }
                if (isset($a['id'])) {
                    return $a;
                }
            }
            if (is_numeric($a)) {
                return Compat::entry((int) $a);
            }
        }

        return null;
    }

    private static function metaBoxHtml($entry): string
    {
        {
            $e = Compat::normalizeEntry($entry);
            if (! $e || ! $e['id']) {
                return '<p>Save the entry first, then design it with FlexiBuild.</p>';
            }
            $on = Storage::usesBuilder((int) $e['id']);

            return ($on ? '<p><strong>This page is designed with FlexiBuild.</strong> Changes made in this editor are replaced by the builder design.</p>' : '<p>Design this page visually with drag &amp; drop.</p>')
                .'<p><a class="pm-btn pm-btn-primary flx-btn flx-btn--primary" href="'.self::e(Editor::url('entry', $e['id'])).'">'.($on ? 'Edit with FlexiBuild' : 'Open FlexiBuild').'</a></p>';
        }
    }
}

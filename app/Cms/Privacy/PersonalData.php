<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Privacy;

use App\Models\Comment;
use App\Models\Media;
use App\Models\User;
use App\Sdk\Hook;
use App\Sdk\Site;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Export and erase personal data (2.18.0), for privacy laws such as the Data Privacy Act and GDPR.
 *
 * A request is made for an email address, the person confirms it from an email (or the admin
 * confirms it), then the admin downloads or sends the export, or erases the data.
 *
 * Extensions add their own data:
 *
 *   Hook::modify('privacy:exporters', function (array $exporters) {
 *       $exporters['my-shop-orders'] = [
 *           'label' => 'Shop orders',
 *           'callback' => fn (string $email, ?User $user) => [
 *               // groups → items → [label => value]
 *               ['group' => 'Orders', 'items' => [['Order' => '#1001', 'Total' => '₱1,250', 'Date' => '2026-11-02']]],
 *           ],
 *       ];
 *       return $exporters;
 *   });
 *
 *   Hook::modify('privacy:erasers', function (array $erasers) {
 *       $erasers['my-shop-orders'] = [
 *           'label' => 'Shop orders',
 *           // removed: items erased or anonymised; retained: items kept (with messages saying why)
 *           'callback' => fn (string $email, ?User $user) => ['removed' => 3, 'retained' => 1, 'messages' => ['Paid orders are kept for tax records.']],
 *       ];
 *       return $erasers;
 *   });
 *
 * Events: privacy:request_created, privacy:request_confirmed, privacy:exported ($request, $path), privacy:erased ($request, $report).
 */
class PersonalData
{
    public const DIR = 'privacy';

    public function exporters(): array
    {
        $exporters = [
            'account' => ['label' => 'User account', 'callback' => [$this, 'exportAccount']],
            'comments' => ['label' => 'Comments', 'callback' => [$this, 'exportComments']],
            'media' => ['label' => 'Media uploaded', 'callback' => [$this, 'exportMedia']],
            'sessions' => ['label' => 'Login sessions', 'callback' => [$this, 'exportSessions']],
        ];

        return (array) Hook::process('privacy:exporters', $exporters);
    }

    public function erasers(): array
    {
        $erasers = [
            'comments' => ['label' => 'Comments', 'callback' => [$this, 'eraseComments']],
            'account' => ['label' => 'User account details', 'callback' => [$this, 'eraseAccount']],
            'sessions' => ['label' => 'Login sessions', 'callback' => [$this, 'eraseSessions']],
        ];

        return (array) Hook::process('privacy:erasers', $erasers);
    }

    /* Requests -------------------------------------------------------------- */

    /** Create a request; sends the confirmation email unless $confirmed. Returns the row id. */
    public function create(string $type, string $email, bool $confirmed = false, ?int $by = null): int
    {
        $email = Str::lower(trim($email));
        $user = User::where('email', $email)->first();
        $key = Str::random(40);
        $id = DB::table('privacy_requests')->insertGetId([
            'type' => $type,
            'email' => $email,
            'user_id' => $user?->id,
            'status' => $confirmed ? 'confirmed' : 'pending',
            'token' => hash('sha256', $key),
            'requested_by' => $by,
            'confirmed_at' => $confirmed ? now() : null,
            'log' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Hook::trigger('privacy:request_created', $this->find($id));
        if (! $confirmed) {
            $this->sendConfirmation($id, $key);
        }

        return $id;
    }

    public function find(int $id): ?object
    {
        return DB::table('privacy_requests')->find($id);
    }

    public function sendConfirmation(int $id, ?string $key = null): void
    {
        $request = $this->find($id);
        if (! $request) {
            return;
        }
        if ($key === null) {
            $key = Str::random(40);
            DB::table('privacy_requests')->where('id', $id)->update(['token' => hash('sha256', $key), 'updated_at' => now()]);
        }
        $link = URL::temporarySignedRoute('privacy.confirm', now()->addDays(7), ['privacyRequest' => $id, 'key' => $key]);
        $what = $request->type === 'export' ? 'send you a copy of the personal data' : 'erase the personal data';
        $site = Site::info('title');
        $body = (string) Hook::process('privacy:confirmation_email', "Hello,\n\nSomeone asked {$site} to {$what} it holds about this email address ({$request->email}).\n\nIf that was you, confirm the request with this link (it works for 7 days):\n{$link}\n\nIf you didn't ask for this, ignore this email and nothing will happen.\n\n{$site}\n".Site::url(), $request, $link);
        $this->mail($request->email, ($request->type === 'export' ? 'Confirm your data export request' : 'Confirm your data erasure request').' – '.$site, $body);
        $this->log($id, 'Confirmation email sent.');
    }

    /** The person clicked the link in the email. */
    public function confirm(int $id, string $key): bool
    {
        $request = $this->find($id);
        if (! $request || ! hash_equals((string) $request->token, hash('sha256', $key))) {
            return false;
        }
        if ($request->status === 'pending') {
            DB::table('privacy_requests')->where('id', $id)->update(['status' => 'confirmed', 'confirmed_at' => now(), 'updated_at' => now()]);
            $this->log($id, 'Confirmed by the person.');
            Hook::trigger('privacy:request_confirmed', $this->find($id));
            $admin = (string) (\App\Sdk\Setting::get('owner_email') ?: config('mail.from.address'));
            if ($admin && filter_var($admin, FILTER_VALIDATE_EMAIL)) {
                $this->mail($admin, 'A personal data request was confirmed – '.Site::info('title'), "The {$request->type} request for {$request->email} was confirmed.\nHandle it under Tools → Personal Data:\n".url('/admin/tools/personal-data'));
            }
        }

        return true;
    }

    /* Export ------------------------------------------------------------------ */

    /** Build the zip (index.html to read, data.json for machines). Returns the stored path. */
    public function export(int $id): string
    {
        $request = $this->find($id);
        $user = $request->user_id ? User::find($request->user_id) : User::where('email', $request->email)->first();
        $groups = [];
        foreach ($this->exporters() as $key => $exporter) {
            try {
                foreach ((array) call_user_func($exporter['callback'], $request->email, $user) as $group) {
                    if (! empty($group['items'])) {
                        $groups[] = ['exporter' => $key, 'group' => (string) ($group['group'] ?? $exporter['label']), 'items' => array_values((array) $group['items'])];
                    }
                }
            } catch (\Throwable $e) {
                report($e);
                $this->log($id, 'Exporter "'.$key.'" failed: '.$e->getMessage());
            }
        }

        $dir = Storage::disk('local')->path(self::DIR);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
            file_put_contents($dir.'/.htaccess', "Require all denied\nDeny from all\n");
        }
        $name = 'personal-data-'.Str::slug(Str::before($request->email, '@')).'-'.Str::random(24).'.zip';
        $zip = new ZipArchive();
        if ($zip->open($dir.'/'.$name, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Could not create the export file. Check that storage/app is writable.');
        }
        $zip->addFromString('index.html', $this->html($request, $groups));
        $zip->addFromString('data.json', json_encode(['email' => $request->email, 'site' => Site::url(), 'exported_at' => now()->toIso8601String(), 'groups' => $groups], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $zip->close();

        if ($request->file) {
            @unlink($dir.'/'.basename($request->file));
        }
        DB::table('privacy_requests')->where('id', $id)->update(['file' => $name, 'updated_at' => now()]);
        $this->log($id, 'Export file created ('.count($groups).' groups).');
        Hook::trigger('privacy:exported', $this->find($id), $dir.'/'.$name);

        return $dir.'/'.$name;
    }

    /** Email the person a 7-day download link, and mark the request completed. */
    public function sendExport(int $id): void
    {
        $request = $this->find($id);
        if (! $request->file || ! is_file(Storage::disk('local')->path(self::DIR.'/'.basename($request->file)))) {
            $this->export($id);
            $request = $this->find($id);
        }
        $link = URL::temporarySignedRoute('privacy.download', now()->addDays(7), ['privacyRequest' => $id]);
        $site = Site::info('title');
        $body = (string) Hook::process('privacy:export_email', "Hello,\n\nHere is the copy of your personal data you asked {$site} for. Download it with this link (it works for 7 days):\n{$link}\n\nThe file is a zip: open index.html to read it.\n\n{$site}\n".Site::url(), $request, $link);
        $this->mail($request->email, 'Your personal data – '.$site, $body);
        $this->complete($id, 'Export link emailed.');
    }

    /* Erase ------------------------------------------------------------------- */

    public function erase(int $id): array
    {
        $request = $this->find($id);
        $user = $request->user_id ? User::find($request->user_id) : User::where('email', $request->email)->first();
        $report = ['removed' => 0, 'retained' => 0, 'messages' => []];
        foreach ($this->erasers() as $key => $eraser) {
            try {
                $r = (array) call_user_func($eraser['callback'], $request->email, $user);
                $report['removed'] += (int) ($r['removed'] ?? 0);
                $report['retained'] += (int) ($r['retained'] ?? 0);
                foreach ((array) ($r['messages'] ?? []) as $m) {
                    $report['messages'][] = $eraser['label'].': '.$m;
                }
            } catch (\Throwable $e) {
                report($e);
                $report['messages'][] = $eraser['label'].': failed ('.$e->getMessage().')';
            }
        }
        $this->complete($id, "Erased: {$report['removed']} removed, {$report['retained']} kept.".($report['messages'] ? ' '.implode(' ', $report['messages']) : ''));
        Hook::trigger('privacy:erased', $this->find($id), $report);

        return $report;
    }

    public function complete(int $id, string $note): void
    {
        DB::table('privacy_requests')->where('id', $id)->update(['status' => 'completed', 'completed_at' => now(), 'updated_at' => now()]);
        $this->log($id, $note);
    }

    public function delete(int $id): void
    {
        $request = $this->find($id);
        if ($request?->file) {
            @unlink(Storage::disk('local')->path(self::DIR.'/'.basename($request->file)));
        }
        DB::table('privacy_requests')->where('id', $id)->delete();
    }

    /** Export files older than 7 days are removed (cron:daily). */
    public function cleanup(): void
    {
        DB::table('privacy_requests')->whereNotNull('file')->where('updated_at', '<', now()->subDays(7))->get()->each(function ($r) {
            @unlink(Storage::disk('local')->path(self::DIR.'/'.basename($r->file)));
            DB::table('privacy_requests')->where('id', $r->id)->update(['file' => null]);
        });
    }

    public function log(int $id, string $message): void
    {
        $row = $this->find($id);
        $log = json_decode((string) ($row->log ?? '[]'), true) ?: [];
        $log[] = ['time' => now()->toIso8601String(), 'message' => $message];
        DB::table('privacy_requests')->where('id', $id)->update(['log' => json_encode(array_slice($log, -30))]);
    }

    /* Core exporters ------------------------------------------------------------ */

    public function exportAccount(string $email, ?User $user): array
    {
        if (! $user) {
            return [];
        }
        $item = [
            'Username' => $user->username,
            'Display name' => $user->name,
            'First name' => $user->first_name,
            'Last name' => $user->last_name,
            'Email' => $user->email,
            'Website' => $user->website,
            'Biography' => $user->bio,
            'Role' => $user->role,
            'Registered' => (string) $user->created_at,
        ];
        foreach (DB::table('user_meta')->where('user_id', $user->id)->get() as $meta) {
            if (! str_starts_with((string) $meta->meta_key, '_')) {
                $item[(string) $meta->meta_key] = is_scalar($meta->meta_value) ? (string) $meta->meta_value : json_encode($meta->meta_value);
            }
        }

        return [['group' => 'User account', 'items' => [array_filter($item, fn ($v) => $v !== null && $v !== '')]]];
    }

    public function exportComments(string $email, ?User $user): array
    {
        $items = Comment::where('author_email', $email)->when($user, fn ($q) => $q->orWhere('user_id', $user->id))
            ->with('entry:id,title,slug,type')->orderBy('created_at')->limit(5000)->get()
            ->map(fn ($c) => array_filter([
                'Comment' => strip_tags((string) $c->content),
                'On' => $c->entry?->title,
                'Link' => $c->entry?->permalink,
                'Name' => $c->author_name,
                'Email' => $c->author_email,
                'Website' => $c->author_url,
                'IP address' => $c->author_ip,
                'Browser' => $c->user_agent,
                'Date' => (string) $c->created_at,
                'Status' => $c->status,
            ], fn ($v) => $v !== null && $v !== ''))->all();

        return [['group' => 'Comments', 'items' => $items]];
    }

    public function exportMedia(string $email, ?User $user): array
    {
        if (! $user) {
            return [];
        }

        return [['group' => 'Media uploaded', 'items' => Media::where('user_id', $user->id)->orderBy('created_at')->limit(5000)->get()
            ->map(fn ($m) => ['File' => $m->filename, 'URL' => $m->url, 'Uploaded' => (string) $m->created_at])->all()]];
    }

    public function exportSessions(string $email, ?User $user): array
    {
        if (! $user) {
            return [];
        }

        return [['group' => 'Login sessions', 'items' => DB::table('user_sessions')->where('user_id', $user->id)->orderByDesc('last_active_at')->limit(200)->get()
            ->map(fn ($s) => array_filter(['IP address' => $s->ip, 'Browser' => $s->user_agent, 'Signed in' => (string) $s->created_at, 'Last active' => (string) $s->last_active_at]))->all()]];
    }

    /* Core erasers ---------------------------------------------------------------- */

    /** Comments stay (conversations keep making sense) but lose the name, email, website, IP and browser. */
    public function eraseComments(string $email, ?User $user): array
    {
        $ids = Comment::where('author_email', $email)->when($user, fn ($q) => $q->orWhere('user_id', $user->id))->pluck('id');
        Comment::whereIn('id', $ids)->update([
            'author_name' => (string) Hook::process('privacy:anonymous_name', 'Anonymous'),
            'author_email' => null,
            'author_url' => null,
            'author_ip' => null,
            'user_agent' => null,
            'user_id' => null,
        ]);

        return ['removed' => $ids->count(), 'retained' => 0, 'messages' => $ids->count() ? [$ids->count().' comment(s) anonymised; their text is kept.'] : []];
    }

    /** Profile details are cleared; the account itself is kept (delete it under Users if needed). */
    public function eraseAccount(string $email, ?User $user): array
    {
        if (! $user) {
            return ['removed' => 0, 'retained' => 0, 'messages' => []];
        }
        $user->forceFill(['first_name' => null, 'last_name' => null, 'website' => null, 'bio' => null])->save();
        $removed = DB::table('user_meta')->where('user_id', $user->id)->where('meta_key', 'not like', '\_%')->delete();

        return ['removed' => 1 + $removed, 'retained' => 1, 'messages' => ['profile details cleared. The account (username and email) is kept so the person can still sign in; delete it under Users if they asked for that.']];
    }

    public function eraseSessions(string $email, ?User $user): array
    {
        if (! $user) {
            return ['removed' => 0, 'retained' => 0, 'messages' => []];
        }
        $n = DB::table('user_sessions')->where('user_id', $user->id)->whereNotNull('revoked_at')->delete();
        DB::table('user_sessions')->where('user_id', $user->id)->update(['ip' => null, 'user_agent' => null]);

        return ['removed' => $n, 'retained' => 0, 'messages' => []];
    }

    /* Helpers ---------------------------------------------------------------------- */

    protected function mail(string $to, string $subject, string $body): void
    {
        Mail::raw($body, fn ($m) => $m->to($to)->subject($subject));
    }

    protected function html(object $request, array $groups): string
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $out = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Personal data – '.$e(Site::info('title')).'</title>'
            .'<style>body{font:15px/1.5 system-ui,sans-serif;max-width:860px;margin:2rem auto;padding:0 1rem;color:#1e293b}h1{font-size:1.5rem}h2{margin-top:2rem;font-size:1.15rem;border-bottom:1px solid #e2e8f0;padding-bottom:.3rem}table{border-collapse:collapse;width:100%;margin:.75rem 0}th,td{text-align:left;vertical-align:top;border:1px solid #e2e8f0;padding:.4rem .6rem}th{width:28%;background:#f8fafc;font-weight:600}td{word-break:break-word}</style></head><body>'
            .'<h1>Personal data for '.$e($request->email).'</h1><p>From '.$e(Site::info('title')).' ('.$e(Site::url()).'), exported '.$e(Carbon::now()->toDayDateTimeString()).'.</p>';
        if (! $groups) {
            $out .= '<p>No personal data was found for this email address.</p>';
        }
        foreach ($groups as $group) {
            $out .= '<h2>'.$e($group['group']).' ('.count($group['items']).')</h2>';
            foreach ($group['items'] as $item) {
                $out .= '<table>';
                foreach ((array) $item as $label => $value) {
                    $out .= '<tr><th>'.$e($label).'</th><td>'.nl2br($e(is_scalar($value) ? $value : json_encode($value))).'</td></tr>';
                }
                $out .= '</table>';
            }
        }

        return $out.'</body></html>';
    }
}

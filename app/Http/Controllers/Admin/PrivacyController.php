<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Privacy\PersonalData;
use App\Http\Controllers\Controller;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

/** Tools → Personal Data (2.18.0): export and erase requests. */
class PrivacyController extends Controller
{
    public function __construct(protected PersonalData $data) {}

    public function index(Request $request)
    {
        $type = $request->query('type') === 'erase' ? 'erase' : 'export';
        $rows = DB::table('privacy_requests')->where('type', $type)->orderByDesc('id')->paginate(20)->withQueryString()
            ->through(fn ($r) => [
                'id' => $r->id,
                'email' => $r->email,
                'status' => $r->status,
                'has_account' => (bool) $r->user_id,
                'requested' => Site::date($r->created_at, 'M j, Y g:i a'),
                'confirmed' => $r->confirmed_at ? Site::date($r->confirmed_at, 'M j, Y g:i a') : null,
                'completed' => $r->completed_at ? Site::date($r->completed_at, 'M j, Y g:i a') : null,
                'has_file' => $r->file && is_file(Storage::disk('local')->path(PersonalData::DIR.'/'.basename($r->file))),
                'log' => json_decode((string) $r->log, true) ?: [],
            ]);

        return Inertia::render('Tools/PersonalData', [
            'type' => $type,
            'requests' => $rows,
            'counts' => DB::table('privacy_requests')->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type'),
            'sources' => collect($type === 'export' ? $this->data->exporters() : $this->data->erasers())->map(fn ($x) => $x['label'])->values(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => 'required|in:export,erase',
            'email' => 'required|email|max:191',
            'confirmed' => 'nullable|boolean',
        ]);
        $id = $this->data->create($data['type'], $data['email'], $request->boolean('confirmed'), Account::id());

        return back()->with('success', $request->boolean('confirmed')
            ? 'Request added and marked as confirmed.'
            : 'Request added. A confirmation email was sent to '.$data['email'].'.');
    }

    public function action(Request $request, int $privacyRequest)
    {
        $row = $this->data->find($privacyRequest);
        abort_unless($row, 404);
        $action = (string) $request->input('action');

        switch ($action) {
            case 'resend':
                $this->data->sendConfirmation($row->id);

                return back()->with('success', 'Confirmation email sent again.');
            case 'confirm':
                DB::table('privacy_requests')->where('id', $row->id)->update(['status' => 'confirmed', 'confirmed_at' => now(), 'updated_at' => now()]);
                $this->data->log($row->id, 'Confirmed by '.Account::user()?->name.'.');
                Hook::trigger('privacy:request_confirmed', $this->data->find($row->id));

                return back()->with('success', 'Request marked as confirmed.');
            case 'send':
                abort_unless($row->type === 'export' && $row->status !== 'pending', 422, 'The request must be confirmed first.');
                $this->data->sendExport($row->id);

                return back()->with('success', 'The export link was emailed to '.$row->email.'.');
            case 'erase':
                abort_unless($row->type === 'erase' && $row->status !== 'pending', 422, 'The request must be confirmed first.');
                $report = $this->data->erase($row->id);

                return back()->with('success', "Personal data erased: {$report['removed']} item(s) removed or anonymised, {$report['retained']} kept.");
            case 'complete':
                $this->data->complete($row->id, 'Marked as completed by '.Account::user()?->name.'.');

                return back()->with('success', 'Request marked as completed.');
            case 'delete':
                $this->data->delete($row->id);

                return back()->with('success', 'Request deleted.');
        }

        abort(422, 'Unknown action.');
    }

    /** Admin download: builds a fresh export. */
    public function download(int $privacyRequest)
    {
        $row = $this->data->find($privacyRequest);
        abort_unless($row && $row->type === 'export', 404);
        $path = $this->data->export($row->id);

        return response()->download($path, 'personal-data-'.preg_replace('/[^a-z0-9]+/i', '-', $row->email).'.zip');
    }

    /* Public links from the emails ---------------------------------------------- */

    public function confirm(Request $request, int $privacyRequest)
    {
        abort_unless($request->hasValidSignature(), 403, 'This link has expired or is not valid.');
        $ok = $this->data->confirm($privacyRequest, (string) $request->query('key'));
        $row = $this->data->find($privacyRequest);

        return response($this->page(
            $ok ? 'Thank you' : 'Link not valid',
            $ok
                ? ($row->type === 'export' ? 'Your request is confirmed. We will email you a link to download your data soon.' : 'Your request is confirmed. We will erase your personal data and let you know.')
                : 'This confirmation link is not valid any more. Ask the site owner to send a new one.'
        ), $ok ? 200 : 410);
    }

    public function publicDownload(Request $request, int $privacyRequest)
    {
        abort_unless($request->hasValidSignature(), 403, 'This link has expired. Ask the site owner to send a new one.');
        $row = $this->data->find($privacyRequest);
        abort_unless($row && $row->file, 404);
        $path = Storage::disk('local')->path(PersonalData::DIR.'/'.basename($row->file));
        abort_unless(is_file($path), 410, 'This file has been removed. Ask the site owner to send a new one.');
        $this->data->log($row->id, 'Downloaded by the person.');

        return response()->download($path, 'personal-data.zip');
    }

    protected function page(string $title, string $message): string
    {
        $e = fn ($v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>'.$e($title).' – '.$e(Site::info('title')).'</title>'
            .'<style>body{font:16px/1.6 system-ui,sans-serif;background:#f8fafc;color:#1e293b;display:grid;place-items:center;min-height:100vh;margin:0;padding:1rem}main{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:2rem;max-width:480px;box-shadow:0 1px 3px rgba(0,0,0,.06)}h1{margin-top:0;font-size:1.4rem}a{color:#4f46e5}</style></head>'
            .'<body><main><h1>'.$e($title).'</h1><p>'.$e($message).'</p><p><a href="'.$e(Site::url()).'">'.$e(Site::info('title')).'</a></p></main></body></html>';
    }
}

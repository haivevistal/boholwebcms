<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Form element submissions: validation, storage, email notification, hooks.
 * The form's settings are always read from the saved design, never trusted from the browser.
 */

namespace FlexiBuild;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

final class Forms
{
    public static function submit(Request $r)
    {
        if (! Pro::active()) {
            return response()->json(['ok' => false, 'message' => 'This form is not available right now.'], 403);
        }
        $key = 'flexibuild-form:'.$r->ip();
        $limit = (int) Compat::process('flexibuild:form:rate_limit', 10);
        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return response()->json(['ok' => false, 'message' => 'Too many submissions. Please wait a minute and try again.'], 429);
        }
        RateLimiter::hit($key, 60);

        $sourceKind = $r->input('_flx_kind') === 'template' ? 'template' : 'entry';
        $sourceId = (int) $r->input('_flx_source');
        $nodeId = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $r->input('_flx_node'));
        $doc = $sourceId ? Storage::load($sourceKind, $sourceId) : null;
        $node = $doc ? self::findNode($doc['data'], $nodeId) : null;
        if (! $node || ($node['type'] ?? '') !== 'form') {
            return response()->json(['ok' => false, 'message' => 'This form is no longer available.'], 404);
        }
        $c = (array) ($node['content'] ?? []);

        // Honeypot + minimum fill time.
        if (($c['honeypot'] ?? true) && (trim((string) $r->input('_flx_hp', '')) !== '' || (microtime(true) * 1000 - (float) $r->input('_flx_t', 0)) < 1500)) {
            return response()->json(['ok' => true, 'message' => (string) ($c['successMessage'] ?? 'Thanks!')]);
        }

        $values = [];
        $errors = [];
        foreach ((array) ($c['fields'] ?? []) as $f) {
            $name = self::fieldName($f);
            $type = (string) ($f['type'] ?? 'text');
            if (in_array($type, ['html', 'step'], true)) {
                continue;
            }
            $raw = $r->input($name);
            if ($type === 'checkbox') {
                $val = is_array($raw) ? implode(', ', array_map(fn ($v) => mb_substr((string) $v, 0, 200), $raw)) : ($raw ? (string) $raw : '');
            } else {
                $val = is_scalar($raw) ? trim((string) $raw) : '';
            }
            $val = mb_substr($val, 0, $type === 'textarea' ? 10000 : 1000);
            $label = (string) ($f['label'] ?? $name);
            if (! empty($f['required']) && $val === '') {
                $errors[$name] = ($label ?: 'This field').' is required.';
            } elseif ($val !== '' && $type === 'email' && ! filter_var($val, FILTER_VALIDATE_EMAIL)) {
                $errors[$name] = 'Please enter a valid email address.';
            } elseif ($val !== '' && $type === 'number' && ! is_numeric($val)) {
                $errors[$name] = 'Please enter a number.';
            } elseif ($val !== '' && $type === 'url' && ! preg_match('~^https?://~i', $val)) {
                $errors[$name] = 'Please enter a valid URL.';
            } elseif ($val !== '' && in_array($type, ['select', 'radio'], true)) {
                $opts = self::options($f);
                if ($opts && ! in_array($val, $opts, true)) {
                    $errors[$name] = 'Please choose a valid option.';
                }
            }
            $values[$name] = ['label' => $label ?: $name, 'value' => $val, 'type' => $type];
        }
        $errors = (array) Compat::process('flexibuild:form:validate', $errors, $values, $c, $r);
        if ($errors) {
            return response()->json(['ok' => false, 'message' => (string) ($c['errorMessage'] ?? 'Please check the highlighted fields.'), 'errors' => $errors], 422);
        }

        $formName = (string) ($c['formName'] ?? 'Form');
        $pageUrl = mb_substr((string) $r->headers->get('referer', ''), 0, 500);
        if (($c['store'] ?? true) !== false) {
            Storage::ensureTables();
            DB::table(Storage::SUBMISSIONS)->insert([
                'form_name' => mb_substr($formName, 0, 190), 'node_id' => $nodeId, 'source_kind' => $sourceKind, 'source_id' => $sourceId,
                'page_url' => $pageUrl, 'data' => Storage::encode($values), 'ip' => $r->ip(),
                'user_agent' => mb_substr((string) $r->userAgent(), 0, 500), 'created_at' => now(),
            ]);
        }

        $to = trim((string) ($c['emailTo'] ?? ''));
        if ($to === '' && ($c['email'] ?? true) !== false) {
            $to = Compat::adminEmail();
        }
        if ($to !== '' && ($c['email'] ?? true) !== false) {
            self::mail($to, $c, $values, $formName, $pageUrl);
        }
        Compat::trigger('flexibuild:form:submitted', $values, $c, $formName, $doc, $r);

        $redirect = trim((string) ($c['redirect'] ?? ''));

        return response()->json([
            'ok' => true,
            'message' => (string) ($c['successMessage'] ?? 'Thanks! Your message has been sent.'),
            'redirect' => $redirect !== '' && preg_match('~^(https?://|/)~i', $redirect) ? $redirect : null,
        ]);
    }

    private static function mail(string $to, array $c, array $values, string $formName, string $pageUrl): void
    {
        $subject = trim((string) ($c['emailSubject'] ?? '')) ?: 'New submission: '.$formName;
        $subject = preg_replace_callback('/\{([a-z0-9_-]+)\}/i', fn ($m) => $values[$m[1]]['value'] ?? $m[0], $subject);
        $subject = str_replace(["\r", "\n"], ' ', (string) $subject);
        $lines = [];
        foreach ($values as $v) {
            $lines[] = $v['label'].":\n".$v['value']."\n";
        }
        $body = implode("\n", $lines)."\n—\nSent from ".($pageUrl ?: Compat::homeUrl('/'))." by FlexiBuild";
        $replyTo = null;
        foreach ($values as $v) {
            if ($v['type'] === 'email' && filter_var($v['value'], FILTER_VALIDATE_EMAIL)) {
                $replyTo = $v['value'];
                break;
            }
        }
        $recipients = array_filter(array_map('trim', explode(',', $to)), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL));
        $mail = (array) Compat::process('flexibuild:form:email', compact('recipients', 'subject', 'body', 'replyTo'), $values, $c);
        if (! $mail['recipients']) {
            return;
        }
        try {
            \Illuminate\Support\Facades\Mail::raw($mail['body'], function ($m) use ($mail) {
                $m->to($mail['recipients'])->subject($mail['subject']);
                if ($mail['replyTo']) {
                    $m->replyTo($mail['replyTo']);
                }
            });
        } catch (\Throwable $e) {
            if (function_exists('report')) {
                report($e);
            }
        }
    }

    public static function fieldName(array $f): string
    {
        $n = preg_replace('/[^a-z0-9_-]/', '', strtolower((string) ($f['name'] ?? '')));

        return $n !== '' ? $n : 'field_'.preg_replace('/[^a-z0-9]/i', '', (string) ($f['id'] ?? 'x'));
    }

    private static function options(array $f): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) ($f['options'] ?? '')) ?: []), 'strlen'));
    }

    public static function findNode(array $nodes, string $id): ?array
    {
        foreach ($nodes as $n) {
            if (! is_array($n)) {
                continue;
            }
            if (($n['id'] ?? null) === $id) {
                return $n;
            }
            if (! empty($n['children']) && ($f = self::findNode((array) $n['children'], $id))) {
                return $f;
            }
        }

        return null;
    }
}

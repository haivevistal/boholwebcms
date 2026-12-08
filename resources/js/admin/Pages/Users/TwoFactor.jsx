/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import QRCode from 'qrcode';
import { ShieldCheck, ShieldAlert, Download } from 'lucide-react';
import { Badge, Button, Card, CopyButton, FieldError, Input, Notice } from '../../Components/ui';
import { __, format } from '../../../shared/i18n';

/** Profile → Two-factor authentication; Users → Edit shows its status and a reset button. */
export default function TwoFactor({ state, user }) {
    if (!state) return null;
    const { enabled, required, setup, recovery_codes: codes, codes_left: left, self, can_reset: canReset } = state;

    return (
        <div id="two-factor" className="mt-8 max-w-4xl scroll-mt-20">
            <Card
                title={__('Two-factor authentication')}
                actions={enabled ? <Badge color="green">{__('On')}</Badge> : required ? <Badge color="amber">{__('Required')}</Badge> : <Badge>{__('Off')}</Badge>}
            >
                {!self ? (
                    <Other enabled={enabled} canReset={canReset} user={user} />
                ) : enabled ? (
                    <On codes={codes} left={left} required={required} />
                ) : setup ? (
                    <Setup setup={setup} />
                ) : (
                    <Off required={required} />
                )}
            </Card>
        </div>
    );
}

function Off({ required }) {
    return (
        <div className="flex flex-col gap-4 sm:flex-row sm:items-start">
            <ShieldAlert className="size-8 shrink-0 text-amber-500" aria-hidden="true" />
            <div className="space-y-3 text-sm text-slate-600">
                {required && <Notice type="warning">{__('Your role must use two-factor authentication. Set it up to use the admin.')}</Notice>}
                <p>{__('Protect your account with a code from an authenticator app on your phone — Google Authenticator, Microsoft Authenticator, Authy, 1Password, Bitwarden and others. Even someone who knows your password can’t log in without it.')}</p>
                <Button onClick={() => router.post('/admin/profile/two-factor', {}, { preserveScroll: true })}>{__('Set up two-factor authentication')}</Button>
            </div>
        </div>
    );
}

function Setup({ setup }) {
    const [qr, setQr] = useState(null);
    const form = useForm({ code: '' });
    useEffect(() => {
        QRCode.toString(setup.uri, { type: 'svg', margin: 1, errorCorrectionLevel: 'M' }).then(setQr).catch(() => setQr(null));
    }, [setup.uri]);

    const submit = (e) => {
        e.preventDefault();
        form.post('/admin/profile/two-factor/confirm', { preserveScroll: true });
    };

    return (
        <div className="grid gap-6 md:grid-cols-[13rem_1fr]">
            <div>
                <div className="aspect-square w-52 rounded-lg border border-slate-200 bg-white p-2" aria-label={__('QR code for your authenticator app')} role="img">
                    {qr ? <div className="size-full [&>svg]:size-full" dangerouslySetInnerHTML={{ __html: qr }} /> : <div className="size-full animate-pulse rounded bg-slate-100" />}
                </div>
            </div>
            <div className="space-y-4 text-sm text-slate-600">
                <ol className="list-decimal space-y-2 pl-5">
                    <li>{__('Open your authenticator app and add an account.')}</li>
                    <li>
                        {__('Scan the QR code. Can’t scan? Type this key instead:')}
                        <div className="mt-1 flex items-center gap-2">
                            <code className="select-all rounded bg-slate-100 px-2 py-1 font-mono text-sm tracking-wider text-slate-900">{setup.secret}</code>
                            <CopyButton text={setup.secret.replace(/\s/g, '')} iconOnly message={__('Key copied')} />
                        </div>
                    </li>
                    <li>{__('Type the 6-digit code the app shows.')}</li>
                </ol>
                <form onSubmit={submit} className="flex flex-wrap items-start gap-3">
                    <div>
                        <Input
                            value={form.data.code}
                            onChange={(e) => form.setData('code', e.target.value)}
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            placeholder="123456"
                            maxLength={7}
                            className="w-36 text-center font-mono text-lg tracking-[0.3em]"
                            aria-label={__('Code from the app')}
                            error={form.errors.code}
                            autoFocus
                        />
                        <FieldError message={form.errors.code} />
                    </div>
                    <Button type="submit" loading={form.processing} disabled={form.data.code.replace(/\D/g, '').length !== 6}>
                        {__('Turn on')}
                    </Button>
                    <Button variant="ghost" onClick={() => router.post('/admin/profile/two-factor/cancel', {}, { preserveScroll: true })}>
                        {__('Cancel')}
                    </Button>
                </form>
            </div>
        </div>
    );
}

function On({ codes, left, required }) {
    const [action, setAction] = useState(null); // 'codes' | 'disable'
    const form = useForm({ password: '' });
    const submit = (e) => {
        e.preventDefault();
        form.post(action === 'codes' ? '/admin/profile/two-factor/recovery-codes' : '/admin/profile/two-factor/disable', {
            preserveScroll: true,
            onSuccess: () => {
                setAction(null);
                form.reset();
            },
        });
    };

    return (
        <div className="space-y-4 text-sm text-slate-600">
            <div className="flex items-start gap-3">
                <ShieldCheck className="size-8 shrink-0 text-emerald-600" aria-hidden="true" />
                <p>
                    {__('When you log in you’ll be asked for the code from your authenticator app.')}{' '}
                    {left !== null && (left > 0 ? format(__('Recovery codes left: %s.'), left) : <strong className="text-amber-700">{__('You have no recovery codes left — make new ones.')}</strong>)}
                </p>
            </div>
            {codes && <RecoveryCodes codes={codes} />}
            {action ? (
                <form onSubmit={submit} className="flex flex-wrap items-start gap-3 rounded-lg bg-slate-50 p-3">
                    <div>
                        <Input type="password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} placeholder={__('Your password')} autoComplete="current-password" aria-label={__('Your password')} error={form.errors.password} autoFocus />
                        <FieldError message={form.errors.password} />
                    </div>
                    <Button type="submit" variant={action === 'disable' ? 'danger' : 'primary'} loading={form.processing}>
                        {action === 'codes' ? __('Make new codes') : __('Turn off')}
                    </Button>
                    <Button variant="ghost" onClick={() => setAction(null)}>{__('Cancel')}</Button>
                </form>
            ) : (
                <div className="flex flex-wrap gap-2">
                    <Button variant="secondary" onClick={() => setAction('codes')}>{__('New recovery codes')}</Button>
                    {!required && <Button variant="danger-ghost" onClick={() => setAction('disable')}>{__('Turn off')}</Button>}
                </div>
            )}
        </div>
    );
}

function RecoveryCodes({ codes }) {
    const text = codes.join('\n');
    const download = () => {
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([`${__('Recovery codes')} — ${window.location.host}\n\n${text}\n`], { type: 'text/plain' }));
        a.download = `recovery-codes-${window.location.host}.txt`;
        a.click();
        URL.revokeObjectURL(a.href);
    };
    return (
        <Notice type="warning">
            <p className="font-medium text-slate-900">{__('Save these recovery codes now — they won’t be shown again.')}</p>
            <p className="mt-1">{__('If you lose your phone, each code logs you in once instead of the app code.')}</p>
            <ul className="my-3 grid max-w-md grid-cols-2 gap-x-6 gap-y-1 rounded bg-white p-3 font-mono text-sm text-slate-900">
                {codes.map((c) => <li key={c} className="select-all">{c}</li>)}
            </ul>
            <div className="flex gap-2">
                <CopyButton text={text} message={__('Recovery codes copied')} />
                <Button size="sm" variant="secondary" icon={Download} onClick={download}>{__('Download')}</Button>
            </div>
        </Notice>
    );
}

function Other({ enabled, canReset, user }) {
    return (
        <div className="space-y-3 text-sm text-slate-600">
            <p>{enabled ? format(__('%s logs in with a code from an authenticator app.'), user.name) : format(__('%s hasn’t turned on two-factor authentication.'), user.name)}</p>
            {enabled && canReset && (
                <Button
                    variant="danger-ghost"
                    onClick={() =>
                        window.confirm(__('Reset two-factor authentication for this user? Do this only if they lost their phone and their recovery codes. They log in with just their password until they set it up again.')) &&
                        router.post(`/admin/users/${user.id}/two-factor/reset`, {}, { preserveScroll: true })
                    }
                >
                    {__('Reset two-factor authentication')}
                </Button>
            )}
        </div>
    );
}

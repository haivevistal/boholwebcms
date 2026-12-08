/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import AuthShell from './AuthShell';
import { Button, FieldError, Input, Label } from '../../Components/ui';
import { __ } from '../../../shared/i18n';

/** Log in, step 2: the code from the authenticator app, or a recovery code. */
export default function TwoFactorChallenge() {
    const [recovery, setRecovery] = useState(false);
    const form = useForm({ code: '' });

    const submit = (e) => {
        e.preventDefault();
        form.post('/login/two-factor', { onError: () => form.reset('code') });
    };

    const toggle = () => {
        setRecovery(!recovery);
        form.reset('code');
        form.clearErrors();
    };

    return (
        <AuthShell
            title={__('Two-factor authentication')}
            footer={
                <a href="/login" className="text-slate-500 hover:underline">
                    {__('← Back to log in')}
                </a>
            }
        >
            <p className="mb-4 text-sm text-slate-600">
                {recovery ? __('Type one of the recovery codes you saved when you set up two-factor authentication.') : __('Open your authenticator app and type the 6-digit code for this site.')}
            </p>
            <form onSubmit={submit} className="space-y-4">
                <div>
                    <Label htmlFor="code">{recovery ? __('Recovery code') : __('Code')}</Label>
                    <Input
                        id="code"
                        key={recovery ? 'r' : 'c'}
                        autoFocus
                        value={form.data.code}
                        onChange={(e) => form.setData('code', e.target.value)}
                        inputMode={recovery ? 'text' : 'numeric'}
                        autoComplete={recovery ? 'off' : 'one-time-code'}
                        placeholder={recovery ? 'abcde-12345' : '123456'}
                        maxLength={recovery ? 20 : 7}
                        className={recovery ? 'font-mono' : 'text-center font-mono text-lg tracking-[0.35em]'}
                        error={form.errors.code}
                    />
                    <FieldError message={form.errors.code} />
                </div>
                <div className="flex items-center justify-between gap-3">
                    <button type="button" onClick={toggle} className="text-sm text-brand-600 hover:underline">
                        {recovery ? __('Use the app code') : __('Use a recovery code')}
                    </button>
                    <Button type="submit" loading={form.processing} disabled={!form.data.code.trim()}>
                        {__('Log In')}
                    </Button>
                </div>
            </form>
        </AuthShell>
    );
}

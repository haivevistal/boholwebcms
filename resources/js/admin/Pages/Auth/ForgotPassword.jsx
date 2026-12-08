/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { useForm } from '@inertiajs/react';
import AuthShell from './AuthShell';
import { Button, FieldError, Input, Label } from '../../Components/ui';
import { __ } from '../../../shared/i18n';

export default function ForgotPassword({ status }) {
    const form = useForm({ login: '' });

    return (
        <AuthShell
            title={__("Lost Password")}
            footer={
                <a href="/login" className="text-brand-600 hover:underline">
                    {__("← Back to log in")}
                </a>
            }
        >
            {status ? (
                <p className="rounded bg-emerald-50 px-3 py-3 text-sm text-emerald-800">{status}</p>
            ) : (
                <p className="mb-4 text-sm text-slate-600">{__("Enter your username or email address. You will receive an email with a link to create a new password.")}</p>
            )}
            {!status && (
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/forgot-password');
                    }}
                    className="space-y-4"
                >
                    <div>
                        <Label htmlFor="login">{__("Username or email")}</Label>
                        <Input id="login" autoFocus autoComplete="username" value={form.data.login} onChange={(e) => form.setData('login', e.target.value)} error={form.errors.login} />
                        <FieldError message={form.errors.login} />
                    </div>
                    <Button type="submit" className="w-full" loading={form.processing}>
                        {__("Get New Password")}
                    </Button>
                </form>
            )}
        </AuthShell>
    );
}

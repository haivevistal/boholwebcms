/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Eye, EyeOff, RefreshCw } from 'lucide-react';
import AuthShell from './AuthShell';
import { Button, cx, FieldError, Input, Label } from '../../Components/ui';
import { __ } from '../../../shared/i18n';

export default function ResetPassword({ token, email }) {
    const initial = useMemo(generatePassword, []);
    const form = useForm({ token, email, password: initial, password_confirmation: initial });
    const [show, setShow] = useState(true);
    const strength = passwordStrength(form.data.password);

    const setPassword = (value) => form.setData((d) => ({ ...d, password: value, password_confirmation: value }));

    return (
        <AuthShell
            title={__("Reset Password")}
            footer={
                <a href="/login" className="text-brand-600 hover:underline">
                    {__("← Back to log in")}
                </a>
            }
        >
            <p className="mb-4 text-sm text-slate-600">{__("Enter a new password below, or use the suggested one.")}</p>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post('/reset-password', { onFinish: () => form.reset('password_confirmation') });
                }}
                className="space-y-4"
            >
                <div>
                    <Label htmlFor="email">{__("Email")}</Label>
                    <Input id="email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} autoComplete="username" />
                    <FieldError message={form.errors.email} />
                </div>
                <div>
                    <Label htmlFor="password">{__("New password")}</Label>
                    <div className="flex gap-2">
                        <div className="relative flex-1">
                            <Input id="password" type={show ? 'text' : 'password'} value={form.data.password} onChange={(e) => setPassword(e.target.value)} className="pr-10 font-mono" autoComplete="new-password" />
                            <button type="button" onClick={() => setShow((s) => !s)} className="absolute inset-y-0 right-0 px-3 text-slate-400 hover:text-slate-600" aria-label={__("Show password")}>
                                {show ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                            </button>
                        </div>
                        <Button variant="secondary" onClick={() => setPassword(generatePassword())} aria-label={__("Generate password")}>
                            <RefreshCw className="size-4" />
                        </Button>
                    </div>
                    <div className="mt-2 flex items-center gap-2">
                        <div className="flex h-1.5 flex-1 gap-1">
                            {[0, 1, 2, 3].map((i) => (
                                <span key={i} className={cx('flex-1 rounded-full', i < strength.score ? strength.color : 'bg-slate-200')} />
                            ))}
                        </div>
                        <span className="w-20 text-right text-xs text-slate-600">{strength.label}</span>
                    </div>
                    <FieldError message={form.errors.password || form.errors.token} />
                </div>
                <Button type="submit" className="w-full" loading={form.processing}>
                    {__("Save Password")}
                </Button>
            </form>
        </AuthShell>
    );
}

function generatePassword() {
    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#%^&*';
    const bytes = crypto.getRandomValues(new Uint32Array(18));
    return Array.from(bytes, (b) => chars[b % chars.length]).join('');
}

function passwordStrength(p) {
    let score = 0;
    if (p.length >= 8) score++;
    if (p.length >= 12) score++;
    if (/[A-Z]/.test(p) && /[a-z]/.test(p) && /\d/.test(p)) score++;
    if (/[^A-Za-z0-9]/.test(p) && p.length >= 10) score++;
    return [
        { score: 0, label: __("Too short"), color: 'bg-red-500' },
        { score: 1, label: __("Weak"), color: 'bg-red-500' },
        { score: 2, label: __("Medium"), color: 'bg-amber-500' },
        { score: 3, label: __("Strong"), color: 'bg-emerald-500' },
        { score: 4, label: __("Very strong"), color: 'bg-emerald-600' },
    ][score];
}

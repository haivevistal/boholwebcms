/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import axios from 'axios';
import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AdminLayout from '../../Layouts/AdminLayout';
import FieldRenderer from '../../Components/FieldRenderer';
import TwoFactor from './TwoFactor';
import { Badge, Button, Card, FormRow, Input, Notice, PageHeader, Select, Textarea } from '../../Components/ui';
import { __, format } from '../../../shared/i18n';

export default function UserEdit({ user, roles, defaultRole, extraFields = [], mode, canChangeRole, apiKeys = null, twoFactor = null, sessions = null }) {
    const isCreate = mode === 'create';
    const { auth } = usePage().props;
    const form = useForm({
        username: user?.username || '',
        email: user?.email || '',
        first_name: user?.first_name || '',
        last_name: user?.last_name || '',
        name: user?.name || '',
        website: user?.website || '',
        bio: user?.bio || '',
        role: user?.role || defaultRole || 'subscriber',
        password: '',
        password_confirmation: '',
        current_password: '',
        meta: Object.fromEntries(extraFields.map((f) => [f.name, f.value ?? ''])),
    });

    const submit = (e) => {
        e.preventDefault();
        if (isCreate) form.post('/admin/users');
        else if (mode === 'profile') form.put('/admin/profile', { preserveScroll: true, onSuccess: () => form.reset('password', 'password_confirmation', 'current_password') });
        else form.put(`/admin/users/${user.id}`, { preserveScroll: true, onSuccess: () => form.reset('password', 'password_confirmation') });
    };

    const title = isCreate ? 'Add User' : mode === 'profile' ? 'Profile' : `Edit User ${user.username}`;
    const nameChoices = [...new Set([user?.username, form.data.first_name, form.data.last_name, `${form.data.first_name} ${form.data.last_name}`.trim(), form.data.name].filter(Boolean))];

    return (
        <AdminLayout title={title}>
            <PageHeader title={title} description={isCreate ? 'Create an account for a new team member, author or customer.' : null} />
            {!isCreate && mode !== 'profile' && user?.email_unconfirmed && (
                <Notice type="warning" className="mb-6 max-w-4xl">
                    <div className="flex flex-wrap items-center gap-3">
                        <span>{__('This account hasn’t confirmed its email yet, so it can’t log in.')}</span>
                        <Button type="button" size="sm" onClick={() => router.post(`/admin/users/${user.id}/confirm-email`, {}, { preserveScroll: true })}>{__('Confirm now')}</Button>
                        <Button type="button" size="sm" variant="secondary" onClick={() => router.post(`/admin/users/${user.id}/confirm-email`, { action: 'resend' }, { preserveScroll: true })}>{__('Send the link again')}</Button>
                    </div>
                </Notice>
            )}
            <form onSubmit={submit} className="max-w-4xl space-y-6">
                <Card title={__("Name")}>
                    {isCreate ? (
                        <FormRow label={__("Username (required)")} error={form.errors.username}>
                            <Input value={form.data.username} onChange={(e) => form.setData('username', e.target.value)} className="max-w-md" />
                        </FormRow>
                    ) : (
                        <FormRow label={__("Username")} description={__("The username stays the same once the account exists.")}>
                            <div className="flex items-center gap-3">
                                {user.avatar && <img src={user.avatar} alt="" className="size-12 rounded-full" />}
                                <Input value={user.username} disabled className="max-w-xs" />
                            </div>
                        </FormRow>
                    )}
                    {!isCreate && (
                        <FormRow label={__("Role")}>
                            {canChangeRole ? (
                                <Select value={form.data.role} onChange={(e) => form.setData('role', e.target.value)} options={roles.map((r) => ({ value: r.slug, label: r.name }))} className="max-w-xs" />
                            ) : (
                                <span className="text-sm text-slate-700">{roles.find((r) => r.slug === user.role)?.name || user.role}</span>
                            )}
                        </FormRow>
                    )}
                    <FormRow label={__("First Name")}>
                        <Input value={form.data.first_name} onChange={(e) => form.setData('first_name', e.target.value)} className="max-w-md" />
                    </FormRow>
                    <FormRow label={__("Last Name")}>
                        <Input value={form.data.last_name} onChange={(e) => form.setData('last_name', e.target.value)} className="max-w-md" />
                    </FormRow>
                    {!isCreate && (
                        <FormRow label={__("Name shown on the site")} error={form.errors.name}>
                            <Select value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} options={nameChoices.map((n) => ({ value: n, label: n }))} className="max-w-md" />
                        </FormRow>
                    )}
                </Card>

                <Card title={__("Contact Info")}>
                    <FormRow label={__("Email (required)")} error={form.errors.email}>
                        <Input type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} className="max-w-md" />
                    </FormRow>
                    <FormRow label={__("Website")} error={form.errors.website}>
                        <Input type="url" value={form.data.website} onChange={(e) => form.setData('website', e.target.value)} className="max-w-md" placeholder="https://" />
                    </FormRow>
                </Card>

                {!isCreate && (
                    <Card title={__("About the user")}>
                        <FormRow label={__("Biographical Info")} description={__("A short bio. Templates may show it next to your entries.")}>
                            <Textarea value={form.data.bio} onChange={(e) => form.setData('bio', e.target.value)} rows={4} />
                        </FormRow>
                    </Card>
                )}

                {extraFields.length > 0 && (
                    <Card title={__("Additional Information")}>
                        {extraFields.map((f) => (
                            <FormRow key={f.name} label={f.label} description={f.description}>
                                <FieldRenderer field={f} value={form.data.meta[f.name]} onChange={(v) => form.setData('meta', { ...form.data.meta, [f.name]: v })} />
                            </FormRow>
                        ))}
                    </Card>
                )}

                <Card title={isCreate ? 'Account' : 'Account Management'}>
                    <FormRow label={isCreate ? 'Password (required)' : 'New Password'} error={form.errors.password} description={isCreate ? null : 'Leave blank to keep the current password.'}>
                        <div className="flex max-w-md gap-2">
                            <Input type="text" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} autoComplete="new-password" className="font-mono" />
                            <Button variant="secondary" onClick={() => {
                                const p = generatePassword();
                                form.setData((d) => ({ ...d, password: p, password_confirmation: p }));
                            }}>
                                {__("Generate")}
                            </Button>
                        </div>
                    </FormRow>
                    {!isCreate && (
                        <FormRow label={__("Repeat New Password")}>
                            <Input type="text" value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} className="max-w-md font-mono" autoComplete="new-password" />
                        </FormRow>
                    )}
                    {(mode === 'profile' || user?.id === auth?.user?.id) && !isCreate && (form.data.password || form.data.email !== (user?.email || '') || form.errors.current_password) && (
                        <FormRow label={__("Current Password")} error={form.errors.current_password} description={__("Needed to change your email address or password.")}>
                            <Input type="password" value={form.data.current_password} onChange={(e) => form.setData('current_password', e.target.value)} className="max-w-md" autoComplete="current-password" />
                        </FormRow>
                    )}
                    {isCreate && (
                        <FormRow label={__("Role")} error={form.errors.role}>
                            <Select value={form.data.role} onChange={(e) => form.setData('role', e.target.value)} options={roles.map((r) => ({ value: r.slug, label: r.name }))} className="max-w-xs" />
                        </FormRow>
                    )}
                </Card>

                <Button type="submit" loading={form.processing}>
                    {isCreate ? __('Add User') : mode === 'profile' ? __('Update Profile') : __('Update User')}
                </Button>
            </form>
            {!isCreate && twoFactor && <TwoFactor state={twoFactor} user={user} />}
            {!isCreate && sessions && <Sessions user={user} items={sessions} own={mode === 'profile'} />}
            {!isCreate && apiKeys && <ApiKeys user={user} items={apiKeys} />}
        </AdminLayout>
    );
}

function generatePassword() {
    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%^&*';
    const bytes = crypto.getRandomValues(new Uint32Array(20));
    return Array.from(bytes, (b) => chars[b % chars.length]).join('');
}

/** Profile → API Keys: keys for apps and scripts (REST API). */
function ApiKeys({ user, items }) {
    const [name, setName] = useState('');
    const [access, setAccess] = useState('full');
    const [created, setCreated] = useState(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);

    const create = async (e) => {
        e.preventDefault();
        setBusy(true);
        setError(null);
        try {
            const { data } = await axios.post(`/admin/users/${user.id}/api-keys`, { name, access }, { headers: { Accept: 'application/json' } });
            setCreated(data);
            setName('');
            router.reload({ only: ['apiKeys'], preserveScroll: true });
        } catch (err) {
            setError(err.response?.data?.message || err.message);
        } finally {
            setBusy(false);
        }
    };

    return (
        <div id="api-keys" className="mt-8 max-w-4xl">
            <Card title={__('API Keys')}>
                <p className="mb-4 text-sm text-slate-600">
                    {__('API keys let apps, scripts and other sites use the REST API (/api/v1) as you, without your real password. Each one can be revoked at any time.')}
                </p>
                {created && (
                    <Notice type="success" className="mb-4">
                        <p className="font-medium">{format(__('New password for %s:'), created.item.name)}</p>
                        <p className="my-2 select-all break-all rounded bg-white px-3 py-2 font-mono text-sm text-slate-900">{created.password}</p>
                        <p className="text-xs">{__('Copy it now — it won’t be shown again. Send it as “Authorization: Bearer <password>”, or with HTTP Basic auth and your username:')} <code>{created.username}</code></p>
                    </Notice>
                )}
                {error && <Notice type="error" className="mb-4">{error}</Notice>}
                <form onSubmit={create} className="flex flex-wrap items-end gap-3">
                    <div className="min-w-56 flex-1">
                        <label htmlFor="api-key-name" className="mb-1 block text-sm font-medium text-slate-700">{__('New API Key Name')}</label>
                        <Input id="api-key-name" value={name} onChange={(e) => setName(e.target.value)} placeholder={__('e.g. Mobile app')} required maxLength={100} />
                    </div>
                    <div>
                        <label htmlFor="api-key-access" className="mb-1 block text-sm font-medium text-slate-700">{__('Access')}</label>
                        <Select id="api-key-access" value={access} onChange={(e) => setAccess(e.target.value)} options={[{ value: 'full', label: __('Read and write') }, { value: 'read', label: __('Read only') }]} />
                    </div>
                    <Button type="submit" variant="secondary" loading={busy} disabled={!name.trim()}>
                        {__('Add API Key')}
                    </Button>
                </form>
                {items.length > 0 && (
                    <div className="mt-6 overflow-x-auto">
                        <table className="w-full text-sm">
                            <caption className="sr-only">{__('API Keys')}</caption>
                            <thead className="border-b border-slate-200 text-left text-slate-600">
                                <tr>
                                    <th scope="col" className="py-2 pr-3 font-medium">{__('Name')}</th>
                                    <th scope="col" className="py-2 pr-3 font-medium">{__('Access')}</th>
                                    <th scope="col" className="py-2 pr-3 font-medium">{__('Created')}</th>
                                    <th scope="col" className="py-2 pr-3 font-medium">{__('Last Used')}</th>
                                    <th scope="col" className="py-2 pr-3 font-medium">{__('Last IP')}</th>
                                    <th scope="col" className="py-2"><span className="sr-only">{__('Actions')}</span></th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {items.map((k) => (
                                    <tr key={k.id}>
                                        <td className="py-2 pr-3 font-medium text-slate-900">{k.name}</td>
                                        <td className="py-2 pr-3">{k.access === 'read' ? <Badge>{__('Read only')}</Badge> : <Badge color="brand">{__('Read and write')}</Badge>}</td>
                                        <td className="py-2 pr-3 text-slate-600">{k.created_at ? new Date(k.created_at).toLocaleDateString() : '—'}</td>
                                        <td className="py-2 pr-3 text-slate-600">{k.last_used_at ? new Date(k.last_used_at).toLocaleString() : '—'}</td>
                                        <td className="py-2 pr-3 text-slate-600">{k.last_ip || '—'}</td>
                                        <td className="py-2 text-right">
                                            <Button
                                                size="sm"
                                                variant="danger-ghost"
                                                onClick={() => window.confirm(__('Revoke this API key? Apps using it will stop working.')) && router.delete(`/admin/users/${user.id}/api-keys/${k.id}`, { preserveScroll: true })}
                                            >
                                                {__('Revoke')}
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Card>
        </div>
    );
}

/** Where this account is signed in (2.18.0), with log out for one session or all the others. */
function Sessions({ user, items, own }) {
    const post = (data, message) => (!message || window.confirm(message)) && router.post(`/admin/users/${user.id}/sessions/logout`, data, { preserveScroll: true });
    const others = items.filter((s) => !s.current);
    return (
        <Card className="mt-6 max-w-3xl" title={__('Sessions')}>
            <p className="mb-3 text-sm text-slate-600">
                {own ? __('Where you are signed in. Log out anything you don’t recognise, then change your password.') : __('Where this person is signed in.')}
            </p>
            {items.length ? (
                <ul className="divide-y divide-slate-100 rounded-md border border-slate-200">
                    {items.map((s) => (
                        <li key={s.id} className="flex flex-wrap items-center justify-between gap-3 px-3 py-2.5 text-sm">
                            <div>
                                <div className="font-medium text-slate-800">
                                    {s.device} {s.current && <Badge color="green">{__('This device')}</Badge>}
                                </div>
                                <div className="text-xs text-slate-500">
                                    {s.ip || __('Unknown IP')} · {__('last active')} {s.last_active} · {__('signed in')} {s.signed_in}
                                </div>
                            </div>
                            {!s.current && (
                                <Button size="sm" variant="secondary" onClick={() => post({ session: s.id })}>
                                    {__('Log out')}
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="text-sm text-slate-500">{__('No active sessions.')}</p>
            )}
            {(own ? others.length > 0 : items.length > 0) && (
                <Button className="mt-3" variant="danger" size="sm" onClick={() => post({}, own ? __('Log out of every other device and browser?') : __('Log this person out everywhere?'))}>
                    {own ? __('Log out everywhere else') : __('Log out everywhere')}
                </Button>
            )}
        </Card>
    );
}

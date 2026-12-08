/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Tags } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import FieldRenderer from '../../Components/FieldRenderer';
import { Badge, Button, Card, EmptyState, FieldError, Input, Label, Modal, SearchBox, Select, Textarea } from '../../Components/ui';
import { __ } from '../../../shared/i18n';

export default function TermsIndex({ taxonomy, terms, parents, entryType, defaultTermId, filters, extraFields = [], mediaPreviews = {} }) {
    const base = `/admin/terms/${taxonomy.name}`;
    const [selected, setSelected] = useState([]);
    const [editing, setEditing] = useState(null);
    const emptyMeta = () => Object.fromEntries(extraFields.map((f) => [f.name, f.default ?? '']));
    const form = useForm({ name: '', slug: '', parent_id: '', description: '', meta: emptyMeta() });

    const parentOptions = (excludeId) => [{ value: '', label: __("None") }, ...flatten(parents, null, 0, excludeId)];

    return (
        <AdminLayout title={taxonomy.label} viewOptions={{ screen: `terms-${taxonomy.name}` }}>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold tracking-tight">{taxonomy.label}</h1>
                <SearchBox value={filters.s} onSearch={(s) => router.get(base, { s, entry_type: entryType?.name }, { preserveState: true })} placeholder={taxonomy.labels.search} />
            </div>

            <div className="grid gap-6 lg:grid-cols-[340px_1fr]">
                <Card title={taxonomy.labels.add_title}>
                    <form
                        className="space-y-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.transform((d) => ({ ...d, parent_id: d.parent_id || null }));
                            form.post(base, { preserveScroll: true, onSuccess: () => { form.reset(); form.setData('meta', emptyMeta()); } });
                        }}
                    >
                        <div>
                            <Label>{__("Name")}</Label>
                            <Input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
                            <FieldError message={form.errors.name} />
                            <p className="mt-1 text-xs text-slate-500">{__("Shown on the site wherever this term appears.")}</p>
                        </div>
                        <div>
                            <Label>{__("Slug")}</Label>
                            <Input value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value)} />
                            <p className="mt-1 text-xs text-slate-500">{__("The URL-friendly version of the name.")}</p>
                        </div>
                        {taxonomy.hierarchical && (
                            <div>
                                <Label>{__("Parent")} {taxonomy.labels.singular}</Label>
                                <Select value={form.data.parent_id} onChange={(e) => form.setData('parent_id', e.target.value)} options={parentOptions()} />
                            </div>
                        )}
                        <div>
                            <Label>{__("Description")}</Label>
                            <Textarea value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} rows={3} />
                        </div>
                        <TermFieldList fields={extraFields} form={form} previews={mediaPreviews} />
                        <Button type="submit" loading={form.processing}>
                            {taxonomy.labels.add_title}
                        </Button>
                    </form>
                </Card>

                <div>
                    <div className="mb-3 flex items-center gap-2">
                        <Button
                            variant="secondary"
                            size="sm"
                            disabled={!selected.length}
                            onClick={() => window.confirm(__("Delete the selected items?")) && router.post(`${base}/bulk`, { action: 'delete', ids: selected }, { preserveScroll: true, onSuccess: () => setSelected([]) })}
                        >
                            {__("Delete selected")}
                        </Button>
                        <span className="text-sm text-slate-500">{terms.length} items</span>
                    </div>
                    <Card bodyClassName="p-0">
                        <div className="overflow-x-auto">
<table className="cms-list w-full text-sm" data-view-columns="">
                            <thead className="border-b border-slate-200 bg-slate-50 text-left text-slate-600">
                                <tr>
                                    <th className="w-10 px-4 py-2.5">
                                        <input type="checkbox" className="rounded border-slate-300" checked={terms.length > 0 && selected.length === terms.length} onChange={(e) => setSelected(e.target.checked ? terms.map((t) => t.id) : [])} />
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">{__("Name")}</th>
                                    <th className="px-3 py-2.5 font-medium">{__("Description")}</th>
                                    <th className="px-3 py-2.5 font-medium">{__("Slug")}</th>
                                    <th className="px-3 py-2.5 text-right font-medium">{__("Count")}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {terms.map((term) => (
                                    <tr key={term.id} className="group hover:bg-slate-50/70">
                                        <td className="px-4 py-3 align-top">
                                            {term.id !== defaultTermId && (
                                                <input
                                                    type="checkbox"
                                                    className="rounded border-slate-300"
                                                    checked={selected.includes(term.id)}
                                                    onChange={(e) => setSelected((s) => (e.target.checked ? [...s, term.id] : s.filter((x) => x !== term.id)))}
                                                />
                                            )}
                                        </td>
                                        <td className="px-3 py-3 align-top">
                                            <button type="button" className="font-semibold text-brand-700 hover:underline" onClick={() => setEditing(term)}>
                                                {'— '.repeat(term.depth)}
                                                {term.name}
                                            </button>
                                            {term.id === defaultTermId && <Badge className="ml-2">{__("Default")}</Badge>}
                                            <div className="mt-1 flex gap-2 text-xs md:opacity-0 md:group-hover:opacity-100">
                                                <button className="text-brand-600 hover:underline" onClick={() => setEditing(term)}>
                                                    {__("Edit")}
                                                </button>
                                                {term.id !== defaultTermId && (
                                                    <>
                                                        <span className="text-slate-300">|</span>
                                                        <button className="text-red-600 hover:underline" onClick={() => window.confirm(`Delete “${term.name}”?`) && router.delete(`${base}/${term.id}`, { preserveScroll: true })}>
                                                            {__("Delete")}
                                                        </button>
                                                    </>
                                                )}
                                                <span className="text-slate-300">|</span>
                                                <a href={term.link} target="_blank" rel="noreferrer" className="text-brand-600 hover:underline">
                                                    {__("View")}
                                                </a>
                                            </div>
                                        </td>
                                        <td className="px-3 py-3 align-top text-slate-600">{term.description || <span className="text-slate-400">—</span>}</td>
                                        <td className="px-3 py-3 align-top font-mono text-xs text-slate-600">{term.slug}</td>
                                        <td className="px-3 py-3 text-right align-top">
                                            {entryType ? (
                                                <Link href={`/admin/content/${entryType.name}?term=${term.id}`} className="text-brand-600 hover:underline">
                                                    {term.count}
                                                </Link>
                                            ) : (
                                                term.count
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        </div>
                        {!terms.length && <EmptyState icon={Tags} title={taxonomy.labels.empty} />}
                    </Card>
                </div>
            </div>

            {editing && <EditTerm term={editing} taxonomy={taxonomy} base={base} parentOptions={parentOptions(editing.id)} fields={extraFields} previews={mediaPreviews} onClose={() => setEditing(null)} />}
        </AdminLayout>
    );
}

function EditTerm({ term, taxonomy, base, parentOptions, fields = [], previews = {}, onClose }) {
    const form = useForm({
        name: term.name,
        slug: term.slug,
        parent_id: term.parent_id || '',
        description: term.description || '',
        meta: Object.fromEntries(fields.map((f) => [f.name, term.field_values?.[f.name] ?? f.default ?? ''])),
    });
    const submit = () => {
        form.transform((d) => ({ ...d, parent_id: d.parent_id || null }));
        form.put(`${base}/${term.id}`, { preserveScroll: true, onSuccess: onClose });
    };
    return (
        <Modal
            open
            onClose={onClose}
            title={taxonomy.labels.edit_title}
            size={fields.length ? 'md' : 'sm'}
            footer={
                <>
                    <Button variant="secondary" onClick={onClose}>
                        {__("Cancel")}
                    </Button>
                    <Button onClick={submit} loading={form.processing}>
                        {__("Update")}
                    </Button>
                </>
            }
        >
            <div className="space-y-4">
                <div>
                    <Label>{__("Name")}</Label>
                    <Input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    <FieldError message={form.errors.name} />
                </div>
                <div>
                    <Label>{__("Slug")}</Label>
                    <Input value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value)} />
                </div>
                {taxonomy.hierarchical && (
                    <div>
                        <Label>{__("Parent")}</Label>
                        <Select value={form.data.parent_id} onChange={(e) => form.setData('parent_id', e.target.value)} options={parentOptions} />
                    </div>
                )}
                <div>
                    <Label>{__("Description")}</Label>
                    <Textarea value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                </div>
                <TermFieldList fields={fields} form={form} previews={previews} />
            </div>
        </Modal>
    );
}

/** Extra fields added by extensions (admin:term_fields), saved as the term's meta. */
function TermFieldList({ fields, form, previews }) {
    if (!fields.length) return null;
    return (
        <div className="space-y-4 border-t border-slate-200 pt-4" data-term-fields>
            {fields.map((f) => (
                <div key={f.name}>
                    {f.label && f.type !== 'checkbox' && <Label>{f.label}</Label>}
                    <FieldRenderer
                        field={f.type === 'checkbox' ? { ...f, description_inline: f.label } : f}
                        value={form.data.meta?.[f.name]}
                        context={{ mediaPreviews: previews }}
                        onChange={(v) => form.setData('meta', { ...form.data.meta, [f.name]: v })}
                        error={form.errors[`meta.${f.name}`]}
                    />
                    <FieldError message={form.errors[`meta.${f.name}`]} />
                    {f.description && f.type !== 'checkbox' && <p className="mt-1 text-xs text-slate-500">{f.description}</p>}
                </div>
            ))}
        </div>
    );
}

function flatten(items, parent, depth, excludeId) {
    return items
        .filter((t) => (t.parent_id ?? null) === parent && t.id !== excludeId)
        .flatMap((t) => [{ value: t.id, label: `${'— '.repeat(depth)}${t.name}` }, ...flatten(items, t.id, depth + 1, excludeId)]);
}

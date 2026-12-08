/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Link, router } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { FileText, Lock, MessageSquare } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Badge, Button, Card, EmptyState, Input, Pagination, SearchBox, Select, StatusTabs, Textarea } from '../../Components/ui';
import HtmlContent from '../../../shared/HtmlContent';
import ViewOptions from '../../Components/ViewOptions';
import { __ } from '../../../shared/i18n';

const STATUS_BADGE = { draft: ['Draft', 'slate'], pending: ['Pending', 'amber'], private: ['Private', 'blue'], future: ['Scheduled', 'brand'], trash: ['Trash', 'red'] };

export default function EntriesIndex({ entryType, entries, columns: allColumns, screen = {}, statusTabs, filters, months, filterTerms, filterTaxonomy, bulkActions, quickEdit, can }) {
    const base = `/admin/content/${entryType.name}`;
    const [hiddenColumns, setHiddenColumns] = useState(screen.hidden || []);
    // View Options: the checkbox and title columns are always shown.
    const columns = useMemo(() => Object.fromEntries(Object.entries(allColumns).filter(([key]) => key === 'cb' || key === 'title' || !hiddenColumns.includes(key))), [allColumns, hiddenColumns]);
    const toggleable = Object.entries(allColumns)
        .filter(([key]) => key !== 'cb' && key !== 'title')
        .map(([key, label]) => ({ id: key, label: key === 'comments' ? 'Comments' : key === 'thumbnail' ? 'Image' : String(label).replace(/<[^>]+>/g, '') || key }));
    const [selected, setSelected] = useState([]);
    const [bulk, setBulk] = useState('');
    const [month, setMonth] = useState(filters.m || '');
    const [term, setTerm] = useState(filters.term || '');
    const [quickId, setQuickId] = useState(null);
    const [bulkEditing, setBulkEditing] = useState(false);

    const visit = (params) => router.get(base, { ...filters, ...params }, { preserveState: true, preserveScroll: true });

    // Indent hierarchical items (pages) under their parent when listed together.
    const rows = useMemo(() => {
        if (!entryType.hierarchical || filters.s || filters.orderby) return entries.data.map((p) => ({ ...p, depth: 0 }));
        const byParent = {};
        entries.data.forEach((p) => (byParent[p.parent_id ?? 'root'] ||= []).push(p));
        const ids = new Set(entries.data.map((p) => p.id));
        const out = [];
        const walk = (parent, depth) => (byParent[parent] || []).forEach((p) => (out.push({ ...p, depth }), walk(p.id, depth + 1)));
        walk('root', 0);
        entries.data.filter((p) => p.parent_id && !ids.has(p.parent_id)).forEach((p) => !out.find((o) => o.id === p.id) && (out.push({ ...p, depth: 0 }), walk(p.id, 1)));
        return out;
    }, [entries.data, entryType.hierarchical, filters.s, filters.orderby]);

    const allSelected = rows.length > 0 && selected.length === rows.length;
    const isTrash = filters.status === 'trash';

    const applyBulk = () => {
        if (!bulk || !selected.length) return;
        if (bulk === 'edit' && quickEdit) {
            setQuickId(null);
            setBulkEditing(true);
            return;
        }
        if (bulk === 'delete' && !window.confirm(__("Permanently delete the selected items?"))) return;
        router.post(`${base}/bulk`, { action: bulk, ids: selected }, { preserveScroll: true, onSuccess: () => setSelected([]) });
    };

    const sortLink = (key, label) => {
        const active = filters.orderby === key;
        const order = active && filters.order === 'asc' ? 'desc' : 'asc';
        return (
            <button type="button" onClick={() => visit({ orderby: key, order })} className="inline-flex items-center gap-1 hover:text-slate-900">
                {label} {active && <span className="text-xs">{filters.order === 'asc' ? '▲' : '▼'}</span>}
            </button>
        );
    };

    return (
        <AdminLayout title={entryType.label}>
            <ViewOptions
                screen={screen.id || `edit-${entryType.name}`}
                title={__("Columns")}
                description={false}
                elements={toggleable}
                hidden={hiddenColumns}
                onHiddenChange={setHiddenColumns}
                perPage={screen.per_page ?? 20}
                onPerPageApply={() => router.get(base, { ...filters, page: undefined }, { preserveScroll: true })}
            />
            <div className="mb-4 flex flex-wrap items-center gap-3">
                <h1 className="text-2xl font-semibold tracking-tight">{entryType.label}</h1>
                {can.create && (
                    <Button href={`${base}/create`} variant="secondary" size="sm">
                        {entryType.labels.add}
                    </Button>
                )}
                {filters.s && <span className="text-sm text-slate-500">{__("Search results for “")}{filters.s}”</span>}
            </div>

            <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                <StatusTabs tabs={statusTabs} active={filters.status || 'all'} buildHref={(key) => `${base}?status=${key}`} />
                <SearchBox value={filters.s} onSearch={(s) => visit({ s, page: undefined })} placeholder={entryType.labels.search} />
            </div>

            <div className="mb-3 flex flex-wrap items-center gap-2">
                <Select value={bulk} onChange={(e) => setBulk(e.target.value)} className="w-44" placeholder={__("Bulk actions")} options={bulkActions} />
                <Button variant="secondary" onClick={applyBulk} disabled={!bulk || !selected.length}>
                    {__("Apply")}
                </Button>
                <span className="mx-1" />
                {months.length > 0 && (
                    <Select value={month} onChange={(e) => setMonth(e.target.value)} className="w-40" placeholder={__("All dates")} options={months} />
                )}
                {filterTaxonomy && filterTerms.length > 0 && (
                    <Select value={term} onChange={(e) => setTerm(e.target.value)} className="w-44" placeholder={`All ${filterTaxonomy.label}`} options={filterTerms.map((t) => ({ value: t.id, label: t.name }))} />
                )}
                <Button variant="secondary" onClick={() => visit({ m: month || undefined, term: term || undefined, page: undefined })}>
                    {__("Filter")}
                </Button>
                {isTrash && can.delete_others && rows.length > 0 && (
                    <Button variant="danger-ghost" onClick={() => window.confirm(__("Permanently delete everything in the trash?")) && router.post(`${base}/empty-trash`, {}, { preserveScroll: true })}>
                        {__("Empty Trash")}
                    </Button>
                )}
            </div>

            {bulkEditing && quickEdit && selected.length > 0 && (
                <BulkEdit
                    base={base}
                    config={quickEdit}
                    entryType={entryType}
                    items={rows.filter((r) => selected.includes(r.id))}
                    onRemove={(id) => setSelected((s) => s.filter((x) => x !== id))}
                    onClose={(done) => {
                        setBulkEditing(false);
                        if (done) setSelected([]);
                    }}
                />
            )}

            <Card bodyClassName="p-0">
                <div className="overflow-x-auto">
                    <table className="cms-list w-full text-sm">
                        <thead className="border-b border-slate-200 bg-slate-50 text-left text-slate-600">
                            <tr>
                                {Object.entries(columns).map(([key, label]) =>
                                    key === 'cb' ? (
                                        <th key={key} className="w-10 px-4 py-2.5">
                                            <input type="checkbox" className="rounded border-slate-300" checked={allSelected} onChange={(e) => setSelected(e.target.checked ? rows.map((r) => r.id) : [])} />
                                        </th>
                                    ) : (
                                        <th key={key} className={`px-3 py-2.5 font-medium ${key === 'title' ? '' : 'whitespace-nowrap'} ${key === 'thumbnail' ? 'w-16' : ''}`}>
                                            {key === 'title' ? sortLink('title', label) : key === 'date' ? sortLink('published_at', label) : key === 'comments' ? <MessageSquare className="size-4" title={__("Comments")} /> : label}
                                        </th>
                                    ),
                                )}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {rows.map((entry) =>
                                quickId === entry.id && entry.quick && quickEdit ? (
                                    <tr key={entry.id} className="bg-slate-50">
                                        <td colSpan={Object.keys(columns).length} className="p-0">
                                            <QuickEdit entry={entry} base={base} config={quickEdit} entryType={entryType} onClose={() => setQuickId(null)} />
                                        </td>
                                    </tr>
                                ) : (
                                    <tr key={entry.id} className="group hover:bg-slate-50/70">
                                        {Object.keys(columns).map((key) => (
                                            <td key={key} className={key === 'cb' ? 'px-4 py-3 align-top' : 'px-3 py-3 align-top'}>
                                                <Cell column={key} entry={entry} base={base} isTrash={isTrash} selected={selected} setSelected={setSelected} onQuickEdit={quickEdit ? () => setQuickId(entry.id) : null} />
                                            </td>
                                        ))}
                                    </tr>
                                ),
                            )}
                        </tbody>
                    </table>
                </div>
                {!rows.length && (
                    <EmptyState icon={FileText} title={entryType.labels.empty}>
                        {can.create && !isTrash && (
                            <Link href={`${base}/create`} className="text-brand-600 hover:underline">
                                {entryType.labels.add_title}
                            </Link>
                        )}
                    </EmptyState>
                )}
            </Card>
            <div className="mt-4">
                <Pagination meta={entries} />
            </div>
        </AdminLayout>
    );
}

function Cell({ column, entry, base, isTrash, selected, setSelected, onQuickEdit }) {
    switch (column) {
        case 'cb':
            return (
                <input
                    type="checkbox"
                    className="rounded border-slate-300"
                    checked={selected.includes(entry.id)}
                    onChange={(e) => setSelected((s) => (e.target.checked ? [...s, entry.id] : s.filter((id) => id !== entry.id)))}
                />
            );
        case 'thumbnail':
            return entry.thumbnail ? <img src={entry.thumbnail} alt="" className="size-10 rounded object-cover" /> : <span className="block size-10 rounded bg-slate-100" />;
        case 'title': {
            const [label, color] = STATUS_BADGE[entry.status] || [];
            return (
                <div>
                    <div className="flex flex-wrap items-center gap-2">
                        {entry.depth > 0 && <span className="text-slate-400">{'— '.repeat(entry.depth)}</span>}
                        {entry.can_edit && !isTrash ? (
                            <Link href={`${base}/${entry.id}/edit`} className="font-semibold text-brand-700 hover:text-brand-800">
                                {entry.title || '(no title)'}
                            </Link>
                        ) : (
                            <span className="font-semibold text-slate-700">{entry.title || '(no title)'}</span>
                        )}
                        {label && !isTrash && <Badge color={color}>{label}</Badge>}
                        {entry.sticky && !isTrash && <Badge color="amber">{__("Sticky")}</Badge>}
                        {entry.locked_by && !isTrash && <span className="inline-flex items-center gap-1 text-xs text-amber-700" title={__("Someone else is editing this")}><Lock className="size-3.5" />{entry.locked_by} {__("is editing")}</span>}
                        {entry.is_front_page && <Badge color="green">{__("Front Page")}</Badge>}
                        {entry.is_entries_page && <Badge color="green">{__("Entries Page")}</Badge>}
                        {entry.is_privacy_page && <Badge color="blue">{__("Privacy Policy Page")}</Badge>}
                    </div>
                    <RowActions entry={entry} base={base} isTrash={isTrash} onQuickEdit={onQuickEdit} />
                </div>
            );
        }
        case 'author':
            return <span className="text-slate-600">{entry.author || '—'}</span>;
        case 'comments':
            return (
                <Link href={`/admin/comments?entry_id=${entry.id}`} className="inline-flex min-w-7 justify-center rounded bg-slate-200 px-1.5 text-xs font-semibold text-slate-700 hover:bg-brand-600 hover:text-white">
                    {entry.comment_count}
                </Link>
            );
        case 'date':
            return (
                <span className="whitespace-nowrap text-slate-600">
                    <span className="block text-xs">{entry.status === 'publish' ? 'Published' : entry.status === 'future' ? 'Scheduled' : 'Last Modified'}</span>
                    {entry.status === 'publish' || entry.status === 'future' ? entry.date : entry.modified}
                </span>
            );
        default:
            if (column.startsWith('taxonomy-')) {
                const tax = column.slice(9);
                const terms = entry.terms?.[tax] || [];
                return terms.length ? (
                    <span className="text-slate-600">
                        {terms.map((t, i) => (
                            <span key={t.id}>
                                {i > 0 && ', '}
                                <Link href={`${base}?term=${t.id}`} className="text-brand-600 hover:underline">
                                    {t.name}
                                </Link>
                            </span>
                        ))}
                    </span>
                ) : (
                    <span className="text-slate-400">—</span>
                );
            }
            return <HtmlContent html={entry.custom?.[column] ?? ''} className="pm-html text-sm" />;
    }
}

function RowActions({ entry, base, isTrash, onQuickEdit }) {
    const entry_ = (url, opts = {}) => router.post(url, {}, { preserveScroll: true, ...opts });
    const actions = [];

    if (isTrash) {
        if (entry.can_delete) {
            actions.push(<button key="restore" onClick={() => entry_(`${base}/${entry.id}/restore`)} className="text-brand-600 hover:underline">{__("Restore")}</button>);
            actions.push(
                <button key="delete" onClick={() => window.confirm(__("Delete permanently?")) && router.delete(`${base}/${entry.id}`, { preserveScroll: true })} className="text-red-600 hover:underline">
                    {__("Delete Permanently")}
                </button>,
            );
        }
    } else {
        if (entry.can_edit) actions.push(<Link key="edit" href={`${base}/${entry.id}/edit`} className="text-brand-600 hover:underline">{__("Edit")}</Link>);
        if (entry.can_edit && entry.quick && onQuickEdit && !entry.locked_by) actions.push(<button key="quick" type="button" onClick={onQuickEdit} className="text-brand-600 hover:underline">{__("Quick Edit")}</button>);
        if (entry.can_edit) actions.push(<button key="dup" onClick={() => entry_(`${base}/${entry.id}/duplicate`)} className="text-brand-600 hover:underline">{__("Duplicate")}</button>);
        if (entry.can_delete) actions.push(<button key="trash" onClick={() => entry_(`${base}/${entry.id}/trash`)} className="text-red-600 hover:underline">{__("Trash")}</button>);
        actions.push(
            <a key="view" href={entry.status === 'publish' ? entry.permalink : entry.preview_url} target="_blank" rel="noreferrer" className="text-brand-600 hover:underline">
                {entry.status === 'publish' ? 'View' : 'Preview'}
            </a>,
        );
        Object.entries(entry.actions || {}).forEach(([key, html]) => actions.push(<HtmlContent key={key} as="span" html={html} className="pm-html" />));
    }

    return (
        <div className="mt-1 flex flex-wrap gap-x-2 text-xs opacity-100 transition-opacity md:opacity-0 md:group-hover:opacity-100">
            {actions.map((a, i) => (
                <span key={i} className="flex items-center gap-2">
                    {i > 0 && <span className="text-slate-300">|</span>}
                    {a}
                </span>
            ))}
        </div>
    );
}

/**
 * Quick Edit (2.17.4): the row turns into a small form, like WordPress.
 * Extensions add fields from PHP (admin:entries:quick_edit → fields) or with a React component:
 *   CMS.Hook.modify('admin:entries:quick_edit:fields', (list, ctx) => [...list, MyField]);
 * Each component gets { entry, values, setValue, config }; values.fields is posted as fields[...].
 */
function QuickEdit({ entry, base, config, entryType, onClose }) {
    const [values, setValues] = useState(() => ({ ...entry.quick, terms: { ...(entry.quick.terms || {}) }, fields: { ...(entry.quick.fields || {}) } }));
    const [errors, setErrors] = useState({});
    const [saving, setSaving] = useState(false);
    const titleRef = useRef(null);
    const set = (key, value) => setValues((v) => ({ ...v, [key]: value }));
    const setTerm = (tax, value) => setValues((v) => ({ ...v, terms: { ...v.terms, [tax]: value } }));
    const setField = (key, value) => setValues((v) => ({ ...v, fields: { ...v.fields, [key]: value } }));

    useEffect(() => {
        titleRef.current?.focus();
    }, []);

    const save = (e) => {
        e?.preventDefault();
        setSaving(true);
        router.post(`${base}/${entry.id}/quick`, values, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => onClose(),
            onError: (errs) => setErrors(errs),
            onFinish: () => setSaving(false),
        });
    };

    const onKeyDown = (e) => {
        if (e.key === 'Escape') onClose();
        if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.type !== 'checkbox') save(e);
    };

    const statusOptions = Object.entries(config.statuses || {})
        .filter(([key]) => (key === 'future' ? values.status === 'future' : true))
        .filter(([key]) => config.can_publish || ['draft', 'pending'].includes(key) || key === entry.quick.status)
        .map(([value, label]) => ({ value, label }));

    const hierTax = (config.taxonomies || []).filter((t) => t.hierarchical);
    const flatTax = (config.taxonomies || []).filter((t) => !t.hierarchical);
    const ctx = { entry, values, setValue: set, setField, setTerm, config, entryType };
    const extra = window.CMS?.Hook ? window.CMS.Hook.process('admin:entries:quick_edit:fields', [], ctx) : [];
    const err = (k) => errors[k] && <p className="mt-1 text-xs text-red-600">{errors[k]}</p>;
    const label = 'mb-1 block text-xs font-medium text-slate-600';

    return (
        <form onSubmit={save} onKeyDown={onKeyDown} className="cms-quick-edit border-y-2 border-brand-200 px-4 py-4" data-entry={entry.id}>
            <h3 className="mb-3 text-xs font-semibold uppercase tracking-wider text-slate-500">{__("Quick Edit")}</h3>
            <div className="grid gap-5 lg:grid-cols-3">
                <div className="space-y-3">
                    <div>
                        <label className={label}>{__("Title")}</label>
                        <Input ref={titleRef} value={values.title || ''} onChange={(e) => set('title', e.target.value)} className="w-full" name="title" />
                        {err('title')}
                    </div>
                    <div>
                        <label className={label}>{__("Slug")}</label>
                        <Input value={values.slug || ''} onChange={(e) => set('slug', e.target.value)} className="w-full font-mono text-xs" name="slug" />
                        {err('slug')}
                    </div>
                    <div>
                        <label className={label}>{__("Date")}</label>
                        <Input type="datetime-local" value={values.published_at || ''} onChange={(e) => set('published_at', e.target.value)} className="w-full" name="published_at" />
                        <p className="mt-1 text-xs text-slate-500">{__("A future date with the status Published schedules it.")}</p>
                        {err('published_at')}
                    </div>
                    {config.authors?.length > 0 && (
                        <div>
                            <label className={label}>{__("Author")}</label>
                            <Select value={values.author_id || ''} onChange={(e) => set('author_id', e.target.value)} className="w-full" name="author_id" options={config.authors.map((a) => ({ value: a.id, label: a.name }))} />
                        </div>
                    )}
                    <div>
                        <label className={label}>{__("Password")}</label>
                        <Input value={values.password || ''} onChange={(e) => set('password', e.target.value)} className="w-full" name="password" disabled={values.status === 'private'} placeholder={values.status === 'private' ? __("Not used for private items") : ''} />
                    </div>
                </div>

                <div className="space-y-3">
                    {hierTax.map((tax) => (
                        <TermChecklist key={tax.name} tax={tax} value={values.terms[tax.name] || []} onChange={(v) => setTerm(tax.name, v)} />
                    ))}
                    {config.hierarchical && (
                        <>
                            <div>
                                <label className={label}>{__("Parent")}</label>
                                <Select value={values.parent_id || ''} onChange={(e) => set('parent_id', e.target.value || null)} className="w-full" name="parent_id" placeholder={__("(no parent)")} options={parentOptions(config.parents || [], entry.id)} />
                            </div>
                            <div>
                                <label className={label}>{__("Order")}</label>
                                <Input type="number" value={values.menu_order ?? 0} onChange={(e) => set('menu_order', e.target.value)} className="w-28" name="menu_order" />
                            </div>
                        </>
                    )}
                </div>

                <div className="space-y-3">
                    {flatTax.map((tax) => (
                        <div key={tax.name}>
                            <label className={label}>{tax.label}</label>
                            <Textarea rows={3} value={values.terms[tax.name] || ''} onChange={(e) => setTerm(tax.name, e.target.value)} className="w-full" name={`terms[${tax.name}]`} />
                            <p className="mt-1 text-xs text-slate-500">{tax.can_manage ? __("Separate with commas.") : __("Separate with commas. Only existing ones are kept.")}</p>
                        </div>
                    ))}
                    {config.sticky && (
                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" className="rounded border-slate-300" checked={!!values.sticky} onChange={(e) => set('sticky', e.target.checked)} />
                            {__("Make this sticky")}
                        </label>
                    )}
                    {config.comments && (
                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" className="rounded border-slate-300" checked={values.comment_status === 'open'} onChange={(e) => set('comment_status', e.target.checked ? 'open' : 'closed')} />
                            {__("Allow comments")}
                        </label>
                    )}
                    <div>
                        <label className={label}>{__("Status")}</label>
                        <Select value={values.status} onChange={(e) => set('status', e.target.value)} className="w-full" name="status" options={statusOptions} />
                        {err('status')}
                    </div>
                    {(config.fields || []).map((f) => (
                        <SimpleField key={f.name} field={f} value={values.fields[f.name]} onChange={(v) => setField(f.name, v)} />
                    ))}
                    {extra.map((Comp, i) => (
                        <Comp key={i} {...ctx} />
                    ))}
                </div>
            </div>
            <div className="mt-4 flex items-center gap-2">
                <Button type="submit" size="sm" loading={saving}>
                    {__("Update")}
                </Button>
                <Button type="button" size="sm" variant="secondary" onClick={onClose}>
                    {__("Cancel")}
                </Button>
                {Object.keys(errors).length > 0 && <span className="text-xs text-red-600">{__("Please fix the errors above.")}</span>}
            </div>
        </form>
    );
}

function TermChecklist({ tax, value, onChange }) {
    const ids = value.map(Number);
    const byParent = {};
    (tax.terms || []).forEach((t) => (byParent[t.parent_id || 0] ||= []).push(t));
    const out = [];
    const walk = (parent, depth) => (byParent[parent] || []).forEach((t) => (out.push({ ...t, depth }), walk(t.id, depth + 1)));
    walk(0, 0);
    (tax.terms || []).forEach((t) => !out.find((o) => o.id === t.id) && out.push({ ...t, depth: 0 }));
    const toggle = (id, on) => onChange(on ? [...ids, id] : ids.filter((x) => x !== id));

    return (
        <div>
            {tax.label && <span className="mb-1 block text-xs font-medium text-slate-600">{tax.label}</span>}
            <div className="max-h-40 overflow-y-auto rounded-md border border-slate-200 bg-white px-3 py-2">
                {out.length ? (
                    out.map((t) => (
                        <label key={t.id} className="flex items-center gap-2 py-0.5 text-sm" style={{ paddingLeft: t.depth * 16 }}>
                            <input type="checkbox" className="rounded border-slate-300" checked={ids.includes(t.id)} onChange={(e) => toggle(t.id, e.target.checked)} />
                            {t.name}
                        </label>
                    ))
                ) : (
                    <span className="text-xs text-slate-400">{__("None yet")}</span>
                )}
            </div>
        </div>
    );
}

function SimpleField({ field, value, onChange }) {
    const label = <span className="mb-1 block text-xs font-medium text-slate-600">{field.label || field.name}</span>;
    if (field.type === 'checkbox') {
        return (
            <label className="flex items-center gap-2 text-sm">
                <input type="checkbox" className="rounded border-slate-300" checked={!!value && value !== '0'} onChange={(e) => onChange(e.target.checked ? 1 : 0)} />
                {field.label || field.name}
            </label>
        );
    }
    return (
        <div>
            {label}
            {field.type === 'select' ? (
                <Select value={value ?? ''} onChange={(e) => onChange(e.target.value)} className="w-full" options={field.options || {}} />
            ) : (
                <Input type={field.type === 'number' ? 'number' : 'text'} value={value ?? ''} onChange={(e) => onChange(e.target.value)} className="w-full" />
            )}
        </div>
    );
}

/** Parent choices, indented, without the item itself or its children. */
function parentOptions(parents, selfId) {
    const byParent = {};
    parents.forEach((p) => (byParent[p.parent_id || 0] ||= []).push(p));
    const out = [];
    const walk = (parent, depth) =>
        (byParent[parent] || []).forEach((p) => {
            if (p.id === selfId) return;
            out.push({ value: p.id, label: `${'— '.repeat(depth)}${p.title || __('(no title)')}` });
            walk(p.id, depth + 1);
        });
    walk(0, 0);
    return out;
}

/**
 * Bulk Edit (2.18.0): the same changes for every selected row. Blank fields leave things as they are.
 * Extensions add fields with CMS.Hook.modify('admin:entries:bulk_edit:fields', (list, ctx) => [...list, MyField]);
 * each component gets { values, setValue, setField, items, config } and values.fields is posted as fields[...].
 */
function BulkEdit({ base, config, entryType, items, onRemove, onClose }) {
    const [values, setValues] = useState({ status: '', author_id: '', comment_status: '', sticky: '', parent_id: '', template: '', terms: {}, fields: {} });
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState({});
    const set = (key, value) => setValues((v) => ({ ...v, [key]: value }));
    const setTerm = (tax, patch) => setValues((v) => ({ ...v, terms: { ...v.terms, [tax]: { mode: '', ...(v.terms[tax] || {}), ...patch } } }));
    const setField = (key, value) => setValues((v) => ({ ...v, fields: { ...v.fields, [key]: value } }));

    const submit = (e) => {
        e.preventDefault();
        setSaving(true);
        const terms = Object.fromEntries(Object.entries(values.terms).filter(([, t]) => t.mode));
        router.post(`${base}/bulk-edit`, { ...values, terms, ids: items.map((i) => i.id) }, {
            preserveScroll: true,
            onSuccess: () => onClose(true),
            onError: setErrors,
            onFinish: () => setSaving(false),
        });
    };

    const label = 'mb-1 block text-xs font-medium text-slate-600';
    const noChange = __("— No change —");
    const statusOptions = Object.entries(config.statuses || {})
        .filter(([key]) => key !== 'future' && (config.can_publish || ['draft', 'pending'].includes(key)))
        .map(([value, l]) => ({ value, label: l }));
    const ctx = { values, setValue: set, setField, items, config, entryType };
    const extra = window.CMS?.Hook ? window.CMS.Hook.process('admin:entries:bulk_edit:fields', [], ctx) : [];
    const modeSelect = (tax) => (
        <Select
            value={values.terms[tax.name]?.mode || ''}
            onChange={(e) => setTerm(tax.name, { mode: e.target.value, value: values.terms[tax.name]?.value ?? (tax.hierarchical ? [] : '') })}
            className="mb-1.5 w-full py-1 text-xs"
            options={[{ value: '', label: noChange }, { value: 'add', label: __("Add") }, { value: 'remove', label: __("Remove") }, { value: 'replace', label: __("Replace with") }]}
        />
    );

    return (
        <form onSubmit={submit} onKeyDown={(e) => e.key === 'Escape' && onClose(false)} className="cms-bulk-edit mb-4 rounded-lg border-2 border-brand-200 bg-white p-4 shadow-sm">
            <h3 className="mb-3 text-xs font-semibold uppercase tracking-wider text-slate-500">
                {__("Bulk Edit")} · {items.length} {items.length === 1 ? entryType.labels.singular || 'item' : entryType.label}
            </h3>
            <div className="grid gap-5 lg:grid-cols-[minmax(0,0.9fr)_minmax(0,1fr)_minmax(0,1fr)]">
                <div>
                    <span className={label}>{__("Selected")}</span>
                    <ul className="max-h-56 overflow-y-auto rounded-md border border-slate-200 bg-slate-50 px-2 py-1 text-sm">
                        {items.map((item) => (
                            <li key={item.id} className="flex items-center justify-between gap-2 py-0.5">
                                <span className="truncate">{item.title || __('(no title)')}</span>
                                <button type="button" onClick={() => onRemove(item.id)} className="text-slate-400 hover:text-red-600" aria-label={__("Remove from Bulk Edit")}>×</button>
                            </li>
                        ))}
                    </ul>
                </div>

                <div className="space-y-3">
                    {(config.taxonomies || []).map((tax) => (
                        <div key={tax.name}>
                            <span className={label}>{tax.label}</span>
                            {modeSelect(tax)}
                            {values.terms[tax.name]?.mode &&
                                (tax.hierarchical ? (
                                    <TermChecklist tax={{ ...tax, label: '' }} value={values.terms[tax.name]?.value || []} onChange={(v) => setTerm(tax.name, { value: v })} />
                                ) : (
                                    <Input value={values.terms[tax.name]?.value || ''} onChange={(e) => setTerm(tax.name, { value: e.target.value })} className="w-full" placeholder={__("Separate with commas")} />
                                ))}
                        </div>
                    ))}
                    {config.hierarchical && (
                        <div>
                            <span className={label}>{__("Parent")}</span>
                            <Select value={values.parent_id} onChange={(e) => set('parent_id', e.target.value)} className="w-full" options={[{ value: '', label: noChange }, { value: '0', label: __("(no parent)") }, ...parentOptions(config.parents || [], null)]} />
                        </div>
                    )}
                    {Object.keys(config.layouts || {}).length > 0 && (
                        <div>
                            <span className={label}>{__("Layout")}</span>
                            <Select value={values.template} onChange={(e) => set('template', e.target.value)} className="w-full" options={[{ value: '', label: noChange }, { value: 'default', label: __("Default layout") }, ...Object.entries(config.layouts).map(([value, l]) => ({ value, label: l }))]} />
                        </div>
                    )}
                </div>

                <div className="space-y-3">
                    {config.authors?.length > 0 && (
                        <div>
                            <span className={label}>{__("Author")}</span>
                            <Select value={values.author_id} onChange={(e) => set('author_id', e.target.value)} className="w-full" options={[{ value: '', label: noChange }, ...config.authors.map((a) => ({ value: a.id, label: a.name }))]} />
                        </div>
                    )}
                    <div>
                        <span className={label}>{__("Status")}</span>
                        <Select value={values.status} onChange={(e) => set('status', e.target.value)} className="w-full" options={[{ value: '', label: noChange }, ...statusOptions]} />
                    </div>
                    {config.comments && (
                        <div>
                            <span className={label}>{__("Comments")}</span>
                            <Select value={values.comment_status} onChange={(e) => set('comment_status', e.target.value)} className="w-full" options={[{ value: '', label: noChange }, { value: 'open', label: __("Allow") }, { value: 'closed', label: __("Do not allow") }]} />
                        </div>
                    )}
                    {config.sticky && (
                        <div>
                            <span className={label}>{__("Sticky")}</span>
                            <Select value={values.sticky} onChange={(e) => set('sticky', e.target.value)} className="w-full" options={[{ value: '', label: noChange }, { value: 'sticky', label: __("Sticky") }, { value: 'unsticky', label: __("Not sticky") }]} />
                        </div>
                    )}
                    {(config.fields || []).filter((f) => f.bulk !== false).map((f) => (
                        <SimpleField key={f.name} field={f} value={values.fields[f.name]} onChange={(v) => setField(f.name, v)} />
                    ))}
                    {extra.map((Comp, i) => (
                        <Comp key={i} {...ctx} />
                    ))}
                </div>
            </div>
            <div className="mt-4 flex items-center gap-2">
                <Button type="submit" size="sm" loading={saving} disabled={!items.length}>
                    {__("Update")}
                </Button>
                <Button type="button" size="sm" variant="secondary" onClick={() => onClose(false)}>
                    {__("Cancel")}
                </Button>
                {Object.keys(errors).length > 0 && <span className="text-xs text-red-600">{Object.values(errors)[0]}</span>}
            </div>
        </form>
    );
}

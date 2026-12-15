/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Link, router, useForm } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { ChevronDown, ExternalLink, History, ImageIcon, Plus, Trash2, X } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import RichEditor from '../../Components/RichEditor';
import MediaPicker, { MediaUploadContext } from '../../Components/MediaPicker';
import FieldRenderer from '../../Components/FieldRenderer';
import { Button, Checkbox, cx, FieldError, Input, Select, Textarea } from '../../Components/ui';
import HtmlContent from '../../../shared/HtmlContent';
import { EditorNotices, LockDialog, useEditorSession } from '../../Components/EditorSession';
import SortableBoxes, { BoxStateProvider, ResetBoxes, useBoxOpen } from '../../Components/SortableBoxes';
import { __ } from '../../../shared/i18n';

export default function EntryEdit(props) {
    const { entryType, entry, permalinkBase, taxonomies, editorPanels, customFields, pageLayouts = {}, parents, authors, editorMode, shortcodes, can } = props;
    const has = (f) => entryType.features.includes(f);
    const isNew = !entry.id;
    const formRef = useRef(null);

    const initialMeta = useMemo(() => Object.assign({}, ...editorPanels.map((b) => b.values)), [editorPanels]);

    const form = useForm({
        title: entry.title || '',
        slug: entry.slug || '',
        content: entry.content || '',
        excerpt: entry.excerpt || '',
        status: entry.status || 'draft',
        published_at: entry.published_at || '',
        parent_id: entry.parent_id || '',
        menu_order: entry.menu_order ?? 0,
        template: entry.template || '',
        comment_status: entry.comment_status || 'closed',
        featured_media_id: entry.featured_media?.id || null,
        password: entry.password || '',
        sticky: !!entry.sticky,
        author_id: entry.author_id || '',
        terms: Object.fromEntries(taxonomies.map((t) => [t.name, t.selected || []])),
        meta: initialMeta,
        custom_fields: customFields,
        editor_panel: {},
    });

    const session = useEditorSession({ entry, entryType, form, lockedBy: props.lockedBy, autosave: props.autosave });

    const [visibility, setVisibility] = useState(entry.status === 'private' ? 'private' : entry.password ? 'password' : 'public');

    // Keep the form's status and date in step with what was saved (2.23.1). Publish, Schedule and Submit for
    // Review send their status in the request only, and after saving Inertia keeps this same form — so its status
    // stayed "draft" and the next Update quietly moved a published page back to Draft.
    useEffect(() => {
        if (!entry.status) return;
        if (form.data.status !== entry.status) {
            form.setData('status', entry.status);
            form.setDefaults('status', entry.status);
        }
        if ((entry.published_at || '') !== (form.data.published_at || '')) {
            form.setData('published_at', entry.published_at || '');
            form.setDefaults('published_at', entry.published_at || '');
        }
        setVisibility(entry.status === 'private' ? 'private' : entry.password ? 'password' : 'public');
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [entry.id, entry.status, entry.published_at]);
    const [featured, setFeatured] = useState(entry.featured_media);
    const [mediaOpen, setMediaOpen] = useState(false);
    const [editingSlug, setEditingSlug] = useState(false);

    // Warn about unsaved changes.
    useEffect(() => {
        const handler = (e) => {
            if (form.isDirty) {
                e.preventDefault();
                e.returnValue = '';
            }
        };
        window.addEventListener('beforeunload', handler);
        return () => window.removeEventListener('beforeunload', handler);
    }, [form.isDirty]);

    // Ctrl/Cmd+S saves.
    useEffect(() => {
        const onKey = (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                e.preventDefault();
                save(null);
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    });

    const isPublished = ['publish', 'private', 'future'].includes(entry.status);

    const save = (status) => {
        if (!session.canSave) return;
        form.transform((data) => ({
            ...data,
            status: status ?? data.status,
            password: visibility === 'password' ? data.password : '',
            editor_panel: collectHtmlInputs(formRef.current),
            parent_id: data.parent_id || null,
            author_id: data.author_id || null,
        }));
        const opts = { preserveScroll: true, onSuccess: (page) => !page.props.flash?.error && session.saved() };
        if (isNew) form.post(`/admin/content/${entryType.name}`, opts);
        else form.put(`/admin/content/${entryType.name}/${entry.id}`, opts);
    };

    const publishStatus = visibility === 'private' ? 'private' : 'publish';
    const hookCtx = { entry, entryType, form };
    const sidebarExtras = window.CMS.Hook.process('admin:editor:sidebar', [], hookCtx);
    const mainExtras = window.CMS.Hook.process('admin:editor:main', [], hookCtx);
    // Boxes can be dragged into each user's own order, per entry type (2.19.0).
    const screen = `editor-${entryType.name}`;

    return (
        <AdminLayout title={isNew ? entryType.labels.add_title : entryType.labels.edit_title} viewOptions={{ screen, extra: <ResetBoxes screen={screen} /> }}>
            <div className="mb-4 flex flex-wrap items-center gap-3">
                <h1 className="text-2xl font-semibold tracking-tight">{isNew ? entryType.labels.add_title : entryType.labels.edit_title}</h1>
                {!isNew && (
                    <Button href={`/admin/content/${entryType.name}/create`} variant="secondary" size="sm">
                        {entryType.labels.add}
                    </Button>
                )}
            </div>

            <LockDialog session={session} entry={entry} entryType={entryType} />
            <EditorNotices session={session} entryType={entryType} />

            <BoxStateProvider screen={screen}>
            <MediaUploadContext.Provider value={{ entryId: entry.id || null }}>
            <form
                ref={formRef}
                onSubmit={(e) => {
                    e.preventDefault();
                    save(null);
                }}
                className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_320px]"
            >
                {/* ---------------- Main column ---------------- */}
                <SortableBoxes screen={screen} column="normal" className="flex min-w-0 flex-col gap-5">
                    {has('title') && (
                        <div data-sort-fixed="">
                            <input
                                className="block w-full rounded-lg border border-slate-300 bg-white px-4 py-3 text-xl font-semibold shadow-sm placeholder:font-normal placeholder:text-slate-400 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30"
                                placeholder={__("Add title")}
                                value={form.data.title}
                                onChange={(e) => form.setData('title', e.target.value)}
                                autoFocus={isNew}
                            />
                            <FieldError message={form.errors.title} />
                            {permalinkBase && (
                                <div className="mt-2 flex flex-wrap items-center gap-1.5 text-xs text-slate-600">
                                    <strong>{__("Permalink:")}</strong>
                                    {editingSlug ? (
                                        <>
                                            <span className="text-slate-500">{permalinkBase.replace('{slug}', '')}</span>
                                            <Input value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value)} className="w-56 py-1 text-xs" />
                                            <Button size="xs" variant="secondary" onClick={() => setEditingSlug(false)}>
                                                OK
                                            </Button>
                                        </>
                                    ) : (
                                        <>
                                            {entry.permalink && entry.status === 'publish' ? (
                                                <a href={entry.permalink} target="_blank" rel="noreferrer" className="text-brand-600 hover:underline">
                                                    {permalinkBase.replace('{slug}', form.data.slug || slugify(form.data.title))}
                                                </a>
                                            ) : (
                                                <span>{permalinkBase.replace('{slug}', form.data.slug || slugify(form.data.title) || '…')}</span>
                                            )}
                                            <Button size="xs" variant="secondary" onClick={() => setEditingSlug(true)}>
                                                {__("Edit")}
                                            </Button>
                                        </>
                                    )}
                                </div>
                            )}
                        </div>
                    )}

                    {has('editor') && (
                        <div data-sort-fixed="">
                            <RichEditor key={session.contentKey} value={form.data.content} onChange={(v) => form.setData('content', v)} initialMode={editorMode} shortcodes={shortcodes} />
                            <FieldError message={form.errors.content} />
                        </div>
                    )}

                    {mainExtras}

                    {editorPanels
                        .filter((b) => b.column !== 'side')
                        .map((box) => (
                            <EditorPanel key={box.id} box={box} form={form} />
                        ))}

                    {has('excerpt') && (
                        <Box id="excerpt" title={__("Excerpt")} defaultOpen={!!entry.excerpt}>
                            <Textarea value={form.data.excerpt} onChange={(e) => form.setData('excerpt', e.target.value)} rows={3} />
                            <p className="mt-1.5 text-xs text-slate-500">{__("A short summary shown on blog listings and in search results. Leave empty to generate one from the content.")}</p>
                        </Box>
                    )}

                    {has('custom-fields') && <CustomFields form={form} />}

                    {has('comments') && (
                        <Box id="discussion" title={__("Discussion")} defaultOpen={false}>
                            <Checkbox label={__("Allow comments")} checked={form.data.comment_status === 'open'} onChange={(e) => form.setData('comment_status', e.target.checked ? 'open' : 'closed')} />
                        </Box>
                    )}
                </SortableBoxes>

                {/* ---------------- Sidebar ---------------- */}
                <SortableBoxes as="aside" screen={screen} column="side" className="flex min-w-0 flex-col gap-4">
                    <Box title={__("Publish")} defaultOpen fixed>
                        <div className="mb-3 flex justify-between gap-2">
                            {!isPublished && (
                                <Button variant="secondary" size="sm" onClick={() => save(form.data.status === 'pending' ? 'pending' : 'draft')} loading={form.processing}>
                                    {__("Save")} {form.data.status === 'pending' ? 'as Pending' : 'Draft'}
                                </Button>
                            )}
                            {entry.id && (
                                <Button variant="secondary" size="sm" href={entry.status === 'publish' ? entry.permalink : entry.preview_url} external target="_blank" rel="noreferrer" icon={ExternalLink}>
                                    {entry.status === 'publish' ? 'View' : 'Preview'}
                                </Button>
                            )}
                        </div>
                        {session.autosavedAt && <p className="-mt-1 mb-3 text-xs text-slate-500">{__("Autosaved at")} {session.autosavedAt}</p>}
                        <dl className="space-y-3 text-sm">
                            <div className="flex items-center justify-between gap-2">
                                <dt className="text-slate-500">{__("Status")}</dt>
                                <dd>
                                    <Select
                                        className="w-40 py-1 text-xs"
                                        value={form.data.status}
                                        onChange={(e) => form.setData('status', e.target.value)}
                                        options={Object.fromEntries(
                                            Object.entries(props.statuses).filter(([k]) => k !== 'trash' && (can.publish || ['draft', 'pending'].includes(k) || k === entry.status) && (k !== 'future' || entry.status === 'future')),
                                        )}
                                    />
                                </dd>
                            </div>
                            <div className="flex items-center justify-between gap-2">
                                <dt className="text-slate-500">{__("Visibility")}</dt>
                                <dd>
                                    <Select
                                        className="w-40 py-1 text-xs"
                                        value={visibility}
                                        onChange={(e) => {
                                            setVisibility(e.target.value);
                                            if (e.target.value === 'private' && isPublished) form.setData('status', 'private');
                                            if (e.target.value !== 'private' && form.data.status === 'private') form.setData('status', 'publish');
                                        }}
                                        options={{ public: 'Public', password: 'Password protected', private: 'Private' }}
                                    />
                                </dd>
                            </div>
                            {visibility === 'password' && <Input placeholder={__("Password")} value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} className="py-1 text-xs" />}
                            {can.sticky && visibility === 'public' && (
                                <Checkbox label={__("Stick to the top of the blog")} checked={form.data.sticky} onChange={(e) => form.setData('sticky', e.target.checked)} />
                            )}
                            <div className="flex items-center justify-between gap-2">
                                <dt className="text-slate-500">{__("Publish")}</dt>
                                <dd>
                                    <Input type="datetime-local" className="w-48 py-1 text-xs" value={form.data.published_at || ''} onChange={(e) => form.setData('published_at', e.target.value)} />
                                </dd>
                            </div>
                            {authors.length > 0 && has('author') && (
                                <div className="flex items-center justify-between gap-2">
                                    <dt className="text-slate-500">{__("Author")}</dt>
                                    <dd>
                                        <Select className="w-40 py-1 text-xs" value={form.data.author_id} onChange={(e) => form.setData('author_id', e.target.value)} options={authors.map((a) => ({ value: a.id, label: a.name }))} />
                                    </dd>
                                </div>
                            )}
                        </dl>
                        <div className="-mx-4 -mb-4 mt-4 flex items-center justify-between gap-2 rounded-b-lg border-t border-slate-200 bg-slate-50 px-4 py-3">
                            {can.delete ? (
                                <button
                                    type="button"
                                    className="text-xs text-red-600 hover:underline"
                                    onClick={() => router.post(`/admin/content/${entryType.name}/${entry.id}/trash`, {}, { onSuccess: () => router.visit(`/admin/content/${entryType.name}`) })}
                                >
                                    {__("Move to Trash")}
                                </button>
                            ) : (
                                <span />
                            )}
                            {isPublished ? (
                                <Button type="button" onClick={() => save(null)} loading={form.processing}>
                                    {__("Update")}
                                </Button>
                            ) : can.publish ? (
                                <Button type="button" onClick={() => save(isFuture(form.data.published_at) ? 'future' : publishStatus)} loading={form.processing}>
                                    {isFuture(form.data.published_at) ? 'Schedule' : 'Publish'}
                                </Button>
                            ) : (
                                <Button type="button" onClick={() => save('pending')} loading={form.processing}>
                                    {__("Submit for Review")}
                                </Button>
                            )}
                        </div>
                        {entry.updated_at && !isNew && <p className="mt-6 text-center text-[11px] text-slate-400">{form.isDirty ? 'Unsaved changes' : 'All changes saved'}</p>}
                    </Box>

                    {sidebarExtras}

                    {has('page-attributes') && (
                        <Box id="page-attributes" title={__("Page Attributes")} defaultOpen>
                            <div className="space-y-3 text-sm">
                                {entryType.hierarchical && (
                                    <label className="block">
                                        <span className="mb-1 block text-xs font-medium text-slate-600">{__("Parent")}</span>
                                        <Select value={form.data.parent_id || ''} onChange={(e) => form.setData('parent_id', e.target.value)} options={[{ value: '', label: __("(no parent)") }, ...parentOptions(parents)]} />
                                    </label>
                                )}
                                {Object.keys(pageLayouts).length > 0 && (
                                    <label className="block">
                                        <span className="mb-1 block text-xs font-medium text-slate-600">{__("Layout")}</span>
                                        <Select value={form.data.template || ''} onChange={(e) => form.setData('template', e.target.value)} options={{ '': 'Default layout', ...pageLayouts }} />
                                    </label>
                                )}
                                <label className="block">
                                    <span className="mb-1 block text-xs font-medium text-slate-600">{__("Order")}</span>
                                    <Input type="number" className="w-24" value={form.data.menu_order} onChange={(e) => form.setData('menu_order', e.target.value)} />
                                </label>
                            </div>
                        </Box>
                    )}

                    {taxonomies.map((tax) => (
                        <Box key={tax.name} id={`tax-${tax.name}`} title={tax.label} defaultOpen>
                            {tax.hierarchical ? <HierarchicalTerms tax={tax} form={form} /> : <TagInput tax={tax} form={form} />}
                        </Box>
                    ))}

                    {has('thumbnail') && (
                        <Box id="featured-image" title={entryType.name === 'page' || entryType.name === 'entry' ? __('Featured Image') : __('Image')} defaultOpen>
                            {featured ? (
                                <div className="space-y-2">
                                    <button type="button" onClick={() => setMediaOpen(true)} className="block w-full overflow-hidden rounded border border-slate-200">
                                        <img src={featured.url || featured.medium} alt="" className="w-full" />
                                    </button>
                                    <button
                                        type="button"
                                        className="text-xs text-red-600 hover:underline"
                                        onClick={() => {
                                            setFeatured(null);
                                            form.setData('featured_media_id', null);
                                        }}
                                    >
                                        {__("Remove featured image")}
                                    </button>
                                </div>
                            ) : (
                                <button type="button" onClick={() => setMediaOpen(true)} className="flex w-full flex-col items-center gap-2 rounded border-2 border-dashed border-slate-300 py-6 text-sm text-brand-600 hover:bg-slate-50">
                                    <ImageIcon className="size-6 text-slate-400" />
                                    {__("Set featured image")}
                                </button>
                            )}
                            <MediaPicker
                                open={mediaOpen}
                                onClose={() => setMediaOpen(false)}
                                type="image"
                                title={__("Featured image")}
                                onSelect={(m) => {
                                    setFeatured({ id: m.id, url: m.medium || m.url });
                                    form.setData('featured_media_id', m.id);
                                    setMediaOpen(false);
                                }}
                            />
                        </Box>
                    )}

                    {props.revisions && props.revisions.count > 0 && <RevisionsBox revisions={props.revisions} dirty={form.isDirty} />}

                    {editorPanels
                        .filter((b) => b.column === 'side')
                        .map((box) => (
                            <EditorPanel key={box.id} box={box} form={form} />
                        ))}
                </SortableBoxes>
            </form>
            </MediaUploadContext.Provider>
            </BoxStateProvider>
        </AdminLayout>
    );
}

/* ------------------------------------------------------------------ */

function Box({ id, title, label, children, defaultOpen = true, fixed = false }) {
    // Closed boxes stay closed next time (2.19.0).
    const [initial, remember] = useBoxOpen(id, defaultOpen);
    const [open, setOpen] = useState(initial);
    const toggle = () => {
        setOpen(!open);
        remember(!open);
    };
    // id = a box people can hide with View Options (Publish has none, so it always shows).
    const view = id ? { 'data-view-box': id, 'data-view-label': label || (typeof title === 'string' ? title : id) } : {};
    return (
        <section className="rounded-lg border border-slate-200 bg-white shadow-sm" {...view} {...(fixed ? { 'data-sort-fixed': '' } : {})}>
            <h2 className="text-sm font-semibold text-slate-800">
                <button type="button" onClick={toggle} aria-expanded={open} className="flex w-full items-center justify-between px-4 py-2.5 text-left">
                    {title}
                    <ChevronDown className={cx('size-4 text-slate-400 transition-transform', open && 'rotate-180')} aria-hidden="true" />
                </button>
            </h2>
            {open && <div className="border-t border-slate-100 p-4">{children}</div>}
        </section>
    );
}

function RevisionsBox({ revisions, dirty }) {
    const label = revisions.count === 1 ? __('1 revision') : __(':count revisions').replace(':count', revisions.count);
    return (
        <Box id="revisions" label={__('Revisions')} title={<span className="inline-flex items-center gap-1.5"><History className="h-4 w-4 text-slate-500" aria-hidden="true" />{__('Revisions')}</span>}>
            <ul className="space-y-2 text-sm">
                {revisions.latest.map((r) => (
                    <li key={r.id}>
                        <Link href={`${revisions.url}?revision=${r.id}`} className="group flex items-start gap-2">
                            {r.author?.avatar ? <img src={r.author.avatar} alt="" className="mt-0.5 h-6 w-6 rounded-full" /> : <span className="mt-0.5 h-6 w-6 rounded-full bg-slate-200" />}
                            <span className="min-w-0">
                                <span className="block truncate text-slate-800 group-hover:text-blue-700 group-hover:underline" title={r.date}>{r.ago}{r.current ? ` · ${__('current')}` : ''}</span>
                                <span className="block truncate text-xs text-slate-500">{r.note || r.author?.name || ''}</span>
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
            <div className="mt-3 flex items-center justify-between gap-2 border-t border-slate-100 pt-3">
                <span className="text-xs text-slate-500">{label}</span>
                <Link href={revisions.url} className="text-sm font-medium text-blue-700 hover:underline">{__('Compare & restore')}</Link>
            </div>
            {dirty && <p className="mt-2 text-xs text-amber-700">{__('Unsaved changes are not in the revisions until you save.')}</p>}
        </Box>
    );
}

function EditorPanel({ box, form }) {
    return (
        <Box id={`panel-${box.id}`} title={box.title} defaultOpen>
            {box.fields.length > 0 && (
                <div className="space-y-4">
                    {box.fields.map((field) => (
                        <div key={field.name}>
                            {field.label && field.type !== 'checkbox' && <label className="mb-1 block text-sm font-medium text-slate-700">{field.label}</label>}
                            <FieldRenderer
                                field={field.type === 'checkbox' ? { ...field, description_inline: field.label } : field}
                                value={form.data.meta[field.name]}
                                context={{ mediaPreviews: box.previews || {} }}
                                onChange={(v) => form.setData('meta', { ...form.data.meta, [field.name]: v })}
                                error={form.errors[`meta.${field.name}`]}
                            />
                            {field.description && field.type !== 'checkbox' && <p className="mt-1 text-xs text-slate-500">{field.description}</p>}
                        </div>
                    ))}
                </div>
            )}
            {box.html && <HtmlContent html={box.html} className="pm-html text-sm" interceptForms={false} data-meta-box={box.id} />}
        </Box>
    );
}

function HierarchicalTerms({ tax, form }) {
    const [terms, setTerms] = useState(tax.terms);
    const [adding, setAdding] = useState(false);
    const [name, setName] = useState('');
    const selected = (form.data.terms[tax.name] || []).map(Number);

    const toggle = (id, on) => form.setData('terms', { ...form.data.terms, [tax.name]: on ? [...selected, id] : selected.filter((x) => x !== id) });

    const tree = (parent = null, depth = 0) =>
        terms
            .filter((t) => (t.parent_id ?? null) === parent)
            .flatMap((t) => [
                <label key={t.id} className="flex items-center gap-2 py-0.5 text-sm text-slate-700" style={{ paddingLeft: depth * 16 }}>
                    <input type="checkbox" className="rounded border-slate-300 text-brand-600" checked={selected.includes(t.id)} onChange={(e) => toggle(t.id, e.target.checked)} />
                    {t.name}
                </label>,
                ...tree(t.id, depth + 1),
            ]);

    const add = async () => {
        if (!name.trim()) return;
        const { data } = await window.CMS.axios.post(`/admin/terms/${tax.name}`, { name }, { headers: { Accept: 'application/json' } });
        setTerms((t) => [...t, { id: data.id, name: data.name, parent_id: null }]);
        toggle(data.id, true);
        setName('');
        setAdding(false);
    };

    return (
        <div>
            <div className="max-h-56 overflow-y-auto rounded border border-slate-200 p-2">{terms.length ? tree() : <p className="text-xs text-slate-500">{tax.labels.empty}</p>}</div>
            {tax.can_manage &&
                (adding ? (
                    <div className="mt-2 flex gap-2">
                        <Input value={name} onChange={(e) => setName(e.target.value)} className="py-1 text-xs" autoFocus onKeyDown={(e) => e.key === 'Enter' && (e.preventDefault(), add())} />
                        <Button size="sm" variant="secondary" onClick={add}>
                            {__("Add")}
                        </Button>
                    </div>
                ) : (
                    <button type="button" className="mt-2 inline-flex items-center gap-1 text-xs text-brand-600 hover:underline" onClick={() => setAdding(true)}>
                        <Plus className="size-3" /> {tax.labels.add_title}
                    </button>
                ))}
        </div>
    );
}

function TagInput({ tax, form }) {
    const [input, setInput] = useState('');
    const [suggestions, setSuggestions] = useState([]);
    const tags = form.data.terms[tax.name] || [];

    const add = (value) => {
        const names = value.split(',').map((s) => s.trim()).filter(Boolean);
        const next = [...new Set([...tags, ...names])];
        form.setData('terms', { ...form.data.terms, [tax.name]: next });
        setInput('');
        setSuggestions([]);
    };

    useEffect(() => {
        if (input.trim().length < 2) return setSuggestions([]);
        const t = setTimeout(() => {
            window.CMS.axios.get(`/admin/terms/${tax.name}/json`, { params: { q: input } }).then(({ data }) => setSuggestions(data.filter((d) => !tags.includes(d.name))));
        }, 200);
        return () => clearTimeout(t);
    }, [input]); // eslint-disable-line react-hooks/exhaustive-deps

    return (
        <div>
            <div className="relative flex gap-2">
                <Input
                    value={input}
                    onChange={(e) => setInput(e.target.value)}
                    onKeyDown={(e) => {
                        if (e.key === 'Enter' || e.key === ',') {
                            e.preventDefault();
                            add(input);
                        }
                    }}
                    placeholder={__("Add, separate with commas")}
                    className="min-w-0 flex-1 py-1 text-xs"
                />
                <Button size="sm" variant="secondary" className="shrink-0" onClick={() => add(input)}>
                    {__("Add")}
                </Button>
                {suggestions.length > 0 && (
                    <div className="absolute left-0 top-full z-10 mt-1 w-full rounded border border-slate-200 bg-white py-1 shadow">
                        {suggestions.map((s) => (
                            <button key={s.id} type="button" className="block w-full px-3 py-1 text-left text-xs hover:bg-slate-50" onClick={() => add(s.name)}>
                                {s.name}
                            </button>
                        ))}
                    </div>
                )}
            </div>
            <div className="mt-2 flex flex-wrap gap-1.5">
                {tags.map((t) => (
                    <span key={t} className="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700">
                        {t}
                        <button type="button" onClick={() => form.setData('terms', { ...form.data.terms, [tax.name]: tags.filter((x) => x !== t) })} className="text-slate-400 hover:text-red-600">
                            <X className="size-3" />
                        </button>
                    </span>
                ))}
            </div>
        </div>
    );
}

function CustomFields({ form }) {
    const rows = form.data.custom_fields || [];
    const set = (i, key, value) => form.setData('custom_fields', rows.map((r, idx) => (idx === i ? { ...r, [key]: value } : r)));
    return (
        <Box id="custom-fields" title={__("Custom Fields")} defaultOpen={rows.length > 0}>
            <div className="space-y-2">
                {rows.map((row, i) => (
                    <div key={i} className="grid grid-cols-[1fr_2fr_auto] gap-2">
                        <Input value={row.key} onChange={(e) => set(i, 'key', e.target.value)} placeholder={__("Name")} className="text-xs" />
                        <Textarea value={row.value ?? ''} onChange={(e) => set(i, 'value', e.target.value)} placeholder={__("Value")} rows={1} className="min-h-0 text-xs" />
                        <Button variant="danger-ghost" size="sm" onClick={() => form.setData('custom_fields', rows.filter((_, idx) => idx !== i))} aria-label={__("Remove")}>
                            <Trash2 className="size-4" />
                        </Button>
                    </div>
                ))}
            </div>
            <Button variant="secondary" size="sm" className="mt-3" icon={Plus} onClick={() => form.setData('custom_fields', [...rows, { key: '', value: '' }])}>
                {__("Add Custom Field")}
            </Button>
            <p className="mt-2 text-xs text-slate-500">{__("Store extra name/value data with this item for templates and extensions to use.")}</p>
        </Box>
    );
}

/* ------------------------------------------------------------------ helpers */

/** Inputs inside HTML editor panels named editor_panel[key] (or editor_panel[key][]). */
function collectHtmlInputs(root) {
    const out = {};
    root?.querySelectorAll('[data-meta-box] [name]').forEach((el) => {
        const m = el.name.match(/^editor_panel\[([^\]]+)\](\[\])?$/);
        if (!m) return;
        if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) return;
        if (m[2]) (out[m[1]] ||= []).push(el.value);
        else out[m[1]] = el.value;
    });
    return out;
}

function parentOptions(parents, parent = null, depth = 0) {
    return parents
        .filter((p) => (p.parent_id ?? null) === parent)
        .flatMap((p) => [{ value: p.id, label: `${'— '.repeat(depth)}${p.title || '(no title)'}` }, ...parentOptions(parents, p.id, depth + 1)]);
}

function slugify(s) {
    return (s || '')
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
}

function isFuture(value) {
    return value && new Date(value).getTime() > Date.now() + 60000;
}

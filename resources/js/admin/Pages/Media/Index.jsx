/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import axios from 'axios';
import { Check, Crop, FileText, Folder, FolderOpen, FolderPlus, Images, LayoutGrid, Link2, List as ListIcon, Pencil, RefreshCw, Trash2, UploadCloud, X } from 'lucide-react';
import ImageEditor from '../../Components/ImageEditor';
import AdminLayout from '../../Layouts/AdminLayout';
import { useViewSetting } from '../../Components/ViewOptions';
import { Button, Card, CopyButton, cx, EmptyState, Input, Modal, Pagination, SearchBox, Select, Textarea } from '../../Components/ui';
import { __ } from '../../../shared/i18n';

export default function MediaIndex({ media, filters, months, maxUploadKb, allowed, folders = null, unfiledCount = 0, totalCount = 0 }) {
    const [selectMode, setSelectMode] = useState(false);
    const [selected, setSelected] = useState([]);
    const [details, setDetails] = useState(null);
    const [uploads, setUploads] = useState([]);
    const [showUploader, setShowUploader] = useState(false);
    const fileInput = useRef(null);

    const visit = (params) => router.get('/admin/media', { ...filters, ...params }, { preserveState: true, preserveScroll: true });

    const upload = async (files) => {
        files = [...files].filter((f) => f && f.size !== undefined);
        if (!files.length) return;
        let sent = 0;
        for (const [i, file] of files.entries()) {
            const id = `${file.name}-${Date.now()}-${i}`;
            if (maxUploadKb && file.size > maxUploadKb * 1024) {
                setUploads((u) => [...u, { id, name: file.name, progress: 0, error: __('This file is larger than the upload limit.') }]);
                continue;
            }
            setUploads((u) => [...u, { id, name: file.name, progress: 0 }]);
            const form = new FormData();
            form.append('file', file);
            // Viewing a folder: new files go into it (2.18.0).
            if (folders && filters.folder && filters.folder !== 'none') form.append('folder_id', filters.folder);
            try {
                await axios.post('/admin/media', form, {
                    headers: { Accept: 'application/json' },
                    onUploadProgress: (e) => setUploads((u) => u.map((x) => (x.id === id ? { ...x, progress: Math.round((e.loaded / (e.total || 1)) * 100) } : x))),
                });
                setUploads((u) => u.filter((x) => x.id !== id));
                sent++;
            } catch (e) {
                const errors = e.response?.data?.errors;
                const message = (errors && Object.values(errors)[0]?.[0]) || e.response?.data?.message || __('Upload failed');
                setUploads((u) => u.map((x) => (x.id === id ? { ...x, error: message } : x)));
            }
        }
        if (sent) router.reload({ only: ['media', 'months', 'folders', 'unfiledCount', 'totalCount'] });
    };

    const dragging = usePageFileDrop(upload);

    return (
        <AdminLayout title={__("Media Library")} viewOptions={{ screen: 'media', perPage: media.per_page, extra: <MediaViewOptions /> }}>
            <div className="mb-4 flex flex-wrap items-center gap-3">
                <h1 className="text-2xl font-semibold tracking-tight">{__("Media Library")}</h1>
                <Button variant="secondary" size="sm" onClick={() => setShowUploader((s) => !s)}>
                    {__("Add Media File")}
                </Button>
            </div>

            {showUploader && (
                <div className={cx('mb-5 flex flex-col items-center justify-center gap-3 rounded-lg border-2 border-dashed bg-white py-10 text-center', dragging ? 'border-brand-500 bg-brand-50' : 'border-slate-300')}>
                    <UploadCloud className="size-10 text-slate-400" />
                    <p className="text-sm text-slate-600">{__("Drop files anywhere on this page to upload them")}</p>
                    <Button variant="secondary" onClick={() => fileInput.current?.click()}>
                        {__("Select Files")}
                    </Button>
                    <p className="text-xs text-slate-500">
                        {__("Largest file you can upload:")} {maxUploadKb >= 1024 ? Math.round((maxUploadKb / 1024) * 10) / 10 : maxUploadKb} {maxUploadKb >= 1024 ? __("MB. Allowed:") : __("KB. Allowed:")} {allowed.replaceAll(',', ', ')}
                    </p>
                    <input ref={fileInput} type="file" multiple className="hidden" onChange={(e) => (upload([...e.target.files]), (e.target.value = ''))} />
                </div>
            )}

            {uploads.length > 0 && (
                <div className="mb-4 space-y-2">
                    {uploads.map((u) => (
                        <div key={u.id} className="rounded border border-slate-200 bg-white px-3 py-2 text-sm">
                            <div className="flex justify-between">
                                <span className="truncate">{u.name}</span>
                                <span className={cx('flex items-center gap-2', u.error ? 'text-red-600' : 'text-slate-500')}>
                                    {u.error || `${u.progress}%`}
                                    {u.error && (
                                        <button type="button" className="rounded p-0.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label={__('Dismiss')} onClick={() => setUploads((all) => all.filter((x) => x.id !== u.id))}>
                                            <X className="size-3.5" />
                                        </button>
                                    )}
                                </span>
                            </div>
                            {!u.error && (
                                <div className="mt-1 h-1.5 overflow-hidden rounded bg-slate-100">
                                    <div className="h-full bg-brand-600" style={{ width: `${u.progress}%` }} />
                                </div>
                            )}
                        </div>
                    ))}
                </div>
            )}

            <div className="mb-4 flex flex-wrap items-center gap-2 rounded-lg border border-slate-200 bg-white p-3">
                <Select value={filters.type || ''} onChange={(e) => visit({ type: e.target.value || undefined, page: undefined })} className="w-44" options={{ '': 'All media items', image: 'Images', video: 'Video', audio: 'Audio', document: 'Documents' }} />
                <Select value={filters.m || ''} onChange={(e) => visit({ m: e.target.value || undefined, page: undefined })} className="w-40" placeholder={__("All dates")} options={months.map((m) => ({ value: m, label: m }))} />
                <Select value={filters.attached || ''} onChange={(e) => visit({ attached: e.target.value || undefined, page: undefined })} className="w-48" aria-label={__("Uploaded to")} options={{ '': __('Attached or not'), attached: __('Uploaded to an item'), unattached: __('Unattached') }} />
                <LayoutSwitch />
                <Button
                    variant="secondary"
                    disabled={!selectMode && !media.data.length}
                    title={!selectMode && !media.data.length ? __('Nothing to select yet') : undefined}
                    onClick={() => (setSelectMode((s) => !s), setSelected([]))}
                >
                    {selectMode ? __('Cancel') : __('Bulk select')}
                </Button>
                {selectMode && folders && (
                    <Select
                        value=""
                        disabled={!selected.length}
                        className="w-48"
                        aria-label={__("Move to folder")}
                        onChange={(e) => e.target.value !== '' && router.post('/admin/media/move', { ids: selected, folder_id: e.target.value === 'none' ? null : e.target.value }, { preserveScroll: true, onSuccess: () => (setSelected([]), setSelectMode(false)) })}
                        options={[{ value: '', label: __('Move to folder…') }, { value: 'none', label: __('(no folder)') }, ...folders.map((f) => ({ value: String(f.id), label: `${'— '.repeat(f.depth)}${f.name}` }))]}
                    />
                )}
                {selectMode && (
                    <Button
                        variant="danger"
                        disabled={!selected.length}
                        onClick={() => window.confirm(`Delete ${selected.length} file(s) permanently?`) && router.post('/admin/media/bulk-delete', { ids: selected }, { onSuccess: () => (setSelected([]), setSelectMode(false)) })}
                    >
                        {__("Delete permanently")}
                    </Button>
                )}
                <div className="ml-auto">
                    <SearchBox value={filters.s} onSearch={(s) => visit({ s, page: undefined })} placeholder={__("Search media")} />
                </div>
            </div>

            <div className={folders ? 'grid gap-4 md:grid-cols-[220px_minmax(0,1fr)]' : ''}>
                {folders && <FolderSidebar folders={folders} active={filters.folder ?? ''} totalCount={totalCount} unfiledCount={unfiledCount} onOpen={(folder) => visit({ folder: folder || undefined, page: undefined })} selected={selected} />}
                <div className="min-w-0">
                    {media.data.length ? (
                        <MediaItems
                            items={media.data}
                            selectMode={selectMode}
                            selected={selected}
                            draggable={!!folders}
                            onToggle={(id) => setSelected((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]))}
                            onToggleAll={(on) => setSelected(on ? media.data.map((m) => m.id) : [])}
                            onOpen={setDetails}
                        />
                    ) : (
                        <Card>
                            <EmptyState icon={Images} title={__("Nothing in the media library matches.")} />
                        </Card>
                    )}
                    <div className="mt-4">
                        <Pagination meta={media} />
                    </div>
                </div>
            </div>

            {details && <Details item={details} onClose={() => setDetails(null)} onChange={setDetails} />}
            {dragging && (
                <div className="pointer-events-none fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/40 p-6 backdrop-blur-[1px]">
                    <div className="flex flex-col items-center gap-3 rounded-xl border-2 border-dashed border-white/80 bg-white/95 px-12 py-10 text-center shadow-xl">
                        <UploadCloud className="size-12 text-brand-600" />
                        <p className="text-lg font-semibold text-slate-800">{__('Drop files to upload')}</p>
                        <p className="text-xs text-slate-500">{__('They will be added to your Media Library straight away.')}</p>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}

function Details({ item, onClose, onChange }) {
    const [data, setData] = useState({ title: item.title || '', alt: item.alt || '', caption: item.caption || '', description: item.description || '' });
    const [saving, setSaving] = useState(false);
    const [editing, setEditing] = useState(false);
    const [flash, setFlash] = useState('');
    const [version, setVersion] = useState(0); // new preview after an edit, even at the same address
    // After "Save as copy" this window shows the copy: load its fields.
    useEffect(() => {
        setData({ title: item.title || '', alt: item.alt || '', caption: item.caption || '', description: item.description || '' });
    }, [item.id]);

    if (editing) {
        return (
            <ImageEditor
                item={item}
                onClose={() => setEditing(false)}
                onSaved={(media, mode) => {
                    setEditing(false);
                    setVersion(Date.now());
                    router.reload({ only: ['media'], preserveScroll: true });
                    setFlash(mode === 'copy' ? __('Saved as a new file. You are now looking at the copy.') : mode === 'restore' ? __('The original image is back.') : __('Image saved. The original is kept, so you can restore it.'));
                    onChange?.(media);
                }}
            />
        );
    }

    const save = () => {
        setSaving(true);
        router.put(`/admin/media/${item.id}`, data, { preserveScroll: true, onFinish: () => setSaving(false), onSuccess: onClose });
    };

    return (
        <Modal
            open
            onClose={onClose}
            size="lg"
            title={__("Attachment details")}
            footer={
                <>
                    <Button variant="danger-ghost" className="mr-auto" onClick={() => window.confirm(__("Delete this file permanently?")) && router.delete(`/admin/media/${item.id}`, { onSuccess: onClose })}>
                        {__("Delete permanently")}
                    </Button>
                    <Button variant="secondary" onClick={onClose}>
                        {__("Close")}
                    </Button>
                    <Button onClick={save} loading={saving}>
                        {__("Save")}
                    </Button>
                </>
            }
        >
            <div className="grid gap-6 md:grid-cols-[1fr_300px]">
                <div className="flex flex-col items-center justify-center gap-3 rounded-lg bg-slate-100 p-3">
                    {item.is_image ? (
                        <>
                            <img src={(item.sizes?.large || item.url) + (version ? `?v=${version}` : '')} alt="" className="max-h-[60vh] rounded" />
                            {item.editable && (
                                <Button variant="secondary" size="sm" icon={Crop} onClick={() => setEditing(true)}>
                                    {__('Edit Image')}
                                </Button>
                            )}
                        </>
                    ) : item.mime_type.startsWith('video/') ? (
                        <video src={item.url} controls className="max-h-[60vh] w-full" />
                    ) : item.mime_type.startsWith('audio/') ? (
                        <audio src={item.url} controls className="w-full" />
                    ) : (
                        <FileText className="size-16 text-slate-400" />
                    )}
                </div>
                <div className="space-y-3 text-sm">
                    {flash && <p className="rounded-md bg-emerald-50 px-3 py-2 text-xs font-medium text-emerald-800" role="status">{flash}</p>}
                    <dl className="space-y-1 text-xs text-slate-600">
                        <div><strong>{__("Uploaded on:")}</strong> {item.date}</div>
                        {item.uploaded_by && <div><strong>{__("Uploaded by:")}</strong> {item.uploaded_by}</div>}
                        <div className="break-all"><strong>{__("File name:")}</strong> {item.filename}</div>
                        <div><strong>{__("File type:")}</strong> {item.mime_type}</div>
                        <div><strong>{__("File size:")}</strong> {item.size_human}</div>
                        {item.width && <div><strong>{__("Dimensions:")}</strong> {item.width} by {item.height} pixels</div>}
                        {item.edited && <div className="text-amber-700"><strong>{__("Edited:")}</strong> {__("the original is kept. Edit Image → Restore original image puts it back.")}</div>}
                    </dl>
                    <UploadedTo item={item} onChange={(m) => (onChange?.(m), router.reload({ only: ['media'], preserveScroll: true }))} />
                    <UsedIn item={item} />
                    {item.can_edit && (
                        <ReplaceFile
                            item={item}
                            onReplaced={(m, message) => {
                                setVersion(Date.now());
                                setFlash(message);
                                onChange?.(m);
                                router.reload({ only: ['media'], preserveScroll: true });
                            }}
                        />
                    )}
                    {item.is_image && (
                        <label className="block text-xs font-medium text-slate-600">
                            {__("Alternative Text")}
                            <Input className="mt-1" value={data.alt} onChange={(e) => setData({ ...data, alt: e.target.value })} />
                        </label>
                    )}
                    <label className="block text-xs font-medium text-slate-600">
                        {__("Title")}
                        <Input className="mt-1" value={data.title} onChange={(e) => setData({ ...data, title: e.target.value })} />
                    </label>
                    <label className="block text-xs font-medium text-slate-600">
                        {__("Caption")}
                        <Textarea className="mt-1" rows={2} value={data.caption} onChange={(e) => setData({ ...data, caption: e.target.value })} />
                    </label>
                    <label className="block text-xs font-medium text-slate-600">
                        {__("Description")}
                        <Textarea className="mt-1" rows={2} value={data.description} onChange={(e) => setData({ ...data, description: e.target.value })} />
                    </label>
                    <label className="block text-xs font-medium text-slate-600">
                        {__("File URL")}
                        <div className="mt-1 flex gap-2">
                            <Input readOnly value={item.url} onFocus={(e) => e.target.select()} className="text-xs" />
                            <CopyButton text={item.url} message={__("File URL copied")} />
                        </div>
                    </label>
                </div>
            </div>
        </Modal>
    );
}

/* ------------------------------------------------------------------ View Options for the library */

const GRID = {
    small: 'grid grid-cols-3 gap-2 sm:grid-cols-5 md:grid-cols-6 lg:grid-cols-8 2xl:grid-cols-12',
    medium: 'grid grid-cols-2 gap-3 sm:grid-cols-4 md:grid-cols-5 lg:grid-cols-6 2xl:grid-cols-8',
    large: 'grid grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-5',
};

/** Grid or list, chosen with the switch beside the filters or in View Options (saved per user). */
function MediaItems({ items, selectMode, selected, onToggle, onToggleAll, onOpen, draggable = false }) {
    const [layout] = useViewSetting('layout', 'grid');
    const click = (m) => (selectMode ? onToggle(m.id) : onOpen(m));
    // Drag files onto a folder (2.18.0): the selection when this file is part of it, else just this file.
    const dragProps = (m) =>
        draggable
            ? {
                  draggable: true,
                  onDragStart: (e) => {
                      const ids = selected.includes(m.id) ? selected : [m.id];
                      e.dataTransfer.setData('application/x-cms-media', JSON.stringify(ids));
                      e.dataTransfer.effectAllowed = 'move';
                  },
              }
            : {};

    if (layout === 'list') {
        const all = items.length > 0 && items.every((m) => selected.includes(m.id));
        return (
            <div className="overflow-x-auto rounded-lg border border-slate-200 bg-white shadow-sm">
                <table className="w-full text-sm" data-view-columns="">
                    <thead className="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            {selectMode && (
                                <th className="w-10 px-3 py-2.5" data-view-col="none">
                                    <input type="checkbox" className="rounded border-slate-300 text-brand-600" checked={all} onChange={(e) => onToggleAll(e.target.checked)} aria-label={__('Select all')} />
                                </th>
                            )}
                            <th className="w-16 px-3 py-2.5" data-view-col="none"><span className="sr-only">{__('Preview')}</span></th>
                            <th className="px-3 py-2.5">{__('File')}</th>
                            <th className="px-3 py-2.5">{__('Type')}</th>
                            <th className="px-3 py-2.5">{__('Size')}</th>
                            <th className="px-3 py-2.5">{__('Dimensions')}</th>
                            <th className="px-3 py-2.5">{__('Uploaded by')}</th>
                            <th className="px-3 py-2.5">{__('Date')}</th>
                            <th className="px-3 py-2.5" data-view-col="none"><span className="sr-only">{__('Actions')}</span></th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {items.map((m) => {
                            const isSel = selected.includes(m.id);
                            return (
                                <tr key={m.id} className={cx('align-middle hover:bg-slate-50', isSel && 'bg-brand-50/60')} {...dragProps(m)}>
                                    {selectMode && (
                                        <td className="px-3 py-2">
                                            <input type="checkbox" className="rounded border-slate-300 text-brand-600" checked={isSel} onChange={() => onToggle(m.id)} aria-label={`${__('Select')} ${m.title || m.filename}`} />
                                        </td>
                                    )}
                                    <td className="px-3 py-2">
                                        <button type="button" onClick={() => click(m)} className="block size-12 overflow-hidden rounded-md border border-slate-200 bg-slate-50" aria-label={m.title || m.filename}>
                                            {m.is_image ? <img src={m.thumb || m.url} alt="" className="size-full object-cover" loading="lazy" /> : <span className="grid size-full place-items-center text-slate-400"><FileText className="size-5" /></span>}
                                        </button>
                                    </td>
                                    <td className="max-w-xs px-3 py-2">
                                        <button type="button" onClick={() => click(m)} className="block max-w-full truncate text-left font-medium text-slate-800 hover:text-brand-700 hover:underline">
                                            {m.title || m.filename}
                                        </button>
                                        <span className="block truncate text-xs text-slate-500">{m.filename}</span>
                                    </td>
                                    <td className="whitespace-nowrap px-3 py-2 text-slate-600">{fileType(m)}</td>
                                    <td className="whitespace-nowrap px-3 py-2 text-slate-600">{m.size_human}</td>
                                    <td className="whitespace-nowrap px-3 py-2 text-slate-600">{m.width && m.height ? `${m.width} × ${m.height}` : '—'}</td>
                                    <td className="whitespace-nowrap px-3 py-2 text-slate-600">{m.uploaded_by || '—'}</td>
                                    <td className="whitespace-nowrap px-3 py-2 text-slate-600">{m.date}</td>
                                    <td className="whitespace-nowrap px-3 py-2 text-right">
                                        <div className="flex items-center justify-end gap-2">
                                            <CopyButton text={m.url} label={__('Copy URL')} message={__('File URL copied')} />
                                            {!selectMode && <Button size="sm" variant="secondary" onClick={() => onOpen(m)}>{__('Details')}</Button>}
                                        </div>
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        );
    }

    return (
        <MediaGrid>
            {items.map((m) => {
                const isSel = selected.includes(m.id);
                return (
                    <button
                        key={m.id}
                        type="button"
                        {...dragProps(m)}
                        onClick={() => click(m)}
                        className={cx('group relative aspect-square overflow-hidden rounded-lg border-2 bg-white shadow-sm', isSel ? 'border-brand-600' : 'border-transparent hover:border-slate-300')}
                    >
                        {m.is_image ? (
                            <img src={m.thumb || m.url} alt={m.alt || ''} className="size-full object-cover" loading="lazy" />
                        ) : (
                            <span className="flex size-full flex-col items-center justify-center gap-2 p-3 text-xs text-slate-500">
                                <FileText className="size-8" />
                                <span className="line-clamp-2 break-all">{m.filename}</span>
                            </span>
                        )}
                        {isSel && (
                            <span className="absolute right-1.5 top-1.5 grid size-6 place-items-center rounded-full bg-brand-600 text-white">
                                <Check className="size-4" />
                            </span>
                        )}
                        <TileName m={m} />
                    </button>
                );
            })}
        </MediaGrid>
    );
}

/** "PNG image", "MP4 video", "MP3 audio", or the file's extension for documents ("PDF", "DOCX", "TXT"). */
function fileType(m) {
    const [kind, sub = ''] = String(m.mime_type || '').split('/');
    const fromName = (String(m.filename || '').match(/\.([a-z0-9]{1,8})$/i) || [])[1];
    const ext = (fromName || sub.split(/[.+;-]/).pop() || '').toUpperCase();
    if (kind === 'image') return `${ext === 'JPG' ? 'JPEG' : ext} ${__('image')}`;
    if (kind === 'video') return `${ext} ${__('video')}`;
    if (kind === 'audio') return `${ext} ${__('audio')}`;
    return ext || __('File');
}

/** The Grid | List switch beside the filters. */
function LayoutSwitch() {
    const [layout, setLayout] = useViewSetting('layout', 'grid');
    const opt = (value, Icon, label) => (
        <button
            type="button"
            onClick={() => setLayout(value)}
            aria-pressed={layout === value}
            title={label}
            className={cx(
                'inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium transition',
                layout === value ? 'bg-brand-600 text-white' : 'bg-white text-slate-600 hover:bg-slate-100 hover:text-slate-900',
            )}
        >
            <Icon className="size-4" aria-hidden="true" />
            <span className="max-sm:sr-only">{label}</span>
        </button>
    );
    return (
        <div className="inline-flex overflow-hidden rounded-md border border-slate-300 shadow-sm" role="group" aria-label={__('Display')}>
            {opt('grid', LayoutGrid, __('Grid'))}
            <span className="w-px bg-slate-300" aria-hidden="true" />
            {opt('list', ListIcon, __('List'))}
        </div>
    );
}

function MediaGrid({ children }) {
    const [size] = useViewSetting('size', 'medium');
    return <div className={GRID[size] || GRID.medium}>{children}</div>;
}

function TileName({ m }) {
    const [names] = useViewSetting('names', false);
    if (!names || !m.is_image) return null;
    return <span className="absolute inset-x-0 bottom-0 truncate bg-slate-900/70 px-2 py-1 text-left text-[11px] text-white">{m.filename}</span>;
}

function MediaViewOptions() {
    const [size, setSize] = useViewSetting('size', 'medium');
    const [names, setNames] = useViewSetting('names', false);
    const [layout, setLayout] = useViewSetting('layout', 'grid');
    return (
        <>
        <fieldset className="mb-4">
            <legend className="mb-2 text-sm font-semibold text-slate-800">{__('Display')}</legend>
            <div className="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-slate-700">
                {[['grid', __('Grid')], ['list', __('List')]].map(([v, label]) => (
                    <label key={v} className="inline-flex items-center gap-2">
                        <input type="radio" name="media-layout" className="border-slate-300 text-brand-600" checked={layout === v} onChange={() => setLayout(v)} />
                        {label}
                    </label>
                ))}
            </div>
        </fieldset>
        <fieldset disabled={layout === 'list'} className={cx(layout === 'list' && 'opacity-50')}>
            <legend className="mb-2 text-sm font-semibold text-slate-800">{__('Thumbnails')}</legend>
            <div className="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-slate-700">
                {[['small', __('Small')], ['medium', __('Medium')], ['large', __('Large')]].map(([v, label]) => (
                    <label key={v} className="inline-flex items-center gap-2">
                        <input type="radio" name="media-size" className="border-slate-300 text-brand-600" checked={size === v} onChange={() => setSize(v)} />
                        {label}
                    </label>
                ))}
                <label className="inline-flex items-center gap-2">
                    <input type="checkbox" className="rounded border-slate-300 text-brand-600" checked={!!names} onChange={(e) => setNames(e.target.checked)} />
                    {__('Show file names')}
                </label>
            </div>
        </fieldset>
        </>
    );
}

/**
 * Watches the whole window for files dragged in from the computer.
 * Returns true while files are over the page; dropping them calls onFiles.
 * Drags that start inside the page (a thumbnail, selected text) are ignored.
 */
function usePageFileDrop(onFiles) {
    const [dragging, setDragging] = useState(false);
    const handler = useRef(onFiles);
    handler.current = onFiles;

    useEffect(() => {
        let depth = 0;
        let internal = false;
        const hasFiles = (e) => !internal && [...(e.dataTransfer?.types || [])].includes('Files');

        const onDragStart = () => (internal = true);
        const onDragEnd = () => ((internal = false), (depth = 0), setDragging(false));
        const onEnter = (e) => {
            if (!hasFiles(e)) return;
            e.preventDefault();
            depth++;
            setDragging(true);
        };
        const onOver = (e) => {
            if (!hasFiles(e)) return;
            e.preventDefault();
            e.dataTransfer.dropEffect = 'copy';
        };
        const onLeave = (e) => {
            if (!hasFiles(e)) return;
            depth = Math.max(0, depth - 1);
            if (depth === 0) setDragging(false);
        };
        const onDrop = (e) => {
            if (!hasFiles(e)) return;
            e.preventDefault(); // never let the browser open the file instead
            depth = 0;
            setDragging(false);
            if (e.dataTransfer.files?.length) handler.current([...e.dataTransfer.files]);
        };

        window.addEventListener('dragstart', onDragStart);
        window.addEventListener('dragend', onDragEnd);
        window.addEventListener('dragenter', onEnter);
        window.addEventListener('dragover', onOver);
        window.addEventListener('dragleave', onLeave);
        window.addEventListener('drop', onDrop);
        return () => {
            window.removeEventListener('dragstart', onDragStart);
            window.removeEventListener('dragend', onDragEnd);
            window.removeEventListener('dragenter', onEnter);
            window.removeEventListener('dragover', onOver);
            window.removeEventListener('dragleave', onLeave);
            window.removeEventListener('drop', onDrop);
        };
    }, []);

    return dragging;
}

/* ------------------------------------------------------------------ Folders (2.18.0) */

/** Folder list beside the library: open a folder, add, rename or delete one, and drop files on it to move them. */
function FolderSidebar({ folders, active, totalCount, unfiledCount, onOpen }) {
    const [adding, setAdding] = useState(false);
    const [editing, setEditing] = useState(null);
    const [name, setName] = useState('');
    const [over, setOver] = useState(null);
    const activeFolder = folders.find((f) => String(f.id) === String(active));

    const drop = (e, folderId) => {
        e.preventDefault();
        setOver(null);
        let ids = [];
        try {
            ids = JSON.parse(e.dataTransfer.getData('application/x-cms-media') || '[]');
        } catch {
            ids = [];
        }
        if (ids.length) router.post('/admin/media/move', { ids, folder_id: folderId }, { preserveScroll: true, preserveState: true });
    };
    const dropProps = (key, folderId) => ({
        onDragOver: (e) => {
            if ([...e.dataTransfer.types].includes('application/x-cms-media')) {
                e.preventDefault();
                setOver(key);
            }
        },
        onDragLeave: () => setOver((o) => (o === key ? null : o)),
        onDrop: (e) => drop(e, folderId),
    });
    const item = (key, label, count, icon, folderId, depth = 0) => {
        const Icon = icon;
        const isActive = String(active) === String(key);
        return (
            <li key={key}>
                <button
                    type="button"
                    onClick={() => onOpen(key)}
                    {...(key === '' ? {} : dropProps(key, folderId))}
                    className={cx('flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm', isActive ? 'bg-brand-50 font-medium text-brand-800' : 'text-slate-700 hover:bg-slate-100', over === key && 'ring-2 ring-brand-500')}
                    style={{ paddingLeft: 8 + depth * 14 }}
                >
                    <Icon className="size-4 shrink-0 text-slate-400" />
                    <span className="min-w-0 flex-1 truncate">{label}</span>
                    <span className="text-xs text-slate-400">{count}</span>
                </button>
            </li>
        );
    };
    const submit = (e) => {
        e.preventDefault();
        if (!name.trim()) return;
        if (editing) router.put(`/admin/media/folders/${editing.id}`, { name, parent_id: editing.parent_id }, { preserveScroll: true, onSuccess: () => setEditing(null) });
        else router.post('/admin/media/folders', { name, parent_id: activeFolder?.id || null }, { preserveScroll: true, onSuccess: () => setAdding(false) });
    };

    return (
        <aside className="cms-media-folders h-fit rounded-lg border border-slate-200 bg-white p-2 md:sticky md:top-4">
            <div className="mb-1 flex items-center justify-between px-2 pt-1">
                <span className="text-xs font-semibold uppercase tracking-wider text-slate-500">{__('Folders')}</span>
                <button type="button" onClick={() => (setAdding(true), setEditing(null), setName(''))} className="rounded p-1 text-slate-500 hover:bg-slate-100 hover:text-brand-700" title={activeFolder ? __('New folder inside this one') : __('New folder')} aria-label={__('New folder')}>
                    <FolderPlus className="size-4" />
                </button>
            </div>
            {(adding || editing) && (
                <form onSubmit={submit} className="mb-2 space-y-1.5 px-1">
                    <Input autoFocus value={name} onChange={(e) => setName(e.target.value)} placeholder={__('Folder name')} className="py-1 text-sm" onKeyDown={(e) => e.key === 'Escape' && (setAdding(false), setEditing(null))} />
                    {adding && activeFolder && <p className="text-[11px] text-slate-500">{__('Inside')} “{activeFolder.name}”</p>}
                    <div className="flex gap-1.5">
                        <Button type="submit" size="sm">{editing ? __('Rename') : __('Add')}</Button>
                        <Button type="button" size="sm" variant="secondary" onClick={() => (setAdding(false), setEditing(null))}>{__('Cancel')}</Button>
                    </div>
                </form>
            )}
            <ul className="space-y-0.5">
                {item('', __('All files'), totalCount, Images)}
                {item('none', __('Not in a folder'), unfiledCount, Folder, null)}
                {folders.map((f) => item(String(f.id), f.name, f.count, String(active) === String(f.id) ? FolderOpen : Folder, f.id, f.depth))}
            </ul>
            {activeFolder && !editing && !adding && (
                <div className="mt-2 flex gap-1 border-t border-slate-100 px-1 pt-2">
                    <Button size="sm" variant="secondary" icon={Pencil} onClick={() => (setEditing(activeFolder), setName(activeFolder.name))}>{__('Rename')}</Button>
                    <Button size="sm" variant="danger-ghost" icon={Trash2} onClick={() => window.confirm(__('Delete this folder? Its files stay in the library and move up a level.')) && router.delete(`/admin/media/folders/${activeFolder.id}`, { preserveScroll: true, onSuccess: () => onOpen('') })}>{__('Delete')}</Button>
                </div>
            )}
            {folders.length === 0 && !adding && <p className="px-2 pb-1 pt-2 text-xs text-slate-500">{__('Group files into folders. Drag files onto a folder to move them; their addresses never change.')}</p>}
        </aside>
    );
}

/* ------------------------------------------------------------------ Replace file, uploaded to, used in (2.18.0) */

function ReplaceFile({ item, onReplaced }) {
    const input = useRef(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const send = async (file) => {
        if (!file) return;
        const ext = (n) => (n.split('.').pop() || '').toLowerCase();
        if (ext(file.name) !== ext(item.filename) && !window.confirm(__('This file is a different type, so it gets a new name and links to the old file in your entries are updated. Continue?'))) return;
        setBusy(true);
        setError('');
        const form = new FormData();
        form.append('file', file);
        try {
            const { data } = await axios.post(`/admin/media/${item.id}/replace`, form, { headers: { Accept: 'application/json' } });
            onReplaced(data.media, data.message);
        } catch (e) {
            const errs = e.response?.data?.errors;
            setError((errs && Object.values(errs)[0]?.[0]) || e.response?.data?.message || __('The file could not be replaced.'));
        } finally {
            setBusy(false);
        }
    };
    return (
        <div>
            <Button variant="secondary" size="sm" icon={RefreshCw} loading={busy} onClick={() => input.current?.click()}>
                {__('Replace file')}
            </Button>
            <input ref={input} type="file" className="hidden" onChange={(e) => (send(e.target.files[0]), (e.target.value = ''))} />
            {error && <p className="mt-1 text-xs text-red-600">{error}</p>}
        </div>
    );
}

function UploadedTo({ item, onChange }) {
    const [picking, setPicking] = useState(false);
    const [q, setQ] = useState('');
    const [results, setResults] = useState([]);
    useEffect(() => {
        if (!picking) return;
        const t = setTimeout(() => axios.get('/admin/media/attach-search', { params: { s: q } }).then(({ data }) => setResults(data.entries || [])), 250);
        return () => clearTimeout(t);
    }, [q, picking]);
    const attach = (entryId) => axios.post(`/admin/media/${item.id}/attach`, { entry_id: entryId }, { headers: { Accept: 'application/json' } }).then(({ data }) => (setPicking(false), onChange(data.media)));

    return (
        <div className="text-xs text-slate-600">
            <strong>{__('Uploaded to:')}</strong>{' '}
            {item.uploaded_to ? (
                <>
                    <a href={item.uploaded_to.edit_url} className="text-brand-700 hover:underline">{item.uploaded_to.title}</a>
                    {item.can_edit && (
                        <button type="button" className="ml-2 text-red-600 hover:underline" onClick={() => attach(null)}>
                            {__('Detach')}
                        </button>
                    )}
                </>
            ) : (
                <>
                    <span>{__('(unattached)')}</span>
                    {item.can_edit && !picking && (
                        <button type="button" className="ml-2 inline-flex items-center gap-1 text-brand-700 hover:underline" onClick={() => setPicking(true)}>
                            <Link2 className="size-3" />
                            {__('Attach')}
                        </button>
                    )}
                </>
            )}
            {picking && (
                <div className="mt-1.5 rounded-md border border-slate-200 p-2">
                    <Input autoFocus value={q} onChange={(e) => setQ(e.target.value)} placeholder={__('Search entries and pages')} className="py-1 text-xs" />
                    <ul className="mt-1 max-h-40 overflow-y-auto">
                        {results.map((r) => (
                            <li key={r.id}>
                                <button type="button" onClick={() => attach(r.id)} className="flex w-full justify-between gap-2 rounded px-1.5 py-1 text-left hover:bg-slate-100">
                                    <span className="truncate">{r.title}</span>
                                    <span className="text-slate-400">{r.type}</span>
                                </button>
                            </li>
                        ))}
                    </ul>
                    <button type="button" className="mt-1 text-slate-500 hover:underline" onClick={() => setPicking(false)}>{__('Cancel')}</button>
                </div>
            )}
        </div>
    );
}

function UsedIn({ item }) {
    const [rows, setRows] = useState(null);
    useEffect(() => {
        setRows(null);
        axios.get(`/admin/media/${item.id}/usage`, { headers: { Accept: 'application/json' } }).then(({ data }) => setRows(data.used_in || [])).catch(() => setRows([]));
    }, [item.id, item.version]);
    return (
        <div className="text-xs text-slate-600">
            <strong>{__('Used in:')}</strong>{' '}
            {rows === null ? (
                <span className="text-slate-400">{__('checking…')}</span>
            ) : rows.length ? (
                <ul className="mt-0.5 space-y-0.5">
                    {rows.map((r) => (
                        <li key={r.id}>
                            <a href={r.edit_url} className="text-brand-700 hover:underline">{r.title}</a> <span className="text-slate-400">({r.how === 'featured' ? __('featured image') : __('content')})</span>
                        </li>
                    ))}
                </ul>
            ) : (
                <span>{__('not used in any entry or page')}</span>
            )}
        </div>
    );
}

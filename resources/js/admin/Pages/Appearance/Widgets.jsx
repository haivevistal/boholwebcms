/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ChevronDown, Copy, GripVertical, Plus, Trash2 } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import AdminLayout from '../../Layouts/AdminLayout';
import FieldRenderer from '../../Components/FieldRenderer';
import Icon from '../../Components/Icon';
import { Badge, Button, Card, Label, Notice, PageHeader, Select, cx } from '../../Components/ui';
import { __ } from '../../../shared/i18n';

const INACTIVE = '__inactive';

const newId = (type) => `${type}-${Math.random().toString(16).slice(2, 10)}`;
const clone = (v) => JSON.parse(JSON.stringify(v ?? {}));

/** Design and Branding → Content Blocks: drag widgets into the template's areas and configure them. */
export default function Widgets({ types, areas, inactive, max, template }) {
    const typeMap = useMemo(() => Object.fromEntries(types.map((t) => [t.type, t])), [types]);
    const initial = () => ({
        ...Object.fromEntries(areas.map((a) => [a.id, a.widgets])),
        [INACTIVE]: inactive,
    });
    const [lists, setLists] = useState(initial);
    const [open, setOpen] = useState({});
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const [drag, setDrag] = useState(null); // {from, index} | {type}
    const [over, setOver] = useState(null); // {area, index}
    const [addTo, setAddTo] = useState(areas[0]?.id ?? INACTIVE);

    useEffect(() => {
        if (!dirty) return;
        const warn = (e) => {
            e.preventDefault();
            e.returnValue = '';
        };
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    const change = (fn) => {
        setLists((prev) => fn(clone(prev)));
        setDirty(true);
    };

    const areaName = (id) => (id === INACTIVE ? 'Inactive blocks' : areas.find((a) => a.id === id)?.name || id);
    const areaOptions = [...areas.map((a) => ({ value: a.id, label: a.name })), { value: INACTIVE, label: __("Inactive blocks") }];

    const add = (type, area, index = null) =>
        change((l) => {
            const list = (l[area] ||= []);
            if (list.length >= max) return l;
            const widget = { id: newId(type), type, settings: clone(typeMap[type]?.defaults) };
            list.splice(index ?? list.length, 0, widget);
            setOpen((o) => ({ ...o, [widget.id]: true }));
            return l;
        });

    const move = (from, index, to, at) =>
        change((l) => {
            const [w] = l[from].splice(index, 1);
            const target = (l[to] ||= []);
            if (from !== to && target.length >= max) {
                l[from].splice(index, 0, w);
                return l;
            }
            target.splice(Math.max(0, Math.min(at, target.length)), 0, w);
            return l;
        });

    const remove = (area, index) => change((l) => (l[area].splice(index, 1), l));

    const duplicate = (area, index) =>
        change((l) => {
            const w = clone(l[area][index]);
            l[area].splice(index + 1, 0, { ...w, id: newId(w.type) });
            return l;
        });

    const setSetting = (area, index, name, value) =>
        change((l) => {
            l[area][index].settings = { ...l[area][index].settings, [name]: value };
            return l;
        });

    const drop = (area, index) => {
        if (!drag) return;
        if (drag.type) add(drag.type, area, index);
        else {
            const at = drag.from === area && drag.index < index ? index - 1 : index;
            if (!(drag.from === area && drag.index === at)) move(drag.from, drag.index, area, at);
        }
        setDrag(null);
        setOver(null);
    };

    const save = () => {
        const payload = { areas: {}, inactive: lists[INACTIVE] || [] };
        areas.forEach((a) => (payload.areas[a.id] = lists[a.id] || []));
        router.put('/admin/widgets', payload, {
            preserveScroll: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
            onSuccess: (page) => {
                setDirty(false);
                const p = page.props;
                setLists({ ...Object.fromEntries(p.areas.map((a) => [a.id, a.widgets])), [INACTIVE]: p.inactive });
            },
        });
    };

    const renderArea = (id, name, description) => {
        const list = lists[id] || [];
        const dropZone = (index) => ({
            onDragOver: (e) => {
                if (!drag) return;
                e.preventDefault();
                e.stopPropagation();
                if (over?.area !== id || over?.index !== index) setOver({ area: id, index });
            },
            onDrop: (e) => {
                e.preventDefault();
                e.stopPropagation();
                drop(id, index);
            },
        });

        return (
            <Card
                key={id}
                title={
                    <span className="flex items-center gap-2">
                        {name}
                        <Badge>{list.length}</Badge>
                    </span>
                }
                className={cx(id === INACTIVE && 'border-dashed')}
            >
                {description && <p className="-mt-1 mb-3 text-sm text-slate-500">{description}</p>}
                <div {...dropZone(list.length)} className={cx('min-h-16 space-y-2 rounded-md p-1 transition', drag && 'bg-slate-50 ring-1 ring-slate-200 ring-dashed')} data-area={id}>
                    {list.length === 0 && (
                        <p className="py-4 text-center text-sm text-slate-400">
                            {id === INACTIVE ? 'Drag widgets here to remove them from your site but keep their settings.' : 'Drag a widget here, or use “Add” on the left.'}
                        </p>
                    )}
                    {list.map((w, i) => {
                        const type = typeMap[w.type];
                        const isOpen = !!open[w.id];
                        const title = w.settings?.title;
                        return (
                            <div key={w.id} {...dropZone(i)}>
                                {over?.area === id && over?.index === i && <div className="mb-2 h-1 rounded bg-indigo-400" />}
                                <div
                                    className={cx('rounded-md border bg-white shadow-sm', drag?.from === id && drag?.index === i ? 'opacity-40' : 'border-slate-200')}
                                    data-widget={w.id}
                                >
                                    <div
                                        className="flex cursor-move items-center gap-2 px-3 py-2"
                                        draggable
                                        onDragStart={(e) => {
                                            e.dataTransfer.effectAllowed = 'move';
                                            e.dataTransfer.setData('text/plain', w.id);
                                            setDrag({ from: id, index: i });
                                        }}
                                        onDragEnd={() => (setDrag(null), setOver(null))}
                                    >
                                        <GripVertical className="size-4 shrink-0 text-slate-400" />
                                        <Icon name={type?.icon} className="size-4 shrink-0 text-slate-500" />
                                        <button type="button" className="min-w-0 flex-1 truncate text-left text-sm font-medium" onClick={() => setOpen((o) => ({ ...o, [w.id]: !isOpen }))}>
                                            {type?.name || w.type}
                                            {title ? <span className="font-normal text-slate-500">: {title}</span> : null}
                                        </button>
                                        <button type="button" title={__("Move up")} disabled={i === 0} onClick={() => move(id, i, id, i - 1)} className="rounded p-1 text-slate-400 hover:text-slate-700 disabled:opacity-30">
                                            <ArrowUp className="size-4" />
                                        </button>
                                        <button type="button" title={__("Move down")} disabled={i === list.length - 1} onClick={() => move(id, i, id, i + 1)} className="rounded p-1 text-slate-400 hover:text-slate-700 disabled:opacity-30">
                                            <ArrowDown className="size-4" />
                                        </button>
                                        <button type="button" title={isOpen ? 'Close' : 'Edit'} onClick={() => setOpen((o) => ({ ...o, [w.id]: !isOpen }))} className="rounded p-1 text-slate-400 hover:text-slate-700">
                                            <ChevronDown className={cx('size-4 transition', isOpen && 'rotate-180')} />
                                        </button>
                                    </div>
                                    {isOpen && (
                                        <div className="space-y-4 border-t border-slate-100 px-3 py-3">
                                            {!type && <Notice type="warning">{__("This block's type is no longer available (its extension may be inactive). It is kept but not shown.")}</Notice>}
                                            {type?.fields.map((f) => (
                                                <div key={f.name}>
                                                    {!['checkbox', 'toggle'].includes(f.type) && <Label htmlFor={`field-${f.name}`}>{f.label}</Label>}
                                                    <FieldRenderer
                                                        field={{ ...f, width: f.width || 'large', ...(['checkbox', 'toggle'].includes(f.type) ? { description: f.label, description_inline: f.label } : {}) }}
                                                        value={w.settings?.[f.name]}
                                                        onChange={(v) => setSetting(id, i, f.name, v)}
                                                        context={{ widget: w, area: id }}
                                                    />
                                                    {f.description && !['checkbox', 'toggle'].includes(f.type) && <p className="mt-1 text-xs text-slate-500">{f.description}</p>}
                                                </div>
                                            ))}
                                            <div className="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3">
                                                <Select
                                                    aria-label={__("Move to area")}
                                                    value=""
                                                    onChange={(e) => e.target.value && move(id, i, e.target.value, Number.MAX_SAFE_INTEGER)}
                                                    options={[{ value: '', label: __("Move to…") }, ...areaOptions.filter((o) => o.value !== id)]}
                                                    className="max-w-48"
                                                />
                                                <Button variant="secondary" size="sm" icon={Copy} onClick={() => duplicate(id, i)}>
                                                    {__("Duplicate")}
                                                </Button>
                                                <button type="button" onClick={() => remove(id, i)} className="ml-auto inline-flex items-center gap-1 text-sm text-red-600 hover:underline">
                                                    <Trash2 className="size-4" /> {__("Delete")}
                                                </button>
                                            </div>
                                        </div>
                                    )}
                                </div>
                            </div>
                        );
                    })}
                    {over?.area === id && over?.index === list.length && list.length > 0 && <div className="h-1 rounded bg-indigo-400" />}
                </div>
            </Card>
        );
    };

    return (
        <AdminLayout title={__("Content Blocks")} wide>
            <PageHeader
                title={__("Content Blocks")}
                description={`Add content blocks to the areas of your template${template ? ` (${template})` : ''} — sidebars, footers and more. Drag blocks into an area, then click one to change its settings.`}
                actions={
                    <Button onClick={save} loading={saving} disabled={!dirty}>
                        {dirty ? 'Save content blocks' : 'Saved'}
                    </Button>
                }
            />

            {areas.length === 0 && (
                <Notice type="warning" className="mb-4">
                    {__("The active template has no block areas. Templates declare them with")} <code>"regions"</code> {__("in template.json; extensions can add more with")} <code>ContentBlock::area()</code>.
                </Notice>
            )}

            <div className="grid gap-6 lg:grid-cols-[18rem_1fr]">
                <div className="lg:sticky lg:top-4 lg:self-start">
                    <Card title={__("Available blocks")}>
                        <div className="mb-3 flex items-center gap-2">
                            <span className="text-sm text-slate-500">{__("Add to")}</span>
                            <Select value={addTo} onChange={(e) => setAddTo(e.target.value)} options={areaOptions} className="flex-1" aria-label={__("Area to add blocks to")} />
                        </div>
                        <ul className="max-h-[70vh] space-y-1 overflow-y-auto">
                            {types.map((t) => (
                                <li
                                    key={t.type}
                                    draggable
                                    onDragStart={(e) => {
                                        e.dataTransfer.effectAllowed = 'copy';
                                        e.dataTransfer.setData('text/plain', t.type);
                                        setDrag({ type: t.type });
                                    }}
                                    onDragEnd={() => (setDrag(null), setOver(null))}
                                    className="group flex cursor-grab items-start gap-2 rounded-md border border-transparent px-2 py-2 hover:border-slate-200 hover:bg-slate-50"
                                    data-type={t.type}
                                >
                                    <Icon name={t.icon} className="mt-0.5 size-4 shrink-0 text-slate-500" />
                                    <div className="min-w-0 flex-1">
                                        <div className="text-sm font-medium">{t.name}</div>
                                        {t.description && <div className="text-xs text-slate-500">{t.description}</div>}
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => add(t.type, addTo)}
                                        title={`Add to ${areaName(addTo)}`}
                                        className="rounded p-1 text-slate-400 hover:bg-white hover:text-indigo-600"
                                    >
                                        <Plus className="size-4" />
                                        <span className="sr-only">{__("Add")} {t.name}</span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </Card>
                </div>

                <div className="grid content-start gap-6 xl:grid-cols-2">
                    {areas.map((a) => renderArea(a.id, a.name, a.description))}
                    {renderArea(INACTIVE, 'Inactive widgets', 'Not shown on your site. Settings are kept, so you can use them again later.')}
                </div>
            </div>
        </AdminLayout>
    );
}

/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { router } from '@inertiajs/react';
import { ArrowDown, ArrowLeft, ArrowRight, ArrowUp, ChevronDown, GripVertical, Link2, Plus, Trash2 } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Badge, Button, Card, Checkbox, ConfirmButton, Input, Label, Notice, PageHeader, Select, cx } from '../../Components/ui';
import { __ } from '../../../shared/i18n';

/* ------------------------------------------------------------------ helpers */

const uid = () => 'n' + Math.random().toString(36).slice(2, 10);

/** Index just past the item's subtree (items are a flat list with `depth`). */
const subtreeEnd = (items, i) => {
    let j = i + 1;
    while (j < items.length && items[j].depth > items[i].depth) j++;
    return j;
};

/** Move items[from..to) so that it starts at `at` (an index in the list WITHOUT the block). */
const moveBlock = (items, from, to, at, depthDelta = 0) => {
    const block = items.slice(from, to).map((it) => ({ ...it, depth: it.depth + depthDelta }));
    const rest = [...items.slice(0, from), ...items.slice(to)];
    return [...rest.slice(0, at), ...block, ...rest.slice(at)];
};

const typeLabel = (item, sourceLabels) => {
    if (item.type === 'custom') return 'Custom Link';
    return sourceLabels[`${item.type}:${item.object}`] || item.object;
};

/** Order source items as a tree (pages, categories) with an indent level. */
const treeOrder = (items) => {
    if (!items.some((i) => i.parent_id)) return items.map((i) => ({ ...i, level: 0 }));
    const ids = new Set(items.map((i) => i.object_id));
    const byParent = {};
    items.forEach((i) => {
        const p = i.parent_id && ids.has(i.parent_id) ? i.parent_id : 0;
        (byParent[p] ||= []).push(i);
    });
    const out = [];
    const walk = (p, level) =>
        (byParent[p] || []).forEach((i) => {
            out.push({ ...i, level });
            walk(i.object_id, level + 1);
        });
    walk(0, 0);
    return out;
};

/* --------------------------------------------------------------- left column */

function SourcePanel({ source, open, onToggle, onAdd, disabled }) {
    const [query, setQuery] = useState('');
    const [checked, setChecked] = useState([]);
    const items = useMemo(() => treeOrder(source.items), [source.items]);
    const shown = query ? items.filter((i) => i.title.toLowerCase().includes(query.toLowerCase())) : items;
    const keyOf = (i) => `${i.object}:${i.object_id}`;

    return (
        <div className="border-b border-slate-200 last:border-0">
            <button type="button" onClick={onToggle} className="flex w-full items-center justify-between px-4 py-3 text-left text-sm font-medium text-slate-800 hover:bg-slate-50">
                {source.label}
                <ChevronDown className={cx('size-4 text-slate-400 transition-transform', open && 'rotate-180')} />
            </button>
            {open && (
                <div className="px-4 pb-4">
                    {items.length > 8 && <Input className="mb-2" placeholder={__("Search…")} value={query} onChange={(e) => setQuery(e.target.value)} />}
                    <div className="max-h-56 space-y-1 overflow-y-auto rounded-md border border-slate-200 p-2">
                        {shown.length === 0 && <p className="px-1 py-2 text-xs text-slate-500">{__("Nothing found.")}</p>}
                        {shown.map((i) => (
                            <div key={keyOf(i)} style={{ paddingLeft: i.level * 14 }}>
                                <Checkbox
                                    label={i.title || '(no title)'}
                                    checked={checked.includes(keyOf(i))}
                                    onChange={(e) => setChecked((c) => (e.target.checked ? [...c, keyOf(i)] : c.filter((k) => k !== keyOf(i))))}
                                />
                            </div>
                        ))}
                    </div>
                    <div className="mt-2 flex items-center justify-between">
                        <button type="button" className="text-xs text-brand-600 hover:underline" onClick={() => setChecked(shown.map(keyOf))}>
                            {__("Select all")}
                        </button>
                        <Button
                            size="sm"
                            variant="secondary"
                            disabled={disabled || checked.length === 0}
                            onClick={() => {
                                onAdd(items.filter((i) => checked.includes(keyOf(i))));
                                setChecked([]);
                            }}
                        >
                            {__("Add to menu")}
                        </Button>
                    </div>
                </div>
            )}
        </div>
    );
}

function CustomLinkPanel({ open, onToggle, onAdd, disabled }) {
    const [url, setUrl] = useState('https://');
    const [title, setTitle] = useState('');
    const valid = title.trim() && url.trim() && url.trim() !== 'https://' && !/^\s*(javascript|data|vbscript):/i.test(url);
    return (
        <div className="border-b border-slate-200 last:border-0">
            <button type="button" onClick={onToggle} className="flex w-full items-center justify-between px-4 py-3 text-left text-sm font-medium text-slate-800 hover:bg-slate-50">
                {__("Custom Links")}
                <ChevronDown className={cx('size-4 text-slate-400 transition-transform', open && 'rotate-180')} />
            </button>
            {open && (
                <div className="space-y-2 px-4 pb-4">
                    <div>
                        <Label>URL</Label>
                        <Input value={url} onChange={(e) => setUrl(e.target.value)} placeholder="https://example.com or /contact" />
                    </div>
                    <div>
                        <Label>{__("Link text")}</Label>
                        <Input value={title} onChange={(e) => setTitle(e.target.value)} />
                    </div>
                    <div className="flex justify-end">
                        <Button
                            size="sm"
                            variant="secondary"
                            disabled={disabled || !valid}
                            onClick={() => {
                                onAdd([{ type: 'custom', object: 'custom', object_id: null, title: title.trim(), url: url.trim() }]);
                                setTitle('');
                                setUrl('https://');
                            }}
                        >
                            {__("Add to menu")}
                        </Button>
                    </div>
                </div>
            )}
        </div>
    );
}

/* -------------------------------------------------------------- menu items */

function MenuItemRow({ item, index, items, maxDepth, sourceLabels, onChange, onMove, dragProps, dropTarget }) {
    const [open, setOpen] = useState(false);
    let prev = index - 1;
    while (prev >= 0 && items[prev].depth > item.depth) prev--;
    const canUp = prev >= 0 && items[prev].depth === item.depth;
    const end = subtreeEnd(items, index);
    const canDown = end < items.length && items[end].depth === item.depth;
    const canIn = index > 0 && items[index - 1].depth >= item.depth && item.depth + 1 < maxDepth;
    const canOut = item.depth > 0;
    const label = item.title || item.original_title || '(no title)';

    return (
        <li style={{ marginLeft: item.depth * 28 }} className={cx('rounded-md border bg-white', dropTarget ? 'border-brand-500 ring-2 ring-brand-200' : 'border-slate-200')} {...dragProps}>
            <div className="flex items-center gap-2 px-2 py-2">
                <GripVertical className="size-4 shrink-0 cursor-grab text-slate-400" aria-hidden />
                <button type="button" onClick={() => setOpen((o) => !o)} className="flex min-w-0 flex-1 items-center gap-2 text-left">
                    <span className="truncate text-sm font-medium text-slate-800">{label}</span>
                    {item.depth > 0 && <span className="shrink-0 text-xs text-slate-400">{__("sub item")}</span>}
                    {item.missing && <Badge color="red">{__("Missing")}</Badge>}
                </button>
                <span className="hidden shrink-0 text-xs text-slate-500 sm:inline">{typeLabel(item, sourceLabels)}</span>
                <button type="button" onClick={() => setOpen((o) => !o)} aria-label={open ? 'Collapse item' : 'Edit item'} className="rounded p-1 text-slate-400 hover:bg-slate-100">
                    <ChevronDown className={cx('size-4 transition-transform', open && 'rotate-180')} />
                </button>
            </div>

            {open && (
                <div className="space-y-3 border-t border-slate-200 bg-slate-50/60 p-3">
                    {item.missing && (
                        <p className="text-xs text-red-600">{__("The page, entry or category for this item was deleted or unpublished. It’s hidden on the site until you remove it.")}</p>
                    )}
                    {item.type === 'custom' && (
                        <div>
                            <Label>URL</Label>
                            <Input value={item.url} onChange={(e) => onChange({ url: e.target.value })} />
                        </div>
                    )}
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div>
                            <Label>{__("Navigation label")}</Label>
                            <Input value={item.title} placeholder={item.original_title || ''} onChange={(e) => onChange({ title: e.target.value })} />
                        </div>
                        <div>
                            <Label>{__("CSS classes (optional)")}</Label>
                            <Input value={item.classes} onChange={(e) => onChange({ classes: e.target.value })} />
                        </div>
                    </div>
                    <Checkbox label={__("Open in a new tab")} checked={item.target === '_blank'} onChange={(e) => onChange({ target: e.target.checked ? '_blank' : '' })} />
                    {item.type !== 'custom' && item.resolved_url && (
                        <p className="text-xs text-slate-500">
                            {__("Original:")}{' '}
                            <a href={item.resolved_url} target="_blank" rel="noreferrer" className="text-brand-600 hover:underline">
                                {item.original_title}
                            </a>
                        </p>
                    )}
                    <div className="flex flex-wrap items-center gap-1 border-t border-slate-200 pt-3">
                        <span className="mr-1 text-xs text-slate-500">{__("Move")}</span>
                        <Button size="sm" variant="secondary" icon={ArrowUp} disabled={!canUp} onClick={() => onMove('up')}>
                            {__("Up")}
                        </Button>
                        <Button size="sm" variant="secondary" icon={ArrowDown} disabled={!canDown} onClick={() => onMove('down')}>
                            {__("Down")}
                        </Button>
                        <Button size="sm" variant="secondary" icon={ArrowLeft} disabled={!canOut} onClick={() => onMove('out')}>
                            {__("Out")}
                        </Button>
                        <Button size="sm" variant="secondary" icon={ArrowRight} disabled={!canIn} onClick={() => onMove('in')}>
                            {__("Under previous")}
                        </Button>
                        <button type="button" onClick={() => onMove('remove')} className="ml-auto inline-flex items-center gap-1 text-sm text-red-600 hover:underline">
                            <Trash2 className="size-4" /> {__("Remove")}
                        </button>
                    </div>
                </div>
            )}
        </li>
    );
}

/* -------------------------------------------------------------------- page */

export default function Menus({ menus = [], menu, locations = {}, assignments = {}, sources = [], maxDepth = 6 }) {
    const [tab, setTab] = useState('edit');
    const [name, setName] = useState(menu?.name || '');
    const [items, setItems] = useState(() => (menu?.items || []).map((i) => ({ ...i, title: i.title || '', classes: i.classes || '', target: i.target || '' })));
    const [menuLocations, setMenuLocations] = useState(() => Object.keys(locations).filter((l) => assignments[l] === menu?.id));
    const [openPanel, setOpenPanel] = useState(sources[0]?.key || 'custom');
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const [newName, setNewName] = useState('');
    const [dragIndex, setDragIndex] = useState(null);
    const [overIndex, setOverIndex] = useState(null);
    const [locationMap, setLocationMap] = useState(() => Object.fromEntries(Object.keys(locations).map((l) => [l, assignments[l] || 0])));

    useEffect(() => {
        if (!dirty) return;
        const warn = (e) => e.preventDefault();
        window.addEventListener('beforeunload', warn);
        const off = router.on('before', (e) => {
            if (e.detail.visit.method === 'get' && !window.confirm(__("You have unsaved menu changes. Leave anyway?"))) e.preventDefault();
        });
        return () => {
            window.removeEventListener('beforeunload', warn);
            off();
        };
    }, [dirty]);

    const sourceLabels = useMemo(() => Object.fromEntries(sources.map((s) => [s.key, s.singular || s.label])), [sources]);
    const update = (next) => {
        setItems(next);
        setDirty(true);
    };

    const addItems = (list) =>
        update([...items, ...list.map((i) => ({ id: uid(), type: i.type, object: i.object, object_id: i.object_id, title: i.type === 'custom' ? i.title : '', original_title: i.type === 'custom' ? '' : i.title, url: i.url || '', target: '', classes: '', depth: 0 }))]);

    const move = (index, action) => {
        const it = items[index];
        const end = subtreeEnd(items, index);
        if (action === 'remove') {
            // Children move up one level instead of disappearing.
            update(items.filter((_, k) => k !== index).map((x, k) => (k >= index && k < end - 1 ? { ...x, depth: x.depth - 1 } : x)));
        } else if (action === 'in') {
            update(items.map((x, k) => (k >= index && k < end ? { ...x, depth: x.depth + 1 } : x)));
        } else if (action === 'out') {
            // Leave the parent: move to just after the parent's subtree.
            let parent = index - 1;
            while (parent >= 0 && items[parent].depth >= it.depth) parent--;
            const parentEnd = subtreeEnd(items, parent);
            update(moveBlock(items, index, end, parentEnd - (end - index), -1));
        } else if (action === 'up') {
            let prev = index - 1;
            while (prev >= 0 && items[prev].depth > it.depth) prev--;
            if (prev >= 0 && items[prev].depth === it.depth) update(moveBlock(items, index, end, prev));
        } else if (action === 'down') {
            if (end < items.length && items[end].depth === it.depth) {
                const nextEnd = subtreeEnd(items, end);
                update(moveBlock(items, end, nextEnd, index));
            }
        }
    };

    /** Drag & drop: drop a block in front of the target item, at the target's depth. */
    const drop = (target) => {
        if (dragIndex === null || target === dragIndex) return;
        const end = subtreeEnd(items, dragIndex);
        if (target > dragIndex && target < end) return; // into its own subtree
        const at = target > dragIndex ? target - (end - dragIndex) : target;
        update(moveBlock(items, dragIndex, end, at, items[target].depth - items[dragIndex].depth));
    };

    const save = () => {
        router.put(
            `/admin/menus/${menu.id}`,
            {
                name,
                items: items.map(({ id, type, object, object_id, title, url, target, classes, depth }) => ({ id, type, object, object_id, title, url, target, classes, depth })),
                locations: menuLocations,
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => setDirty(false),
            },
        );
    };

    const creating = !menu;
    const locationEntries = Object.entries(locations);
    const menuName = (id) => menus.find((m) => m.id === id)?.name;

    return (
        <AdminLayout title={__("Navigation")} wide>
            <PageHeader title={__("Navigation")} description={__("Build navigation menus from your pages, entries, categories and custom links, then choose where your template shows them.")} />

            <div className="mb-4 flex gap-1 border-b border-slate-200">
                {[
                    ['edit', 'Edit Menus'],
                    ['locations', 'Manage Locations'],
                ].map(([key, label]) => (
                    <button
                        key={key}
                        type="button"
                        onClick={() => setTab(key)}
                        className={cx('-mb-px border-b-2 px-3 py-2 text-sm font-medium', tab === key ? 'border-brand-600 text-brand-700' : 'border-transparent text-slate-500 hover:text-slate-800')}
                    >
                        {label}
                    </button>
                ))}
            </div>

            {tab === 'locations' && (
                <Card className="max-w-3xl" title={__("Template locations")}>
                    {locationEntries.length === 0 ? (
                        <p className="text-sm text-slate-600">{__("The active template doesn’t declare any menu locations.")}</p>
                    ) : (
                        <>
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="text-left text-xs uppercase tracking-wide text-slate-500">
                                        <th className="pb-2 font-medium">{__("Location")}</th>
                                        <th className="pb-2 font-medium">{__("Assigned menu")}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {locationEntries.map(([loc, label]) => (
                                        <tr key={loc} className="border-t border-slate-100">
                                            <td className="py-3 pr-4 font-medium text-slate-800">{label}</td>
                                            <td className="py-3">
                                                <Select
                                                    className="w-64"
                                                    value={locationMap[loc] || 0}
                                                    onChange={(e) => setLocationMap((m) => ({ ...m, [loc]: Number(e.target.value) }))}
                                                    options={[{ value: 0, label: __("— Template default —") }, ...menus.map((m) => ({ value: m.id, label: m.name }))]}
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            <p className="mt-3 text-xs text-slate-500">{__("Locations without a menu use the template’s default (for the primary menu: your published pages).")}</p>
                            <div className="mt-4">
                                <Button onClick={() => router.post('/admin/menus/locations', { assignments: locationMap }, { preserveScroll: true })}>{__("Save changes")}</Button>
                            </div>
                        </>
                    )}
                </Card>
            )}

            {tab === 'edit' && (
                <>
                    <div className="mb-4 flex flex-wrap items-center gap-2 rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm shadow-sm">
                        {menus.length > 0 ? (
                            <>
                                <span className="text-slate-600">{__("Select a menu to edit:")}</span>
                                <Select className="w-80" value={menu?.id || ''} onChange={(e) => router.get('/admin/menus', { menu: e.target.value })} placeholder={creating ? '— New menu —' : undefined}>
                                    {menus.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.name}
                                            {Object.keys(assignments)
                                                .filter((l) => assignments[l] === m.id)
                                                .map((l) => ` (${locations[l] || l})`)
                                                .join('')}
                                        </option>
                                    ))}
                                </Select>
                                <span className="text-slate-500">or</span>
                                <button type="button" onClick={() => router.get('/admin/menus', { new: 1 })} className="text-brand-600 hover:underline">
                                    {__("create a new menu")}
                                </button>
                            </>
                        ) : (
                            <span className="text-slate-600">{__("You don’t have any menus yet. Create your first one below — until then your template shows its default menu.")}</span>
                        )}
                    </div>

                    {menu && items.some((i) => i.missing) && (
                        <Notice type="warning" className="mb-4">
                            {__("Some items point to content that was deleted or unpublished. They’re hidden on the site — open them and click Remove to tidy up.")}
                        </Notice>
                    )}

                    <div className="grid items-start gap-4 lg:grid-cols-[300px_1fr]">
                        {/* Add items */}
                        <section className={cx('overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm', creating && 'opacity-60')}>
                            <header className="border-b border-slate-200 px-4 py-3">
                                <h2 className="text-sm font-semibold text-slate-800">{__("Add menu items")}</h2>
                            </header>
                            {sources.map((s) => (
                                <SourcePanel key={s.key} source={s} open={openPanel === s.key} onToggle={() => setOpenPanel((p) => (p === s.key ? null : s.key))} onAdd={addItems} disabled={creating} />
                            ))}
                            <CustomLinkPanel open={openPanel === 'custom'} onToggle={() => setOpenPanel((p) => (p === 'custom' ? null : 'custom'))} onAdd={addItems} disabled={creating} />
                        </section>

                        {/* Menu structure */}
                        {creating ? (
                            <Card title={__("Create a menu")}>
                                <form
                                    className="flex flex-wrap items-end gap-3"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        router.post('/admin/menus', { name: newName });
                                    }}
                                >
                                    <div className="min-w-64 flex-1">
                                        <Label>{__("Menu name")}</Label>
                                        <Input value={newName} onChange={(e) => setNewName(e.target.value)} placeholder={__("e.g. Main menu")} autoFocus />
                                    </div>
                                    <Button type="submit" icon={Plus} disabled={!newName.trim()}>
                                        {__("Create menu")}
                                    </Button>
                                </form>
                                <p className="mt-3 text-xs text-slate-500">{__("Give it a name, then add pages, entries, categories or links from the left.")}</p>
                            </Card>
                        ) : (
                            <section className="rounded-lg border border-slate-200 bg-white shadow-sm" aria-label={__('Menu structure')}>
                                <header className="flex flex-wrap items-end justify-between gap-3 border-b border-slate-200 px-4 py-3">
                                    <div className="min-w-60 flex-1">
                                        <Label>{__("Menu name")}</Label>
                                        <Input
                                            value={name}
                                            onChange={(e) => {
                                                setName(e.target.value);
                                                setDirty(true);
                                            }}
                                        />
                                    </div>
                                    <div className="flex items-center gap-2">
                                        {dirty && <Badge color="amber">{__("Unsaved changes")}</Badge>}
                                        <Button onClick={save} loading={saving}>
                                            {__("Save menu")}
                                        </Button>
                                    </div>
                                </header>

                                <div className="p-4">
                                    <h3 className="text-sm font-semibold text-slate-800">{__("Menu structure")}</h3>
                                    <p className="mb-3 text-xs text-slate-500">{__("Drag items to reorder them. Open an item to rename it, nest it under the item above, or remove it.")}</p>
                                    {items.length === 0 ? (
                                        <div className="rounded-md border border-dashed border-slate-300 px-4 py-10 text-center text-sm text-slate-500">
                                            <Link2 className="mx-auto mb-2 size-6 text-slate-300" />
                                            {__("Add items from the column on the left.")}
                                        </div>
                                    ) : (
                                        <ul className="space-y-1.5">
                                            {items.map((item, index) => (
                                                <MenuItemRow
                                                    key={item.id}
                                                    item={item}
                                                    index={index}
                                                    items={items}
                                                    maxDepth={maxDepth}
                                                    sourceLabels={sourceLabels}
                                                    onChange={(patch) => update(items.map((x, k) => (k === index ? { ...x, ...patch } : x)))}
                                                    onMove={(action) => move(index, action)}
                                                    dropTarget={overIndex === index && dragIndex !== null && dragIndex !== index}
                                                    dragProps={{
                                                        draggable: true,
                                                        onDragStart: (e) => {
                                                            setDragIndex(index);
                                                            e.dataTransfer.effectAllowed = 'move';
                                                        },
                                                        onDragOver: (e) => {
                                                            e.preventDefault();
                                                            setOverIndex(index);
                                                        },
                                                        onDragEnd: () => {
                                                            setDragIndex(null);
                                                            setOverIndex(null);
                                                        },
                                                        onDrop: (e) => {
                                                            e.preventDefault();
                                                            drop(index);
                                                            setDragIndex(null);
                                                            setOverIndex(null);
                                                        },
                                                    }}
                                                />
                                            ))}
                                        </ul>
                                    )}

                                    <div className="mt-6 border-t border-slate-200 pt-4">
                                        <h3 className="mb-2 text-sm font-semibold text-slate-800">{__("Display location")}</h3>
                                        {locationEntries.length === 0 ? (
                                            <p className="text-sm text-slate-500">{__("The active template doesn’t declare any menu locations.")}</p>
                                        ) : (
                                            <div className="flex flex-col gap-2">
                                                {locationEntries.map(([loc, label]) => {
                                                    const other = assignments[loc] && assignments[loc] !== menu.id ? menuName(assignments[loc]) : null;
                                                    return (
                                                        <Checkbox
                                                            key={loc}
                                                            label={label}
                                                            description={other && !menuLocations.includes(loc) ? `Currently set to: ${other}` : null}
                                                            checked={menuLocations.includes(loc)}
                                                            onChange={(e) => {
                                                                setMenuLocations((l) => (e.target.checked ? [...l, loc] : l.filter((x) => x !== loc)));
                                                                setDirty(true);
                                                            }}
                                                        />
                                                    );
                                                })}
                                            </div>
                                        )}
                                    </div>
                                </div>

                                <footer className="flex items-center justify-between rounded-b-lg border-t border-slate-200 bg-slate-50 px-4 py-3">
                                    <ConfirmButton
                                        variant="danger-ghost"
                                        message={`Delete the menu “${menu.name}”? This can’t be undone.`}
                                        onConfirm={() => {
                                            setDirty(false);
                                            router.delete(`/admin/menus/${menu.id}`);
                                        }}
                                    >
                                        {__("Delete menu")}
                                    </ConfirmButton>
                                    <Button onClick={save} loading={saving}>
                                        {__("Save menu")}
                                    </Button>
                                </footer>
                            </section>
                        )}
                    </div>
                </>
            )}

        </AdminLayout>
    );
}

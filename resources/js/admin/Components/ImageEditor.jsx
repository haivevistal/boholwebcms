/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import axios from 'axios';
import { Crop, FlipHorizontal2, FlipVertical2, Loader2, RotateCcw, RotateCw, Undo2 } from 'lucide-react';
import { Button, cx, Input, Modal, Notice, Select } from './ui';
import { __ } from '../../shared/i18n';

/**
 * Edit Image for the Media Library: rotate, flip, crop and scale a JPEG, PNG, GIF or WebP.
 *
 * The preview mirrors what the server does, in the same order: rotate (clockwise) → flip → crop → scale.
 * Crop is kept in pixels of the rotated and flipped image, so it is exact whatever the preview size.
 *
 *   <ImageEditor item={media} onClose={…} onSaved={(media, mode) => …} />
 */
const RATIOS = {
    free: { label: 'Free', value: null },
    original: { label: 'Original', value: 'original' },
    '1:1': { label: 'Square 1:1', value: 1 },
    '4:3': { label: '4:3', value: 4 / 3 },
    '3:2': { label: '3:2', value: 3 / 2 },
    '16:9': { label: '16:9', value: 16 / 9 },
    '3:4': { label: '3:4 (portrait)', value: 3 / 4 },
    '2:3': { label: '2:3 (portrait)', value: 2 / 3 },
    '9:16': { label: '9:16 (portrait)', value: 9 / 16 },
};
const MIN = 8; // smallest crop, in image pixels

export default function ImageEditor({ item, onClose, onSaved }) {
    const [img, setImg] = useState(null);
    const [loadError, setLoadError] = useState(false);
    const [rot, setRot] = useState(0);
    const [flipH, setFlipH] = useState(false);
    const [flipV, setFlipV] = useState(false);
    const [crop, setCrop] = useState(null); // {x, y, w, h} in pixels of the rotated + flipped image
    const [ratioKey, setRatioKey] = useState('free');
    const [scaleW, setScaleW] = useState('');
    const [saving, setSaving] = useState(null); // 'replace' | 'copy' | 'restore'
    const [error, setError] = useState('');

    useEffect(() => {
        const i = new Image();
        i.onload = () => setImg(i);
        i.onerror = () => setLoadError(true);
        i.src = item.url + (item.url.includes('?') ? '&' : '?') + 'v=' + Date.now(); // always the current file
    }, [item.url]);

    const natW = img?.naturalWidth || item.width || 0;
    const natH = img?.naturalHeight || item.height || 0;
    const turned = rot % 180 !== 0;
    const tw = turned ? natH : natW; // size after rotating
    const th = turned ? natW : natH;
    const ratio = RATIOS[ratioKey].value === 'original' ? (tw && th ? tw / th : null) : RATIOS[ratioKey].value;

    // Size of the result before scaling, then after.
    const baseW = Math.round(crop ? crop.w : tw);
    const baseH = Math.round(crop ? crop.h : th);
    const scaleNum = parseInt(scaleW, 10);
    const scaled = scaleNum > 0 && scaleNum < baseW;
    const outW = scaled ? scaleNum : baseW;
    const outH = scaled ? Math.max(1, Math.round((baseH * scaleNum) / baseW)) : baseH;
    const scaleTooBig = scaleNum > baseW;
    const changed = rot !== 0 || flipH || flipV || !!crop || scaled;

    /* ── transforms ─────────────────────────────────────────────────── */

    const rotate = (deg) => {
        // With one flip on, turning the picture right on screen is a left turn of the original.
        const oneFlip = flipH !== flipV;
        setRot((r) => (((r + (oneFlip ? -deg : deg)) % 360) + 360) % 360);
        setCrop(null);
        setScaleW('');
    };
    const flip = (axis) => {
        axis === 'h' ? setFlipH((v) => !v) : setFlipV((v) => !v);
        setCrop(null);
    };
    const reset = () => {
        setRot(0);
        setFlipH(false);
        setFlipV(false);
        setCrop(null);
        setScaleW('');
        setRatioKey('free');
    };

    /** The largest centred box of a ratio, or the box adjusted to the ratio around its centre. */
    const fitRatio = useCallback(
        (r, box) => {
            if (!r || !tw) return box;
            const b = box || { x: 0, y: 0, w: tw, h: th };
            // Keep the width (or the whole image), then shrink until it fits the image.
            let w = b.w;
            let h = w / r;
            if (h > th) {
                h = th;
                w = h * r;
            }
            if (w > tw) {
                w = tw;
                h = w / r;
            }
            return clampBox({ x: b.x + b.w / 2 - w / 2, y: b.y + b.h / 2 - h / 2, w, h }, tw, th);
        },
        [tw, th],
    );

    const chooseRatio = (key) => {
        setRatioKey(key);
        const r = RATIOS[key].value === 'original' ? tw / th : RATIOS[key].value;
        if (r) setCrop((c) => fitRatio(r, c));
    };

    /* ── preview size ───────────────────────────────────────────────── */

    const boxRef = useRef(null);
    const [boxW, setBoxW] = useState(640);
    useLayoutEffect(() => {
        if (!boxRef.current) return;
        const ro = new ResizeObserver(([e]) => setBoxW(Math.max(200, Math.floor(e.contentRect.width))));
        ro.observe(boxRef.current);
        return () => ro.disconnect();
    }, []);
    const maxH = typeof window !== 'undefined' ? Math.min(560, Math.round(window.innerHeight * 0.58)) : 520;
    const s = tw && th ? Math.min(boxW / tw, maxH / th, 1) : 1; // image pixels → screen pixels
    const dw = Math.max(1, Math.round(tw * s));
    const dh = Math.max(1, Math.round(th * s));

    const canvasRef = useRef(null);
    useEffect(() => {
        const c = canvasRef.current;
        if (!c || !img) return;
        const dpr = window.devicePixelRatio || 1;
        c.width = Math.round(dw * dpr);
        c.height = Math.round(dh * dpr);
        const ctx = c.getContext('2d');
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.clearRect(0, 0, c.width, c.height);
        ctx.imageSmoothingQuality = 'high';
        // Screen = flip(rotate(image)): canvas transforms apply last-called first.
        ctx.translate(c.width / 2, c.height / 2);
        ctx.scale(flipH ? -1 : 1, flipV ? -1 : 1);
        ctx.rotate((rot * Math.PI) / 180);
        const k = s * dpr;
        ctx.drawImage(img, (-natW * k) / 2, (-natH * k) / 2, natW * k, natH * k);
    }, [img, rot, flipH, flipV, dw, dh, s, natW, natH]);

    /* ── crop by dragging ───────────────────────────────────────────── */

    const stageRef = useRef(null);
    const drag = useRef(null);

    const toImage = (e) => {
        const r = stageRef.current.getBoundingClientRect();
        return { x: Math.min(tw, Math.max(0, (e.clientX - r.left) / s)), y: Math.min(th, Math.max(0, (e.clientY - r.top) / s)) };
    };

    const onPointerDown = (e) => {
        if (e.button !== 0 || !img) return;
        e.preventDefault();
        const p = toImage(e);
        const handle = e.target.dataset?.handle;
        const inBox = crop && p.x >= crop.x && p.x <= crop.x + crop.w && p.y >= crop.y && p.y <= crop.y + crop.h;
        drag.current = handle ? { mode: 'resize', handle, start: p, box: crop } : inBox && !e.altKey ? { mode: 'move', start: p, box: crop } : { mode: 'new', start: p };
        stageRef.current.setPointerCapture?.(e.pointerId);
    };

    const onPointerMove = (e) => {
        const d = drag.current;
        if (!d) return;
        const p = toImage(e);
        if (d.mode === 'move') {
            const b = d.box;
            setCrop({
                ...b,
                x: Math.min(tw - b.w, Math.max(0, b.x + p.x - d.start.x)),
                y: Math.min(th - b.h, Math.max(0, b.y + p.y - d.start.y)),
            });
            return;
        }
        if (d.mode === 'new') {
            setCrop(boxFromPoints(d.start, p, ratio, tw, th));
            return;
        }
        // Resize: the opposite corner / edge stays put.
        const b = d.box;
        const h = d.handle;
        let x1 = b.x, y1 = b.y, x2 = b.x + b.w, y2 = b.y + b.h;
        if (h.includes('w')) x1 = Math.min(p.x, x2 - MIN);
        if (h.includes('e')) x2 = Math.max(p.x, x1 + MIN);
        if (h.includes('n')) y1 = Math.min(p.y, y2 - MIN);
        if (h.includes('s')) y2 = Math.max(p.y, y1 + MIN);
        if (ratio && h.length === 2) {
            const anchor = { x: h.includes('w') ? x2 : x1, y: h.includes('n') ? y2 : y1 };
            setCrop(boxFromPoints(anchor, { x: h.includes('w') ? x1 : x2, y: h.includes('n') ? y1 : y2 }, ratio, tw, th));
            return;
        }
        setCrop(clampBox({ x: x1, y: y1, w: x2 - x1, h: y2 - y1 }, tw, th));
    };

    const onPointerUp = () => {
        const d = drag.current;
        drag.current = null;
        // A click without dragging clears the selection.
        setCrop((c) => (c && d?.mode === 'new' && (c.w < MIN || c.h < MIN) ? null : c));
    };

    // Arrow keys nudge the selection (Shift: 10 pixels).
    const onKeyDown = (e) => {
        if (!crop || !['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(e.key)) return;
        e.preventDefault();
        const step = e.shiftKey ? 10 : 1;
        const dx = e.key === 'ArrowLeft' ? -step : e.key === 'ArrowRight' ? step : 0;
        const dy = e.key === 'ArrowUp' ? -step : e.key === 'ArrowDown' ? step : 0;
        setCrop((c) => ({ ...c, x: Math.min(tw - c.w, Math.max(0, c.x + dx)), y: Math.min(th - c.h, Math.max(0, c.y + dy)) }));
    };

    const setCropSize = (key, value) => {
        const n = Math.max(MIN, parseInt(value, 10) || 0);
        setCrop((c) => {
            const b = c || { x: 0, y: 0, w: tw, h: th };
            let w = key === 'w' ? Math.min(n, tw) : b.w;
            let h = key === 'h' ? Math.min(n, th) : b.h;
            if (ratio) key === 'w' ? (h = w / ratio) : (w = h * ratio);
            return clampBox({ x: b.x, y: b.y, w: Math.min(w, tw), h: Math.min(h, th) }, tw, th);
        });
    };

    /* ── save ───────────────────────────────────────────────────────── */

    const save = async (mode) => {
        setSaving(mode);
        setError('');
        try {
            const { data } = await axios.post(
                `/admin/media/${item.id}/edit-image`,
                {
                    mode,
                    rotate: rot,
                    flip_h: flipH,
                    flip_v: flipV,
                    crop: crop ? { x: Math.round(crop.x), y: Math.round(crop.y), width: Math.max(1, Math.round(crop.w)), height: Math.max(1, Math.round(crop.h)) } : null,
                    width: scaled ? scaleNum : null,
                },
                { headers: { Accept: 'application/json' } },
            );
            onSaved?.(data, mode);
        } catch (e) {
            const errs = e.response?.data?.errors;
            setError((errs && Object.values(errs)[0]?.[0]) || e.response?.data?.message || __('The image could not be saved.'));
            setSaving(null);
        }
    };

    const restore = async () => {
        if (!window.confirm(__('Put back the image as it was uploaded? Your edits to this file will be removed.'))) return;
        setSaving('restore');
        setError('');
        try {
            const { data } = await axios.post(`/admin/media/${item.id}/restore-image`, {}, { headers: { Accept: 'application/json' } });
            onSaved?.(data, 'restore');
        } catch (e) {
            setError(e.response?.data?.message || __('The original could not be restored.'));
            setSaving(null);
        }
    };

    const tool = 'inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 shadow-sm hover:border-slate-400 hover:bg-slate-100 disabled:opacity-50';
    const pct = (v) => `${(v * s).toFixed(2)}px`;
    const handles = ratio ? ['nw', 'ne', 'sw', 'se'] : ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'];
    const ratioOptions = useMemo(() => Object.fromEntries(Object.entries(RATIOS).map(([k, r]) => [k, __(r.label)])), []);

    return (
        <Modal
            open
            onClose={() => !saving && onClose()}
            size="xl"
            title={__('Edit image')}
            footer={
                <>
                    {item.edited && (
                        <Button variant="danger-ghost" className="mr-auto" onClick={restore} loading={saving === 'restore'} disabled={!!saving}>
                            {__('Restore original image')}
                        </Button>
                    )}
                    <Button variant="secondary" onClick={onClose} disabled={!!saving}>
                        {__('Cancel')}
                    </Button>
                    <Button variant="secondary" onClick={() => save('copy')} loading={saving === 'copy'} disabled={!changed || !!saving || scaleTooBig} title={__('Add the edited image as a new file and keep this one as it is')}>
                        {__('Save as copy')}
                    </Button>
                    <Button onClick={() => save('replace')} loading={saving === 'replace'} disabled={!changed || !!saving || scaleTooBig}>
                        {__('Save')}
                    </Button>
                </>
            }
        >
            {error && <Notice type="error" className="mb-4">{error}</Notice>}
            <div className="grid gap-6 lg:grid-cols-[1fr_260px]">
                <div className="min-w-0">
                    <div className="mb-3 flex flex-wrap gap-2" role="toolbar" aria-label={__('Image tools')}>
                        <button type="button" className={tool} onClick={() => rotate(-90)} disabled={!img}>
                            <RotateCcw className="size-4" /> {__('Rotate left')}
                        </button>
                        <button type="button" className={tool} onClick={() => rotate(90)} disabled={!img}>
                            <RotateCw className="size-4" /> {__('Rotate right')}
                        </button>
                        <button type="button" className={cx(tool, flipH && 'border-brand-500 bg-brand-50 text-brand-700')} aria-pressed={flipH} onClick={() => flip('h')} disabled={!img}>
                            <FlipHorizontal2 className="size-4" /> {__('Flip horizontal')}
                        </button>
                        <button type="button" className={cx(tool, flipV && 'border-brand-500 bg-brand-50 text-brand-700')} aria-pressed={flipV} onClick={() => flip('v')} disabled={!img}>
                            <FlipVertical2 className="size-4" /> {__('Flip vertical')}
                        </button>
                        <button type="button" className={cx(tool, 'sm:ml-auto')} onClick={reset} disabled={!changed}>
                            <Undo2 className="size-4" /> {__('Undo all')}
                        </button>
                    </div>
                    <div ref={boxRef} className="flex min-h-[240px] items-center justify-center rounded-lg bg-[repeating-conic-gradient(#e2e8f0_0_25%,#f8fafc_0_50%)] bg-[length:20px_20px] p-0">
                        {loadError ? (
                            <p className="p-8 text-sm text-red-600">{__('The image could not be loaded.')}</p>
                        ) : !img ? (
                            <Loader2 className="size-6 animate-spin text-slate-400" />
                        ) : (
                            <div
                                ref={stageRef}
                                className="relative cursor-crosshair touch-none select-none overflow-hidden outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                style={{ width: dw, height: dh }}
                                onPointerDown={onPointerDown}
                                onPointerMove={onPointerMove}
                                onPointerUp={onPointerUp}
                                onPointerCancel={onPointerUp}
                                onKeyDown={onKeyDown}
                                tabIndex={0}
                                aria-label={__('Image preview. Drag to choose the area to keep.')}
                            >
                                <canvas ref={canvasRef} style={{ width: dw, height: dh }} className="block" />
                                {crop && (
                                    <div
                                        className="absolute cursor-move border border-white shadow-[0_0_0_9999px_rgba(0,0,0,0.6)] outline outline-1 outline-slate-900/60"
                                        style={{ left: pct(crop.x), top: pct(crop.y), width: pct(crop.w), height: pct(crop.h) }}
                                    >
                                        <div className="pointer-events-none absolute inset-0 bg-[linear-gradient(to_right,transparent_33.2%,rgba(255,255,255,.5)_33.3%,transparent_33.5%,transparent_66.5%,rgba(255,255,255,.5)_66.6%,transparent_66.8%),linear-gradient(to_bottom,transparent_33.2%,rgba(255,255,255,.5)_33.3%,transparent_33.5%,transparent_66.5%,rgba(255,255,255,.5)_66.6%,transparent_66.8%)]" />
                                        {handles.map((h) => (
                                            <span key={h} data-handle={h} className={cx('absolute size-3 rounded-sm border border-slate-700 bg-white shadow', HANDLE_POS[h])} />
                                        ))}
                                    </div>
                                )}
                            </div>
                        )}
                    </div>
                    <p className="mt-2 text-xs text-slate-500">
                        {__('Drag on the image to choose the area to keep. Drag the box to move it, or its corners to resize it. Arrow keys move it too.')}
                    </p>
                </div>

                <div className="space-y-5 text-sm">
                    <section className="space-y-2">
                        <h3 className="flex items-center gap-1.5 font-semibold text-slate-800">
                            <Crop className="size-4" /> {__('Crop')}
                        </h3>
                        <label className="block text-xs font-medium text-slate-600">
                            {__('Aspect ratio')}
                            <Select className="mt-1" value={ratioKey} onChange={(e) => chooseRatio(e.target.value)} options={ratioOptions} />
                        </label>
                        <div className="grid grid-cols-2 gap-2">
                            <label className="block text-xs font-medium text-slate-600">
                                {__('Width')}
                                <Input className="mt-1" type="number" min={MIN} max={tw} value={crop ? Math.round(crop.w) : ''} placeholder={String(tw || '')} onChange={(e) => setCropSize('w', e.target.value)} />
                            </label>
                            <label className="block text-xs font-medium text-slate-600">
                                {__('Height')}
                                <Input className="mt-1" type="number" min={MIN} max={th} value={crop ? Math.round(crop.h) : ''} placeholder={String(th || '')} onChange={(e) => setCropSize('h', e.target.value)} />
                            </label>
                        </div>
                        {crop ? (
                            <button type="button" className="text-xs font-medium text-brand-600 hover:underline" onClick={() => setCrop(null)}>
                                {__('Clear selection')}
                            </button>
                        ) : (
                            <p className="text-xs text-slate-500">{__('No crop: the whole image is kept.')}</p>
                        )}
                    </section>

                    <section className="space-y-2">
                        <h3 className="font-semibold text-slate-800">{__('Scale image')}</h3>
                        <p className="text-xs text-slate-500">
                            {__('Current size:')} {baseW} × {baseH} {__('px')}
                        </p>
                        <div className="grid grid-cols-[1fr_auto_1fr] items-end gap-2">
                            <label className="block text-xs font-medium text-slate-600">
                                {__('Width')}
                                <Input className="mt-1" type="number" min={1} max={baseW} value={scaleW} placeholder={String(baseW || '')} onChange={(e) => setScaleW(e.target.value)} />
                            </label>
                            <span className="pb-2 text-slate-400">×</span>
                            <label className="block text-xs font-medium text-slate-600">
                                {__('Height')}
                                <Input className="mt-1" readOnly tabIndex={-1} value={scaled ? outH : ''} placeholder={String(baseH || '')} />
                            </label>
                        </div>
                        {scaleTooBig ? (
                            <p className="text-xs text-red-600">{__('An image can be made smaller, not larger.')}</p>
                        ) : (
                            <p className="text-xs text-slate-500">{__('The height follows the width, so the image is never stretched.')}</p>
                        )}
                    </section>

                    <section className="rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600">
                        <div className="font-semibold text-slate-800">{__('Result')}</div>
                        <div className="mt-1 text-base font-semibold text-slate-900">
                            {outW} × {outH} {__('px')}
                        </div>
                        <p className="mt-2">{__('Save replaces this image everywhere it is shown in the Media Library and keeps the original, so you can restore it later. Save as copy adds a new file.')}</p>
                        {item.mime_type === 'image/gif' && <p className="mt-2 text-amber-700">{__('Animated GIFs keep only their first frame when edited.')}</p>}
                    </section>
                </div>
            </div>
        </Modal>
    );
}

const HANDLE_POS = {
    nw: '-left-1.5 -top-1.5 cursor-nwse-resize',
    n: 'left-1/2 -top-1.5 -translate-x-1/2 cursor-ns-resize',
    ne: '-right-1.5 -top-1.5 cursor-nesw-resize',
    e: '-right-1.5 top-1/2 -translate-y-1/2 cursor-ew-resize',
    se: '-bottom-1.5 -right-1.5 cursor-nwse-resize',
    s: '-bottom-1.5 left-1/2 -translate-x-1/2 cursor-ns-resize',
    sw: '-bottom-1.5 -left-1.5 cursor-nesw-resize',
    w: '-left-1.5 top-1/2 -translate-y-1/2 cursor-ew-resize',
};

function clampBox(b, tw, th) {
    const w = Math.max(1, Math.min(b.w, tw));
    const h = Math.max(1, Math.min(b.h, th));
    return { x: Math.min(Math.max(0, b.x), tw - w), y: Math.min(Math.max(0, b.y), th - h), w, h };
}

/** A box from an anchor point to the pointer, kept to the ratio and inside the image. */
function boxFromPoints(a, p, ratio, tw, th) {
    let w = Math.abs(p.x - a.x);
    let h = Math.abs(p.y - a.y);
    const sx = p.x >= a.x ? 1 : -1;
    const sy = p.y >= a.y ? 1 : -1;
    if (ratio) {
        if (w / ratio > h) h = w / ratio;
        else w = h * ratio;
        // Stay inside the image on the side the pointer is going.
        const maxW = sx > 0 ? tw - a.x : a.x;
        const maxH = sy > 0 ? th - a.y : a.y;
        if (w > maxW) {
            w = maxW;
            h = w / ratio;
        }
        if (h > maxH) {
            h = maxH;
            w = h * ratio;
        }
    } else {
        w = Math.min(w, sx > 0 ? tw - a.x : a.x);
        h = Math.min(h, sy > 0 ? th - a.y : a.y);
    }
    return { x: sx > 0 ? a.x : a.x - w, y: sy > 0 ? a.y : a.y - h, w, h };
}

/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import AdminLayout from '../Layouts/AdminLayout';
import { Notice, PageHeader } from '../Components/ui';
import RichEditor from '../Components/RichEditor';
import MediaPicker from '../Components/MediaPicker';
import { ImagePlus, X } from 'lucide-react';
import HtmlContent from '../../shared/HtmlContent';
import { useRegistry } from '../../shared/registry';
import { __ } from '../../shared/i18n';

/**
 * Admin pages registered by extensions/templates (Panel::menu / Panel::submenu).
 * The callback returned either HTML or a React component name.
 */
export default function ExtensionPage({ page, slug }) {
    const components = useRegistry(window.CMS.registries.adminComponents);

    if (page.type === 'component') {
        const Component = components[page.component];
        return (
            <AdminLayout title={page.title}>
                {Component ? (
                    <Component {...page.props} slug={slug} />
                ) : (
                    <>
                        <PageHeader title={page.title} />
                        <Notice type="warning">
                            {__("Waiting for component")} <code>{page.component}</code>{__("… It must be registered with")} <code>CMS.registerAdminComponent()</code> {__("from a script enqueued on")} <code>admin_enqueue_scripts</code>.
                        </Notice>
                    </>
                )}
            </AdminLayout>
        );
    }

    return (
        <AdminLayout title={page.title}>
            <PageHeader title={page.title} />
            <HtmlWithEditors html={page.html} />
        </AdminLayout>
    );
}

/**
 * Server HTML of an extension's admin page, with every <textarea data-cms-editor="rich"> turned into the visual editor
 * the entry screen uses (Visual / Code). The textarea stays in the form, hidden, and always holds the HTML, so the form
 * posts as before. Without JavaScript, or on cores before 2.16, it is an ordinary textarea.
 *
 * Every <input data-cms-media="image"> (or "video", or "" for any file) gets a "Select image" button that opens the
 * Media Library window (pick a file, or upload one in its "Upload Files" tab) and, for images, a preview: the file's
 * address is put in the input. It stays an ordinary input otherwise.
 */
export function HtmlWithEditors({ html }) {
    const ref = useRef(null);
    const [targets, setTargets] = useState([]);

    useEffect(() => {
        const el = ref.current;
        if (!el) return undefined;
        const found = [...el.querySelectorAll('textarea[data-cms-editor="rich"]')].map((textarea, i) => {
            const host = document.createElement('div');
            host.className = 'cms-rich-textarea';
            textarea.before(host);
            textarea.hidden = true;
            textarea.removeAttribute('required');
            return { key: `${i}-${textarea.name}`, textarea, host, kind: 'editor' };
        });
        const media = [...el.querySelectorAll('input[data-cms-media]')].map((input, i) => {
            const host = document.createElement('div');
            host.className = 'cms-media-field';
            input.after(host);
            return { key: `m${i}-${input.name}`, input, host, kind: 'media' };
        });
        setTargets([...found, ...media]);
        return () => [...found, ...media].forEach(({ host }) => host.remove());
    }, [html]);

    return (
        <div ref={ref}>
            <HtmlContent html={html} className="pm-html" />
            {targets.map(({ key, textarea, input, host, kind }) =>
                createPortal(kind === 'media' ? <MediaField input={input} /> : <RichTextarea textarea={textarea} />, host, key),
            )}
        </div>
    );
}

function RichTextarea({ textarea }) {
    const [value, setValue] = useState(textarea.value);
    const change = (next) => {
        setValue(next);
        textarea.value = next;
        textarea.dispatchEvent(new Event('input', { bubbles: true }));
    };

    return <RichEditor value={value} onChange={change} initialMode={textarea.dataset.cmsEditorMode === 'code' ? 'html' : 'visual'} placeholder={textarea.getAttribute('placeholder') || undefined} />;
}

function MediaField({ input }) {
    const type = input.dataset.cmsMedia || '';
    const [value, setValue] = useState(input.value);
    const [open, setOpen] = useState(false);
    useEffect(() => {
        const sync = () => setValue(input.value);
        input.addEventListener('input', sync);
        return () => input.removeEventListener('input', sync);
    }, [input]);
    const set = (url) => {
        input.value = url;
        setValue(url);
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const isImage = type === 'image' || /\.(png|jpe?g|gif|webp|avif|svg)(\?|$)/i.test(value);
    const label = type === 'image' ? __('Select image') : type === 'video' ? __('Select video') : __('Select file');
    const btn = { display: 'inline-flex', alignItems: 'center', gap: '.35rem' };

    // Everything goes through the Media Library window: its "Upload Files" tab adds new files to the library.
    return (
        <div style={{ display: 'flex', alignItems: 'center', gap: '.6rem', flexWrap: 'wrap', marginTop: '.45rem' }}>
            {value && isImage && (
                <button type="button" onClick={() => setOpen(true)} style={{ padding: 0, border: 0, background: 'none', cursor: 'pointer' }} aria-label={__('Change image')}>
                    <img src={value} alt="" style={{ height: 56, maxWidth: 120, objectFit: 'cover', borderRadius: 6, border: '1px solid #e2e8f0', background: '#f8fafc', display: 'block' }} />
                </button>
            )}
            <button type="button" className="pm-btn" onClick={() => setOpen(true)} style={btn}>
                <ImagePlus size={15} aria-hidden="true" /> {value ? (type === 'image' ? __('Change image') : __('Change')) : label}
            </button>
            {value && (
                <button type="button" className="pm-btn" onClick={() => set('')} style={{ ...btn, gap: '.25rem' }}>
                    <X size={14} aria-hidden="true" /> {__('Remove')}
                </button>
            )}
            <MediaPicker open={open} type={type} title={type === 'image' ? __('Select or upload an image') : __('Select or upload media')} onClose={() => setOpen(false)} onSelect={(m) => { set((Array.isArray(m) ? m[0] : m)?.url || ''); setOpen(false); }} />
        </div>
    );
}

/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { router } from '@inertiajs/react';
import axios from 'axios';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Lock } from 'lucide-react';
import { Button, Modal, Notice } from './ui';
import { __ } from '../../shared/i18n';

/**
 * Autosave and the editing lock (2.18.0).
 *
 * - Every 30 seconds the editor sends a heartbeat: it keeps your lock and, when the title,
 *   content or excerpt changed, an autosave on the server.
 * - Every 10 seconds a backup goes into this browser too, so work survives an expired login,
 *   a lost connection or a crash, and new entries that were never saved.
 * - If someone else is editing, you're asked before taking over; if someone takes over from
 *   you, the editor stops and keeps your work as an autosave.
 *
 * Browser hooks: modifier admin:editor:autosave_data (payload, ctx), event admin:editor:heartbeat (response, ctx).
 */
export function useEditorSession({ entry, entryType, form, lockedBy: initialLock, autosave: initialAutosave }) {
    const base = `/admin/content/${entryType.name}`;
    const backupKey = `cms-autosave:${entryType.name}:${entry.id || 'new'}`;
    const [lockedBy, setLockedBy] = useState(initialLock || null);
    const [tookOver, setTookOver] = useState(null);
    const [autosave, setAutosave] = useState(initialAutosave || null);
    const [backup, setBackup] = useState(null);
    const [autosavedAt, setAutosavedAt] = useState(null);
    const [contentKey, setContentKey] = useState(0);
    const dataRef = useRef(form.data);
    dataRef.current = form.data;
    const dirtyRef = useRef(form.isDirty);
    dirtyRef.current = form.isDirty;
    const sentRef = useRef(snapshot(form.data));
    const holdsLock = !!entry.id && !lockedBy && !tookOver;
    const holdsRef = useRef(holdsLock);
    holdsRef.current = holdsLock;

    // A browser backup that differs from what's loaded.
    useEffect(() => {
        const saved = readBackup(backupKey);
        if (!saved) return;
        const newer = !entry.updated_at || new Date(saved.saved_at) > new Date(entry.updated_at);
        if (newer && snapshot(saved) !== snapshot(form.data) && (!initialAutosave || snapshot(saved) !== snapshot(initialAutosave))) setBackup(saved);
        else if (!newer) removeBackup(backupKey);
    }, []); // eslint-disable-line react-hooks/exhaustive-deps

    // Browser backup every 10 seconds while there are unsaved changes.
    useEffect(() => {
        const id = setInterval(() => {
            if (!dirtyRef.current || tookOver) return;
            writeBackup(backupKey, { ...pick(dataRef.current), saved_at: new Date().toISOString() });
        }, 10000);
        return () => clearInterval(id);
    }, [backupKey, tookOver]);

    const beat = useCallback(
        async (takeOver = false) => {
            if (!entry.id) return null;
            const current = pick(dataRef.current);
            const changed = snapshot(current) !== sentRef.current && dirtyRef.current;
            const payload = { take_over: takeOver || undefined };
            if (changed) payload.autosave = window.CMS?.Hook ? window.CMS.Hook.process('admin:editor:autosave_data', current, { entry, entryType }) : current;
            try {
                const { data } = await axios.post(`${base}/${entry.id}/heartbeat`, payload, { headers: { Accept: 'application/json' } });
                if (changed) sentRef.current = snapshot(current);
                if (data.autosaved) setAutosavedAt(data.autosaved);
                window.CMS?.Hook?.trigger('admin:editor:heartbeat', data, { entry, entryType });
                return data;
            } catch {
                return null; // offline or logged out: the browser backup keeps the work
            }
        },
        [base, entry, entryType],
    );

    // Heartbeat every 30 seconds while you hold the lock.
    useEffect(() => {
        if (!holdsLock) return;
        const id = setInterval(async () => {
            const data = await beat();
            if (data?.locked_by) setTookOver(data.locked_by);
        }, 30000);
        return () => clearInterval(id);
    }, [holdsLock, beat]);

    // Leaving the editor releases the lock.
    useEffect(() => {
        if (!entry.id) return;
        const release = () => {
            if (!holdsRef.current) return;
            fetch(`${base}/${entry.id}/unlock`, { method: 'POST', keepalive: true, credentials: 'same-origin', headers: { 'X-XSRF-TOKEN': xsrf(), Accept: 'application/json' } }).catch(() => {});
        };
        window.addEventListener('pagehide', release);
        return () => {
            window.removeEventListener('pagehide', release);
            release();
        };
    }, [base, entry.id]);

    const takeOver = async () => {
        const data = await beat(true);
        if (data) setLockedBy(null);
    };

    const restore = (source) => {
        form.setData((d) => ({ ...d, title: source.title ?? d.title, content: source.content ?? d.content, excerpt: source.excerpt ?? d.excerpt }));
        setContentKey((k) => k + 1);
        setAutosave(null);
        setBackup(null);
    };

    /** Call after a successful save. */
    const saved = () => {
        removeBackup(backupKey);
        if (!entry.id) removeBackup(`cms-autosave:${entryType.name}:new`);
        sentRef.current = snapshot(dataRef.current);
        setAutosave(null);
        setBackup(null);
    };

    return { lockedBy, tookOver, autosave, backup, autosavedAt, contentKey, takeOver, restore, saved, dismissAutosave: () => setAutosave(null), dismissBackup: () => (removeBackup(backupKey), setBackup(null)), canSave: !lockedBy && !tookOver };
}

/** The notices above the editor: an autosave or a browser backup newer than the saved version. */
export function EditorNotices({ session, entryType }) {
    const singular = (entryType.labels?.singular || 'entry').toLowerCase();
    return (
        <>
            {session.autosave && (
                <Notice type="warning" onDismiss={session.dismissAutosave} className="mb-4">
                    {__("There is an autosave of this")} {singular} {__("that is newer than the version below")} ({session.autosave.saved_human}).{' '}
                    <button type="button" className="font-medium text-brand-700 underline" onClick={() => session.restore(session.autosave)}>
                        {__("Restore the autosave")}
                    </button>
                </Notice>
            )}
            {!session.autosave && session.backup && (
                <Notice type="warning" onDismiss={session.dismissBackup} className="mb-4">
                    {__("This browser has a backup of this")} {singular} {__("that is different from the version below.")}{' '}
                    <button type="button" className="font-medium text-brand-700 underline" onClick={() => session.restore(session.backup)}>
                        {__("Restore the backup")}
                    </button>
                </Notice>
            )}
        </>
    );
}

/** Someone else is editing (before you start), or took over (while you were editing). */
export function LockDialog({ session, entry, entryType }) {
    const list = `/admin/content/${entryType.name}`;
    const singular = (entryType.labels?.singular || 'entry').toLowerCase();
    if (session.tookOver) {
        return (
            <Modal open title={__("Someone else took over")} onClose={() => router.visit(list)} size="sm" footer={<Button onClick={() => router.visit(list)}>{__("Go to the list")}</Button>}>
                <LockPerson user={session.tookOver}>
                    {session.tookOver.name} {__("has taken over editing this")} {singular}. {__("Your latest changes were kept as an autosave, so you can restore them later.")}
                </LockPerson>
            </Modal>
        );
    }
    if (!session.lockedBy) return null;
    return (
        <Modal
            open
            title={__("This is being edited")}
            onClose={() => router.visit(list)}
            size="sm"
            footer={
                <>
                    <Button variant="secondary" onClick={() => router.visit(list)}>
                        {__("Go back")}
                    </Button>
                    {entry.preview_url && (
                        <Button variant="secondary" href={entry.status === 'publish' ? entry.permalink : entry.preview_url} external target="_blank">
                            {__("Preview")}
                        </Button>
                    )}
                    <Button onClick={session.takeOver}>{__("Take over")}</Button>
                </>
            }
        >
            <LockPerson user={session.lockedBy}>
                {session.lockedBy.name} {__("is currently editing this")} {singular}. {__("If you take over, they won't be able to save, and their changes will be kept as an autosave.")}
            </LockPerson>
        </Modal>
    );
}

function LockPerson({ user, children }) {
    return (
        <div className="flex items-start gap-3 text-sm text-slate-700">
            {user.avatar ? <img src={user.avatar} alt="" className="size-12 rounded-full" /> : <Lock className="size-8 text-amber-600" />}
            <p>{children}</p>
        </div>
    );
}

const pick = (d) => ({ title: d.title ?? '', content: d.content ?? '', excerpt: d.excerpt ?? '' });
const snapshot = (d) => JSON.stringify(pick(d || {}));
const xsrf = () => decodeURIComponent((document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/) || [])[1] || '');
function readBackup(key) {
    try {
        const v = JSON.parse(localStorage.getItem(key) || 'null');
        return v && typeof v === 'object' ? v : null;
    } catch {
        return null;
    }
}
function writeBackup(key, value) {
    try {
        localStorage.setItem(key, JSON.stringify(value));
    } catch {
        /* storage full or blocked */
    }
}
function removeBackup(key) {
    try {
        localStorage.removeItem(key);
    } catch {
        /* blocked */
    }
}

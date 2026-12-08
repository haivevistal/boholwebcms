/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

/**
 * Events and modifiers in the browser — the twin of the PHP Hook class.
 *
 *   CMS.Hook.modify('admin:editor:sidebar', (panels, ctx) => [...panels, MyPanel], { owner: 'my-extension' });
 *   CMS.Hook.on('template:rendered', (props) => console.log(props.view.kind));
 *   const value = CMS.Hook.process('hook:name', value, ...args);
 *   CMS.Hook.trigger('shop:cart:updated', data);
 *
 * Options: priority (lower runs first, default 10) and owner (a name used by
 * CMS.Hook.off(hook, owner) to remove everything an extension added).
 */
export function createHooks() {
    const store = { modifiers: {}, events: {} };
    const counts = {};

    const add = (type) => (hook, callback, options = {}) => {
        const { priority = 10, owner = 'anonymous' } = typeof options === 'number' ? { priority: options } : options;
        const list = (store[type][hook] ||= []);
        list.push({ owner, callback, priority, seq: list.length });
        list.sort((a, b) => a.priority - b.priority || a.seq - b.seq);
    };

    /** Remove callbacks by owner name or by the callback itself, from events and modifiers. */
    const off = (hook, ownerOrCallback) => {
        let removed = 0;
        for (const type of ['modifiers', 'events']) {
            const list = store[type][hook];
            if (!list) continue;
            const keep = list.filter((h) => h.owner !== ownerOrCallback && h.callback !== ownerOrCallback);
            removed += list.length - keep.length;
            store[type][hook] = keep;
        }
        return removed;
    };

    return {
        on: add('events'),
        modify: add('modifiers'),
        off,
        has: (hook, owner) => ['events', 'modifiers'].some((type) => !!store[type][hook]?.some((h) => !owner || h.owner === owner)),
        process(hook, value, ...args) {
            for (const h of store.modifiers[hook] || []) {
                try {
                    value = h.callback(value, ...args);
                } catch (e) {
                    console.error(`[CMS] modifier "${hook}" (${h.owner}) failed`, e);
                }
            }
            return value;
        },
        trigger(hook, ...args) {
            counts[hook] = (counts[hook] || 0) + 1;
            for (const h of store.events[hook] || []) {
                try {
                    h.callback(...args);
                } catch (e) {
                    console.error(`[CMS] event "${hook}" (${h.owner}) failed`, e);
                }
            }
        },
        triggered: (hook) => counts[hook] || 0,
    };
}

/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

/**
 * Loads the site's pages the way a visitor gets them (no cookies) for the Site Audit's live checks — title, meta
 * description, headings, alt text, page weight, compression — and checks robots.txt and sitemap.xml.
 * Running this in the browser also works on hosts that block a server from requesting its own pages.
 *
 * @param {{pages: string[], files: string[]}} targets
 * @returns {Promise<{pages: object[], files: Record<string, number>}>}
 */
export async function collectAuditPages(targets, onProgress = () => {}) {
    const pages = [];
    const files = {};
    const origin = window.location.origin;
    const list = (targets?.pages || []).filter((u) => u.startsWith(origin));
    for (const [i, url] of list.entries()) {
        onProgress(`${i + 1}/${list.length} ${new URL(url).pathname}`);
        const started = performance.now();
        try {
            const res = await fetch(url, { credentials: 'omit', cache: 'no-store', redirect: 'follow', headers: { Accept: 'text/html' } });
            const html = await res.text();
            pages.push({
                url: res.url && res.url.startsWith(origin) ? res.url : url,
                html: html.slice(0, 2_900_000),
                status: res.status,
                ms: Math.round(performance.now() - started),
                bytes: new Blob([html]).size,
                headers: { 'content-encoding': res.headers.get('content-encoding') || '', 'cache-control': res.headers.get('cache-control') || '' },
            });
        } catch {
            pages.push({ url, status: 0, ms: Math.round(performance.now() - started) });
        }
    }
    for (const url of (targets?.files || []).filter((u) => u.startsWith(origin))) {
        try {
            const res = await fetch(url, { credentials: 'omit', cache: 'no-store' });
            files[url] = res.status;
        } catch {
            files[url] = 0;
        }
    }
    return { pages, files };
}

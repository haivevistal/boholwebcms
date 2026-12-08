/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

/** Prepends a license banner to the final (minified) entry chunks. */
export function licenseBanner(banner) {
    return {
        name: 'cms-license-banner',
        enforce: 'post',
        generateBundle(_, bundle) {
            for (const file of Object.values(bundle)) {
                if (file.type === 'chunk' && file.isEntry) file.code = banner + '\n' + file.code;
                else if (file.type === 'asset' && file.fileName.endsWith('.css')) file.source = banner + '\n' + file.source;
            }
        },
    };
}


/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { cx } from './ui';
import { __ } from '../../shared/i18n';

/**
 * Shows a comparison from App\Cms\Content\RevisionPresenter (entries) or the package history (files):
 * {fields: [{key, label, rows | hidden, added, removed, truncated}], unchanged: [labels]}.
 */
const ROW = {
    del: { bg: 'bg-red-50', mark: 'bg-red-200/80 text-red-950', sign: '−', sr: __('Removed:') },
    add: { bg: 'bg-emerald-50', mark: 'bg-emerald-200/80 text-emerald-950', sign: '+', sr: __('Added:') },
    same: { bg: '', mark: '', sign: '', sr: '' },
};

export function DiffRows({ field, mono }) {
    if (field.truncated) {
        return <p className="text-sm text-slate-600">{__('Too long to show line by line: :removed lines before, :added after.').replace(':removed', field.removed).replace(':added', field.added)}</p>;
    }
    return (
        <div className={cx('overflow-x-auto rounded-md border border-slate-200 text-[13px] leading-6', mono && 'font-mono text-xs leading-5')}>
            {field.rows.map((row, i) => {
                if (row.op === 'skip') {
                    return (
                        <div key={i} className="border-y border-dashed border-slate-200 bg-slate-50 px-3 py-0.5 text-center text-xs text-slate-500">
                            {row.count === 1 ? __('1 unchanged line') : __(':count unchanged lines').replace(':count', row.count)}
                        </div>
                    );
                }
                const style = ROW[row.op];
                return (
                    <div key={i} className={cx('flex gap-2 px-3', style.bg)}>
                        <span className={cx('w-3 shrink-0 select-none text-center', row.op === 'del' ? 'text-red-700' : 'text-emerald-700')} aria-hidden="true">{style.sign}</span>
                        <span className="min-w-0 whitespace-pre-wrap break-words">
                            {style.sr && <span className="sr-only">{style.sr} </span>}
                            {row.parts
                                ? row.parts.map((p, k) => (p.op === 'same' ? <span key={k}>{p.text}</span> : <mark key={k} className={cx('rounded-sm px-0.5', ROW[p.op].mark)}>{p.text}</mark>))
                                : row.text}
                        </span>
                    </div>
                );
            })}
        </div>
    );
}

export function Comparison({ data, monoKeys = ['content', '_flx_html'], emptyText }) {
    if (!data.fields.length) {
        return <p className="text-sm text-slate-600">{emptyText || __('Nothing changed in this save.')}</p>;
    }
    return (
        <div className="space-y-5">
            {data.fields.map((f) => (
                <section key={f.key}>
                    <h4 className="mb-1.5 flex items-center gap-2 text-sm font-semibold text-slate-800">
                        {f.label}
                        {!f.hidden && (f.added > 0 || f.removed > 0) && (
                            <span className="text-xs font-normal text-slate-500">
                                <span className="text-emerald-700">+{f.added}</span> <span className="text-red-700">−{f.removed}</span>
                            </span>
                        )}
                    </h4>
                    {f.hidden ? <p className="text-sm text-slate-600">{__('Changed. Restored along with everything else.')}</p> : <DiffRows field={f} mono={monoKeys.includes(f.key)} />}
                </section>
            ))}
            {data.unchanged.length > 0 && <p className="text-xs text-slate-500">{__('Unchanged:')} {data.unchanged.join(', ')}</p>}
        </div>
    );
}


<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Server side of the list and loop elements:
 *  - Entry List (free): a ready-made list / grid of entries.
 *  - Term Loop, Repeater Loop, Flexible Content (Pro): containers repeated for each term, row or layout row.
 *  - Author Box tokens and Adjacent Entries (Pro).
 * Tokens: {{term.*}}, {{row.*}}, {{author.*}}.
 */

namespace FlexiBuild;

final class Loops
{
    // ------------------------------------------------------------------ Entry List (free)

    public static function entryList(array $s, array $ctx): string
    {
        $n = max(1, min(60, (int) ($s['number'] ?? 6)));
        $args = [
            'type' => (string) ($s['type'] ?? 'entry'),
            'number' => $n,
            'orderby' => (string) ($s['orderby'] ?? 'date'),
            'order' => (string) ($s['order'] ?? 'desc'),
            'offset' => max(0, (int) ($s['offset'] ?? 0)),
        ];
        if (! empty($s['taxonomy']) && ! empty($s['terms'])) {
            $terms = array_map('trim', explode(',', (string) $s['terms']));
            $args['tax_query'] = [['taxonomy' => $s['taxonomy'], 'field' => 'slug', 'terms' => $terms]];
            $args['taxonomy'] = (string) $s['taxonomy'];
            $args['term'] = implode(',', $terms);
        }
        if (! empty($s['exclude_current']) && ! empty($ctx['entry']['id'])) {
            $args['exclude'] = [(int) $ctx['entry']['id']];
        }
        $args = (array) Compat::process('flexibuild:entry_list:query', $args, $s, $ctx);
        $items = array_slice(Compat::entries($args), 0, $n);
        if (! $items) {
            $empty = trim((string) ($s['empty'] ?? ''));

            return $empty === '' ? '' : '<p class="flx-elist__empty">'.Compat::esc($empty).'</p>';
        }
        $show = fn (string $k, bool $d = true) => array_key_exists($k, $s) ? ! empty($s[$k]) : $d;
        $tag = (string) ($s['titleTag'] ?? 'h3');
        $tag = in_array($tag, ['h2', 'h3', 'h4', 'h5', 'p'], true) ? $tag : 'h3';
        $words = max(5, min(80, (int) ($s['words'] ?? 20)));
        $more = trim((string) ($s['moreText'] ?? 'Read more'));
        $out = '';
        foreach ($items as $e) {
            $url = Compat::esc((string) $e['url']);
            $title = Compat::esc((string) Compat::process('entry:title', $e['title'], $e['raw']));
            $img = '';
            if ($show('image') && $e['featured_image'] !== '') {
                $img = '<a class="flx-elist__media" href="'.$url.'" tabindex="-1" aria-hidden="true"><img src="'.Compat::esc($e['featured_image']).'" alt="" loading="lazy"></a>';
            }
            $meta = [];
            if ($show('date')) {
                [$d] = Renderer::token('entry.date', (string) ($s['dateFormat'] ?? ''), ['entry' => $e]);
                if ($d) {
                    $meta[] = '<time class="flx-elist__date">'.Compat::esc($d).'</time>';
                }
            }
            if ($show('author', false)) {
                $a = Compat::author((int) $e['author_id']);
                if ($a['name'] !== '') {
                    $meta[] = '<span class="flx-elist__author">'.Compat::esc($a['name']).'</span>';
                }
            }
            if ($show('category', false)) {
                $cats = array_column(Compat::termsOf($e, 'category'), 'name');
                if ($cats) {
                    $meta[] = '<span class="flx-elist__cat">'.Compat::esc(implode(', ', $cats)).'</span>';
                }
            }
            $excerpt = '';
            if ($show('excerpt')) {
                [$x] = Renderer::excerptOf($e, $words);
                $excerpt = $x !== '' ? '<p class="flx-elist__excerpt">'.Compat::esc($x).'</p>' : '';
            }
            $out .= '<article class="flx-elist__item">'.$img.'<div class="flx-elist__body">'
                .($meta ? '<div class="flx-elist__meta">'.implode('<span class="flx-elist__sep">·</span>', $meta).'</div>' : '')
                .'<'.$tag.' class="flx-elist__title"><a href="'.$url.'">'.$title.'</a></'.$tag.'>'
                .$excerpt
                .($show('more') && $more !== '' ? '<a class="flx-elist__more" href="'.$url.'">'.Compat::esc($more).' <span aria-hidden="true">→</span></a>' : '')
                .'</div></article>';
        }

        return (string) Compat::process('flexibuild:entry_list:html', '<div class="flx-elist__items">'.$out.'</div>', $items, $s, $ctx);
    }

    // ------------------------------------------------------------------ Term Loop (Pro)

    public static function termLoop(array $s, string $inner, array $ctx): string
    {
        $tax = trim((string) ($s['taxonomy'] ?? 'category')) ?: 'category';
        $source = (string) ($s['source'] ?? 'all');
        $n = max(1, min(200, (int) ($s['number'] ?? 12)));
        if ($source === 'entry') {
            $entry = $ctx['entry'] ?? null;
            $terms = $entry ? Compat::termsOf($entry, $tax, true) : [];
        } else {
            $args = ['hide_empty' => ! empty($s['hide_empty']), 'orderby' => (string) ($s['orderby'] ?? 'name'), 'order' => (string) ($s['order'] ?? 'asc')];
            if ($source === 'children') {
                $args['parent'] = (int) ($ctx['term']['id'] ?? $ctx['archive']['term_id'] ?? 0);
            } elseif (! empty($s['top_level'])) {
                $args['parent'] = 0;
            }
            if (! empty($s['ids'])) {
                $args['include'] = array_map('intval', array_filter(explode(',', (string) $s['ids'])));
            }
            $terms = Compat::terms($tax, $args);
        }
        $terms = array_slice((array) Compat::process('flexibuild:term_loop:terms', $terms, $s, $ctx), 0, $n);
        if (! $terms) {
            $empty = trim((string) ($s['empty'] ?? ''));

            return $empty === '' ? '' : '<div class="flx-loop__empty">'.Compat::esc($empty).'</div>';
        }
        $out = '';
        foreach (array_values($terms) as $i => $t) {
            $t += ['taxonomy' => $tax];
            $c = ['term' => $t, 'loop' => ['index' => $i + 1, 'count' => count($terms)]] + $ctx;
            $out .= Renderer::process($inner, $c);
        }

        return '<div class="flx-loop__items">'.$out.'</div>';
    }

    // ------------------------------------------------------------------ Repeater & Flexible Content (Pro)

    /** Rows of a repeater / flexible content field (EntryField, or any meta holding a list). */
    public static function rows(string $name, string $where, array $ctx): array
    {
        $name = trim($name);
        if ($name === '') {
            return [];
        }
        $value = null;
        if ($where === 'row' && isset($ctx['row']['data']) && is_array($ctx['row']['data'])) {
            $value = $ctx['row']['data'][$name] ?? null;
        } else {
            $target = $where === 'option' ? 'option' : (int) ($ctx['entry']['id'] ?? 0);
            $value = Fields::value($name, $target);
            if (($value === null || $value === '' || $value === []) && is_int($target) && $target > 0) {
                $value = Compat::getMeta($target, $name);
            }
        }
        if (is_string($value) && $value !== '' && ($value[0] === '[' || $value[0] === '{')) {
            $value = json_decode($value, true);
        }
        if (is_object($value)) {
            $value = method_exists($value, 'toArray') ? $value->toArray() : get_object_vars($value);
        }
        if (! is_array($value)) {
            return [];
        }
        if (! array_is_list($value)) {
            $value = array_values($value);
        }
        $rows = array_values(array_filter(array_map(fn ($r) => is_object($r) ? (array) $r : $r, $value), 'is_array'));

        return (array) Compat::process('flexibuild:field_rows', $rows, $name, $where, $ctx);
    }

    public static function layoutOf(array $row): string
    {
        foreach (['layout', '_layout', '__layout', 'acf_fc_layout', 'type'] as $k) {
            if (isset($row[$k]) && is_string($row[$k]) && $row[$k] !== '') {
                return $row[$k];
            }
        }

        return '';
    }

    public static function repeater(array $s, string $inner, array $ctx): string
    {
        $rows = self::rows((string) ($s['field'] ?? ''), (string) ($s['where'] ?? 'entry'), $ctx);
        $offset = max(0, (int) ($s['offset'] ?? 0));
        $limit = (int) ($s['number'] ?? 0);
        $rows = array_slice($rows, $offset, $limit > 0 ? $limit : null);
        if (! $rows) {
            $empty = trim((string) ($s['empty'] ?? ''));

            return $empty === '' ? '' : '<div class="flx-loop__empty">'.Compat::esc($empty).'</div>';
        }
        $out = '';
        foreach ($rows as $i => $row) {
            $out .= Renderer::process($inner, self::rowCtx($ctx, $row, $i, count($rows)));
        }

        return '<div class="flx-loop__items">'.$out.'</div>';
    }

    public static function flex(array $s, string $inner, array $ctx): string
    {
        $rows = self::rows((string) ($s['field'] ?? ''), (string) ($s['where'] ?? 'entry'), $ctx);
        if (! $rows) {
            $empty = trim((string) ($s['empty'] ?? ''));

            return $empty === '' ? '' : '<div class="flx-loop__empty">'.Compat::esc($empty).'</div>';
        }
        // The layouts: <!--flx:layout:name-->…<!--/flx:layout:name-->
        $layouts = [];
        if (preg_match_all('/<!--flx:layout:([A-Za-z0-9_\-]+)-->(.*?)<!--\/flx:layout:\1-->/s', $inner, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $layouts[$x[1]] = $x[2];
            }
        }
        $out = '';
        foreach ($rows as $i => $row) {
            $name = self::layoutOf($row);
            $tpl = $layouts[$name] ?? $layouts[str_replace('-', '_', $name)] ?? $layouts[str_replace('_', '-', $name)] ?? null;
            if ($tpl === null) {
                continue;
            }
            $out .= Renderer::process($tpl, self::rowCtx($ctx, $row, $i, count($rows)));
        }

        return $out;
    }

    private static function rowCtx(array $ctx, array $row, int $i, int $count): array
    {
        $c = $ctx;
        $c['row'] = ['data' => $row, 'index' => $i + 1, 'count' => $count, 'layout' => self::layoutOf($row), 'parent' => $ctx['row'] ?? null];
        $c['loop'] = ['index' => $i + 1, 'count' => $count];

        return $c;
    }

    // ------------------------------------------------------------------ Adjacent entries (Pro)

    public static function adjacent(array $s, array $ctx): string
    {
        $entry = $ctx['entry'] ?? null;
        if (! $entry) {
            return '';
        }
        [$prev, $next] = Compat::adjacent($entry, ! empty($s['same_term']) ? (string) ($s['taxonomy'] ?? 'category') : '');
        $show = fn (string $k) => ! array_key_exists($k, $s) || ! empty($s[$k]);
        $link = function (?array $e, string $dir) use ($s, $show): string {
            if (! $e) {
                return '<span class="flx-adjacent__item flx-adjacent__item--'.$dir.' is-empty"></span>';
            }
            $label = (string) ($s[$dir === 'prev' ? 'prevLabel' : 'nextLabel'] ?? ($dir === 'prev' ? 'Previous' : 'Next'));
            $img = $show('image') && $e['featured_image'] !== '' ? '<img class="flx-adjacent__img" src="'.Compat::esc($e['featured_image']).'" alt="" loading="lazy">' : '';

            return '<a class="flx-adjacent__item flx-adjacent__item--'.$dir.'" href="'.Compat::esc($e['url']).'" rel="'.$dir.'">'.$img
                .'<span class="flx-adjacent__text"><span class="flx-adjacent__label">'.($dir === 'prev' ? '<span aria-hidden="true">←</span> ' : '').Compat::esc($label).($dir === 'next' ? ' <span aria-hidden="true">→</span>' : '').'</span>'
                .($show('title') ? '<span class="flx-adjacent__title">'.Compat::esc($e['title']).'</span>' : '').'</span></a>';
        };
        if (! $prev && ! $next) {
            return '';
        }

        return '<nav class="flx-adjacent__nav" aria-label="More entries">'.$link($prev, 'prev').$link($next, 'next').'</nav>';
    }

    // ------------------------------------------------------------------ tokens

    /** {{row.FIELD}}, {{row.FIELD.sub}}, {{row.index}}, {{row.count}}, {{row.layout}}, {{row.parent.FIELD}} */
    public static function rowToken(array $parts, array $ctx): array
    {
        $row = $ctx['row'] ?? null;
        if (! $row) {
            return [null, false];
        }
        while (($parts[0] ?? '') === 'parent') {
            array_shift($parts);
            $row = $row['parent'] ?? null;
            if (! $row) {
                return [null, false];
            }
        }
        $f = $parts[0] ?? '';
        if (in_array($f, ['index', 'count', 'layout'], true) && ! array_key_exists($f, (array) $row['data'])) {
            return [(string) $row[$f], false];
        }
        $value = $row['data'];
        foreach ($parts as $p) {
            $value = is_array($value) ? ($value[$p] ?? null) : (is_object($value) ? ($value->{$p} ?? null) : null);
        }

        return Fields::format($value);
    }

    /** {{term.name}}, url, slug, id, count, description, taxonomy, meta.KEY — the term of a Term Loop, or the archive's term. */
    public static function termToken(array $parts, array $ctx): array
    {
        $t = $ctx['term'] ?? null;
        if (! $t && ! empty($ctx['archive']['term_id'])) {
            $t = Compat::term((int) $ctx['archive']['term_id'], (string) ($ctx['archive']['taxonomy'] ?? ''));
        }
        if (! $t) {
            return [null, false];
        }
        $f = $parts[0] ?? 'name';
        if ($f === 'meta') {
            $k = $parts[1] ?? '';
            if ($k === '' || str_starts_with($k, '_')) {
                return [null, false];
            }

            return Fields::format(Compat::termMeta((int) ($t['id'] ?? 0), $k));
        }
        if ($f === 'image') {
            foreach (['image', 'thumbnail', 'icon', 'banner'] as $k) {
                $v = Compat::termMeta((int) ($t['id'] ?? 0), $k);
                if ($v) {
                    return [is_numeric($v) ? Compat::attachmentUrl((int) $v) : (string) (Fields::format($v)[0] ?? ''), false];
                }
            }

            return [null, false];
        }
        $v = $t[$f] ?? null;

        return [is_scalar($v) ? (string) $v : null, false];
    }

    /** {{author.name}}, bio, avatar, url, website, id, first_name — the author of the current entry. */
    public static function authorToken(array $parts, array $ctx): array
    {
        $id = (int) ($ctx['entry']['author_id'] ?? 0);
        if (! $id && ! empty($ctx['archive']['author_id'])) {
            $id = (int) $ctx['archive']['author_id'];
        }
        if (! $id) {
            return [null, false];
        }
        $a = Compat::author($id, (int) (($parts[0] ?? '') === 'avatar' && isset($parts[1]) ? $parts[1] : 160));
        $f = $parts[0] ?? 'name';
        $v = match ($f) {
            'first_name' => explode(' ', $a['name'])[0] ?? '',
            default => $a[$f] ?? null,
        };

        return [is_scalar($v) ? (string) $v : null, false];
    }
}

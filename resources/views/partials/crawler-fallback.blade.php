{{--
    Plain-HTML copy of the page for visitors and crawlers that don't run JavaScript (most AI crawlers, link
    previews, screen readers with scripts off). Printed only when server-side rendering didn't produce the page,
    so the page never ships its text twice. Browsers with JavaScript ignore <noscript> and render the template.
--}}
@php
    $fbView = (array) ($page['props']['view'] ?? []);
    $fbEntry = is_array($fbView['entry'] ?? null) ? $fbView['entry'] : null;
    $fbEntries = is_array($fbView['entries'] ?? null) ? $fbView['entries'] : [];
    $fbMenus = (array) ($page['props']['menus'] ?? []);
    $fbSite = (array) ($page['props']['site'] ?? []);
    $fbAllowed = '<h2><h3><h4><h5><h6><p><br><a><ul><ol><li><strong><b><em><i><blockquote><code><pre><table><thead><tbody><tr><th><td><figure><figcaption><img>';
    $fbClean = fn ($html) => str_ireplace('</noscript', '', strip_tags((string) $html, $fbAllowed));
    $fbTitle = trim(strip_tags((string) ($fbEntry['title'] ?? $fbView['title'] ?? ($fbSite['name'] ?? ''))));
    $fbLinks = [];
    foreach ($fbMenus as $fbMenu) {
        foreach ((array) ($fbMenu['items'] ?? (is_array($fbMenu) && array_is_list($fbMenu) ? $fbMenu : [])) as $fbItem) {
            if (is_array($fbItem) && ! empty($fbItem['url']) && ! empty($fbItem['title'])) {
                $fbLinks[$fbItem['url']] = strip_tags((string) $fbItem['title']);
            }
        }
    }
@endphp
<noscript>
    <div class="cms-noscript">
        @if ($fbLinks)
            <nav aria-label="{{ __('Main') }}">
                <ul>
                    @foreach ($fbLinks as $fbUrl => $fbLabel)
                        <li><a href="{{ $fbUrl }}">{{ $fbLabel }}</a></li>
                    @endforeach
                </ul>
            </nav>
        @endif
        <main>
            @if ($fbTitle !== '')
                <h1>{{ $fbTitle }}</h1>
            @endif
            @if ($fbEntry && empty($fbEntry['password_required']))
                <article>{!! $fbClean($fbEntry['content'] ?? '') !!}</article>
            @elseif (! empty($fbSite['description']) && ($fbView['is_front_page'] ?? false))
                <p>{{ $fbSite['description'] }}</p>
            @endif
            @foreach ($fbEntries as $fbItem)
                <article>
                    <h2><a href="{{ $fbItem['permalink'] ?? '#' }}">{{ strip_tags((string) ($fbItem['title'] ?? '')) }}</a></h2>
                    @if (! empty($fbItem['excerpt']))
                        <p>{{ strip_tags((string) $fbItem['excerpt']) }}</p>
                    @endif
                </article>
            @endforeach
        </main>
    </div>
</noscript>

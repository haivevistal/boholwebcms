@php($meta = $meta ?? [])
<!DOCTYPE html>
<html {!! \App\Sdk\I18n::htmlAttributes() !!}>
<!--
    Powered by BoholwebCMS — https://boholwebcms.com
    Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). Released under the MIT License.
-->
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $meta['title'] ?? config('app.name') }}</title>
    @if (! empty($meta['description']))
        <meta name="description" content="{{ $meta['description'] }}">
        <meta property="og:description" content="{{ $meta['description'] }}">
    @endif
    @if (! empty($meta['canonical']))
        <link rel="canonical" href="{{ $meta['canonical'] }}">
        <meta property="og:url" content="{{ $meta['canonical'] }}">
    @endif
    @if (! empty($meta['robots']))
        <meta name="robots" content="{{ $meta['robots'] }}">
    @endif
    <meta property="og:title" content="{{ $meta['title'] ?? '' }}">
    <meta property="og:type" content="{{ $meta['type'] ?? 'website' }}">
    <meta property="og:site_name" content="{{ $meta['site_name'] ?? '' }}">
    @if (! empty($meta['locale']))
        <meta property="og:locale" content="{{ $meta['locale'] }}">
    @endif
    @if (! empty($meta['published_time']))
        <meta property="article:published_time" content="{{ $meta['published_time'] }}">
    @endif
    @if (! empty($meta['modified_time']))
        <meta property="article:modified_time" content="{{ $meta['modified_time'] }}">
    @endif
    <meta name="twitter:card" content="{{ ! empty($meta['image']) ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{{ $meta['title'] ?? '' }}">
    @if (! empty($meta['description']))
        <meta name="twitter:description" content="{{ $meta['description'] }}">
    @endif
    @if (! empty($meta['image']))
        <meta property="og:image" content="{{ $meta['image'] }}">
        <meta name="twitter:image" content="{{ $meta['image'] }}">
        @if (! empty($meta['image_alt']))
            <meta property="og:image:alt" content="{{ $meta['image_alt'] }}">
            <meta name="twitter:image:alt" content="{{ $meta['image_alt'] }}">
        @endif
    @endif
    @if (! empty($meta['twitter_site']))
        <meta name="twitter:site" content="{{ $meta['twitter_site'] }}">
    @endif
    @foreach ((array) ($meta['verification'] ?? []) as $verifyName => $verifyCode)
        <meta name="{{ $verifyName }}" content="{{ $verifyCode }}">
    @endforeach
    @php($generator = \App\Sdk\Hook::process('front:generator', config('cms.name').' '.\App\Sdk\Site::version()))
    @if ($generator)
        <meta name="generator" content="{{ $generator }}">
    @endif
    @if (! empty($meta['structured_data']))
        <script type="application/ld+json">{!! json_encode($meta['structured_data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    @endif
    @if (! empty($meta['icon']))
        <link rel="icon" href="{{ $meta['icon'] }}">
    @endif
    {!! \App\Sdk\I18n::script() !!}
    @viteReactRefresh
    @vite(['resources/js/front.jsx'])
    @inertiaHead
    {{-- Template & extension styles/scripts (enqueue_scripts) and the cms_head action --}}
    {!! \App\Sdk\Asset::head('front') !!}
</head>
<body class="cms-body">
    @cmsInertia
    {{-- Without server-side rendering the page above is an empty mount point, so give crawlers its text. --}}
    @if (empty($__inertiaSsrResponse))
        @include('partials.crawler-fallback')
    @endif
    {{-- Footer scripts: the template bundle, extension scripts, cms_footer action --}}
    {!! \App\Sdk\Asset::footer('front') !!}
</body>
</html>
